<?php
declare(strict_types=1);

namespace Papyr\Core;

class Scanner
{
    private array  $sites;
    private string $manifestPath;
    private int    $scanTtl;
    private array  $manifest = [];

    private const DEFAULT_IGNORE_FILES = ['nav.php','footer.php','header.php','functions.php','config.php'];
    private const DEFAULT_IGNORE_DIRS  = ['vendor','node_modules','.git','cache','assets','css','js','img','images','fonts'];
    private const TITLE_READ_BYTES     = 4096;

    /**
     * Version of what extractMeta() reads. Bump it whenever a new marker is
     * added, so that pages already in an existing manifest are read again on
     * the next scan even though their mtime/size did not change. Without it,
     * a site upgraded to a new marker would only see the marker on pages it
     * happened to edit afterwards. (2 = ADR-005: papyr:tags, papyr:pin, and
     * the explicit papyr:title marker winning over <title>.)
     */
    private const META_VERSION = 2;

    /** ADR-005 §3: tag caps. */
    private const MAX_TAGS       = 12;
    private const MAX_TAG_LENGTH = 32;
    /** ADR-005 §6.4: label cap. */
    private const MAX_TITLE_LENGTH = 80;

    public function __construct(array $sites, string $manifestPath, int $scanTtl = 300)
    {
        $this->sites        = $sites;
        $this->manifestPath = $manifestPath;
        $this->scanTtl      = $scanTtl;
        $this->loadManifest();
    }

    public function scan(): array
    {
        $report = ['new' => [], 'modified' => [], 'deleted' => []];

        foreach ($this->sites as $siteKey => $siteConfig) {
            $root        = rtrim($siteConfig['root'] ?? '', '/');
            $ignoreFiles = array_unique(array_merge(self::DEFAULT_IGNORE_FILES, $siteConfig['ignore_files'] ?? []));
            $ignoreDirs  = array_unique(array_merge(self::DEFAULT_IGNORE_DIRS,  $siteConfig['ignore_dirs']  ?? []));
            $label       = $siteConfig['label'] ?? $siteKey;

            if (!is_dir($root)) {
                error_log("Papyr\\Core\\Scanner: site root not found — {$root}");
                continue;
            }

            $existingPages = $this->manifest['sites'][$siteKey]['pages'] ?? [];
            $scannedPaths  = [];
            // An older manifest predates some marker: re-read every page's meta once.
            $refreshMeta   = (int) ($this->manifest['meta_version'] ?? 1) < self::META_VERSION;

            $dirIter  = new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS);
            $filtered = new \RecursiveCallbackFilterIterator(
                $dirIter,
                static function (\SplFileInfo $current) use ($ignoreDirs): bool {
                    if (!$current->isDir()) return true;
                    $name = $current->getFilename();
                    if (str_starts_with($name, '_')) return false;
                    return !in_array($name, $ignoreDirs, true);
                }
            );
            $iter = new \RecursiveIteratorIterator($filtered, \RecursiveIteratorIterator::SELF_FIRST);

            foreach ($iter as $file) {
                if ($file->isDir()) continue;

                $ext = strtolower($file->getExtension());
                if (!in_array($ext, ['php','html','htm'], true)) continue;
                if (in_array($file->getFilename(), $ignoreFiles, true)) continue;

                $relPath = ltrim(str_replace($root, '', $file->getPathname()), '/');
                $mtime   = $file->getMTime();
                $size    = $file->getSize();
                $scannedPaths[$relPath] = true;

                if (!isset($existingPages[$relPath])) {
                    $meta  = $this->extractMeta($file->getPathname());
                    $title = $meta['title'];
                    $entry = self::applyMeta([
                        'mtime'       => $mtime,
                        'size'        => $size,
                        'ext'         => $ext,
                        'filename'    => $file->getFilename(),
                        'title'       => $title,
                        'cms_managed' => false,
                    ], $meta);
                    $this->manifest['sites'][$siteKey]['pages'][$relPath] = $entry;
                    $report['new'][] = ['site' => $siteKey, 'path' => $relPath, 'title' => $title];
                } elseif ($existingPages[$relPath]['mtime'] !== $mtime || $existingPages[$relPath]['size'] !== $size) {
                    $existing = $existingPages[$relPath];
                    $update   = self::applyMeta(array_merge($existing, [
                        'mtime' => $mtime,
                        'size'  => $size,
                    ]), $this->extractMeta($file->getPathname()));
                    if ($existing['cms_managed'] ?? false) {
                        $update['manually_edited'] = true;
                    }
                    $this->manifest['sites'][$siteKey]['pages'][$relPath] = $update;
                    $report['modified'][] = ['site' => $siteKey, 'path' => $relPath];
                } elseif ($refreshMeta) {
                    // Same bytes, newer reader: refresh the meta only. Not a
                    // modification — no report entry, no manually_edited flag.
                    $this->manifest['sites'][$siteKey]['pages'][$relPath] = self::applyMeta(
                        $existingPages[$relPath],
                        $this->extractMeta($file->getPathname())
                    );
                }
            }

            foreach (array_keys($existingPages) as $relPath) {
                if (!isset($scannedPaths[$relPath])) {
                    unset($this->manifest['sites'][$siteKey]['pages'][$relPath]);
                    $report['deleted'][] = ['site' => $siteKey, 'path' => $relPath];
                }
            }

            $this->manifest['sites'][$siteKey]['root']         = $root;
            $this->manifest['sites'][$siteKey]['label']        = $label;
            $this->manifest['sites'][$siteKey]['last_scanned'] = date('c');
        }

