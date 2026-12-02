<?php
declare(strict_types=1);

/*
 * Tests for the site template library (ADR-004) — the eight starters and the
 * band kit in _templates/.
 * Run:  php _templates/test.php      (CLI only, no server needed)
 *
 * The engine's own _papyr/tests/starters-test.php builds a scratch site with
 * invented starters, so it proves the loader works but never renders ours.
 * This file renders the REAL _templates/ through the REAL Starters and
 * PageWriter, which is the only way to know that Add Page can actually produce
 * these eight pages.
 *
 * It writes into a scratch copy of the site, never the live one: PageWriter
 * writes to {siteRoot}/{relPath}, so the scratch root is what makes this safe
 * to run against a working install.
 *
 * What is asserted, per starter:
 *   - the loader accepts it, from the site (not an engine fallback)
 *   - it renders and writes with only `title` filled, and again with every
 *     field filled, including hostile values
 *   - the page starts with the bytes <?php (TEMPLATES.md rule 4)
 *   - no field can add PHP to the page (rule 5) and none can add a
 *     papyr_plugin() call that the template did not already contain
 *   - a text field is escaped; an html field is deliberately not
 *   - every band it emits resolves to a section template that exists
 *
 * Plus kit-wide rules that are cheap to check here and expensive to find later:
 *   no 100vw (the 220px nav sidebar makes it overflow), every section has its
 *   CSS, and list.html.twig discovers every section type (papyr_sections()).
 */

if (PHP_SAPI !== 'cli') { exit('CLI only.'); }

$site   = dirname(__DIR__);
$engine = $site . '/_papyr';
require $engine . '/vendor/autoload.php';
require $engine . '/tests/lib.php';          // check(), buildSite(), copyTree(), rmTree()

use Papyr\Core\PageWriter;
use Papyr\Core\Scanner;
use Papyr\Core\Sections;
use Papyr\Core\Starters;
use Papyr\Core\TemplateEngine;

/* ───── the eight starters this library promises, and what each one is ───── */

/*
 * plugins — every papyr_plugin() the starter's own template must produce, and
 *           nothing else may appear. Listed per starter rather than derived,
 *           so a band quietly gaining or losing a request-time dependency
 *           fails here instead of shipping.
 * bands   — does it build from sections/list.html.twig? `release` deliberately
 *           does not: it is the worked example of the simplest useful starter,
 *           one hand-styled page with its own <style> block.
 */
$expected = [
    'blog-index' => ['plugins' => ['blog'],                 'bands' => true],
    'shop'       => ['plugins' => ['shop'],                 'bands' => true],
    /* rnd-report has a mindmap band, but in card mode — it wraps its sections
       in <main>, and a live map band would add the plugin's second one. */
    'rnd-report' => ['plugins' => ['research'],             'bands' => true],
    'research'   => ['plugins' => [],                       'bands' => true],
    'media-post' => ['plugins' => [],                       'bands' => true],
    'mindmap'    => ['plugins' => ['site-map'],             'bands' => true],
    'showcase'   => ['plugins' => [],                       'bands' => true],
    'release'    => ['plugins' => [],                       'bands' => false],
];

/* ───── hostile values, reused for every field of a matching type ───── */

const PHP_PAYLOAD  = '<?php system("id"); ?>';
const SHORT_PAYLOAD = '<? echo 1; ?>';
const XSS_PAYLOAD  = '<script>alert(1)</script>';
/* If a field ever reached a papyr_plugin() call, this would close its quote. */
const QUOTE_PAYLOAD = "'); papyr_plugin('shop'); //";

/** Realistic-but-hostile value for one field. */
function hostile(array $f): string
{
    $base = PHP_PAYLOAD . ' ' . SHORT_PAYLOAD . ' ' . XSS_PAYLOAD . ' ' . QUOTE_PAYLOAD;
    return match ($f['type']) {
        'html'     => '<p>Body copy.</p>' . $base,
        'url'      => 'javascript:alert(1)',
        'textarea' => "Line one.\nLine two. " . $base,
        default    => 'Value ' . $base,
    };
}

