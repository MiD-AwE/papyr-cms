<?php
declare(strict_types=1);

/*
 * Shared helpers for this site's request-time plugins (blog, shop, research).
 * Not a plugin itself: the folder starts with "_", so Plugins::find() can
 * never resolve it as one, and the deny rule in _plugins/.htaccess keeps it
 * off the web like every other file in here.
 *
 * ── What this file is for ───────────────────────────────────────────────────
 * The section kit in _templates/sections/ and a JSON-driven feed are the same
 * idea rendered at two different times, and keeping them as two design systems
 * would mean two sets of CSS drifting apart. So the plugins emit the same ps-*
 * markup the Twig sections emit and pull their CSS out of the very same
 * _templates/sections/{type}.css files at request time. One block vocabulary,
 * two renderers (Twig at generation time, PHP here).
 *
 * Everything below is read-only. Plugins read and present; anything that
 * writes goes through an engine endpoint (ADR-002 §6.4).
 */

namespace Papyr\Site\Bands;

use Papyr\Core\Session;

/** HTML-escape for text. Every string a plugin prints goes through this. */
function h(mixed $v): string
{
    return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
}

/** The site root, or '' when the engine is not booted (plugins never run then). */
function siteRoot(): string
{
    return class_exists(Session::class) ? Session::siteRoot() : '';
}

/**
 * One safe path segment: lowercase word characters only. Used for every slug
 * or topic name that comes from a URL or a file name, so no caller has to
 * remember to guard it. Returns '' when the input is not usable.
 */
function slug(mixed $raw, int $max = 80): string
{
    if (!is_string($raw)) {
        return '';
    }
    $s = strtolower(trim($raw));
    if ($s === '' || strlen($s) > $max || preg_match('/^[a-z0-9][a-z0-9_-]*$/', $s) !== 1) {
        return '';
    }
    return basename($s);                     // belt and braces against traversal
}

/**
 * Read one JSON file under the site's data/ folder.
 * $relPath is checked segment by segment, so a caller cannot escape data/
 * however it builds the path. Returns null when missing or unparseable (and
 * logs the parse failure, because a typo in a data file should be findable).
 */
function readJson(string $relPath): ?array
{
    foreach (explode('/', $relPath) as $seg) {
        if ($seg === '' || $seg === '.' || $seg === '..' || preg_match('/^[A-Za-z0-9._-]+$/', $seg) !== 1) {
            return null;
        }
    }
    $root = siteRoot();
    if ($root === '') {
        return null;
    }
    $file = $root . '/data/' . $relPath;
    if (!is_file($file) || !is_readable($file)) {
        return null;
    }
    $data = json_decode((string) file_get_contents($file), true);
    if (json_last_error() !== JSON_ERROR_NONE || !is_array($data)) {
        \error_log("[PapyrCMS] data/{$relPath}: " . json_last_error_msg());
        return null;
    }
    return $data;
}

/**
 * Every *.json directly inside data/{dir}/, as basename => decoded array.
 * $dir may be nested ("blog/posts"); each segment is checked the same way
 * readJson() checks a path, and any file whose name is not a usable slug is
 * skipped rather than guessed at.
 */
function readJsonDir(string $dir): array
{
    $segments = explode('/', trim($dir, '/'));
    foreach ($segments as $seg) {
        if (slug($seg) === '') {
            return [];
        }
    }
    $dir  = implode('/', $segments);
    $root = siteRoot();
    if ($dir === '' || $root === '') {
        return [];
    }
    $out = [];
    foreach (glob($root . '/data/' . $dir . '/*.json') ?: [] as $file) {
        $name = slug(basename($file, '.json'));
        if ($name === '') {
            continue;
        }
        $data = readJson($dir . '/' . $name . '.json');
        if ($data !== null) {
            $out[$name] = $data;
        }
    }
    ksort($out);
    return $out;
}

/**
 * Print the CSS of the named sections, once each per request, in one <style>.
 * Resolves the site copy before the engine's, exactly as the Twig loader does,
 * so a section restyled for this site looks the same in a plugin's output.
 *
 * '_base' is always printed first. It is usually already in the page (any page
 * with a `feed` band has rendered sections), and a second identical copy is
 * inert — worth the few kilobytes so that calling a plugin from a hand-made
 * page cannot produce an unstyled block.
 */
function css(array $types): void
{
    static $done = [];
    $root = siteRoot();
    if ($root === '') {
        return;
    }
    $want = [];
    foreach (array_merge(['_base'], $types) as $t) {
        $t = is_string($t) ? $t : '';
        if (preg_match('/^_?[a-z0-9-]{1,40}$/', $t) !== 1 || isset($done[$t])) {
            continue;
        }
        $done[$t] = true;
        $want[] = $t;
    }
    if ($want === []) {
        return;
    }
    $out = '';
    foreach ($want as $t) {
        foreach (["{$root}/_templates/sections/{$t}.css", "{$root}/_papyr/templates/sections/{$t}.css"] as $file) {
            if (is_file($file)) {
                $out .= (string) file_get_contents($file) . "\n";
                break;
            }
        }
    }
    if (trim($out) !== '') {
        echo "<style>\n", $out, "</style>\n";
    }
}

