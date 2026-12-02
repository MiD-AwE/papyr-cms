<?php
declare(strict_types=1);

/*
 * shop — site plugin (ADR-004 §3, Q5). A product grid read at request time.
 *
 * A page opts in through the `feed` section:
 *     {type: 'feed', plugin: 'shop'}
 * which writes a fixed  <?php papyr_plugin('shop'); ?>  into the page.
 *
 * ── Link-out, not checkout ──────────────────────────────────────────────────
 * Every card links to the storefront that actually sells the item (Gumroad,
 * Printify, Bandcamp, anywhere). Gumroad's overlay checkout is a script from
 * their CDN and TEMPLATES.md rule 10 forbids new CDN dependencies outright;
 * this was the one place the ticket's wish list collided with an existing
 * rule, so it went to Chuck rather than being decided here, and the answer was
 * the link-out grid. It is also the honest version: tax, shipping, inventory
 * and payment all stay on the storefront's own domain, and this page stays a
 * static file that cannot leak a cart.
 *
 * ── Data: data/shop/products.json ───────────────────────────────────────────
 *   {
 *     "products": [
 *       { "title": "Night Signal tee",
 *         "href":  "https://yourstore.gumroad.com/l/night-signal",
 *         "text":  "Heavy cotton, screen printed.",
 *         "price": "$28",
 *         "badge": "new",                       optional
 *         "cta":   "Buy on Gumroad",            optional, defaults to "View"
 *         "image": {"src": "assets/img/tee.webp", "alt": "The tee"},
 *         "sold_out": true,                     optional
 *         "order": 10 }                         optional sort key
 *     ]
 *   }
 * A bare array of products is accepted too. Add a product by editing this one
 * file; no page is rebuilt and no agent is involved.
 *
 * The grid is the `links` section's markup, so a merch grid and a
 * further-reading grid are the same object with one set of CSS.
 *
 * Runs in the loader's isolated scope with $p, $options and $plugin.
 * Read-only: nothing here writes to disk.
 */

use function Papyr\Site\Bands\css;
use function Papyr\Site\Bands\empty_state;
use function Papyr\Site\Bands\h;
use function Papyr\Site\Bands\href;
use function Papyr\Site\Bands\isExternal;
use function Papyr\Site\Bands\readJson;

if (!isset($p) || !$p instanceof \Papyr\Core\Context) { http_response_code(404); return; }

require_once __DIR__ . '/../_lib/bands.php';

$base  = $p->site['basePath'];
$admin = $p->isAdmin();

css(['feed', 'links']);

$data = readJson('shop/products.json');
$rows = [];
if (is_array($data)) {
    $rows = is_array($data['products'] ?? null) ? $data['products'] : $data;
}

$items = [];
foreach (is_array($rows) ? $rows : [] as $row) {
    if (is_array($row) && is_string($row['title'] ?? null) && trim($row['title']) !== '' && is_string($row['href'] ?? null)) {
        $items[] = $row;
    }
}
/* an explicit `order` wins; everything without one keeps the file's order */
usort($items, static fn (array $a, array $b): int
    => ((int) ($a['order'] ?? PHP_INT_MAX)) <=> ((int) ($b['order'] ?? PHP_INT_MAX)));

if ($items === []) {
    empty_state(
        'Nothing in the shop yet.',
        'Add data/shop/products.json — _plugins/shop/plugin.php documents the shape.',
        $admin
    );
    return;
}

echo '<ul class="ps-lk-grid ps-shop-grid">', "\n";
foreach ($items as $item) {
    $out     = isExternal($item['href']);
    $soldOut = ($item['sold_out'] ?? false) === true;
    echo '  <li class="ps-lk-card">', "\n";
    echo '    <a class="ps-lk-a', $soldOut ? ' is-sold-out' : '', '" href="', href($item['href'], $base), '"',
         $out ? ' target="_blank" rel="noopener noreferrer"' : '', '>', "\n";
    if (is_string($item['image']['src'] ?? null) && $item['image']['src'] !== '') {
        echo '      <span class="ps-lk-shot"><img src="', href($item['image']['src'], $base),
             '" alt="', h($item['image']['alt'] ?? ''), '" loading="lazy" decoding="async" /></span>', "\n";
    }
    echo '      <span class="ps-lk-body">', "\n";
    if ($soldOut) {
        echo '        <span class="ps-lk-badge is-quiet">sold out</span>', "\n";
    } elseif (is_string($item['badge'] ?? null) && $item['badge'] !== '') {
        echo '        <span class="ps-lk-badge">', h($item['badge']), '</span>', "\n";
    }
    echo '        <span class="ps-lk-t">', h($item['title']), '</span>', "\n";
    if (is_string($item['text'] ?? null) && $item['text'] !== '') {
        echo '        <span class="ps-lk-x">', h($item['text']), '</span>', "\n";
    }
    echo '        <span class="ps-lk-foot">';
    if (is_string($item['price'] ?? null) && $item['price'] !== '') {
        echo '<span class="ps-lk-meta">', h($item['price']), '</span>';
    }
    $cta = $soldOut
        ? 'Sold out'
        : (is_string($item['cta'] ?? null) && trim($item['cta']) !== '' ? $item['cta'] : 'View');
    echo '<span class="ps-lk-cta">', h($cta), '</span>';
    echo "</span>\n";
    echo "      </span>\n    </a>\n  </li>\n";
}
echo "</ul>\n";