/* ───── a scratch site: real engine, real _templates, real _plugins ───── */

[$tmp, $scratch] = buildSite('test-admin-pass-' . bin2hex(random_bytes(3)));
register_shutdown_function(static function () use ($tmp): void { rmTree($tmp); });

foreach (['_templates', '_plugins', 'data'] as $dir) {
    if (is_dir("$site/$dir")) { copyTree("$site/$dir", "$scratch/$dir", ['.git']); }
}
/* The live site must never be the write target. */
check('scratch root is not the live site', realpath($scratch) !== realpath($site), (string) realpath($scratch));

$starters = new Starters($scratch, "$scratch/_papyr");
$scanner  = new Scanner(['t' => ['root' => $scratch, 'label' => 'T', 'ignore_files' => ['nav.php']]],
    "$scratch/_papyr/cache/manifest.json", 0);
$writer   = new PageWriter($scanner, 't', ['root' => $scratch,
    'template' => 'sites/papyr-cms/page.html.twig'], "$scratch/_papyr");

/* ───── 1. the loader accepts all eight, from the site ───── */

echo "the loader\n";
$all = $starters->all();
foreach ($expected as $name => $_) {
    $s = $starters->get($name);
    check("$name loads", $s !== null);
    if ($s === null) { continue; }
    check("  …from the site, not the engine", $s['source'] === 'site', $s['source']);
    check("  …has a label and a title field", trim($s['label']) !== ''
        && in_array('title', array_column($s['fields'], 'name'), true));
}
$siteStarters = array_keys(array_filter($all, static fn(array $s): bool => $s['source'] === 'site'));
check('no extra site starter is lying around', array_diff($siteStarters, array_keys($expected)) === [],
    implode(',', array_diff($siteStarters, array_keys($expected))));

/* ───── 2. every starter renders, twice, and refuses to carry PHP ───── */

$sectionExists = static function (string $type) use ($scratch): bool {
    return is_file("$scratch/_templates/sections/$type.html.twig")
        || is_file("$scratch/_papyr/templates/sections/$type.html.twig");
};
$slotTypes = static function (string $html): array {
    preg_match_all('/class="[^"]*\bps-slot--([a-z0-9-]+)/', $html, $m);
    return array_values(array_unique($m[1]));
};

