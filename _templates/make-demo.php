<?php
declare(strict_types=1);

/*
 * Build the demo folder: one real page per starter in the library (ADR-004).
 * Run:  php _templates/make-demo.php [--dir=demo] [--force] [--dry-run] [--publish]
 *
 * ── Why this exists ─────────────────────────────────────────────────────────
 * Everything else in the library is checked without a web server:
 * _templates/test.php renders all eight starters into a throw-away copy of the
 * site, and _plugins/research/test.php exercises the reader. Useful, but no
 * page the library produces had ever been served by Apache or opened in a
 * browser — so nothing proved that nav.php boots from a sub-folder, that the
 * `root` prefix resolves assets one level down, or that the request-time
 * plugins find their data when a real request runs them.
 *
 * This writes those pages for real, into {siteRoot}/{dir}/, and
 * _templates/http-test.php then fetches each one and makes the assertions.
 *
 * ── The pages are output, not source ────────────────────────────────────────
 * {dir}/ is git-ignored. This script is the committed artifact; the pages are
 * regenerable from it in a second, and a diff full of generated boilerplate
 * would bury the library it is meant to demonstrate. Delete the folder and run
 * this again whenever you want it back.
 *
 * ── The code path ───────────────────────────────────────────────────────────
 * Deliberately the same one Add Page uses, in the same order, so this exercises
 * the shipping code rather than a parallel copy of it:
 *
 *     $starters->vars($layout, $fields)        field defaults, limits, required
 *     $writer->create($path, $vars, $starter['template'])
 *
 * Passing $starter['template'] is not optional. Without it PageWriter falls
 * back to the site's configured page template and writes a plausible-looking
 * generic page that is not the starter at all — it does not error, which is
 * what makes it worth saying twice.
 *
 * ── What it will not do ─────────────────────────────────────────────────────
 * - Never touches _papyr/ or _config/.
 * - Never overwrites a page: create() opens with mode "x". --force and --remove
 *   delete the pages this script itself names, one by one, and nothing else.
 *   There is no recursive delete here on purpose; --remove rmdir's the folder
 *   only if removing those files left it empty.
 * - Never overwrites or deletes content in data/. The sample files below are
 *   written only when absent, so your own posts, products and claims are safe,
 *   and --remove leaves them where they are.
 *
 * ── Drafts, and what a draft is not ─────────────────────────────────────────
 * Every page is written as a draft: `draft` is one of Starters::RESERVED, and
 * starters/_base.html.twig turns it into <!-- papyr:draft --> immediately after
 * <body>, where Scanner reads it. So the demo stays out of the nav sidebar and
 * out of a visitor's site map, and a signed-in admin sees all eight marked as
 * drafts. --publish writes them live instead.
 *
 * A draft is *unlisted, not unreachable*. Apache serves demo/report.php to
 * anyone with the URL either way; the marker only keeps the page off the
 * surfaces Papyr builds from the manifest. The thing that keeps demo/ off a
 * production box is that /demo/ is git-ignored and only this script creates it
 * — see ADR-004 §7.
 *
 * One consequence is load-bearing and is why --publish exists at all: nav.php
 * drops drafts from the plugin context for a non-admin viewer, and
 * _plugins/research-map parents its claim nodes to the page that owns the
 * topic. A drafted demo/report.php is therefore not on the visitor's map, so
 * the topic is skipped and the public map carries no claim nodes. That is the
 * correct privacy behaviour, and it also means the strongest check in
 * http-test.php only has something to count when the pages are published.
 * http-test.php asserts whichever state it finds, and says which.
 */

if (PHP_SAPI !== 'cli') { exit("CLI only.\n"); }

$siteDir = dirname(__DIR__);
$engine  = $siteDir . "/_papyr";

$opts = ['dir' => 'demo', 'force' => false, 'dry' => false, 'remove' => false, 'publish' => false];
foreach (array_slice($argv, 1) as $arg) {
    if (str_starts_with($arg, '--dir=')) {
        $opts['dir'] = trim(substr($arg, 6), '/');
    } elseif ($arg === '--force') {
        $opts['force'] = true;
    } elseif ($arg === '--dry-run') {
        $opts['dry'] = true;
    } elseif ($arg === '--remove') {
        $opts['remove'] = true;
    } elseif ($arg === '--publish') {
        $opts['publish'] = true;
    } else {
        exit("Unknown option: {$arg}\n"
            . "Usage: php _templates/make-demo.php [--dir=demo] [--force|--remove] [--dry-run] [--publish]\n");
    }
}
/* pages.php's own folder rule, so a name this script accepts is also a name the
   Add Page form would accept. */
