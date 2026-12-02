<?php
declare(strict_types=1);

/*
 * Section partials (ADR-002 §7.3): hero, cards, features, cta, rendered at
 * generation time through sections/list.html.twig.
 * Run:  php _papyr/tests/sections-test.php   (no server needed)
 *
 * Covers:
 *   - each section renders its data; output carries no Twig syntax
 *   - text is HTML-escaped; unsafe href schemes become "#"; site-relative
 *     links and images get the root prefix, absolute ones are kept
 *   - one <style> with the shared palette and each used section's CSS once;
 *     unknown section types are skipped
 *   - a site copy in _templates/sections/ overrides the engine's
 */

if (PHP_SAPI !== 'cli') { exit('CLI only.'); }

require __DIR__ . '/lib.php';
require dirname(__DIR__) . '/vendor/autoload.php';

use Papyr\Core\Sections;
use Papyr\Core\TemplateEngine;

/* The engine's list.html.twig as it was before section discovery (ADR-004 E1),
   verbatim. The "render exactly as before" check runs the same data through
   this and through the current engine copy and compares the bytes. */
const LEGACY_LIST = <<<'TWIG'
{% set known = ['hero', 'cards', 'features', 'cta'] %}
{% set used = [] %}
{% for s in sections|default([]) %}
{% if s.type|default('') in known %}
{% include 'sections/' ~ s.type ~ '.html.twig' with {s: s, root: root|default('')} only %}
{% if s.type not in used %}{% set used = used|merge([s.type]) %}{% endif %}
{% endif %}
{% endfor %}
{% if used is not empty %}
<style>
{{ source('sections/_base.css') }}
{% for t in used %}
{{ source('sections/' ~ t ~ '.css') }}
{% endfor %}
</style>
{% endif %}

TWIG;

$engineDir = dirname(__DIR__);
$site = sys_get_temp_dir() . '/papyr-sec-' . bin2hex(random_bytes(4));
mkdir($site, 0755, true);
register_shutdown_function(fn() => rmTree($site));

$sections = [
    ['type' => 'hero', 'kicker' => 'Acme', 'kicker_sub' => 'tools', 'headline' => "Build it.\nShip it.\nOwn it.",
     'lede' => 'Fish & <chips>', 'pills' => [['icon' => 'database', 'title' => 'No DB', 'text' => 'Flat files.'], ['icon' => 'nope', 'title' => 'X']],
     'image' => ['src' => 'assets/img/hero.webp', 'alt' => 'A "hero"', 'width' => 10, 'height' => 5]],
    ['type' => 'cards', 'title' => 'How', 'cards' => [['heading' => 'One', 'tone' => 'b', 'body' => 'b1', 'items' => ['x/', 'y.php'], 'note' => 'n1'],
     ['heading' => 'Two', 'tone' => 'evil"'], ['heading' => 'Three', 'tone' => 'c']], 'foot' => 'Foot'],
    ['type' => 'features', 'items' => [['icon' => 'code', 'title' => 'Just PHP', 'text' => 'Runs anywhere.']]],
    ['type' => 'cta', 'title' => 'Go', 'text' => 'Now', 'button' => ['label' => 'Start', 'href' => 'docs/overview.php'],
     'secondary' => ['label' => 'Bad', 'href' => ' JavaScript:alert(1)']],
    ['type' => 'cta', 'title' => 'Again', 'button' => ['label' => 'Ext', 'href' => 'https://example.com/a?b=1&c=2']],
    ['type' => '../../secret', 'title' => 'skip me'],
];

