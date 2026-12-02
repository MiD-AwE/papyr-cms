<?php
declare(strict_types=1);

/*
 * Shared reader for the two research plugins.
 *
 * There have to be two, and it is worth knowing why: Plugins::render() returns
 * early for any plugin already run at boot ("boot-only plugin: providers
 * already registered"), so a single plugin cannot both register a map.nodes
 * provider at boot AND render a band on a page. So:
 *
 *   _plugins/research/      render mode — the status cards on a report page
 *   _plugins/research-map/  boot mode   — the same claims as nodes on map.php
 *
 * Both read the same files through this one reader, which is the point: a
 * claim's state, colour and visibility are decided once, so the card and the
 * node can never disagree.
 *
 * Required: nothing here runs on its own.
 */

namespace Papyr\Site\Research;

use Papyr\Core\Session;

/**
 * Read and normalise one research topic file: data/research/{topic}.json
 *
 *   {
 *     "topic":   "Decay model",            optional label, defaults to the file name
 *     "updated": "2026-11-30",             optional
 *     "intro":   "One or two sentences.",  optional
 *     "claims": [
 *       { "id":       "decay-holds",        required, [A-Za-z0-9_.:/#-]{1,200}
 *         "claim":    "The decay term holds below 40 °C.",   required
 *         "status":   "proven",             proven | caution | disproven | open
 *         "note":     "n=40, two rigs.",
 *         "updated":  "2026-11-20",
 *         "evidence": {"label": "Run log", "href": "docs/runs.php"},
 *         "visibility": "private",          private claims are admin-only
 *         "parent":   "another-claim-id" }  optional: nest under another claim
 *     ]
 *   }
 *
 * Returns ['topic' => string, 'updated' => string, 'intro' => string,
 *          'claims' => list<claim>] with every claim validated, or null when
 * the file is missing or holds no usable claim. Claims whose visibility is
 * private are dropped unless $admin — dropped, not hidden, so unpublished
 * research never reaches the browser at all.
 *
 * $root is a test seam. Session::siteRoot() is derived from __DIR__ and so is
 * always the real site; test.php passes a scratch directory instead, the same
 * way MapTree takes its theme lookup from its caller.
 */
function read(string $topic, bool $admin, ?string $root = null): ?array
{
    if (preg_match('/^[a-z0-9][a-z0-9_-]{0,79}$/', $topic) !== 1) {
        return null;
    }
    $root ??= class_exists(Session::class) ? Session::siteRoot() : '';
    $file = $root . '/data/research/' . basename($topic) . '.json';
    if ($root === '' || !is_file($file) || !is_readable($file)) {
        return null;
    }
    $data = json_decode((string) file_get_contents($file), true);
    if (json_last_error() !== JSON_ERROR_NONE || !is_array($data)) {
        \error_log("[PapyrCMS] data/research/{$topic}.json: " . json_last_error_msg());
        return null;
    }

    $claims = [];
    $seen   = [];
    foreach (is_array($data['claims'] ?? null) ? $data['claims'] : [] as $raw) {
        if (!is_array($raw)) {
            continue;
        }
        $id   = is_string($raw['id'] ?? null) ? trim($raw['id']) : '';
        $text = is_string($raw['claim'] ?? null) ? trim($raw['claim']) : '';
        // The id pattern is MapTree::cleanNode()'s, character for character, so
        // a claim that renders here is always also a legal map node. Keep the
        // "/" delimiter: "#" appears inside the class and would end the pattern.
        if ($text === '' || preg_match('/^[A-Za-z0-9_.:\/#-]{1,200}$/', $id) !== 1 || isset($seen[$id])) {
            continue;
        }
        $private = ($raw['visibility'] ?? 'public') === 'private';
        if ($private && !$admin) {
            continue;                       // dropped server-side, not hidden
        }
        $seen[$id] = true;
        $status = is_string($raw['status'] ?? null) ? strtolower(trim($raw['status'])) : '';
        $claims[] = [
            'id'       => $id,
            'claim'    => $text,
            'status'   => in_array($status, ['proven', 'caution', 'disproven', 'open'], true) ? $status : 'open',
            'note'     => is_string($raw['note'] ?? null) ? $raw['note'] : '',
            'updated'  => is_string($raw['updated'] ?? null) ? $raw['updated'] : '',
            'evidence' => [
                'label' => is_string($raw['evidence']['label'] ?? null) ? $raw['evidence']['label'] : '',
                'href'  => is_string($raw['evidence']['href'] ?? null) ? $raw['evidence']['href'] : '',
            ],
            'private'  => $private,
            'parent'   => is_string($raw['parent'] ?? null) ? trim($raw['parent']) : '',
        ];
    }
    if ($claims === []) {
        return null;
    }
    return [
        'topic'   => is_string($data['topic'] ?? null) && trim($data['topic']) !== '' ? trim($data['topic']) : $topic,
        'updated' => is_string($data['updated'] ?? null) ? $data['updated'] : '',
        'intro'   => is_string($data['intro'] ?? null) ? $data['intro'] : '',
        'claims'  => $claims,
    ];
}