if (!preg_match('#^[a-z0-9][a-z0-9-]{0,59}(/[a-z0-9][a-z0-9-]{0,59}){0,4}$#', $opts['dir'])) {
    exit("--dir must be a page folder: a-z, 0-9 and \"-\", up to 5 levels.\n");
}

$dir = $opts['dir'];

require $engine . '/bootstrap.php';          // $config, $sites, $scanner

use Papyr\Core\PageWriter;
use Papyr\Core\Starters;

$siteKey  = (string) array_key_first($sites);          // single managed site, as nav.php
$siteConf = $sites[$siteKey] ?? [];
$siteRoot = rtrim((string) ($siteConf['root'] ?? ''), '/');
if ($siteRoot === '' || !is_dir($siteRoot)) {
    exit("Site root not found for '{$siteKey}'. Check _config/sites.json.\n");
}
if (realpath($siteRoot) !== realpath($siteDir)) {
    exit("Refusing to write: _config/sites.json points '{$siteKey}' at {$siteRoot}, not {$siteDir}.\n");
}

$starters = new Starters($siteRoot, $engine);
$writer   = new PageWriter($scanner, $siteKey, $siteConf, $engine);

/* ───────────────────────────────────────────────────────────────────────────
   The eight pages. `slug` is the file name; `layout` the starter; `fields` the
   values an author would have typed into Add Page.

   One slug is load-bearing: `report` must stay `report`, because a report page
   finds its claims by its own page key — demo/report.php reads
   data/research/demo-report.json. Rename it and the claims quietly vanish
   (the band says so when you are signed in as admin, and nothing when you are
   not).
   ─────────────────────────────────────────────────────────────────────────── */

