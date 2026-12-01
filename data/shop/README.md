# data/shop/

`products.json` is read at request time by `_plugins/shop/`, which a page opts
into with a `feed` band (`{type: 'feed', plugin: 'shop'}` — the **Merch shop
(link-out)** starter does this). Add a product by editing this one file; no
page is rebuilt and no agent is involved.

Every card links **out** to the storefront that actually sells the item. There
is no checkout here and no cart: Gumroad's overlay checkout is a script from
their CDN, and `TEMPLATES.md` rule 10 forbids new CDN dependencies outright.
That collision was put to Chuck rather than decided by an agent, and the answer
was the link-out grid (ADR-004 Q5). It is also the honest version — tax,
shipping, inventory and payment all stay on the storefront's domain, and this
page stays a static file that cannot leak a cart.

```json
{
  "products": [
    {
      "title": "Night Signal tee",
      "href": "https://yourstore.gumroad.com/l/night-signal",
      "text": "Heavy cotton, screen printed.",
      "price": "$28",
      "badge": "new",
      "cta": "Buy on Gumroad",
      "image": { "src": "assets/img/tee.webp", "alt": "The tee" },
      "sold_out": false,
      "order": 10
    }
  ]
}
```

A bare array of products is accepted too. Only `title` and `href` are required.
An explicit `order` sorts first; anything without one keeps the file's order.
Off-site links get `target="_blank" rel="noopener noreferrer"`; a
`javascript:`-style link becomes `#`, the same rule the Twig `m.href()` macro
applies.

The grid is the `links` section's markup, so a merch grid and a
further-reading grid are the same object with one set of CSS.

`_plugins/shop/plugin.php` is the authority on this format. The rows currently
in `products.json` are samples — **replace or delete them before you publish.**
