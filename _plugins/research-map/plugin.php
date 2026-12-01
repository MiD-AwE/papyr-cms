<?php
declare(strict_types=1);

/*
 * research-map — site plugin, BOOT mode (ADR-004 §4).
 *
 * Registers a `map.nodes` provider so the claims in data/research/ appear on
 * the 3D site map, each hanging off the page it belongs to and coloured by its
 * state. The cards on the page come from _plugins/research/; both read the
 * same validated file through _plugins/research/lib.php, so a claim's state,
 * colour and visibility are decided once and the card and the node cannot
 * disagree.
 *
 * ── This one has to be switched on by hand ──────────────────────────────────
 * A boot plugin runs during nav.php's boot, which only happens for the names a
 * site lists in _config/sites.json. TEMPLATES.md rule 2 says never to touch
 * _config/, so that line was deliberately left for Chuck:
 *
 *     "sites": { "mid_awe": { …, "plugins": ["research-map"] } }
 *
 * Until it is added, everything else still works: the report page renders its
 * claims, and only the map stays without them. That is why the integration was
 * built this way round — additive, never a prerequisite.
 *
 * ── The node shape ──────────────────────────────────────────────────────────
 * Per topic file data/research/{topic}.json:
 *   · one group node, id "research:{topic}", parented to the page the topic is
 *     named after ({topic}.json → {topic-with-slashes}.php). If that page is
 *     not on the map the whole topic is skipped and said so in the log, rather
 *     than MapTree dropping each claim one at a time.
 *   · one node per claim, id "claim:{topic}:{id}", parented to the group — or
 *     to a sibling claim when the claim names a `parent`, which MapTree
 *     supports in any order.
 * `status` carries the colour; MapTree maps it through STATUS_COLORS and never
 * re-themes it, so a claim is the same colour here as on its report page.
 * Private claims are dropped twice over: by lib.php when the viewer is not
 * admin, and by MapTree::attach() itself.
 *
 * Boot entries must not print — anything they echo is discarded and logged.
 * Read-only: nothing here writes to disk.
 */

require_once __DIR__ . '/../research/lib.php';

use Papyr\Core\Context;
use function Papyr\Site\Research\read;
use function Papyr\Site\Research\topics;

if (!isset($p) || !$p instanceof Context) { return; }

$p->provide('map.nodes', static function (Context $ctx): array {
    $admin = $ctx->isAdmin();
    $pages = array_keys($ctx->tree['pages'] ?? []);
    $nodes = [];

    foreach (topics() as $topic) {
        $data = read($topic, $admin);
        if ($data === null) {
            continue;
        }
        /* a topic file is named after its page: "docs-decay" → "docs/decay.php".
           Only the last "-" group is a file name, so a flat "report" topic
           becomes "report.php". */
        $page = str_replace('-', '/', $topic) . '.php';
        if (!in_array($page, $pages, true)) {
            $page = $topic . '.php';
        }
        if (!in_array($page, $pages, true)) {
            \error_log("[PapyrCMS] research-map: topic '{$topic}' skipped — neither "
                . str_replace('-', '/', $topic) . '.php nor ' . $topic . '.php is on the map.');
            continue;
        }

        $group = 'research:' . $topic;
        $nodes[] = [
            'id'     => $group,
            'parent' => $page,
            'text'   => $data['topic'],
            'status' => 'open',
            'link'   => $page,
        ];
        $ids = [];
        foreach ($data['claims'] as $c) {
            $ids['claim:' . $topic . ':' . $c['id']] = true;
        }
        foreach ($data['claims'] as $c) {
            $parent = 'claim:' . $topic . ':' . $c['parent'];
            $nodes[] = [
                'id'         => 'claim:' . $topic . ':' . $c['id'],
                'parent'     => $c['parent'] !== '' && isset($ids[$parent]) ? $parent : $group,
                'text'       => $c['claim'],
                'status'     => $c['status'],
                'visibility' => $c['private'] ? 'private' : 'public',
                'link'       => $page,
            ];
        }
    }
    return $nodes;
});