try {
    $t = TemplateEngine::forSite($site, $engineDir);
    $html = $t->render('sections/list.html.twig', ['sections' => $sections, 'root' => '../']);

    echo "markup\n";
    check('no Twig syntax left', !preg_match('/\{\{|\{%|\{#/', $html));
    check('hero: kicker and sub', str_contains($html, '<p class="ps-kicker">Acme</p>') && str_contains($html, 'ps-kicker-sub">tools<'));
    check('hero: one span per line, last accented', substr_count($html, '<span>Build it.</span>') === 1 && str_contains($html, '<span class="ps-accent">Own it.</span>'));
    check('hero: text escaped', str_contains($html, 'Fish &amp; &lt;chips&gt;'));
    check('hero: image gets the root prefix, alt escaped', str_contains($html, 'src="../assets/img/hero.webp" alt="A &quot;hero&quot;" width="10" height="5"'));
    check('hero: known icon drawn, unknown icon empty', substr_count($html, '<svg') >= 1 && str_contains($html, '<span class="ps-pill-icon"></span>'));
    check('cards: three cards, tones', substr_count($html, 'class="ps-card"') === 3 && str_contains($html, 'ps-tone-b') && str_contains($html, 'ps-tone-c'));
    check('cards: unknown tone falls back to a', !str_contains($html, 'evil') && substr_count($html, 'ps-tone-a"') === 1);
    check('cards: items and foot', str_contains($html, '<li>y.php</li>') && str_contains($html, 'ps-cards-foot">Foot<'));
    check('features: item', str_contains($html, '<strong>Just PHP</strong>Runs anywhere.'));
    check('cta: site-relative href prefixed', str_contains($html, 'href="../docs/overview.php"'));
    check('cta: javascript: href neutralised', str_contains($html, 'ps-btn--ghost" href="#"') && stripos($html, 'javascript') === false);
    check('cta: absolute URL kept (escaped)', str_contains($html, 'href="https://example.com/a?b=1&amp;c=2"'));
    check('unknown section type skipped', !str_contains($html, 'skip me'));

    echo "styles\n";
    check('one <style> block', substr_count($html, '<style>') === 1);
    check('shared palette included once', substr_count($html, '--ps-accent:') === 1);
    foreach (['hero', 'cards', 'features', 'cta'] as $type) {
        check("$type CSS included once", substr_count($html, "/* section: $type */") === 1);
    }
    $only = $t->render('sections/list.html.twig', ['sections' => [['type' => 'features', 'items' => []]]]);
    check('only used sections\' CSS', str_contains($only, '/* section: features */') && !str_contains($only, '/* section: hero */'));
    check('no sections: no output', trim($t->render('sections/list.html.twig', ['sections' => []])) === '');
    check('top-level page: no root prefix', str_contains($t->render('sections/list.html.twig', ['sections' => [$sections[3]]]), 'href="docs/overview.php"'));

    echo "site override\n";
    mkdir("$site/_templates/sections", 0755, true);
    file_put_contents("$site/_templates/sections/cta.html.twig", '<section class="site-cta">{{ s.title }}</section>');
    file_put_contents("$site/_templates/sections/cta.css", '/* site cta css */');
    $t = TemplateEngine::forSite($site, $engineDir);
    $html = $t->render('sections/list.html.twig', ['sections' => [$sections[3], $sections[2]]]);
    check('site section markup wins', str_contains($html, '<section class="site-cta">Go</section>') && !str_contains($html, 'class="ps-cta"'));
    check('site section CSS wins', str_contains($html, '/* site cta css */') && !str_contains($html, '/* section: cta */'));
    check('other sections still from the engine', str_contains($html, 'ps-feat-row'));

    /* ── E1: section types are discovered from the files present ── */
    echo "discovery\n";
    $fresh = static function (string $tag): string {
        $d = sys_get_temp_dir() . "/papyr-sec-$tag-" . bin2hex(random_bytes(4));
        mkdir("$d/_templates/sections", 0755, true);
        register_shutdown_function(fn() => rmTree($d));
        return $d;
    };

    /* The engine's four, byte for byte as before: the same data through the
       pre-E1 list.html.twig (its fixed `known` list, verbatim) as a site copy,
       and through the engine's discovering one with no site copy. */
    $legacy = $fresh('legacy');
    file_put_contents("$legacy/_templates/sections/list.html.twig", LEGACY_LIST);
    $before = TemplateEngine::forSite($legacy, $engineDir)->render('sections/list.html.twig', ['sections' => $sections, 'root' => '../']);
    $plain  = $fresh('plain');
    $after  = TemplateEngine::forSite($plain, $engineDir)->render('sections/list.html.twig', ['sections' => $sections, 'root' => '../']);
    /* E2 adds one attribute to each engine section's root; with it removed,
       nothing else may differ. The legacy list passes no `i`, so it must get
       no id at all — which is also how an older site copy behaves. */
    $stripIds = static fn(string $h): string => (string) preg_replace('/ id="ps-(hero|cards|features|cta)-\d+"/', '', $h);
    check("the engine's four render exactly as before, apart from E2's id", $before === $stripIds($after)
        && str_contains($after, 'class="ps-cta"'), strlen($before) . ' vs ' . strlen($stripIds($after)) . ' bytes');
    check('a caller that passes no `i` gets no id (older site copies)', !str_contains($before, 'id="ps-'));

    /* ── E2: sections know their position ── */
    echo "position\n";
    preg_match_all('/<section class="ps-[a-z]+[^"]*" id="(ps-[a-z]+-\d+)"/', $after, $ids);
    check('every engine section root carries an id', count($ids[1]) === 5, implode(',', $ids[1]));
    check('two cta bands get distinct ids', str_contains($after, 'class="ps-cta" id="ps-cta-3"')
        && str_contains($after, 'class="ps-cta" id="ps-cta-4"'));
    check('no id repeats on the page', count($ids[1]) === count(array_unique($ids[1])));
    check('the id is ps-{type}-{i}', $ids[1] === ['ps-hero-0', 'ps-cards-1', 'ps-features-2', 'ps-cta-3', 'ps-cta-4']);

    $pos = $fresh('pos');
    file_put_contents("$pos/_templates/sections/pos.html.twig",
        '<p>[{{ i }}/{{ n }}/{{ s.i|default("no-i-in-s") }}/{{ s.n|default("no-n-in-s") }}]</p>');
    $ph = TemplateEngine::forSite($pos, $engineDir)->render('sections/list.html.twig', ['sections' => [
        ['type' => 'pos'], ['type' => 'ghost'], ['type' => 'pos'], ['type' => 'cta', 'title' => 'x'],
    ]]);
    check('i and n reach a section as variables, not inside s',
        str_contains($ph, '<p>[0/4/no-i-in-s/no-n-in-s]</p>') && str_contains($ph, '<p>[2/4/no-i-in-s/no-n-in-s]</p>'));
    check('i counts the list as given, skipped types included', str_contains($ph, 'id="ps-cta-3"'));

    $d = $fresh('disc');
    file_put_contents("$d/_templates/sections/note.html.twig", '<aside class="site-note">{{ s.text }}</aside>');
    /* names that are not section types, each with a marker that must not appear */
    file_put_contents("$d/_templates/sections/Hero.html.twig", 'UPPER-CASE-FILE');
    file_put_contents("$d/_templates/sections/_hidden.html.twig", 'UNDERSCORE-FILE');
    file_put_contents("$d/_templates/sections/x.y.html.twig", 'DOTTED-FILE');
    $t = TemplateEngine::forSite($d, $engineDir);

    $types = Sections::discover(TemplateEngine::rootsFor($d, $engineDir));
    check('discover(): the site\'s type first, then the engine\'s four', $types === ['note', 'cards', 'cta', 'features', 'hero'],
        implode(',', $types));

    $html = $t->render('sections/list.html.twig', ['sections' => [
        ['type' => 'note', 'text' => 'Hi'],
        ['type' => 'cta', 'title' => 'Go'],
        ['type' => 'ghost', 'text' => 'GHOST-TYPE'],
        ['type' => '../x', 'text' => 'TRAVERSAL-TYPE'],
        ['type' => '../../_papyr/templates/sections/hero', 'text' => 'LONG-TRAVERSAL'],
        ['type' => 'Hero', 'headline' => 'CASED-TYPE'],
        ['type' => '_hidden'], ['type' => 'x.y'], ['type' => 'list'], ['type' => '_macros'], ['type' => ''],
        ['text' => 'NO-TYPE'],
    ]]);
    check('a site-only section renders with no site copy of list.html.twig',
        str_contains($html, '<aside class="site-note">Hi</aside>') && !is_file("$d/_templates/sections/list.html.twig"));
    check('…and one with no .css file leaves the <style> intact',
        substr_count($html, '<style>') === 1 && substr_count($html, '/* section: cta */') === 1);
    check('a type with no matching file is skipped', !str_contains($html, 'GHOST-TYPE'));
    check('"../x" and longer traversals are skipped', !str_contains($html, 'TRAVERSAL-TYPE') && !str_contains($html, 'LONG-TRAVERSAL'));
    check('"Hero" is not "hero"', !str_contains($html, 'CASED-TYPE') && !str_contains($html, 'UPPER-CASE-FILE')
        && substr_count($html, 'class="ps-hero') === 0);
    check('_-prefixed, dotted, `list` and empty names are not types',
        !str_contains($html, 'UNDERSCORE-FILE') && !str_contains($html, 'DOTTED-FILE') && !str_contains($html, 'NO-TYPE'));
    check('exactly the two real bands rendered', substr_count($html, 'site-note') === 1 && substr_count($html, 'class="ps-cta"') === 1);

    /* Page data cannot widen the allowlist: list.html.twig sets `known` from a
       function, so a context variable of the same name changes nothing. */
    $forged = $t->render('sections/list.html.twig', ['sections' => [['type' => 'ghost', 'text' => 'FORGED']], 'known' => ['ghost']]);
    check('a `known` variable in the context does not widen the list', trim($forged) === '');

    /* A site section added later shows up on the next engine — no cache to clear. */
    file_put_contents("$d/_templates/sections/later.html.twig", '<p>LATER</p>');
    check('a section added afterwards is found by the next engine',
        str_contains(TemplateEngine::forSite($d, $engineDir)->render('sections/list.html.twig', ['sections' => [['type' => 'later']]]), 'LATER'));
} catch (\Throwable $e) {
    check('no exception', false, $e->getMessage());
} finally {
    echo "\n$checks checks, $fails failed\n";
}
exit($fails > 0 ? 1 : 0);