/**
 * Print the named sections' JavaScript, once each per request, in one <script>.
 * A generated page only carries the JS of the section types it was built from,
 * so a plugin that emits a kind of band the page does not itself use (a post
 * with a media block on a page built from hero + feed) has to bring its own.
 * The files are idempotent — each guards on a window flag — so a second copy
 * is inert.
 */
function js(array $names): void
{
    static $done = [];
    $root = siteRoot();
    if ($root === '') {
        return;
    }
    $out = '';
    foreach ($names as $n) {
        $n = is_string($n) ? $n : '';
        if (preg_match('/^_?[a-z0-9-]{1,40}$/', $n) !== 1 || isset($done[$n])) {
            continue;
        }
        $done[$n] = true;
        foreach (["{$root}/_templates/sections/{$n}.js", "{$root}/_papyr/templates/sections/{$n}.js"] as $file) {
            if (is_file($file)) {
                $out .= (string) file_get_contents($file) . "\n";
                break;
            }
        }
    }
    if (trim($out) !== '') {
        echo "<script>\n", $out, "</script>\n";
    }
}

/**
 * A link an author put in a data file, made safe — the PHP twin of the Twig
 * `m.href()` macro, with the same rules:
 *   http(s)://…, //…, /…, #…, mailto:, tel:  kept as typed
 *   any other "scheme:" (javascript:, data:, …) becomes "#"
 *   anything else is treated as site-relative and gets the base path
 * Returns an escaped string ready to drop into an attribute.
 */
function href(mixed $raw, ?string $base = null): string
{
    $p = is_string($raw) ? trim($raw) : '';
    if ($p === '') {
        return '#';
    }
    if (preg_match('{^(https?:)?//}i', $p) || preg_match('{^[/#]}', $p) || preg_match('{^(mailto|tel):}i', $p)) {
        return h($p);
    }
    if (preg_match('{^[a-z][a-z0-9+.-]*:}i', $p)) {
        return '#';
    }
    return h(rtrim((string) $base, '/') . '/' . ltrim($p, '/'));
}

/** True when the link points off this site (so the caller can add rel/target). */
function isExternal(mixed $raw): bool
{
    return is_string($raw) && preg_match('{^(https?:)?//}i', trim($raw)) === 1;
}

/**
 * The four research states, matching MapTree::STATUS_COLORS. Anything else
 * becomes 'open', which is also what MapTree does, so a typo in a data file
 * gives the same colour here and on the site map rather than two different
 * wrong answers.
 */
function status(mixed $raw): string
{
    $s = is_string($raw) ? strtolower(trim($raw)) : '';
    return in_array($s, ['proven', 'caution', 'disproven', 'open'], true) ? $s : 'open';
}

/**
 * An empty-state block. $adminHint is printed only for a signed-in admin: a
 * visitor should never be told which file is missing, and an admin should
 * never have to guess.
 */
function empty_state(string $visible, string $adminHint, bool $admin): void
{
    echo '<p class="ps-feed-empty">', h($visible);
    if ($admin && $adminHint !== '') {
        echo ' <span class="ps-feed-hint">', h($adminHint), '</span>';
    }
    echo "</p>\n";
}

/**
 * One content block from a data file, printed as the markup the Twig `prose`
 * section produces. Deliberately a short, explicit switch: an unknown type
 * renders nothing, never raw data (DESIGN-json-driven-blog.md §6).
 *
 * Types: p · heading · subheading · quote · list · code · hr · image · media
 */
function block(array $b, string $base): void
{
    $type = is_string($b['type'] ?? null) ? $b['type'] : '';
    $text = is_string($b['text'] ?? null) ? $b['text'] : '';
    switch ($type) {
        case 'p':
            if ($text !== '') { echo '    <p>', h($text), "</p>\n"; }
            return;
        case 'heading':
            if ($text !== '') { echo '    <h2>', h($text), "</h2>\n"; }
            return;
        case 'subheading':
            if ($text !== '') { echo '    <h3>', h($text), "</h3>\n"; }
            return;
        case 'quote':
            if ($text === '') { return; }
            echo '    <blockquote><p>', h($text), '</p>';
            if (is_string($b['cite'] ?? null) && $b['cite'] !== '') { echo '<cite>', h($b['cite']), '</cite>'; }
            echo "</blockquote>\n";
            return;
        case 'list':
            $items = array_values(array_filter(is_array($b['items'] ?? null) ? $b['items'] : [], 'is_string'));
            if ($items === []) { return; }
            $tag = ($b['ordered'] ?? false) === true ? 'ol' : 'ul';
            echo "    <$tag>";
            foreach ($items as $item) { echo '<li>', h($item), '</li>'; }
            echo "</$tag>\n";
            return;
        case 'code':
            if ($text === '') { return; }
            echo '    <pre><code>', h($text), "</code></pre>\n";
            return;
        case 'hr':
            echo "    <hr />\n";
            return;
        case 'image':
            $src = is_string($b['src'] ?? null) ? $b['src'] : '';
            if ($src === '') { return; }
            echo '    <figure class="pb-fig"><img src="', href($src, $base), '" alt="', h($b['alt'] ?? ''), '" loading="lazy" decoding="async" />';
            if (is_string($b['caption'] ?? null) && $b['caption'] !== '') { echo '<figcaption>', h($b['caption']), '</figcaption>'; }
            echo "</figure>\n";
            return;
        case 'media':
            embed($b, $base);
            return;
        default:
            return;                           // unknown block: nothing, by design
    }
}