/** Every topic file name in data/research/, sorted. $root is the same test seam. */
function topics(?string $root = null): array
{
    $root ??= class_exists(Session::class) ? Session::siteRoot() : '';
    if ($root === '') {
        return [];
    }
    $out = [];
    foreach (glob($root . '/data/research/*.json') ?: [] as $file) {
        $name = basename($file, '.json');
        if (preg_match('/^[a-z0-9][a-z0-9_-]{0,79}$/', $name) === 1) {
            $out[] = $name;
        }
    }
    sort($out);
    return $out;
}

/**
 * The topic a page is about: its page key with "_" turned back into "-".
 * A page key is the path with "/" replaced by "_" and no extension
 * (docs/decay.php → docs_decay), so docs/decay.php looks for
 * data/research/docs-decay.json. One page, one topic file, no argument passed
 * across the plugin seam — which is deliberate: a plugin option taken from a
 * field would have to be interpolated into the PHP the page writer emits.
 */
function topicForPage(string $pageKey): string
{
    $t = strtolower(str_replace('_', '-', trim($pageKey)));
    return preg_match('/^[a-z0-9][a-z0-9_-]{0,79}$/', $t) === 1 ? $t : '';
}

/**
 * The same question asked from a page *path* rather than a page key, for
 * callers that hold the map's page list (research-map does) instead of the
 * current page's key: "demo/report.php" → "demo-report".
 *
 * This is the only direction that can be answered, and the reason the map
 * plugin asks it this way round. Going the other way — topic to page — means
 * guessing which of a topic's "-" used to be a "/", and there is no way to
 * know: "demo-report" could be demo/report.php or demo-report.php, and
 * "demo-rnd-report" has four readings. The map plugin therefore asks this of
 * every page it already has and keeps the answers, which needs no guess and
 * accepts every spelling at once.
 *
 * Mirrors papyr_page_key() (_papyr/api/load-theme.php) deliberately: "/" to
 * "_", extension dropped. Anything that is not a .php page is not a page.
 */
function topicForPagePath(string $path): string
{
    $path = ltrim(trim($path), '/');
    if (!str_ends_with(strtolower($path), '.php')) {
        return '';
    }
    return topicForPage(pathinfo(str_replace('/', '_', $path), PATHINFO_FILENAME));
}

/**
 * topic => the page it belongs to, built from the pages the map actually has.
 * First page wins when two spell the same topic, so the result is stable; the
 * pages come from Scanner in sorted order.
 *
 * @param list<string> $paths page paths, as in Context::$tree['pages'] keys
 * @return array<string, string>
 */
function pagesByTopic(array $paths): array
{
    $out = [];
    foreach ($paths as $path) {
        if (!is_string($path)) {
            continue;
        }
        $topic = topicForPagePath($path);
        if ($topic !== '' && !isset($out[$topic])) {
            $out[$topic] = $path;
        }
    }
    return $out;
}
