<?php
declare(strict_types=1);

/*
 * Tests for the research reader and its map.nodes provider (ADR-004 §4).
 * Run:  php _plugins/research/test.php     (CLI only, no server needed)
 *
 * This covers the one path an HTTP smoke test cannot reach without forging an
 * admin session, and it is the path that matters most: a claim marked
 * "visibility": "private" must be *dropped* for a visitor, not hidden. So the
 * visitor case is asserted on the data, before any markup exists.
 *
 * Also covers: the four states and what an unknown one becomes, the id pattern
 * agreeing with MapTree::cleanNode(), duplicate ids, claim nesting, and the
 * topic → page-key mapping both ways.
 */

if (PHP_SAPI !== 'cli') { exit('CLI only.'); }

$site   = dirname(__DIR__, 2);
$engine = $site . '/_papyr';
require $engine . '/vendor/autoload.php';
require __DIR__ . '/lib.php';

use Papyr\Core\MapTree;
use function Papyr\Site\Research\read as readTopic;
use function Papyr\Site\Research\pagesByTopic;
use function Papyr\Site\Research\topicForPage;
use function Papyr\Site\Research\topicForPagePath;
use function Papyr\Site\Research\topics;

$checks = 0;
$fails  = 0;
function check(string $what, bool $ok, string $extra = ''): void
{
    global $checks, $fails;
    $checks++;
    if (!$ok) { $fails++; }
    echo '  ', $ok ? 'ok   ' : 'FAIL ', $what, $extra !== '' ? "  ($extra)" : '', "\n";
}

/* A scratch site so the real data/research/ is never read or written. */
$tmp = sys_get_temp_dir() . '/papyr-research-' . bin2hex(random_bytes(4));
mkdir($tmp . '/data/research', 0755, true);
register_shutdown_function(static function () use ($tmp): void {
    foreach (glob($tmp . '/data/research/*') ?: [] as $f) { @unlink($f); }
    @rmdir($tmp . '/data/research'); @rmdir($tmp . '/data'); @rmdir($tmp);
});

file_put_contents($tmp . '/data/research/decay.json', json_encode([
    'topic'   => 'Decay model',
    'updated' => '2026-11-30',
    'intro'   => 'An intro.',
    'claims'  => [
        ['id' => 'holds', 'claim' => 'Holds below 40 C.', 'status' => 'proven', 'note' => 'n=40',
         'updated' => '2026-11-20', 'evidence' => ['label' => 'Log', 'href' => 'docs/overview.php']],
        ['id' => 'drifts', 'claim' => 'Drifts above 40 C.', 'status' => 'caution', 'parent' => 'holds'],
        ['id' => 'ruled-out', 'claim' => 'Linear fit.', 'status' => 'disproven'],
        ['id' => 'typo-state', 'claim' => 'Unknown state.', 'status' => 'probably'],
        ['id' => 'secret', 'claim' => 'EMBARGOED RESULT.', 'status' => 'proven', 'visibility' => 'private'],
        ['id' => 'holds', 'claim' => 'A duplicate id.', 'status' => 'open'],
        ['id' => 'no text', 'claim' => '', 'status' => 'open'],
        ['id' => 'bad id with spaces', 'claim' => 'Unusable id.', 'status' => 'open'],
        'not even an array',
    ],
]));

echo "reader — visitor\n";
$v = readTopic('decay', false, $tmp);
check('topic read', is_array($v) && $v['topic'] === 'Decay model');
check('metadata kept', $v['updated'] === '2026-11-30' && $v['intro'] === 'An intro.');
$ids = array_column($v['claims'], 'id');
check('four usable claims', count($v['claims']) === 4, implode(',', $ids));
check('PRIVATE CLAIM DROPPED for a visitor', !in_array('secret', $ids, true));
check('no private text anywhere in the result', !str_contains(json_encode($v), 'EMBARGOED'));
check('duplicate id dropped', count(array_keys($ids, 'holds', true)) === 1);
check('claim with no text dropped', !in_array('no text', $ids, true));
check('id with spaces dropped', !in_array('bad id with spaces', $ids, true));
check('non-array row ignored', !in_array('', $ids, true));
$byId = array_column($v['claims'], null, 'id');
check('unknown state becomes open', $byId['typo-state']['status'] === 'open');
check('each of the three real states kept', $byId['holds']['status'] === 'proven'
    && $byId['drifts']['status'] === 'caution' && $byId['ruled-out']['status'] === 'disproven');
