<?php
declare(strict_types=1);

/*
 * blog — site plugin (ADR-004 §3). One band that is both the feed and the post
 * viewer, rendered at request time.
 *
 * A page opts in through the `feed` section:
 *     {type: 'feed', plugin: 'blog'}
 * which writes a fixed  <?php papyr_plugin('blog'); ?>  into the page.
 *
 * ── Why this is a plugin and not a starter ──────────────────────────────────
 * A starter's Twig runs once, when Add Page writes the file, and starter.json
 * fields are flat scalars with no repeating groups. A blog index built that way
 * would freeze the post list at creation, and a "list of posts" field cannot
 * exist at all. Reading the data per request is the only shape that lets you
 * publish by dropping a JSON file into a folder — no agent, no page rebuild.
 *
 * ── Data ────────────────────────────────────────────────────────────────────
 *   data/blog/index.json        optional, and only an optimisation:
 *                               [ {slug, title, date, topic, excerpt} ]
 *                               or {"posts": [ … ]}
 *   data/blog/posts/{slug}.json one post:
 *                               {slug, title, date, topic, excerpt, palette?,
 *                                content: [ {type, …} ]}
 *
 * With no index.json the feed discovers data/blog/posts/*.json and reads the
 * metadata out of each. That is slower with many posts but makes "drop a file
 * in" literally true; write an index once the folder gets big. Either way the
 * feed only lists slugs that resolve to a readable post file, so a stale index
 * row cannot produce a dead link.
 *
 * Why data/ and not the sketch's assets/data/ (DESIGN-json-driven-blog.md §2):
 * data/ is where this engine keeps flat-file state, and both folders are
 * already invisible to the Scanner, so this follows the engine's convention.
 *
 * Block rendering, the provider allowlist and the click-to-load facade all
 * live in ../_lib/bands.php, shared with the shop and research plugins and
 * kept in step with the Twig sections they mirror.
 *
 * Also worth knowing: Scanner::extractMeta() captures title, draft, mtime and
 * size — no date, excerpt or topic. A blog index built from the Scanner could
 * therefore only ever show a title and a file mtime, which is the other reason
 * the post metadata lives in JSON.
 *
 * Runs in the loader's isolated scope with $p, $options and $plugin.
 * Read-only: nothing here writes to disk.
 */

use function Papyr\Site\Bands\block;
use function Papyr\Site\Bands\css;
use function Papyr\Site\Bands\empty_state;
use function Papyr\Site\Bands\h;
use function Papyr\Site\Bands\js;
use function Papyr\Site\Bands\readJson;
use function Papyr\Site\Bands\readJsonDir;
use function Papyr\Site\Bands\siteRoot;
use function Papyr\Site\Bands\slug;

// The entry runs only through the plugin loader. Requested directly over HTTP
// it would run without a context — answer 404 and stop.
if (!isset($p) || !$p instanceof \Papyr\Core\Context) { http_response_code(404); return; }

require_once __DIR__ . '/../_lib/bands.php';

$base    = $p->site['basePath'];
$admin   = $p->isAdmin();
$pageUrl = $p->url($p->page['path'] ?? '');

/* ---------------------------------------------------------------- one post */

/* A `p` in the URL always means "show me a post", so an unusable one is told
   about rather than quietly falling through to the feed: a visitor following a
   broken link should be told, not silently handed something else. What it
   cannot be is a *hard* 404 — see the comment at the branch below. */
$asked = is_string($_GET['p'] ?? null) && trim($_GET['p']) !== '';
$want  = slug($_GET['p'] ?? '');

