<?php
declare(strict_types=1);

/*
 * Page markers (ADR-005 §3, §3a, §3b, §4): what the Scanner reads and what
 * NavBuilder carries.
 * Run:  php _papyr/tests/markers-test.php
 *
 * Covers:
 *   - tags: read with or without the colon; normalised (case, spaces → '-',
 *     bad characters dropped, duplicates removed, 32-char and 12-tag caps);
 *     first marker wins; a marker past 4 KB is ignored
 *   - pin: bare → true; 1–99 → number; anything else → unnumbered pin
 *   - title order: papyr:title beats <title> beats <h1> beats the filename;
 *     an empty/garbage label falls through; labels are cleaned (no "--",
 *     "<", ">", line breaks; 80 chars)
 *   - every title source keeps its tags/pin/draft (no early return drops them)
 *   - manifest: tags/pin written only when present, REMOVED when the marker
 *     is deleted; deleting the manifest gives the same result
 *   - upgrade: a manifest written before META_VERSION 2 is re-read without
 *     marking pages modified or manually edited
 *   - NavBuilder: carries tags and pin, never changes its alphabetical order,
 *     still drops drafts (a pinned draft included)
 *   - PageWriter::setMarker (§6.3–6.4): insert / replace in place / remove for
 *     title, tags, pin, draft; the rest of the file byte-identical; markers
 *     grouped; values cleaned on write ("-->", "<?php", line breaks); empty
 *     after cleaning removes; no-ops return false; unknown names refused;
 *     a write the Scanner can't see is restored; manually_edited kept
 */

if (PHP_SAPI !== 'cli') { exit('CLI only.'); }

require __DIR__ . '/lib.php';
require dirname(__DIR__) . '/vendor/autoload.php';

use Papyr\Core\NavBuilder;
use Papyr\Core\PageWriter;
use Papyr\Core\Scanner;

$tmp  = sys_get_temp_dir() . '/papyr-markers-' . bin2hex(random_bytes(4));
$site = "$tmp/site";
$manifest = "$tmp/manifest.json";
mkdir("$site/music", 0755, true);
ini_set('error_log', "$tmp/cli-errors.log");

$put = function (string $rel, string $html) use ($site): void {
    @mkdir(dirname("$site/$rel"), 0755, true);
    file_put_contents("$site/$rel", $html);
};
$scan = fn(): array => (new Scanner(['t' => ['root' => $site, 'label' => 'T']], $manifest, 0))->getPages('t', true);