check('evidence carried', $byId['holds']['evidence']['label'] === 'Log');
check('parent carried', $byId['drifts']['parent'] === 'holds');

echo "reader — admin\n";
$a = readTopic('decay', true, $tmp);
check('private claim present for an admin', in_array('secret', array_column($a['claims'], 'id'), true));
check('and flagged as private', array_column($a['claims'], null, 'id')['secret']['private'] === true);
check('admin sees one more claim than a visitor', count($a['claims']) === count($v['claims']) + 1);

echo "reader — refusals\n";
check('unknown topic', readTopic('nope', true, $tmp) === null);
check('traversal topic refused', readTopic('../../_config/secret', true, $tmp) === null);
check('absolute path refused', readTopic('/etc/passwd', true, $tmp) === null);
file_put_contents($tmp . '/data/research/broken.json', '{ not json');
check('unparseable file refused', readTopic('broken', true, $tmp) === null);
file_put_contents($tmp . '/data/research/empty.json', '{"claims":[]}');
check('file with no usable claim refused', readTopic('empty', true, $tmp) === null);
check('topics() lists only usable file names', topics($tmp) === ['broken', 'decay', 'empty'], implode(',', topics($tmp)));

echo "page key <-> topic\n";
check('flat page', topicForPage('report') === 'report');
check('nested page key', topicForPage('docs_decay') === 'docs-decay');
check('hyphens survive', topicForPage('rnd-report') === 'rnd-report');
check('empty key refused', topicForPage('') === '');
check('odd key refused', topicForPage('../x') === '');

/* The same question from a page path, which is what the map plugin holds.
   Mirrors papyr_page_key(): "/" to "_", extension dropped. */
check('path: flat page', topicForPagePath('report.php') === 'report');
check('path: nested page', topicForPagePath('docs/decay.php') === 'docs-decay');
check('path: leading slash tolerated', topicForPagePath('/demo/report.php') === 'demo-report');
/* The case the old topic-to-page guess got wrong in both of its two readings:
   "demo-rnd-report" is not demo/rnd/report.php and not demo-rnd-report.php. */
check('path: a folder AND a hyphen in the file name',
    topicForPagePath('demo/rnd-report.php') === 'demo-rnd-report');
check('path: not a page', topicForPagePath('assets/style.css') === '');
check('path: empty', topicForPagePath('') === '');

echo "pages claim their own topics\n";
$byTopic = pagesByTopic(['index.php', 'demo/report.php', 'docs/decay.php', 'assets/x.css', 'flat.php']);
check('each page maps to its topic', $byTopic === [
    'index'  => 'index.php',
    'demo-report' => 'demo/report.php',
    'docs-decay'  => 'docs/decay.php',
    'flat'   => 'flat.php',
], json_encode($byTopic));
/* Two pages can spell the same topic (demo/report.php and demo-report.php).
   First wins, so the map is stable across requests rather than depending on
   Scanner's ordering happening to stay the same. */
check('first page wins a tie, so the map is stable',
    pagesByTopic(['demo/report.php', 'demo-report.php'])['demo-report'] === 'demo/report.php');
check('non-strings and non-pages are dropped', pagesByTopic(['x.html', 'a/b.php']) === ['a-b' => 'a/b.php']);

echo "the claims are legal map nodes\n";
/* The reader's id pattern is MapTree::cleanNode()'s, so anything that renders
   as a card must also survive attach(). Asserted against the real MapTree
   rather than a copy of its rules. */