$n = 0;
foreach ($expected as $name => $want) {
    $s = $starters->get($name);
    if ($s === null) { continue; }
    echo "$name\n";

    /* (a) only the required field filled — the page an impatient author makes.
       The starter's own template must be passed, exactly as pages.php does;
       without it PageWriter falls back to the site's configured page template
       and renders a generic page that happens to look fine. */
    $minimal = $writer->create('t' . $n++ . "-min-$name.php",
        $starters->vars($name, ['title' => 'Minimal']), $s['template']);
    $min = (string) file_get_contents($minimal);
    check('  renders with only a title', $min !== '');
    check('  starts with the bytes <?php', str_starts_with($min, '<?php'), substr($min, 0, 12));
    check('  no empty heading left behind', !preg_match('/<h1[^>]*>\s*<\/h1>/', $min));

    /* (b) every field filled with something hostile */
    $input = [];
    foreach ($s['fields'] as $f) { $input[$f['name']] = hostile($f); }
    $input['title'] = 'Hostile ' . PHP_PAYLOAD;
    $full = $writer->create('t' . $n++ . "-full-$name.php",
        $starters->vars($name, $input), $s['template']);
    $out  = (string) file_get_contents($full);

    check('  renders with every field filled', $out !== '');
    check('  starts with the bytes <?php', str_starts_with($out, '<?php'), substr($out, 0, 12));

    /* The payload strings also appear as inert text in the page, so asking
       "is system( in the file" would pass on escaped text and fail on real
       PHP alike. Only what is inside a real <?php … ?> block can execute, so
       every executability check below reads that, not the whole page. */
    preg_match_all('/<\?php(.*?)\?>/s', $out, $blocks);
    $php = implode("\n", $blocks[1]);
    preg_match_all('/<\?php(.*?)\?>/s', $min, $minBlocks);
    $minPhp = implode("\n", $minBlocks[1]);

    /* The rule that matters: a field may not add PHP. Compared against the
       template's own output, which is exactly what PageWriter's guard does —
       so this also proves the guard was reached and not bypassed. */
    check('  NO PHP FROM A FIELD', substr_count($out, '<?php') === substr_count($min, '<?php'),
        substr_count($out, '<?php') . ' vs ' . substr_count($min, '<?php'));
    check('  short tags from a field neutralised too',
        substr_count($out, '<?') === substr_count($min, '<?'));
    /* PageWriter neutralises "<?" to "&lt;?" before rendering, so a field
       printed through {{ }} is escaped once more and reads "&amp;lt;?php" in
       the file; one written with |raw (an html field, admin-only) keeps
       "&lt;?php". Both are inert — a page with neither never carried the
       payload at all, which would mean the field was silently dropped. */
    check('  the payload reached the page, inert',
        str_contains($out, '&amp;lt;?php') || str_contains($out, '&lt;?php'));
    check('  nothing executable inside the PHP blocks', !str_contains($php, 'system('));
    check('  the PHP blocks are the template\'s own, unchanged', $php === $minPhp);

    /* A field must not be able to reach a papyr_plugin() call. Counted inside
       the PHP blocks only — the quote-breaking payload contains the text
       "papyr_plugin" on purpose, and finding that as escaped body copy is the
       expected, harmless outcome. */
    check('  no papyr_plugin() a field put there',
        substr_count($php, 'papyr_plugin') === substr_count($minPhp, 'papyr_plugin'),
        substr_count($php, 'papyr_plugin') . ' vs ' . substr_count($minPhp, 'papyr_plugin'));
    check('  the quote-breaking payload never lands in PHP',
        !str_contains($php, "papyr_plugin('shop')") || in_array('shop', $want['plugins'], true));

    /* (c) escaping: a text field is escaped, an html field is not (by design,
       and only an admin can write one). So raw <script> may appear at most
       once per html field, and never more. */
    $htmlFields = count(array_filter($s['fields'], static fn(array $f): bool => $f['type'] === 'html'));
    check('  script tags escaped except from html fields',
        substr_count($out, '<script>alert(1)</script>') <= $htmlFields,
        substr_count($out, '<script>alert(1)</script>') . " raw, {$htmlFields} html field(s)");
    check('  javascript: urls are defused', !str_contains($out, 'href="javascript:')
        && !str_contains($out, 'src="javascript:'));

    /* (d) the bands it emits must exist */
    check('  carries a style block', str_contains($min, '<style>'));
    $types = $slotTypes($min);
    if ($want['bands']) {
        check('  emits at least one band', $types !== [], implode(',', $types));
        $missing = array_values(array_filter($types, static fn(string $t): bool => !$sectionExists($t)));
        check('  every band resolves to a section template', $missing === [], implode(',', $missing));
        check('  the band kit CSS came with it', str_contains($min, '.ps-slot'));
        /* The notice the feed band prints when no plugin is named. Matched as
           the element, not the string: feed.css defines .ps-feed-bad too. */
        check('  no band fell through to the unknown-type notice',
            !str_contains($min, '<p class="ps-feed-bad"'));
    } else {
        check('  uses no bands, by design', $types === [], implode(',', $types));
    }

    /* (e) exactly the expected papyr_plugin() calls, as literals */
    preg_match_all("/papyr_plugin\('([a-z0-9-]+)'\)/", $minPhp, $pm);
    $got = array_values(array_unique($pm[1]));
    sort($got);
    $wantPlugins = $want['plugins'];
    sort($wantPlugins);
    check('  calls exactly the plugins it should', $got === $wantPlugins,
        'got ' . (implode(',', $got) ?: '—') . ', want ' . (implode(',', $wantPlugins) ?: '—'));
    if ($wantPlugins !== []) {
        check('  …guarded by function_exists, so the page survives without the engine',
            substr_count($minPhp, "function_exists('papyr_plugin')") === count($pm[1]));
    }

    /* (f) exactly one <main>. The site-map plugin prints its stage AS a <main>,
       so a starter carrying a live map band must not open one of its own — and
       every other starter must. Getting this wrong gives invalid HTML that
       still looks right, so it is asserted rather than left to review. */
    $live  = str_contains($minPhp, "papyr_plugin('site-map')");
    $mains = substr_count($min, '<main');
    check($live ? '  opens no <main> (the live map plugin supplies the page\'s one)'
                : '  opens exactly one <main>',
        $mains === ($live ? 0 : 1), "{$mains} in the written page");

    /* (f) a second page from the same starter must not collide on DOM ids */
    preg_match_all('/\bid="(ps-b\d+)"/', $min, $ids);
    check('  band ids are unique', count($ids[1]) === count(array_unique($ids[1])),
        implode(',', $ids[1]));
}