try {
    // --- pages -----------------------------------------------------------
    $put('a-title.php',   "<html><head><title>Long Tab Title — Site</title></head><body>\n<!-- papyr:title: Short -->\n<!-- papyr:tags: Gospel, Hope Punk, gospel -->\n<!-- papyr:pin: 2 --><h1>H</h1></body></html>");
    $put('b-tagonly.php', "<html><head><title>Tagged</title></head><body><!-- papyr:tags gospel --></body></html>");
    $put('c-h1.php',      "<body><h1>Heading Only</h1><!-- papyr:pin --></body>");
    $put('d-none.php',    "<body><p>nothing</p><!-- papyr:pin: first --></body>");
    $put('e-dirty.php',   "<title>T</title><!-- papyr:title: a <b>bold</b> -- label\nwith break -->"
                         . '<!-- papyr:tags: ' . str_repeat('x', 40) . ', Ñandú!, a,b,c,d,e,f,g,h,i,j,k,l,m -->');
    $put('f-late.php',    '<title>Late</title>' . str_repeat(' ', 5000) . '<!-- papyr:tags: late --><!-- papyr:pin -->');
    $put('g-first.php',   '<title>G</title><!-- papyr:tags: one --><!-- papyr:tags: two --><!-- papyr:pin: 3 --><!-- papyr:pin: 9 -->');
    $put('h-empty.php',   '<title>Real Title</title><!-- papyr:title: <> -->');
    $put('i-draft.php',   "<title>Pinned Draft</title><!-- papyr:draft --><!-- papyr:pin: 1 --><!-- papyr:tags: secret -->");
    $put('j-bad.php',     '<title>J</title><!-- papyr:pin: 0 --><!-- papyr:pinned --><!-- papyr:tagsoup -->');
    $put('music/z.php',   '<title>Z</title><!-- papyr:pin: 1 -->');
    $put('music/a.php',   '<title>A</title>');

    $pages = $scan();
    $g = fn(string $p, string $k) => $pages[$p][$k] ?? null;

    echo "title order\n";
    check('marker beats <title>', $g('a-title.php', 'title') === 'Short');
    check('<title> when no marker', $g('b-tagonly.php', 'title') === 'Tagged');
    check('<h1> when no <title>', $g('c-h1.php', 'title') === 'Heading Only');
    check('filename when nothing', $g('d-none.php', 'title') === 'D None');
    check('empty-after-cleaning label falls through to <title>', $g('h-empty.php', 'title') === 'Real Title', (string) $g('h-empty.php', 'title'));
    $dirty = (string) $g('e-dirty.php', 'title');
    check('label cleaned: no < > or --', !preg_match('/[<>]|--/', $dirty), $dirty);
    check('label cleaned: no line break', !str_contains($dirty, "\n"), $dirty);
    check('label keeps its words, tags stripped', $dirty === 'a bold – label with break', $dirty);
    check('label cap 80', mb_strlen(Scanner::cleanLabel(str_repeat('y', 200))) === 80);

    echo "tags\n";
    check('normalised, deduped, in order', $g('a-title.php', 'tags') === ['gospel', 'hope-punk'], json_encode($g('a-title.php', 'tags')));
    check('colon optional', $g('b-tagonly.php', 'tags') === ['gospel']);
    $e = (array) $g('e-dirty.php', 'tags');
    check('12-tag cap', count($e) === 12, (string) count($e));
    check('32-char cap', strlen($e[0] ?? '') === 32);
    check('non-ascii dropped, rest kept', ($e[1] ?? '') === 'and', json_encode($e));
    check('marker past 4 KB ignored', $g('f-late.php', 'tags') === null && $g('f-late.php', 'pin') === null);
    check('first tags marker wins', $g('g-first.php', 'tags') === ['one']);
    check('papyr:tagsoup is not a tags marker', $g('j-bad.php', 'tags') === null);
    check('no tags → key absent', !array_key_exists('tags', $pages['c-h1.php']));

    echo "pins\n";
    check('numbered pin', $g('a-title.php', 'pin') === 2);
    check('bare pin → true', $g('c-h1.php', 'pin') === true);
    check('"first" → unnumbered pin', $g('d-none.php', 'pin') === true);
    check('0 → unnumbered pin', $g('j-bad.php', 'pin') === true);
    check('first pin marker wins', $g('g-first.php', 'pin') === 3);
    check('no pin → key absent', !array_key_exists('pin', $pages['b-tagonly.php']));
    check('parsePin: 99 ok, 100 not', Scanner::parsePin('99') === 99 && Scanner::parsePin('100') === true);

    echo "markers survive every title path\n";
    check('<title> path keeps tags', $g('b-tagonly.php', 'tags') === ['gospel']);
    check('<h1> path keeps pin', $g('c-h1.php', 'pin') === true);
    check('filename path keeps pin', $g('d-none.php', 'pin') === true);
    check('draft + pin + tags together', $g('i-draft.php', 'draft') === true && $g('i-draft.php', 'pin') === 1 && $g('i-draft.php', 'tags') === ['secret']);

    echo "manifest follows the file\n";
    $put('a-title.php', "<html><head><title>Long Tab Title — Site</title></head><body><h1>H</h1><p>markers removed</p></body></html>");
    $pages = $scan();
    check('tags removed with the marker', !array_key_exists('tags', $pages['a-title.php']));
    check('pin removed with the marker', !array_key_exists('pin', $pages['a-title.php']));
    check('title falls back to <title>', $pages['a-title.php']['title'] === 'Long Tab Title — Site');
    $before = $pages;
    unlink($manifest);
    $after = $scan();
    $strip = fn(array $ps) => array_map(fn($r) => array_diff_key($r, ['mtime' => 1]), $ps);
    check('deleting the manifest changes nothing', $strip($before) === $strip($after));

    echo "upgrade from an older manifest\n";
    $m = json_decode((string) file_get_contents($manifest), true);
    unset($m['meta_version']);
    $m['sites']['t']['pages']['b-tagonly.php']['cms_managed'] = true;
    unset($m['sites']['t']['pages']['b-tagonly.php']['tags'], $m['sites']['t']['pages']['c-h1.php']['pin']);
    file_put_contents($manifest, json_encode($m));
    $scanner = new Scanner(['t' => ['root' => $site, 'label' => 'T']], $manifest, 0);
    $report  = $scanner->scan();
    $pages   = $scanner->getPages('t');
    check('old manifest re-read: tags back', ($pages['b-tagonly.php']['tags'] ?? null) === ['gospel']);
    check('old manifest re-read: pin back', ($pages['c-h1.php']['pin'] ?? null) === true);
    check('… not reported as modified', $report['modified'] === [], json_encode($report['modified']));
    check('… not flagged manually_edited', empty($pages['b-tagonly.php']['manually_edited']));
    check('meta_version recorded', (json_decode((string) file_get_contents($manifest), true)['meta_version'] ?? 0) === 2);

    echo "NavBuilder\n";
    $tree = NavBuilder::tree($pages);
    $keys = array_keys($tree);
    $sorted = $keys; sort($sorted);
    check('order stays alphabetical (pins ignored here)', $keys === $sorted, implode(',', $keys));
    check('children alphabetical too', array_keys($tree['music']['children']) === ['a.php', 'z.php']);
    check('pin carried', ($tree['music']['children']['z.php']['pin'] ?? null) === 1);
    check('tags carried', ($tree['b-tagonly.php']['tags'] ?? null) === ['gospel']);
    check('no tags → []', ($tree['music']['children']['a.php']['tags'] ?? null) === []);
    check('no pin → false', ($tree['music']['children']['a.php']['pin'] ?? null) === false);
    check('pinned draft still excluded', !isset($tree['i-draft.php']));
    check('bad pin in a hand-edited manifest → false', (NavBuilder::tree(['x.php' => ['title' => 'X', 'pin' => 'top']])['x.php']['pin'] ?? null) === false);

    echo "PageWriter::setMarker\n";
    $wsite = "$tmp/wsite";
    $wman  = "$tmp/wmanifest.json";
    @mkdir($wsite, 0755, true);
    $page  = "<?php /* boot; mentions <body> in a comment */ ?>\n<!DOCTYPE html><html><head><title>Tab Title</title></head><body class=\"x\">\n<h1>Hi</h1>\n<p>Body text -- stays.</p>\n</body></html>\n";
    file_put_contents("$wsite/p.php", $page);
    $wscanner = new Scanner(['w' => ['root' => $wsite, 'label' => 'W']], $wman, 0);
    $writer   = new PageWriter($wscanner, 'w', ['root' => $wsite], dirname(__DIR__));
    $read = fn(): string => (string) file_get_contents("$wsite/p.php");
    $row  = fn(): array => $wscanner->getPages('w', true)['p.php'] ?? [];
    $code = function (callable $fn): int {
        try { $fn(); return 0; } catch (\RuntimeException $e) { return $e->getCode() ?: -1; } catch (\InvalidArgumentException $e) { return -2; }
    };
    $without = fn(string $src): string => (string) preg_replace('/^[ \t]*<!--\s*papyr:[a-z]+\b.*?-->[ \t]*\R/mis', '', $src);

    check('title: insert', $writer->setMarker('p.php', 'title', 'Short') === true && ($row()['title'] ?? '') === 'Short');
    check('… right after <body>', str_contains($read(), "<body class=\"x\">\n<!-- papyr:title: Short -->\n<h1>"));
    check('… rest of file byte-identical', $without($read()) === $page);
    check('tags: insert, grouped after the title marker', $writer->setMarker('p.php', 'tags', 'Hope Punk, 2026, hope punk') === true
        && str_contains($read(), "<!-- papyr:title: Short -->\n<!-- papyr:tags: hope-punk, 2026 -->"));
    check('… manifest has normalised tags', ($row()['tags'] ?? null) === ['hope-punk', '2026']);
    check('pin: insert numbered', $writer->setMarker('p.php', 'pin', '3') === true && ($row()['pin'] ?? null) === 3);
    check('pin: replace in place with bare', $writer->setMarker('p.php', 'pin', '') === true
        && substr_count($read(), 'papyr:pin') === 1 && ($row()['pin'] ?? null) === true);
    check('title: replace in place', $writer->setMarker('p.php', 'title', 'Shorter') === true
        && substr_count($read(), 'papyr:title') === 1 && ($row()['title'] ?? '') === 'Shorter');
    check('same value again → no-op', $writer->setMarker('p.php', 'title', 'Shorter') === false);
    check('draft via setDraft joins the group', $writer->setDraft('p.php', true) === true && ($row()['draft'] ?? false) === true
        && str_contains($read(), "<!-- papyr:pin -->\n<!-- papyr:draft -->"));
    check('… still byte-identical apart from markers', $without($read()) === $page);

    echo "cleaning on write\n";
    $writer->setMarker('p.php', 'title', "x --> <?php echo 1; ?>\nline two");
    $src = $read();
    preg_match('/<!-- papyr:title: (.*?) -->/', $src, $tm);
    check('no "-->" smuggled out', substr_count($src, '-->') === substr_count($src, '<!--'), $tm[0] ?? '');
    check('no "<?" written', !str_contains($tm[1] ?? '', '<'), $tm[1] ?? '');
    check('no line break', !str_contains($tm[1] ?? "\n", "\n"));
    check('file still lints', str_contains((string) shell_exec(escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg("$wsite/p.php") . ' 2>&1'), 'No syntax errors'));
    check('label empty after cleaning → marker removed', $writer->setMarker('p.php', 'title', '<>') === true && !str_contains($read(), 'papyr:title'));
    check('… title back to <title>', ($row()['title'] ?? '') === 'Tab Title');
    check('tags empty after cleaning → removed', $writer->setMarker('p.php', 'tags', ' , !!, ') === true && !array_key_exists('tags', $row()));
    check('bad pin text → bare pin', $writer->setMarker('p.php', 'pin', 'top') === false && ($row()['pin'] ?? null) === true);

    echo "removal and refusals\n";
    check('remove pin', $writer->setMarker('p.php', 'pin', null) === true && !array_key_exists('pin', $row()));
    check('remove absent → no-op', $writer->setMarker('p.php', 'pin', null) === false);
    check('remove draft', $writer->setDraft('p.php', false) === true && empty($row()['draft']));
    check('all markers gone → original bytes exactly', $read() === $page);
    check('unknown name refused', $code(fn() => $writer->setMarker('p.php', 'order', '1')) === -2);
    check('missing page → 404', $code(fn() => $writer->setMarker('nope.php', 'pin', '')) === PageWriter::ERR_NOT_FOUND);
    check('sealed path refused', $code(fn() => $writer->setMarker('_x/p.php', 'pin', '')) === -2);
    file_put_contents("$wsite/far.php", '<?php ' . str_repeat('/* pad */ ', 600) . ' ?><body></body>');
    check('no spot in the first 4 KB → 422, untouched', $code(fn() => $writer->setMarker('far.php', 'tags', 'a')) === PageWriter::ERR_REFUSED
        && !str_contains((string) file_get_contents("$wsite/far.php"), 'papyr:tags'));
    $wscanner->markManaged('w', 'p.php', ['manually_edited' => false]);
    $writer->setMarker('p.php', 'tags', 'kept');
    check('manually_edited not set by Papyr\'s own edit', empty($row()['manually_edited']));

    // A malformed marker whose "-->" sits lines later would take the page
    // content with it if replaced or removed: refuse, leave the file alone.
    $trap = "<body>\n<!-- papyr:title: T\n<p>real content</p>\n-->\n</body>";
    file_put_contents("$wsite/trap.php", $trap);
    check('malformed marker: replace refused, untouched', $code(fn() => $writer->setMarker('trap.php', 'title', 'New')) === PageWriter::ERR_REFUSED
        && file_get_contents("$wsite/trap.php") === $trap);
    check('malformed marker: remove refused, untouched', $code(fn() => $writer->setMarker('trap.php', 'title', null)) === PageWriter::ERR_REFUSED
        && file_get_contents("$wsite/trap.php") === $trap);
    check('other markers on that page still writable', $writer->setMarker('trap.php', 'pin', '') === true);

    // Verify-and-restore: a page in a folder the Scanner ignores (css/) can be
    // written but never read back, so the check after writing must fail and
    // the original bytes must return.
    @mkdir("$wsite/css", 0755, true);
    file_put_contents("$wsite/css/x.php", "<body>\n<p>x</p>\n</body>");
    $orig = (string) file_get_contents("$wsite/css/x.php");
    check('unverifiable write → 422', $code(fn() => $writer->setMarker('css/x.php', 'tags', 'a')) === PageWriter::ERR_REFUSED);
    check('… original bytes restored', file_get_contents("$wsite/css/x.php") === $orig);
} catch (\Throwable $e) {
    check('no exception', false, get_class($e) . ': ' . $e->getMessage() . ' @' . $e->getLine());
} finally {
    echo "\n$checks checks, $fails failed\n";
    if ($fails) { echo @file_get_contents("$tmp/cli-errors.log"); }
    rmTree($tmp);
}
exit($fails > 0 ? 1 : 0);