$pageNode = ['id' => 'decay.php', 'text' => 'Decay', 'kind' => 'page', 'path' => 'decay.php', 'children' => []];
$root     = ['id' => '/', 'text' => 'Site', 'kind' => 'root', 'path' => '', 'children' => [$pageNode]];
$nodes    = [['id' => 'research:decay', 'parent' => 'decay.php', 'text' => 'Decay model', 'status' => 'open']];
foreach ($a['claims'] as $c) {
    $nodes[] = [
        'id'         => 'claim:decay:' . $c['id'],
        'parent'     => $c['parent'] !== '' ? 'claim:decay:' . $c['parent'] : 'research:decay',
        'text'       => $c['claim'],
        'status'     => $c['status'],
        'visibility' => $c['private'] ? 'private' : 'public',
    ];
}
$flatten = static function (array $n) use (&$flatten): array {
    $out = [$n['id'] => $n];
    foreach ($n['children'] ?? [] as $kid) { $out += $flatten($kid); }
    return $out;
};

$asAdmin = $flatten(MapTree::attach($root, $nodes, true));
check('every admin claim attached', count($asAdmin) === count($nodes) + 2, (string) count($asAdmin));
check('nested claim hangs off its sibling', isset($asAdmin['claim:decay:drifts']));
check('status colours come from MapTree', $asAdmin['claim:decay:holds']['color'] === MapTree::STATUS_COLORS['proven']);
check('an unknown state would have been open', $asAdmin['claim:decay:typo-state']['color'] === MapTree::STATUS_COLORS['open']);

$asVisitor = $flatten(MapTree::attach($root, $nodes, false));
check('PRIVATE NODE DROPPED by MapTree for a visitor', !isset($asVisitor['claim:decay:secret']));
check('nothing private in the visitor graph', !str_contains(json_encode($asVisitor), 'EMBARGOED'));
check('public claims still there', isset($asVisitor['claim:decay:holds'], $asVisitor['claim:decay:ruled-out']));

echo "the boot plugin's map.nodes provider\n";
/* Runs the real ../research-map/plugin.php the way Plugins::boot() would, with
   a hand-built Context. It reads the site's own data/research/, so this is the
   one check that exercises the real folder end to end. */
$ctxFor = static function (bool $admin, array $pages): Papyr\Core\Context {
    return new Papyr\Core\Context(
        true,
        ['basePath' => '', 'label' => 'Test', 'url' => '', 'engineVersion' => '0', 'invites' => false],
        ['key' => 'example-report', 'path' => 'example-report.php', 'title' => 'T', 'draft' => false,
         'cmsManaged' => false, 'modified' => 0, 'theme' => ['values' => [], 'source' => '']],
        ['pages' => $pages, 'nested' => []],
        ['role' => $admin ? 'admin' : 'visitor', 'displayName' => '', 'csrf' => ''],
        ['tokens' => [], 'defaults' => [], 'swatches' => []],
        ['local' => false, 'cloud' => false],
    );
};
$realTopics = topics();

/* data/research/*.json is site content and git-ignored, so a fresh clone has
   no topic files and this whole section has nothing to read. Skip it — every
   check below indexes into $realTopics, and an empty list is a missing input,
   not a broken provider. Keep the count in step with the checks that follow. */
if ($realTopics === []) {
    $skipped = 11;
    echo "  SKIP  the boot provider against data/research/ ($skipped checks): no topic files"
        . " — data/research/*.json is git-ignored, so a fresh clone has none\n";
    echo "\n$checks checks, $fails failed, $skipped skipped\n";
    exit($fails > 0 ? 1 : 0);
}
check('the site has at least one real topic file', true, implode(',', $realTopics));

/* Register the provider once, exactly as a boot would, then query it with a
   different Context each time. That is how the hook is meant to be used:
   providers() hands the calling context to each closure, so the admin/visitor
   split is decided per request and not at registration. */
