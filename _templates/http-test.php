<?php
declare(strict_types=1);

/*
 * The template library, over HTTP, as an anonymous visitor.
 * Run:  php _templates/make-demo.php && php _templates/http-test.php
 *       php _templates/http-test.php --base=http://localhost/papyr-cms/ --dir=demo
 *
 * ── What this covers that nothing else did ──────────────────────────────────
 * Every other suite in this repo runs without a web server. _templates/test.php
 * renders the eight starters into a throw-away copy of the site;
 * _plugins/research/test.php exercises the reader; the engine's six suites test
 * the engine. All of it is unit-level, and none of it had ever put a byte
 * through Apache. Specifically, it could not see:
 *
 *   · whether a page in a sub-folder boots at all (_base.html.twig walks up
 *     from __DIR__ looking for nav.php — plausible, and never once run)
 *   · whether `root` makes assets resolve one level down
 *   · whether the request-time plugins find data/ when a real request runs
 *     them, rather than when a test harness calls them directly
 *   · whether a boot plugin listed in _config/sites.json actually boots
 *   · what an anonymous visitor is served — the only audience that matters for
 *     the privacy claims, and the one a CLI test cannot impersonate
 *
 * That last one is the reason this file is worth more than its line count. A
 * research claim marked "visibility": "private" is dropped server-side twice
 * over, and both drops are asserted here against the bytes on the wire: the
 * word EMBARGOED must appear in neither the report page nor the 3D map, and
 * data/research/ must not be fetchable at all — because if the JSON can be
 * downloaded, nothing else about the privacy claim matters.
 *
 * ── What it deliberately does not cover ─────────────────────────────────────
 * The Add Page *form*. Driving it needs an admin session, and the password is
 * only on disk as a bcrypt hash. make-demo.php calls the same two functions
 * pages.php calls, in the same order, which is as close as this can get without
 * the secret. Said plainly here so nobody reads a green run as "Add Page works".
 *
 * Nothing here writes to the site. It only makes GET requests.
 */

if (PHP_SAPI !== 'cli') { exit("CLI only.\n"); }

$siteDir = dirname(__DIR__);

$opts = ['base' => '', 'dir' => 'demo'];
foreach (array_slice($argv, 1) as $arg) {
    if (str_starts_with($arg, '--base=')) {
        $opts['base'] = substr($arg, 7);
    } elseif (str_starts_with($arg, '--dir=')) {
        $opts['dir'] = trim(substr($arg, 6), '/');
    } else {
        exit("Unknown option: {$arg}\nUsage: php _templates/http-test.php [--base=URL] [--dir=demo]\n");
    }
}

/* The site's own URL, so this needs no arguments on a normal install. */
if ($opts['base'] === '') {
    $conf = json_decode((string) @file_get_contents($siteDir . '/_config/sites.json'), true);
    $first = is_array($conf['sites'] ?? null) ? reset($conf['sites']) : null;
    $opts['base'] = is_array($first) ? (string) ($first['url'] ?? '') : '';
}
if ($opts['base'] === '') {
    exit("No site url in _config/sites.json — pass --base=http://host/path/\n");
}
$base = rtrim($opts['base'], '/') . '/';
$dir  = $opts['dir'];

$checks = 0;
$fails  = 0;
function check(string $what, bool $ok, string $extra = ''): void
{
    global $checks, $fails;
    $checks++;
    if (!$ok) { $fails++; }
    echo '  ', $ok ? 'ok   ' : 'FAIL ', $what, $extra !== '' ? "  ({$extra})" : '', "\n";
}

/** GET $base.$path as an anonymous visitor. Returns [status, body]. */
function get(string $path): array
{
    global $base;
    $ctx = stream_context_create(['http' => [
        'method'        => 'GET',
        'timeout'       => 20,
        'ignore_errors' => true,            // we want to assert on 403 and 404 too
        'header'        => "User-Agent: papyr-http-test\r\n",
    ]]);
    $body = @file_get_contents($base . ltrim($path, '/'), false, $ctx);
    $code = 0;
    foreach ($http_response_header ?? [] as $line) {
        if (preg_match('#^HTTP/\S+\s+(\d{3})#', $line, $m)) { $code = (int) $m[1]; }
    }
    return [$code, (string) $body];
}