/**
 * The PHP twin of the `facade()` macro in _templates/sections/_embed.html.twig:
 * the same two allowlisted providers, the same validation, the same
 * click-to-load markup, so media.js drives it unchanged and nothing is
 * requested from YouTube or SoundCloud until a visitor clicks. An author
 * editing a data file no more gets to paste an <iframe> than an author in Add
 * Page does — the URL is built here from a provider name and an id.
 *
 * Keep this function and the Twig macro in step. If a provider is added to one,
 * add it to the other and to the host test in media.js.
 */
function embed(array $b, string $base): void
{
    $prov = is_string($b['provider'] ?? null) ? strtolower(trim($b['provider'])) : '';
    $id   = is_string($b['id'] ?? null) ? trim($b['id']) : '';
    $src   = '';
    $ratio = '16x9';
    if ($prov === 'youtube' && preg_match('/^[A-Za-z0-9_-]{11}$/', $id) === 1) {
        $src = 'https://www.youtube-nocookie.com/embed/' . $id . '?autoplay=1&rel=0';
        $ratio = in_array($b['ratio'] ?? '', ['16x9', '4x3', '1x1'], true) ? $b['ratio'] : '16x9';
    } elseif ($prov === 'soundcloud' && preg_match('/^[0-9]{3,15}$/', $id) === 1) {
        $src = 'https://w.soundcloud.com/player/?url=https%3A//api.soundcloud.com/tracks/' . $id . '&auto_play=true&color=%232bb8d6';
        $ratio = 'audio';
    } elseif ($prov === 'soundcloud' && preg_match('#^[a-z0-9][a-z0-9_-]{1,60}/[a-z0-9][a-z0-9_-]{1,80}$#', $id) === 1) {
        $src = 'https://w.soundcloud.com/player/?url=https%3A//soundcloud.com/' . $id . '&auto_play=true&color=%232bb8d6';
        $ratio = 'audio';
    }
    $title = is_string($b['title'] ?? null) && $b['title'] !== '' ? $b['title'] : 'Media';
    if ($src === '') {
        echo '    <p class="ps-embed-bad">Embed skipped: “', h($prov !== '' ? $prov : '(no provider)'),
             '” is not an allowed provider, or the id is not in the expected form.',
             ' Allowed: youtube (11-character video id), soundcloud (numeric track id or artist/track).</p>', "\n";
        return;
    }
    $watch = $prov === 'youtube'
        ? 'https://www.youtube.com/watch?v=' . $id
        : (ctype_digit($id) ? 'https://api.soundcloud.com/tracks/' . $id : 'https://soundcloud.com/' . $id);
    echo '    <figure class="ps-embed ps-embed--', h($ratio), '">', "\n";
    echo '      <button type="button" class="ps-embed-go" data-ps-embed="', h($src), '" data-ps-title="', h($title),
         '" aria-label="Load and play: ', h($title), ' (from ', h($prov), ')">', "\n";
    if (is_string($b['poster'] ?? null) && $b['poster'] !== '') {
        echo '        <img class="ps-embed-poster" src="', href($b['poster'], $base), '" alt="', h($b['poster_alt'] ?? ''), '" loading="lazy" decoding="async" />', "\n";
    }
    echo '        <span class="ps-embed-play" aria-hidden="true"></span>', "\n";
    echo '        <span class="ps-embed-meta"><span class="ps-embed-t">', h($title),
         '</span><span class="ps-embed-p">', h($prov), ' · click to load</span></span>', "\n";
    echo "      </button>\n";
    echo '      <noscript><a class="ps-embed-fallback" href="', h($watch),
         '" rel="noopener noreferrer" target="_blank">Open “', h($title), '” on ', h($prov), "</a></noscript>\n";
    if (is_string($b['caption'] ?? null) && $b['caption'] !== '') {
        echo '      <figcaption>', h($b['caption']), "</figcaption>\n";
    }
    echo "    </figure>\n";
}