$pages = [
    [
        'slug' => 'release', 'layout' => 'release',
        'fields' => [
            'title'       => 'Signal Decay',
            'kicker'      => 'MiD-AwE · EP · 2026',
            'summary'     => 'Four tracks cut from the same field recording, run through a decaying tape loop until the original was gone. The simplest useful starter in the library: one page, one hand-written style block, no bands and no plugins.',
            'cover_alt'   => 'Placeholder — add a cover at assets/img/ and set it in Add Page.',
            'body_content' => '<p>This page is the worked example from <code>TEMPLATES.md</code> §3.4. It is deliberately the plainest thing in the library: no section list, no request-time plugin, nothing to configure. If a starter only ever needs to lay out one page one way, it should look like this.</p><p>Everything below the title came from Add Page fields. The <code>Notes</code> field is the one typed as <code>html</code>, so it is written into the page as-is — which is also why it is the only field here that can carry markup.</p>',
            'link_label'  => 'Listen',
            'link_href'   => 'https://example.com/signal-decay',
            'meta_description' => 'Demo of the release starter: cover, summary, notes and one link.',
        ],
    ],
    [
        'slug' => 'report', 'layout' => 'rnd-report',
        'fields' => [
            'title'   => 'Template library progress',
            'project' => 'papyrCMS · MID-9',
            'period'  => 'November 2026',
            'summary' => 'The claims below are read from data/research/demo-report.json on every request, not baked into this page. Each one is also a node on the 3D site map, in the same four colours, from the same file.',
            'body_content' => '<p>This is the starter the research → map integration was built for. <code>MapTree::attach()</code> has accepted provider nodes carrying a <code>status</code> since ADR-002 §6.6, with the four colours fixed at <strong>proven · caution · disproven · open</strong> and deliberately never re-themed. That is a research-claim vocabulary sitting in the engine, and until this library nothing produced it.</p><p>Two plugins do now, and there have to be two: <code>Plugins::render()</code> returns early for anything already run at boot, so one plugin cannot both register a map provider and draw a band. <code>_plugins/research/</code> draws the cards; <code>_plugins/research-map/</code> registers the nodes. Both read the same file through the same validated reader, so a claim cannot be one colour here and another there — neither of them decides.</p><p>A claim marked <code>"visibility": "private"</code> is <em>dropped</em> for anyone not signed in as admin, twice over: by the reader here and by <code>attach()</code> on the map. Not hidden with CSS — never sent. That is why <code>data/research/</code> has its own deny rule and is not web-served.</p>',
            'meta_description' => 'Demo of the R&D report starter: live claims from data/research/, mirrored on the 3D site map.',
        ],
    ],
    [
        'slug' => 'research', 'layout' => 'research',
        'fields' => [
            'title'    => 'Tape loop decay below 40 °C',
            'kicker'   => 'Field note',
            'authors'  => 'MiD-AwE · November 2026',
            'lede'     => 'The decay term holds below 40 °C and drifts above it, which is enough to date a loop from its artefacts alone.',
            'abstract' => '<p>Where the R&amp;D report next door is <em>live</em> — its claims reread from disk every request — this starter is <em>frozen</em>. Everything on the page was written into it once, when Add Page rendered the Twig. That is the right shape for a finished piece of work: it cannot drift, and it does not need a plugin or a data file to render.</p><p>Pick between them on that one axis. If the claims will keep changing, use the report. If the piece is done, use this.</p>',
            'method'   => '<p>Forty passes on two machines, the same source each time, measured at the head rather than the output so the preamp stayed out of it. Temperature logged per pass.</p><p>What would change the conclusion: a third machine disagreeing, or the drift appearing below 40 °C on either of these two.</p>',
            'pullquote' => 'A frozen page cannot go stale in a way you will not notice — it goes stale in a way you can read.',
            'pullquote_cite' => 'ADR-004 §3',
            'media_provider' => 'soundcloud',
            'media_id'       => 'your-artist/your-track-name',
            'media_title'    => 'Loop at pass 40',
            'media_poster_alt' => 'Placeholder — nothing loads from SoundCloud until a visitor clicks.',
            'cta_label' => 'Read the data',
            'cta_href'  => $dir . '/report.php',
            'meta_description' => 'Demo of the research presentation starter: abstract, claims, results, method, one recording.',
        ],
    ],
    [
        'slug' => 'media', 'layout' => 'media-post',
        'fields' => [
            'title'  => 'The player that loads nothing',
            'kicker' => 'Text + embedded media',
            'lede'   => 'A post built around one video. Until you click it, this page has made zero requests to YouTube.',
            'media_provider' => 'youtube',
            'media_id'       => 'aqz-KE-bpKQ',
            'media_title'    => 'Big Buck Bunny (Creative Commons)',
            'media_caption'  => 'Click to load. Before that click there is no iframe, no cookie and no request off this machine.',
            'media_poster_alt' => 'Placeholder — add your own poster at assets/img/ and the facade will use it.',
            'body_content' => '<p>Two rules are enforced here, and both are about what an author is <em>not</em> allowed to paste.</p><p>First, you give a <strong>provider name and an id</strong>, never an <code>&lt;iframe&gt;</code>. The engine\'s <code>href()</code> guards URL schemes but not hosts, and <code>PageWriter</code> neutralises <code>&lt;?</code> but not <code>&lt;iframe&gt;</code> — so a free-text embed field is arbitrary third-party HTML on your page, served from your domain. Instead the provider and id are matched against a fixed allowlist and the player URL is built by a macro, so the only hosts that can ever appear in this page are the two written into <code>sections/_embed.html.twig</code>.</p><p>Second, <strong>nothing third-party loads until a visitor clicks</strong>. A YouTube iframe pulls well over a megabyte before anyone presses play, and sets cookies on the way. What you see above is local markup over a poster you host; <code>media.js</code> swaps in the real iframe on click. With JavaScript off it degrades to a plain link.</p><p>The cost of the rule is that adding a provider is a code change rather than a setting. That is the intended trade.</p>',
            'link_label' => 'How the facade works',
            'link_href'  => $dir . '/report.php',
            'meta_description' => 'Demo of the media post starter: a click-to-load player that makes no third-party request until used.',
        ],
    ],
    [
        'slug' => 'mindmap', 'layout' => 'mindmap',
        'fields' => [
            'title' => 'The site, in three dimensions',
            'intro' => 'The same 3D map as map.php, framed inside an ordinary page with the nav still around it. Research claims from data/research/ hang off the pages they belong to, coloured by state.',
            'meta_description' => 'Demo of the mind map starter: the live 3D site map embedded in a normal page.',
        ],
    ],
    [
        'slug' => 'showcase', 'layout' => 'showcase',
        'fields' => [
            'title'    => 'Showcase',
            'kicker'   => 'The one starter that loads WebGL',
            'headline' => "Motion is a cost.\nSpend it once.",
            'lede'     => 'A Vanta background behind the opening band, then scroll-revealed bands below it. Three.js is about 615 KB, so this is the only starter that loads it and it is capped at one animated band per page.',
            'effect'   => 'waves',
            'feature_title' => 'Why the cap',
            'feature_text'  => 'Two animated bands on one page means two WebGL contexts competing for the same GPU, on top of a library that is already the heaviest thing the site ships. One band carries the whole impression; the second only costs. Use the Landing starter when you do not need the motion at all.',
            'feature_image_alt' => 'Placeholder — add a feature image at assets/img/ and set it in Add Page.',
            'body_content' => '<p>There is a second reason this is opt-in. Two copies of Three.js live in this install, both claiming <code>window.THREE</code>: the one vendored for Vanta, and the one inside the site-map plugin. A page with a Vanta hero <em>and</em> a 3D map loads both — about 1.2 MB — and whichever script runs second silently wins. Nothing breaks visibly, which is exactly why it is worth knowing. Sharing one copy is engine proposal E6 in ADR-004 §6; nothing in <code>_papyr/</code> was changed for this ticket.</p><p>The bands below this one use the plain reveal-on-scroll behaviour from the band kit, which is CSS and a few lines of JavaScript and costs nothing measurable.</p>',
            'cta_title' => 'The rest of the library',
            'cta_label' => 'Back to the report',
            'cta_href'  => $dir . '/report.php',
            'meta_description' => 'Demo of the showcase starter: one Vanta background band, then scroll-revealed content.',
        ],
    ],
    [
        'slug' => 'blog', 'layout' => 'blog-index',
        'fields' => [
            'title'  => 'Notes',
            'kicker' => 'Blog',
            'intro'  => 'One page that is both the feed and the post viewer: it shows a single post when the URL carries ?p=slug. Publishing is dropping a JSON file into data/blog/posts/ — no agent, no page rebuild, nothing to lay out again.',
            'meta_description' => 'Demo of the blog starter: a feed and post viewer reading data/blog/ at request time.',
        ],
    ],
    [
        'slug' => 'shop', 'layout' => 'shop',
        'fields' => [
            'title'  => 'Merch',
            'kicker' => 'Link-out shop',
            'intro'  => 'A product grid read from data/shop/products.json, where every card links out to the storefront that actually sells the item. No checkout script, no CDN dependency, and no payment, tax or address handling on this site.',
            'meta_description' => 'Demo of the shop starter: a link-out product grid with no checkout on this site.',
        ],
    ],
];