echo "serving from {$base}\n\n";

/* ───── 0. the server is up and this is the site we think it is ───── */

echo "the install\n";
[$code, $home] = get('index.php');
check('the site answers', $code === 200, "HTTP {$code}");
if ($code !== 200) {
    echo "\nNothing else can be checked. Is Apache running, and is the url in _config/sites.json right?\n";
    exit(1);
}

/* ───── 1. every demo page is served, and is the starter it claims to be ─────

   `must` are strings the page cannot be correct without: a class only that
   starter's bands emit, or text only its plugin produces. Chosen so that a
   page accidentally rendered through the site's default template — the silent
   failure mode when PageWriter is called without the starter's own template —
   fails here rather than looking fine.                                        */

$pages = [
    /* `release` is the one starter that does not build from the band kit — it is
       the worked example of the simplest useful starter, one page with its own
       style block and its own `pr-` prefix. Asserted below that it has no
       `ps-slot`, so "simplify it by rebuilding it on sections" cannot happen by
       accident without this failing. */
    'release'  => ['Signal Decay',            ['class="pr-page"', 'class="pr-btn"', 'Listen']],
    'report'   => ['Template library progress', ['class="ps-st-card ps-st-card--proven"', 'class="ps-st-legend"', 'class="ps-rs-topic"']],
    'research' => ['Tape loop decay',         ['class="ps-embed', 'soundcloud']],
    'media'    => ['The player that loads nothing', ['class="ps-embed-go"', 'data-ps-embed', 'youtube-nocookie']],
    'mindmap'  => ['The site, in three dimensions', ['class="ps-mm-live"', 'id="psm-canvas"', 'id="psm-data"']],
    'showcase' => ['Showcase',                ['ps-cv', 'vanta']],
    /* The blog's rows depend on data/blog/posts/, which the README tells you to
       delete — so only the band itself is asserted here. Its two data-dependent
       halves get their own section below. */
    'blog'     => ['Notes',                   ['class="ps-feed-mount']],
    'shop'     => ['Merch',                   ['ps-lk', 'storefront']],
];

$bodies = [];
$codes  = [];
foreach ($pages as $slug => [$title, $must]) {
    $path = "{$dir}/{$slug}.php";
    echo "{$path}\n";
    [$code, $body] = get($path);
    $bodies[$slug] = $body;
    $codes[$slug]  = $code;

    check('  200', $code === 200, "HTTP {$code}");
    if ($code !== 200) { continue; }

    /* The three failures that would make everything else meaningless. */
    check('  no PHP leaked into the response', !str_contains($body, '<?php') && !str_contains($body, '<?='));
    check('  no PHP error or warning in the body',
        !preg_match('/(Fatal error|Parse error|Warning:|Notice:|Deprecated:|Uncaught)/', $body),
        trim((string) (preg_match('/((?:Fatal error|Warning:|Uncaught)[^<\n]{0,120})/', $body, $m) ? $m[1] : '')));
    /* An absolute filesystem path in a response is an information leak, and the
       engine's own contract is that errors name site-relative paths only. */
    check('  no absolute filesystem path in the body', !str_contains($body, '/opt/lampp')
        && !str_contains($body, rtrim(dirname(__DIR__), '/') . '/'));

    check('  the title is the one that was authored', str_contains($body, $title), $title);
    foreach ($must as $needle) {
        check("  renders its own markup: {$needle}", str_contains($body, $needle));
    }

    /* The shell the starter base template is responsible for. One <main> and
       one nav: two would mean a starter wrapped a plugin band that already
       wraps itself, which is the mistake the mindmap starter exists to avoid. */
    check('  nav.php booted from the sub-folder', str_contains($body, 'papyr-nav')
        || str_contains($body, 'pn-dir') || str_contains($body, '<nav'));
    check('  exactly one <main>', substr_count($body, '<main') === 1, (string) substr_count($body, '<main'));
    check('  no 100vw (the 220px nav sidebar makes it overflow)', !str_contains($body, '100vw'));
    check('  no unresolved Twig left in the output', !str_contains($body, '{{') && !str_contains($body, '{%'));
}