if ($asked) {
    $post = $want !== '' ? readJson('blog/posts/' . $want . '.json') : null;
    if ($post === null) {
        /* A real 404 is only possible if nothing has been printed yet, and by
           the time a band renders the page has already sent <head> and the
           nav — so in practice this is a soft 404 with the message below. The
           engine would need to let a plugin signal a status before output for
           this to be a hard 404; listed as proposal E8 in ADR-004 §6.
           Verified over HTTP: _templates/http-test.php asks for a slug that
           does not exist and asserts 200 plus this message, so the soft part is
           a recorded fact rather than an assumption. */
        if (!headers_sent()) {
            http_response_code(404);
        }
        css(['feed']);
        echo '<p class="ps-feed-empty">That post does not exist. <a class="ps-link" href="', h($pageUrl), '">Back to the index</a>.</p>', "\n";
        return;
    }

    css(['feed', 'prose', 'quote', 'media']);
    js(['media']);

    /* Per-post palette (DESIGN-json-driven-blog.md §2), scoped to this band
       rather than :root so a post cannot restyle the nav or the theme panel.
       Only the component keys the theme panel itself uses, each validated as a
       number or a percentage, so a data file can never inject CSS. */
    $palette = [];
    foreach (['accent', 'accent2', 'bg', 'text'] as $name) {
        foreach (['h' => '/^\d{1,3}(\.\d+)?$/', 's' => '/^\d{1,3}(\.\d+)?%?$/', 'l' => '/^\d{1,3}(\.\d+)?%?$/'] as $part => $re) {
            $key = "{$name}-{$part}";
            $val = $post['palette'][$key] ?? null;
            if (is_int($val) || is_float($val)) { $val = (string) $val; }
            if (is_string($val) && preg_match($re, trim($val)) === 1) {
                $palette[$key] = trim($val) . ($part === 'h' || str_ends_with(trim($val), '%') ? '' : '%');
            }
        }
    }
    if ($palette !== []) {
        echo '<style>.pb-post {';
        foreach ($palette as $k => $v) { echo '--', h($k), ':', h($v), ';'; }
        echo "}</style>\n";
    }

    echo '<article class="pb-post">', "\n";
    echo '  <p class="pb-back"><a class="ps-link" href="', h($pageUrl), '">&larr; All posts</a></p>', "\n";
    if (($post['date'] ?? '') !== '' || ($post['topic'] ?? '') !== '') {
        echo '  <p class="pb-meta">';
        if (is_string($post['date'] ?? null))  { echo '<span class="pb-date">', h($post['date']), '</span>'; }
        if (is_string($post['topic'] ?? null)) { echo '<span class="pb-topic">', h($post['topic']), '</span>'; }
        echo "</p>\n";
    }
    echo '  <h1 class="pb-title">', h($post['title'] ?? 'Untitled'), "</h1>\n";
    if (is_string($post['excerpt'] ?? null) && $post['excerpt'] !== '') {
        echo '  <p class="pb-lede">', h($post['excerpt']), "</p>\n";
    }
    echo '  <div class="ps-prose-body pb-body">', "\n";
    foreach (is_array($post['content'] ?? null) ? $post['content'] : [] as $b) {
        if (is_array($b)) { block($b, $base); }
    }
    echo "  </div>\n</article>\n";

    /* One discussion thread per post, keyed by the slug, so the comments
       follow the post rather than the page it is being viewed through. */
    if (function_exists('papyr_comments')) {
        papyr_comments('post-' . $want);
    }
    return;
}

/* -------------------------------------------------------------- the feed */

css(['feed', 'log']);

$rows  = [];
$index = readJson('blog/index.json');
if (is_array($index)) {
    $rows = is_array($index['posts'] ?? null) ? $index['posts'] : $index;
}
if (!is_array($rows) || $rows === []) {
    /* no index: discover the posts themselves, so dropping a file in is enough */
    $rows = [];
    foreach (readJsonDir('blog/posts') as $name => $post) {
        $rows[] = [
            'slug'    => is_string($post['slug'] ?? null) ? $post['slug'] : $name,
            'title'   => $post['title'] ?? $name,
            'date'    => $post['date'] ?? '',
            'topic'   => $post['topic'] ?? '',
            'excerpt' => $post['excerpt'] ?? '',
        ];
    }
}

/* keep only rows that point at a readable post, newest first */
$posts = [];
foreach (is_array($rows) ? $rows : [] as $row) {
    if (!is_array($row)) { continue; }
    $s = slug($row['slug'] ?? '');
    if ($s === '' || !is_file(siteRoot() . '/data/blog/posts/' . $s . '.json')) { continue; }
    $row['slug'] = $s;
    $posts[] = $row;
}
usort($posts, static fn (array $a, array $b): int => strcmp((string) ($b['date'] ?? ''), (string) ($a['date'] ?? '')));

if ($posts === []) {
    empty_state(
        'No posts yet.',
        'Add data/blog/posts/{slug}.json — _plugins/blog/plugin.php documents the shape. An index at data/blog/index.json is optional.',
        $admin
    );
    return;
}

echo '<ol class="ps-log-list pb-feed">', "\n";
foreach ($posts as $row) {
    $link = $pageUrl . '?p=' . rawurlencode($row['slug']);
    echo '  <li class="ps-log-item">', "\n";
    echo '    <p class="ps-log-when">';
    if (($row['date'] ?? '') !== '')  { echo '<span class="ps-log-date">', h($row['date']), '</span>'; }
    if (($row['topic'] ?? '') !== '') { echo '<span class="ps-log-tag">', h($row['topic']), '</span>'; }
    echo "</p>\n";
    echo '    <div class="ps-log-body">', "\n";
    echo '      <h3 class="ps-log-t"><a href="', h($link), '">', h($row['title'] ?? $row['slug']), "</a></h3>\n";
    if (($row['excerpt'] ?? '') !== '') {
        echo '      <p class="ps-log-x">', h($row['excerpt']), "</p>\n";
    }
    echo "    </div>\n  </li>\n";
}
echo "</ol>\n";