        $this->manifest['last_scanned'] = date('c');
        $this->manifest['meta_version'] = self::META_VERSION;
        $this->saveManifest();
        return $report;
    }

    public function getPages(string $siteKey, bool $forceScan = false): array
    {
        if ($forceScan || $this->isScanStale($siteKey)) {
            $this->scan();
        }
        return $this->manifest['sites'][$siteKey]['pages'] ?? [];
    }

    public function markManaged(string $siteKey, string $relPath, array $meta = []): void
    {
        if (!isset($this->manifest['sites'][$siteKey]['pages'][$relPath])) {
            throw new \RuntimeException("Page not found in manifest: {$siteKey}/{$relPath}");
        }
        $this->manifest['sites'][$siteKey]['pages'][$relPath] = array_merge(
            $this->manifest['sites'][$siteKey]['pages'][$relPath],
            $meta,
            ['cms_managed' => true]
        );
        $this->saveManifest();
    }

    public function clearManifest(): bool
    {
        $this->manifest = [];
        if (file_exists($this->manifestPath)) {
            return (bool) unlink($this->manifestPath);
        }
        return true;
    }

    public function getManifest(): array
    {
        return $this->manifest;
    }

    private function isScanStale(string $siteKey): bool
    {
        $lastScanned = $this->manifest['sites'][$siteKey]['last_scanned'] ?? null;
        if (!$lastScanned) return true;
        return (time() - (int) strtotime($lastScanned)) > $this->scanTtl;
    }

    private function loadManifest(): void
    {
        if (!file_exists($this->manifestPath)) return;

        $json = file_get_contents($this->manifestPath);
        if ($json === false) {
            error_log("Papyr\\Core\\Scanner: could not read manifest — {$this->manifestPath}");
            return;
        }
        $decoded = json_decode($json, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            error_log("Papyr\\Core\\Scanner: manifest JSON parse error — " . json_last_error_msg());
            return;
        }
        $this->manifest = $decoded;
    }

    private function saveManifest(): void
    {
        $dir = dirname($this->manifestPath);
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        $json = json_encode($this->manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        if (file_put_contents($this->manifestPath, $json) === false) {
            error_log("Papyr\\Core\\Scanner: could not write manifest — {$this->manifestPath}");
        }
    }

    /**
     * Write extractMeta()'s result onto a manifest row. Optional keys are set
     * when present and REMOVED when absent, so deleting a marker from the file
     * deletes it from the cache too (ADR-005 §4.2).
     */
    private static function applyMeta(array $row, array $meta): array
    {
        $row['title'] = $meta['title'];
        foreach (['draft' => $meta['draft'] ? true : null,
                  'tags'  => $meta['tags'] !== [] ? $meta['tags'] : null,
                  'pin'   => $meta['pin'] !== false ? $meta['pin'] : null] as $key => $value) {
            if ($value === null) {
                unset($row[$key]);
            } else {
                $row[$key] = $value;
            }
        }
        return $row;
    }

    /**
     * Everything the CMS reads from a page's first 4 KB, in one pass:
     *   title  string        papyr:title marker → <title> → <h1> → filename (ADR-005 §3a)
     *   draft  bool          <!-- papyr:draft -->
     *   tags   list<string>  <!-- papyr:tags: a, b -->, normalised (ADR-005 §3)
     *   pin    false|true|int <!-- papyr:pin --> / <!-- papyr:pin: 2 --> (ADR-005 §3b)
     * Every marker is worked out before the title branches, so no early return
     * can drop one.
     */
    private function extractMeta(string $filePath): array
    {
        $fallback = ['title' => $this->humanizeFilename(basename($filePath)), 'draft' => false, 'tags' => [], 'pin' => false];
        $fh = @fopen($filePath, 'r');
        if ($fh === false) return $fallback;
        $chunk = fread($fh, self::TITLE_READ_BYTES);
        fclose($fh);
        if ($chunk === false || $chunk === '') return $fallback;

        $meta = [
            'title' => $fallback['title'],
            'draft' => (bool) preg_match('/<!--\s*papyr:draft\s*-->/i', $chunk),
            'tags'  => [],
            'pin'   => false,
        ];

        // Only the first marker of each kind counts.
        if (preg_match('/<!--\s*papyr:tags\b(.*?)-->/is', $chunk, $m)) {
            $meta['tags'] = self::normalizeTags(self::markerValue($m[1]), $filePath);
        }
        if (preg_match('/<!--\s*papyr:pin\b(.*?)-->/is', $chunk, $m)) {
            $meta['pin'] = self::parsePin(self::markerValue($m[1]), $filePath);
        }

        // Title: the explicit marker wins; then what the page calls itself.
        if (preg_match('/<!--\s*papyr:title:\s*(.+?)\s*-->/is', $chunk, $m)
            && ($t = self::cleanLabel($m[1])) !== '') {
            $meta['title'] = $t;
        } elseif (preg_match('/<title[^>]*>([^<]+)<\/title>/i', $chunk, $m)) {
            $meta['title'] = trim(html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        } elseif (preg_match('/<h1[^>]*>([^<]+)<\/h1>/i', $chunk, $m)) {
            $meta['title'] = trim(strip_tags($m[1]));
        }

        return $meta;
    }

    /** The text after a marker's name: an optional ':' and surrounding space removed. */
    private static function markerValue(string $raw): string
    {
        return trim(ltrim(trim($raw), ':'));
    }

    /**
     * ADR-005 §6.4, read side: a hand-typed label can never put markup or a
     * comment terminator into the nav. Same rule the writer will apply.
     */
    public static function cleanLabel(string $value): string
    {
        $value = strip_tags($value);
        $value = preg_replace('/[\x00-\x1F\x7F]/u', ' ', $value) ?? '';
        $value = str_replace(['--', '<', '>'], ['–', '', ''], $value);
        $value = trim(preg_replace('/\s+/u', ' ', $value) ?? '');
        return mb_substr($value, 0, self::MAX_TITLE_LENGTH);
    }

    /**
     * ADR-005 §3: split on commas, lowercase, inner whitespace → '-', keep
     * [a-z0-9-] only, no empties, no duplicates, 32 characters a tag, 12 tags.
     * @return list<string>
     */
    public static function normalizeTags(string $value, string $context = ''): array
    {
        $tags = [];
        foreach (explode(',', $value) as $raw) {
            $t = mb_strtolower(trim($raw));
            $t = preg_replace('/\s+/u', '-', $t) ?? '';
            $t = preg_replace('/[^a-z0-9-]/', '', $t) ?? '';
            $t = trim(preg_replace('/-{2,}/', '-', $t) ?? '', '-');
            $t = substr($t, 0, self::MAX_TAG_LENGTH);
            $t = rtrim($t, '-');
            if ($t !== '' && !in_array($t, $tags, true)) {
                $tags[] = $t;
            }
        }
        if (count($tags) > self::MAX_TAGS) {
            error_log('Papyr\\Core\\Scanner: more than ' . self::MAX_TAGS . ' tags in '
                . ($context !== '' ? basename($context) : 'a page') . '; extra tags ignored');
            $tags = array_slice($tags, 0, self::MAX_TAGS);
        }
        return $tags;
    }

    /** ADR-005 §3b: '' → true; 1–99 → that number; anything else → true, logged. */
    public static function parsePin(string $value, string $context = ''): bool|int
    {
        if ($value === '') {
            return true;
        }
        if (ctype_digit($value) && (int) $value >= 1 && (int) $value <= 99) {
            return (int) $value;
        }
        error_log('Papyr\\Core\\Scanner: pin number "' . self::cleanLabel($value) . '" in '
            . ($context !== '' ? basename($context) : 'a page') . ' is not 1–99; treated as an unnumbered pin');
        return true;
    }

    private function humanizeFilename(string $filename): string
    {
        $name = pathinfo($filename, PATHINFO_FILENAME);
        $name = preg_replace('/[-_]+/', ' ', $name) ?? $name;
        return ucwords($name);
    }
}