/* ───── 3. the create() guard really does refuse, when it should ───── */

echo "the guard itself\n";
/* Prove the PHP-count check is live by handing a template a field it renders
   raw: `html` fields are |raw, so an un-neutralised "<?php" would slip through
   if PageWriter::create() were not doing the neutralising. write() does NOT
   neutralise, which is why Add Page must never call it with web input. */
$raw = $writer->write('t-write-raw.php', ['title' => 'Raw', 'body_content' => PHP_PAYLOAD],
    $starters->get('release')['template']);
$rawOut = (string) file_get_contents($raw);
check('write() is the unguarded door (PHP passes through)', str_contains($rawOut, '<?php system'));
check('create() is the guarded one (same input, inert)',
    !str_contains((string) file_get_contents($writer->create('t-create-raw.php',
        PageWriter::neutralize(['title' => 'Raw', 'body_content' => PHP_PAYLOAD]),
        $starters->get('release')['template'])), '<?php system'));

/* ───── 4. kit-wide rules ───── */

echo "the band kit\n";
$sectionDir = "$site/_templates/sections";
$twigs = glob("$sectionDir/*.html.twig") ?: [];
check('sections are present', count($twigs) >= 12, (string) count($twigs));

/* The site copy of list.html.twig takes its types from papyr_sections() (ADR-004
   E1), so a section is known because its file exists. Asserted on the source,
   because a fixed list would still render every type it happens to name. */
$list = (string) file_get_contents("$sectionDir/list.html.twig");
check('list.html.twig takes its types from papyr_sections()',
    (bool) preg_match('/\{%\s*set known = papyr_sections\(\)\s*%\}/', $list));
$known = Sections::discover(TemplateEngine::rootsFor($site, $engine));

foreach ($twigs as $t) {
    $type = basename($t, '.html.twig');
    if ($type[0] === '_' || $type === 'list') { continue; }
    check("$type is discovered", in_array($type, $known, true));
    check("$type has a .css file", is_file("$sectionDir/$type.css"));
}
/* The site copy replaces the engine file wholesale, so the engine's four must
   still be discovered through it. */
check('the engine\'s own four are still known',
    array_diff(['hero', 'cards', 'features', 'cta'], $known) === []);

/* body { margin-left: 220px } in nav.php means 100vw overflows by 220px. */
$offenders = [];
foreach (array_merge(glob("$sectionDir/*.css") ?: [], $twigs) as $f) {
    if (str_contains((string) file_get_contents($f), '100vw')) { $offenders[] = basename($f); }
}
check('nothing uses 100vw (the nav sidebar makes it overflow)', $offenders === [],
    implode(',', $offenders));

/* TEMPLATES.md rule 10: no third-party CDN. Local assets only. */
$cdn = [];
foreach (array_merge($twigs, glob("$sectionDir/*.js") ?: [],
    glob("$site/_templates/starters/*/page.html.twig") ?: []) as $f) {
    if (preg_match('#(src|href)\s*=\s*["\']https?://#i', (string) file_get_contents($f), $hit)) {
        $cdn[] = basename(dirname($f)) . '/' . basename($f);
    }
}
check('no section or starter loads from a CDN', $cdn === [], implode(',', $cdn));