$p = $ctxFor(true, []);                          // $p is the loader's variable name
require __DIR__ . '/../research-map/plugin.php';

$collect = static function (bool $admin, array $pages) use ($ctxFor): array {
    $out = [];
    foreach ($ctxFor($admin, $pages)->providers('map.nodes') as $batch) {
        foreach (is_array($batch) ? $batch : [] as $node) { $out[] = $node; }
    }
    return $out;
};

/* The page list is derived from whatever topics the site actually has, not
   hardcoded. data/research/ is site content — the README tells you to rename or
   delete the sample — so naming a file here would make this suite fail the
   moment someone follows that advice, which is what used to happen.

   For any legal topic, "{topic}.php" is a page that claims it: the page key is
   the topic unchanged, and topicForPage() only maps "_" to "-". */
$flatPages = ['index.php' => ['title' => 'Home']];
foreach ($realTopics as $t) { $flatPages[$t . '.php'] = ['title' => $t]; }

$asVis  = $collect(false, $flatPages);
$asAdm  = $collect(true, $flatPages);
check('provider returns nodes for a page that exists', $asVis !== [], count($asVis) . ' nodes');
check('admin gets at least one more node than a visitor', count($asAdm) > count($asVis),
    count($asAdm) . ' vs ' . count($asVis));
check('no private claim text in the visitor batch',
    !str_contains(strtoupper(json_encode($asVis)), 'EMBARGOED')
    && !str_contains(strtolower(json_encode($asVis)), 'visible only to a signed-in admin'));
$parents  = array_column($asVis, 'parent');
$pagePath = $realTopics[0] . '.php';
check('one node is parented to the page itself', in_array($pagePath, $parents, true), $pagePath);
check('every other node names a parent that is in the batch',
    count(array_diff($parents, array_merge(array_column($asVis, 'id'), array_keys($flatPages)))) === 0);
check('every node carries one of the four states',
    array_diff(array_unique(array_column($asVis, 'status')), ['proven', 'caution', 'disproven', 'open']) === []);

/* THE REGRESSION. The plugin used to find a topic's page by turning every "-"
   back into "/" and falling back to the flat name. That reads a topic two ways
   and no more, so a page in a folder whose own name also has a "-" — which is
   most report pages — resolved to neither and was skipped silently: cards on
   the page, nothing on the map, one line in the error log.

   Now every page states its own topic, so all spellings resolve and produce the
   same batch. Asserted on the nested spelling of whatever topics exist. */
$nestedPages = ['index.php' => ['title' => 'Home']];
foreach ($realTopics as $t) { $nestedPages[str_replace('-', '/', $t) . '.php'] = ['title' => $t]; }
$asNested = $collect(false, $nestedPages);
check('the same topic resolves through its nested page spelling too',
    count($asNested) === count($asVis), count($asNested) . ' vs ' . count($asVis) . ' nodes');
check('…and parents those nodes at the nested path',
    in_array(str_replace('-', '/', $realTopics[0]) . '.php', array_column($asNested, 'parent'), true));

/* and the whole batch must survive MapTree unchanged in number */
$pageNode2 = ['id' => $pagePath, 'text' => 'Report', 'kind' => 'page',
              'path' => $pagePath, 'children' => []];
$root2 = ['id' => '/', 'text' => 'Site', 'kind' => 'root', 'path' => '', 'children' => [$pageNode2]];
$attached = $flatten(MapTree::attach($root2, $asAdm, true));
check('every provider node attaches to the map', count($attached) === count($asAdm) + 2,
    count($attached) . ' in the graph');

$orphan = $collect(false, ['index.php' => ['title' => 'Home']]);
check('a topic whose page is not on the map is skipped, not half-attached', $orphan === []);

echo "\n$checks checks, $fails failed\n";
exit($fails > 0 ? 1 : 0);