/* ───── 1a. the two starters whose shape is the point ───── */

echo "the kit boundary\n";
check('release builds no bands at all', !str_contains($bodies['release'] ?? '', 'ps-slot'));
check('every other page does build from the kit',
    str_contains($bodies['report'] ?? '', 'ps-slot') && str_contains($bodies['shop'] ?? '', 'ps-slot'));
/* The mindmap starter must not wrap the site-map plugin in its own <main>: the
   plugin brings its own. "exactly one <main>" above is what catches it; this
   names the reason so the next person does not remove it as redundant. */
check('the mindmap page has one <main>, from the plugin not the starter',
    substr_count($bodies['mindmap'] ?? '', '<main') === 1);

/* ───── 1b. the blog's two halves, which depend on data/blog/ ───── */

echo "{$dir}/blog.php — feed and post viewer\n";
$feed = $bodies['blog'] ?? '';
$hasRows  = str_contains($feed, 'class="ps-log-item"') || str_contains($feed, 'class="ps-log-list"');
$hasEmpty = str_contains($feed, '<p class="ps-feed-empty">');
check('  the plugin ran: either rows or its documented empty state', $hasRows || $hasEmpty,
    $hasRows ? 'rows' : ($hasEmpty ? 'empty state' : 'neither — the band produced nothing'));

/* The post viewer. A slug that cannot resolve is a *soft* 404 and that is on
   purpose: a band renders long after <head> and the nav have been sent, so
   http_response_code() can no longer take effect. Engine proposal E8 in
   ADR-004 §6 would change it. Asserted rather than assumed, because "the
   plugin returns 404" is what the code reads like at a glance. */
[$code, $missing] = get("{$dir}/blog.php?p=definitely-not-a-post");
check('  an unknown post slug is a soft 404, not a hard one (E8)', $code === 200, "HTTP {$code}");
check('  …and says so instead of falling through to the feed',
    str_contains($missing, 'That post does not exist'));
check('  …and leaks no header warning doing it', !str_contains($missing, 'Cannot modify header'));

/* ───── 2. every local asset the demo references is actually there ───── */

/* ───── 2. every local asset the demo references is actually there ─────

   Two different mechanisms produce these URLs, and the test has to accept both
   or it fails on a page that is perfectly correct:

     "../assets/…"            generation time. A starter's Twig gets `root`,
                              the prefix back to the site root, so markup
                              written into the page works at any depth.
     "/papyr-cms/assets/…"    request time. A plugin has no `root`; it uses
                              $p->site['basePath'], which is absolute and so
                              depth-independent by construction.

   The shop page only has the second kind. An earlier version of this file
   asserted "../" and failed it — the check was wrong, not the page.           */

echo "assets the pages ask for\n";
$basePath = rtrim((string) parse_url($base, PHP_URL_PATH), '/');
$refs = [];
foreach ($bodies as $body) {
    if (preg_match_all('#(?:src|href)="([^"]+)"#', $body, $m)) {
        foreach ($m[1] as $url) {
            if (str_contains($url, '://') || str_starts_with($url, '#')
                || str_starts_with($url, 'mailto:') || str_starts_with($url, 'data:')) {
                continue;
            }
            if (str_starts_with($url, '../')) {
                $refs[substr($url, 3)] = true;              // generation time
            } elseif ($basePath !== '' && str_starts_with($url, $basePath . '/')) {
                $refs[substr($url, strlen($basePath) + 1)] = true;   // request time
            }
        }
    }
}
/* canvas.js builds these two URLs at runtime, so no markup mentions them and
   nothing above would notice if the vendored copies went missing. */