/* ───── 5. drafts: the demo's resting state, enforced ───── */

/*
 * make-demo.php writes demo/ as drafts. http-test.php asserts whichever state
 * it is handed, which means it cannot notice the default changing — so the
 * default is asserted here instead, together with the mechanism it relies on.
 *
 * Two things have to hold for a drafted starter page to be unlisted, and
 * neither is obvious from reading _base.html.twig: the marker has to be inside
 * the window Scanner reads (4096 bytes — Scanner::TITLE_READ_BYTES, private,
 * which is why PageWriter keeps its own copy of the number), and `draft` has to
 * stay reserved so no starter field can reach it. A starter whose <head> grew
 * past 4 KB would push the marker out of the window and publish itself.
 */

echo "drafts\n";

check('`draft` is reserved, so no starter field can set or clear it',
    in_array('draft', Starters::RESERVED, true));

$draftRe = '/<!--\s*papyr:draft\s*-->/i';
$window  = 4096;
$d = 0;
foreach (array_keys($expected) as $name) {
    $s = $starters->get($name);
    if ($s === null) { continue; }
    $rel  = 'd' . $d++ . "-draft-$name.php";
    $path = $writer->create($rel, $starters->vars($name, ['title' => 'Drafted']) + ['draft' => true],
        $s['template']);
    $src  = (string) file_get_contents($path);

    check("  $name carries the marker where Scanner looks",
        (bool) preg_match($draftRe, substr($src, 0, $window)),
        'head is ' . strlen((string) strstr($src, '<body>', true)) . ' bytes');
    /* The end of the chain, not the marker: Scanner is what nav.php and the
       plugin context read, and a marker it does not pick up buys nothing. */
    check("  …and Scanner reports it as a draft",
        !empty($scanner->getPages('t', true)[$rel]['draft'] ?? false));
}

/* The same page without the flag must not be a draft — otherwise every check
   above passes on a template that hardcodes the marker. */
$live = $writer->create('d-live.php',
    $starters->vars('release', ['title' => 'Published']) + ['draft' => false],
    $starters->get('release')['template']);
check('  a page written without the flag is not a draft',
    !preg_match($draftRe, (string) file_get_contents($live))
    && empty($scanner->getPages('t', true)['d-live.php']['draft'] ?? false));

/* And the default, read off make-demo.php's own behaviour rather than its
   source: --dry-run writes nothing and still names the state it would write.

   make-demo.php boots the engine, and bootstrap.php exits without a
   sites.json. That file is site-owned and git-ignored, so a fresh clone has
   none: these two checks SKIP there rather than fail. Same lookup as
   SiteConfig::path() — _config/ first, then the legacy _papyr/config/. */
$skipped = 0;
$hasConfig = is_file("$site/_config/sites.json") || is_file("$engine/config/sites.json");
if (!$hasConfig) {
    echo "  SKIP  make-demo.php's default publication state (2 checks): no _config/sites.json"
        . " — it is git-ignored, so a fresh clone has none\n";
    $skipped += 2;
} else {
    $dry = (string) @shell_exec('php ' . escapeshellarg("$site/_templates/make-demo.php")
        . ' --dry-run 2>&1');
    /* Report the "Would build …" line, not the first line of output: bootstrap.php
       may warn about an unconfigured AI provider first, which is unrelated noise. */
    check('  make-demo.php writes drafts unless asked otherwise',
        str_contains($dry, '(drafts)') && !str_contains($dry, '(published)'),
        preg_match('/^Would build .*$/m', $dry, $hit) ? $hit[0] : 'no "Would build" line');
    check('  …and --publish is what overrides it',
        str_contains((string) @shell_exec('php ' . escapeshellarg("$site/_templates/make-demo.php")
            . ' --dry-run --publish 2>&1'), '(published)'));
}

echo "\n$checks checks, $fails failed" . ($skipped > 0 ? ", $skipped skipped" : '') . "\n";
exit($fails > 0 ? 1 : 0);