/* ───── sample data for the request-time plugins, written only when absent ───── */

$samples = [
    /* The report page finds its claims by its own page key, so the file name
       follows --dir: a/b/report.php reads data/research/a-b-report.json. */
    'data/research/' . str_replace('/', '-', $dir) . '-report.json' => static function () use ($dir): string { return json_encode([
        'topic'   => 'Template library — what is actually proven',
        'updated' => date('Y-m-d'),
        'intro'   => 'Attached to ' . $dir . '/report.php. Rename it after a page of your own, or delete it.',
        'claims'  => [
            ['id' => 'cards-and-nodes-match', 'claim' => 'A claim is the same colour on its report page and as a node on the 3D site map.',
             'status' => 'proven', 'note' => 'Neither renderer decides the colour: MapTree::STATUS_COLORS does.'],
            ['id' => 'boot-needed-for-map', 'claim' => 'The map half needs "plugins": ["research-map"] in _config/sites.json.',
             'status' => 'caution', 'parent' => 'cards-and-nodes-match'],
            ['id' => 'private-example', 'claim' => 'EMBARGOED: this claim is visible only to a signed-in admin.',
             'status' => 'open', 'visibility' => 'private'],
        ],
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n"; },
];

/* ───────────────────────────── do it ───────────────────────────── */

$made  = 0;
$kept  = 0;
$errs  = 0;

/*
 * --remove. Deleting the pages is only half of it: Scanner caches the page list
 * for scan_ttl_seconds (300 by default), so until it rescans, nav.php keeps
 * rendering links to files that are gone. Every page on the site then carries
 * eight dead links, and http-test.php fails on them — correctly, which is how
 * this was found. So the rescan is part of the removal, not a follow-up step.
 */
if ($opts['remove']) {
    echo ($opts['dry'] ? 'Would remove ' : 'Removing '), count($pages), " pages from {$dir}/\n\n";
    $gone = 0;
    foreach ($pages as $spec) {
        $path = $dir . '/' . $spec['slug'] . '.php';
        $abs  = $siteRoot . '/' . $path;
        if (!file_exists($abs)) {
            echo "  absent {$path}\n";
            continue;
        }
        if ($opts['dry']) { echo "  remove {$path}\n"; $gone++; continue; }
        if (@unlink($abs)) { echo "  remove {$path}\n"; $gone++; }
        else { echo "  FAIL   {$path}\n"; $errs++; }
    }
    /* Only if it is empty, and only this one level: the sample data in data/ and
       anything you put in here by hand are not this script's to delete. */
    if (!$opts['dry'] && is_dir($siteRoot . '/' . $dir)) {
        @rmdir($siteRoot . '/' . $dir);
        echo is_dir($siteRoot . '/' . $dir)
            ? "  kept   {$dir}/ (not empty — something else is in there)\n"
            : "  rmdir  {$dir}/\n";
    }
    if (!$opts['dry']) {
        $scanner->getPages($siteKey, true);
        echo "  rescan the manifest, so nav stops linking what is gone\n";
    }
    echo "\n{$gone} removed, {$errs} failed\n";
    echo "The sample data in data/ was left alone. Delete it yourself if you want it gone.\n";
    exit($errs > 0 ? 1 : 0);
}

echo ($opts['dry'] ? 'Would build ' : 'Building '), count($pages), " pages in {$dir}/ of ", $siteRoot,
     $opts['publish'] ? " (published)\n\n" : " (drafts)\n\n";

foreach ($pages as $spec) {
    $path = $dir . '/' . $spec['slug'] . '.php';
    $abs  = $siteRoot . '/' . $path;

    if (file_exists($abs)) {
        if (!$opts['force']) {
            echo "  keep   {$path}  (exists; --force to replace)\n";
            $kept++;
            continue;
        }
        if (!$opts['dry'] && !@unlink($abs)) {
            echo "  FAIL   {$path}  (exists and could not be removed)\n";
            $errs++;
            continue;
        }
    }

    $starter = $starters->get($spec['layout']);
    if ($starter === null) {
        echo "  FAIL   {$path}  (unknown starter '{$spec['layout']}')\n";
        $errs++;
        continue;
    }
    if ($opts['dry']) {
        echo "  write  {$path}  ({$spec['layout']})\n";
        $made++;
        continue;
    }
    try {
        /* `draft` is reserved, so it cannot come from a field: it is set here and
           _base.html.twig writes the marker. Drafted unless --publish. */
        $vars = $starters->vars($spec['layout'], $spec['fields']) + ['draft' => !$opts['publish']];
        $writer->create($path, $vars, $starter['template']);
        echo "  write  {$path}  ({$spec['layout']})\n";
        $made++;
    } catch (\Throwable $e) {
        echo "  FAIL   {$path}  ({$spec['layout']}): ", $e->getMessage(), "\n";
        $errs++;
    }
}

echo "\nsample data\n";
foreach ($samples as $rel => $build) {
    $abs = $siteRoot . '/' . $rel;
    if (file_exists($abs)) {
        echo "  keep   {$rel}  (yours; never overwritten)\n";
        continue;
    }
    if ($opts['dry']) {
        echo "  write  {$rel}\n";
        continue;
    }
    if (!is_dir(dirname($abs))) { @mkdir(dirname($abs), 0755, true); }
    echo (@file_put_contents($abs, $build()) === false ? "  FAIL   " : "  write  "), $rel, "\n";
}

if (!$opts['dry'] && $made > 0) {
    $scanner->getPages($siteKey, true);          // the nav and the map see them now
}

echo "\n{$made} written, {$kept} kept, {$errs} failed\n";
if ($errs === 0 && !$opts['dry']) {
    echo $opts['publish']
        ? "Published: the eight pages are in the nav, and the claims are on the public map.\n"
        : "Drafts: unlisted in the nav and off a visitor's map, but still served to anyone\n"
        . "with the URL. The public map carries no claim nodes while report.php is a draft\n"
        . "(--publish to change that). /demo/ is git-ignored either way.\n";
    echo "Next: php _templates/http-test.php\n";
}
exit($errs > 0 ? 1 : 0);