$refs['assets/vanta/three.min.js']      = true;
$refs['assets/vanta/vanta.waves.min.js'] = true;
check('the pages reference at least one local asset', $refs !== [], count($refs) . ' refs');
foreach (array_keys($refs) as $rel) {
    [$code] = get($rel);
    check("  {$rel}", $code === 200, "HTTP {$code}");
}

/* ───── 3. drafts, and the research → map integration ─────

   make-demo.php writes the eight pages as drafts; --publish writes them live.
   That choice decides what this section can assert, so read it off the wire
   first: the marker is an HTML comment in the body a visitor receives.

   The two states are not a matter of taste here. nav.php drops drafts from the
   plugin context for a non-admin viewer, and research-map parents its claim
   nodes to whichever page owns the topic — so while demo/report.php is a draft
   it is not on a visitor's map, the topic is skipped, and the public map
   carries no claim nodes. Correct, and *byte-identical to the plugin not being
   installed at all*: drafting the demo fails exactly the same three checks as
   deleting "plugins": ["research-map"] from _config/sites.json. Which is why
   the claim-node count is only evidence of a working provider when the pages
   are published, and why this test says which state it measured instead of
   quietly asserting the weaker one.                                         */

echo "drafts and research claims on the 3D map\n";
$drafted = str_contains($bodies['report'] ?? '', '<!-- papyr:draft -->');
check('demo/report.php states its publication status in its own bytes', true,
    $drafted ? 'draft (make-demo.php default)' : 'published (--publish)');

[$code, $map] = get('map.php');
check('map.php is served', $code === 200, "HTTP {$code}");
$nodeIds = [];
if (preg_match_all('/claim:([a-z0-9_-]+):([A-Za-z0-9_.:\/#-]+)/', $map, $m)) {
    $nodeIds = array_unique($m[0]);
}

/* The sidebar is built from the manifest, so it is the surface the marker is
   for. Both directions are asserted, because "the demo is unlisted" is only
   worth anything if the same test would notice it being listed. */
[, $home] = get('index.php');
$navLinks = preg_match_all('#' . preg_quote($dir, '#') . '/[a-z0-9-]+\.php#', $home);

if ($drafted) {
    check('the drafted demo is unlisted in the nav', $navLinks === 0, "{$navLinks} links");
    check('a drafted page is still served to anyone with the URL — unlisted, not denied',
        ($codes['report'] ?? 0) === 200, 'HTTP ' . ($codes['report'] ?? 0));
    check('no claim nodes on a visitor\'s map while the owning page is a draft',
        $nodeIds === [], count($nodeIds) . ' claim nodes');
    echo "  note   the provider itself is NOT verified in this state — it fails the same\n",
         "         three checks as an uninstalled plugin. Run:\n",
         "           php _templates/make-demo.php --force --publish && php _templates/http-test.php\n";
} else {
    check('the published demo is listed in the nav', $navLinks > 0, "{$navLinks} links");
    check('the boot plugin registered its provider — the map carries claim nodes',
        $nodeIds !== [], count($nodeIds) . ' claim nodes');
    check('the topic group node is on the map too', (bool) preg_match('/research:[a-z0-9_-]+/', $map));
    check('all four states are defined on the map', str_contains($map, 'proven'));
}

/* The page half is independent of the map half and must work in both states: a
   report page finds its claims from its own page key, not from the manifest, so
   drafting it changes what the map shows and nothing about the page. */
$cardIds = [];
if (preg_match_all('/ps-st-card--[a-z]+/', $bodies['report'] ?? '', $m)) { $cardIds = $m[0]; }
check('the report page rendered live claim cards', $cardIds !== [], count($cardIds) . ' cards');

