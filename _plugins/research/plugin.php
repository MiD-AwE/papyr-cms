<?php
declare(strict_types=1);

/*
 * research — site plugin (ADR-004 §4). Status-coloured research claims, read
 * at request time from data/research/{topic}.json.
 *
 * A page opts in through the `feed` section:
 *     {type: 'feed', plugin: 'research'}
 * which writes a fixed  <?php papyr_plugin('research'); ?>  into the page.
 *
 * ── The integration this exists for ─────────────────────────────────────────
 * MapTree::attach() already accepts provider nodes carrying {status}, with
 * STATUS_COLORS fixed at proven / caution / disproven / open and deliberately
 * never re-themed (ADR-002 §6.6). That is a research-claim vocabulary already
 * in the engine — and before this, nothing produced it. This plugin and its
 * boot-mode twin in _plugins/research-map/ are the producer: one data file
 * renders as the cards below AND as live nodes on map.php, in the same four
 * colours, from the same validated reader (./lib.php). The card and the node
 * cannot disagree, because neither decides anything.
 *
 * `visibility: private` claims are dropped server-side for anyone who is not
 * signed in as admin — here by lib.php, and on the map by attach() itself. So
 * unproven or embargoed work can sit in the same file as published work.
 *
 * ── Which file a page reads ─────────────────────────────────────────────────
 * Its own: page key with "_" turned back into "-" (docs/decay.php →
 * data/research/docs-decay.json). No option crosses the plugin seam, which is
 * deliberate — an option taken from an Add Page field would have to be
 * interpolated into the PHP that PageWriter emits, and PageWriter neutralises
 * "<?" but does not escape quotes. If the page has no file of its own and
 * there is exactly one topic in data/research/, that one is shown; with
 * several, an admin gets a list of them and a visitor gets nothing.
 *
 * Runs in the loader's isolated scope with $p, $options and $plugin.
 * Read-only: nothing here writes to disk.
 */

use function Papyr\Site\Bands\css;
use function Papyr\Site\Bands\empty_state;
use function Papyr\Site\Bands\h;
use function Papyr\Site\Bands\href;
use function Papyr\Site\Research\read;
use function Papyr\Site\Research\topicForPage;
use function Papyr\Site\Research\topics;

if (!isset($p) || !$p instanceof \Papyr\Core\Context) { http_response_code(404); return; }

require_once __DIR__ . '/../_lib/bands.php';
require_once __DIR__ . '/lib.php';

$base  = $p->site['basePath'];
$admin = $p->isAdmin();

css(['feed', 'status']);

$topic = topicForPage((string) ($p->page['key'] ?? ''));
$data  = $topic !== '' ? read($topic, $admin) : null;

if ($data === null) {
    $all = topics();
    if (count($all) === 1) {
        $data = read($all[0], $admin);
    } elseif ($all !== [] && $admin) {
        echo '<p class="ps-feed-empty">No data/research/', h($topic !== '' ? $topic : '…'),
             '.json for this page. <span class="ps-feed-hint">Topics that do exist: ', h(implode(', ', $all)),
             '. Name the file after this page: its page key with “_” as “-”.</span></p>', "\n";
        return;
    }
}

if ($data === null) {
    empty_state(
        'No claims published yet.',
        'Add data/research/' . ($topic !== '' ? $topic : '{page-key}') . '.json — _plugins/research/lib.php documents the shape. '
            . 'Add "research-map" to "plugins" in _config/sites.json and the same claims appear on map.php.',
        $admin
    );
    return;
}

$states = ['proven', 'caution', 'disproven', 'open'];

/* The topic's own label and date. The `feed` band above supplies the page's
   heading, so this is the data file identifying itself underneath it — and it
   is the same string that labels the topic's group node on map.php. */
echo '<p class="ps-rs-head">';
echo '<span class="ps-rs-when"><span class="ps-rs-topic">', h($data['topic']), '</span>';
if ($data['updated'] !== '') { echo ' · updated ', h($data['updated']); }
echo '</span>';
if ($data['intro'] !== '') { echo '<span class="ps-rs-intro">', h($data['intro']), '</span>'; }
echo "</p>\n";

echo '<ul class="ps-st-legend">', "\n";
foreach ($states as $st) {
    echo '  <li><span class="ps-st-dot ps-st-dot--', $st, '"></span>', $st, "</li>\n";
}
echo "</ul>\n";

echo '<ul class="ps-st-grid">', "\n";
foreach ($data['claims'] as $c) {
    echo '  <li class="ps-st-card ps-st-card--', $c['status'], '">', "\n";
    echo '    <p class="ps-st-head"><span class="ps-st-dot"></span><span class="ps-st-state">', $c['status'], '</span>';
    if ($c['private']) { echo '<span class="ps-st-private">internal</span>'; }
    echo "</p>\n";
    echo '    <h3 class="ps-st-claim">', h($c['claim']), "</h3>\n";
    if ($c['note'] !== '') {
        echo '    <p class="ps-st-note">', h($c['note']), "</p>\n";
    }
    if ($c['updated'] !== '' || $c['evidence']['label'] !== '') {
        echo '    <p class="ps-st-foot">';
        if ($c['updated'] !== '') { echo '<span class="ps-st-when">', h($c['updated']), '</span>'; }
        if ($c['evidence']['label'] !== '') {
            echo '<a class="ps-link" href="', href($c['evidence']['href'], $base), '">', h($c['evidence']['label']), '</a>';
        }
        echo "</p>\n";
    }
    echo "  </li>\n";
}
echo "</ul>\n";