/* ───── 4. the privacy claim, on the wire ─────

   A claim marked "visibility": "private" is dropped by lib.php on the page and
   by MapTree::attach() on the map — dropped, not hidden, so it must not be in
   the bytes at all. This is the assertion the whole research feature rests on,
   and an anonymous HTTP request is the only honest way to make it.           */

echo "what an anonymous visitor must not receive\n";
check('no private claim text on the report page', !str_contains($bodies['report'] ?? '', 'EMBARGOED'));
check('no private claim text on the 3D map', !str_contains($map, 'EMBARGOED'));
/* The *element*, not the class name: status.css defines a .ps-st-private rule
   and that stylesheet is inlined into every report page, so a bare substring
   check finds the selector and fails on a page that is correct. The same trap
   the executability checks in _templates/test.php exist to avoid. */
check('no admin-only "internal" badge on the report page',
    !str_contains($bodies['report'] ?? '', '<span class="ps-st-private">'));

/* And the file itself. If data/research/*.json is fetchable then every check
   above is theatre: the visitor just downloads the embargoed claim directly. */
foreach (glob($siteDir . '/data/research/*.json') ?: [] as $file) {
    $rel = 'data/research/' . basename($file);
    [$code] = get($rel);
    check("  {$rel} is not web-served", $code === 403 || $code === 404, "HTTP {$code}");
}
foreach (['_config/sites.json', '_config/secret.php', 'data/comments/'] as $rel) {
    [$code] = get($rel);
    check("  {$rel} is not web-served", $code === 403 || $code === 404, "HTTP {$code}");
}

/* ───── 5. the library's own source is not downloadable ─────

   _templates/.htaccess denies .twig, .php and .json. The .php half matters:
   make-demo.php writes pages, and its CLI guard should not be the only thing
   standing between a request and a page writer.                              */

echo "the library's source\n";
foreach ([
    '_templates/sections/prose.html.twig',
    '_templates/starters/release/page.html.twig',
    '_templates/starters/release/starter.json',
    '_templates/make-demo.php',
    '_templates/http-test.php',
    '_plugins/research/lib.php',
    '_plugins/research/plugin.php',
    '_plugins/research-map/plugin.php',
] as $rel) {
    [$code] = get($rel);
    check("  {$rel} is denied", $code === 403 || $code === 404, "HTTP {$code}");
}
/* The band kit's CSS and JS *are* served — the sections and plugins link them.
   Asserted so a future tightening of that rule fails here instead of silently
   un-styling every page in the library. */
foreach (['_templates/sections/_base.css', '_templates/sections/canvas.js'] as $rel) {
    [$code] = get($rel);
    check("  {$rel} is still served", $code === 200, "HTTP {$code}");
}

/* ───── 6. the shop and blog JSON are public, and that is the design ─────

   Unlike data/research/, neither plugin filters anything server-side: there is
   no draft post and no hidden product, so every byte in those files is already
   on the rendered page. They are left served deliberately.

   The trap, recorded here because this is where someone will look: the moment
   either format grows a draft or private flag, that flag is worthless until
   those folders get the deny rule data/research/ has. This check asserts the
   current, filter-free state — if it starts failing, the format changed and
   the deny rule is now required.                                             */

echo "blog and shop data (public by design)\n";
$filtered = 0;
foreach (['_plugins/blog/plugin.php', '_plugins/shop/plugin.php'] as $rel) {
    $src = (string) @file_get_contents($siteDir . '/' . $rel);
    if (preg_match('/\$admin\s*\)?\s*(\?|&&|\|\|)|visibility|[\'"]draft[\'"]/', $src)) { $filtered++; }
}
check('neither the blog nor the shop plugin filters by viewer — nothing to leak',
    $filtered === 0, $filtered . ' plugin(s) now filter; data/blog/ and data/shop/ need a deny rule');

echo "\n{$checks} checks, {$fails} failed\n";
exit($fails > 0 ? 1 : 0);
