# ADR-004 — Template Library: Sections, Starters and Request-Time Plugins

**Status:** Accepted, implemented on `agent/mid-9-templates`. · **Date:** 2026-11-30 · **Ticket:** MID-9
**Author intent captured by:** design conversation with Chuck (MiD-AwE); the seven decisions in §9 are his answers.
**Builds on:** ADR-001 (drop-in foundation, nav spine, theming), ADR-002 (sessions, config, plugin context, page writes).
**Numbering note:** ADR-003 is already spoken for — ADR-002 §9 and `CLAUDE.md` reserve it for GLB `model` loading and the media upload endpoint. This is ADR-004.

> Read `CLAUDE.md` first, then `TEMPLATES.md` for the how-to. Nothing here overrides the
> Core Philosophy. Where this ADR and `CLAUDE.md` disagree, `CLAUDE.md` wins and this
> file is wrong — flag it.
>
> **Nothing under `_papyr/` was changed.** Eight engine changes are listed in §6 as
> proposals only; every one of them has a site-side workaround that is in place today.

---

## 0. One-paragraph summary

MID-9 asked for useful page templates — merch shop, blog, text plus embedded media, R&D
progress reporting, research presentation — plus recommendations for section templates
that give varied layouts without looking wrong, and for putting GSAP, Three.js, Vanta and
the 3D mind map to work. The finding that shaped everything else is that **the list
splits across Papyr's two rendering times, and not where it looks**: a starter's Twig
runs once, when Add Page writes the file, and `starter.json` fields are flat scalars with
no repeating groups, so a blog index, a product grid and a claim list cannot be starters
at all. They have to read their data per request. The library is therefore **three
layers**: a section kit (the layout vocabulary), starters (assemblies of it), and three
request-time plugins. Versatility comes from **modifiers on a small kit**, not from more
section types. And the integration worth building for its own sake is R&D reporting,
because `MapTree::attach()` already carries a four-state research vocabulary that, until
now, nothing produced.

**The rule that governs this ADR: one block vocabulary, two renderers.** Twig at
generation time, PHP at request time, reading the same CSS files.

---

## 1. The fork everything hangs off

| | Twig **generation time** (a *starter*) | PHP **request time** (a *plugin*) |
|---|---|---|
| Runs | once, when Add Page creates the file | on every page view |
| Output | a frozen `.php` page you can hand-edit | live; reads data each load |
| Good for | article, release, research presentation, landing, docs | blog index, merch grid, claim list — anything that grows |
| Lives in | `_templates/starters/{name}/` | `_plugins/{name}/` |
| Can an author add items without an agent? | **no** — fields are flat scalars | **yes** — drop a JSON file in |

`Starters::FIELD_TYPES` is `text`, `textarea`, `html`, `url`: four single values. There is
no repeating field type, so a "merch shop" starter would be six hard-coded
`product1_title`, `product1_href`… slots, and a blog index starter would freeze the post
list at the moment of creation. Two further facts point the same way:

- `Scanner::extractMeta()` captures title, draft, mtime and size — **no date, excerpt or
  topic**. A feed built from the Scanner could only ever show a title and a file mtime.
- `DESIGN-json-driven-blog.md` had already reached the same conclusion from the other
  direction, as a JSON index read per request.

---

## 2. Build order

Chuck chose (Q2): foundation → R&D report → research/media → mindmap → showcase → blog →
merch. R&D reporting went first because it is the only template that uses something
**only Papyr has** (§4); merch went last because the honest version is a link-out grid
(§9, Q5) and therefore the least interesting thing in the list. A `release` starter was
built first of all, on its own, purely as proof the Add Page pipeline worked end to end
before anything was stacked on it — it is the worked example already written up in
`TEMPLATES.md` §3.4.

---

## 3. Layer by layer

### 3.1 Sections — modifiers, not more types

The instinct when you want varied layouts is to add section types. That is the trap: 30
types is 30 things to maintain, and it still only makes 30 looks.

Instead every section takes the same six modifier keys, resolved to classes defined once
in `_templates/sections/_base.css`:

| Key | Values | What it changes |
|---|---|---|
| `tone` | `ink` · `band` · `alt` · `accent` · `bare` | the band's background **and** its matching ink |
| `width` | `prose` (44rem) · `content` (1240px) · `wide` (1600px) · `full` | the inner measure |
| `pad` | `none` · `tight` · `normal` · `loose` | vertical rhythm |
| `align` | `start` · `center` | text alignment within the band |
| `flip` | true | reverse any two-column section |
| `overlap` | true | pull the band up over the one above |

Fifteen section types across those modifiers is on the order of **two thousand distinct,
pre-tested bands**, and none of them can look wrong, because of one structural decision:

> **A section never decides whether it is light or dark.** Raw colours are named
> `--ps-c-*`. The role names section CSS actually reads — `--ps-ink`, `--ps-text`,
> `--ps-band-bg`, `--ps-band-ink` … — are remapped by each tone class onto a different
> pair of raw colours. Ink-on-background contrast is therefore never a judgement call
> made at the call site, and it cannot be got wrong by a new section either.

The same mechanism is what lets the engine's four existing sections (`hero`, `cards`,
`features`, `cta`) take tones **without their CSS being edited**: the slot redefines the
variables they already read.

Three details carry most of the visual payoff:

- **`overlap`** — one key, and a stack of bands stops looking like a stack of bands.
- **Sticky media columns** in `split` — pure CSS, no scroll listener; `align-self: start`
  is what actually makes `position: sticky` work inside a grid.
- **Automatic tone alternation** — an author who sets nothing still gets correct rhythm.
  `list.html.twig` alternates `band`/`alt` across the light bands and defaults `hero`,
  `cta`, `canvas` and `mindmap` to `ink`.

### 3.2 Starters

Eight, in `_templates/starters/`: `release`, `rnd-report`, `research`, `media-post`,
`mindmap`, `showcase`, `blog-index`, `shop`. `TEMPLATES.md` §3.6 lists what each is for.

### 3.3 Plugins

Four, in `_plugins/`: `blog`, `shop`, `research` (render) and `research-map` (boot).
There have to be two research plugins because `Plugins::render()` returns early for any
plugin already run at boot — a single plugin cannot both register a provider and render a
band. `_plugins/_lib/bands.php` is shared by all of them.

**The convergence.** `DESIGN-json-driven-blog.md`'s `content: [{type, text}]` blocks and
the section catalogue were the same idea twice. Rather than maintain two block systems
with two sets of CSS, the plugins emit the **same `ps-*` markup** the Twig sections emit
and read their CSS out of the **same `_templates/sections/*.css` files** at request time.
One vocabulary, two renderers. Restyling the blog is the same job as restyling any band.

---

## 4. The integration built for its own sake

`MapTree::attach()` accepts provider nodes carrying `{status}`, with `STATUS_COLORS`
fixed at **proven / caution / disproven / open** and deliberately never re-themed
(ADR-002 §6.6). That is a research-claim vocabulary already sitting in the engine — and
before this ticket, **nothing produced it**.

`data/research/{topic}.json` is now the producer. One file renders as status-coloured
cards on its report page *and* as live nodes on `map.php`, in the same four colours, read
through one validated reader (`_plugins/research/lib.php`). Neither renderer decides a
colour, so the card and the node cannot disagree. `visibility: private` claims are
dropped **server-side** twice over — by the reader for the page, and by `attach()` for
the map — so unproven or embargoed work can live in the same file as published work.
`data/research/` carries its own deny rule, because that protection means nothing if the
JSON itself is fetchable.

The map half needs one line in `_config/sites.json` (`"plugins": ["research-map"]`),
which `TEMPLATES.md` rule 2 forbids an agent from writing. The integration was therefore
built additive: until that line exists the report page still works and only the map goes
without. See §7.

---

## 5. Site-owned `list.html.twig`

`_papyr/templates/sections/list.html.twig` renders only the four types in its hard-coded
`known` list, so a site section needs a site copy of that file — `TEMPLATES.md` §4.3
already said so. This site now has one. It differs in three ways: the `known` list, a
`ps-slot` wrapper carrying the modifier classes, and passing each section its index `i`
so two bands of the same type cannot collide on a DOM id.

**The cost, stated plainly:** an engine change to `list.html.twig` will not reach this
site until the copy is updated by hand. Proposals E1 and E2 below would remove the need
for the fork entirely.

---

## 6. Engine changes — proposals only

None of these were made. Each has a site-side workaround already in place; the workaround
is named so the trade is visible.

| | Proposal | Workaround in place |
|---|---|---|
| **E1** | `list.html.twig` discovers section types instead of `known = ['hero','cards','features','cta']` | site copy of `list.html.twig` (§5) |
| **E2** | pass `loop.index0` to each included section (one line) | the site copy does it |
| **E3** | `papyr_plugin('site-map', ['embed' => true])` — emit `<section>`, not `<main>`, and size to its container | the `mindmap` starter omits its own `<main>` and the band's CSS un-fixes `#psm-stage`; works, but only that one starter may carry a live map |
| **E4** | `DenyRule` covers `data/research/` the way it covers `data/comments/` | a hand-written `data/research/.htaccess`, plus a `.gitignore` un-ignore so it ships |
| **E5** | a `repeat`/group field type for Add Page | repeating content is placeholder rows in the generated file, or lives in JSON behind a plugin |
| **E6** | one shared `assets/three/` | `canvas.js` reuses an existing `window.THREE` rather than loading a second copy |
| **E7** | `Scanner::extractMeta()` captures a date and an excerpt | post metadata lives in the post's JSON |
| **E8** | let a plugin set an HTTP status before output (`papyr_status()`), so a missing blog post is a hard 404 | soft 404: a band renders after `<head>` is already sent, so `http_response_code()` cannot take effect |

**E5 is the one that most limits how useful the starter library can be**, and it is worth
reading §1 again with that in mind before judging the catalogue as thin.

---

## 7. What Chuck has to do by hand

1. **To put research claims on the site map**, add the boot plugin to this site's entry in
   `_config/sites.json` — agents never touch that folder:

   ```json
   "sites": { "mid_awe": { "…": "…", "plugins": ["research-map"] } }
   ```

2. **Delete the three sample data files** before publishing: `data/blog/posts/example-first-post.json`,
   `data/shop/products.json`, `data/research/example-report.json`. They exist so the
   plugins have something to render locally; each says so in its own title.

3. **Under nginx**, add `data/research/` to the denied locations in `UPGRADING.md`
   alongside `_config/` and `data/comments/`, and `_plugins/` alongside
   `_papyr/plugins/`. `.htaccess` files are Apache-only.

---

## 8. Security decisions worth keeping

- **An author never pastes an `<iframe>`.** `m.href()` guards URL *schemes* but not
  *hosts*, and `PageWriter` neutralises `<?` but not `<iframe>` — so a free-text embed
  field would be arbitrary third-party HTML on the page. Instead the author gives a
  provider name and an id, both checked against a fixed allowlist, and the player URL is
  built by the macro (`_embed.html.twig`) or its PHP twin (`_lib/bands.php`). `media.js`
  re-checks the host before inserting anything.
- **Nothing third-party loads until a click.** A YouTube iframe pulls well over a
  megabyte before anyone presses play. The facade is local markup with a poster image you
  host; with JS off it degrades to a plain link.
- **A plugin name is never taken from input.** The `feed` section writes a literal
  `papyr_plugin('blog'|'shop'|'research')` per branch. This matters more than it looks:
  `PageWriter` escapes `<?` but **not quotes**, so interpolating a field into a PHP call
  would be a code-injection hole its `<?`-count check would not catch. No options cross
  the seam either — a plugin works out its own scope from the page it renders on.
- **A post's `palette` is scoped to the post's own element, never `:root`**, so a data
  file cannot restyle the nav or the theme panel. Each component value is validated as a
  number or a percentage.
- **Private research is dropped, not hidden** — see §4.

---

## 9. The seven decisions (answered 2026-11-30)

| | Question | Answer |
|---|---|---|
| Q1 | Create `_templates/` and work on a branch? | Yes — `agent/mid-9-templates`, no merge, no push, nothing under `_papyr/` |
| Q2 | Build order | Chuck's order (§2) |
| Q3 | How central is Vanta? | Decoration — one opt-in starter, backgrounds only, never behind body copy |
| Q4 | Embed providers for the first cut | YouTube and SoundCloud. Audiomack and Bandcamp need real links to test against — Bandcamp album ids are not visible in the page URL |
| Q5 | Merch | Link-out grid. Gumroad's overlay checkout is a CDN script, which `TEMPLATES.md` rule 10 forbids outright — the only real collision with an existing rule, so it was not decided by an agent |
| Q6 | May a starter template contain a fixed `papyr_plugin()` call? | Yes — fixed `papyr_plugin()` / `papyr_comments()` allowed; `TEMPLATES.md` rule 5 tightened to say what it actually means (§10) |
| Q7 | Where does this get documented? | Decided after reading: this ADR for the decisions, `TEMPLATES.md` for the how-to, a pointer in `CLAUDE.md` (§10) |

---

## 10. Keeping the docs in agreement

`TEMPLATES.md` was untracked when this ticket started; it is now committed, and three
things in it changed:

1. **Rule 5 said "No PHP from fields, ever"** and then, in a way that read as a blanket
   ban, "A starter template may contain the fixed PHP it inherits from
   `_base.html.twig`, nothing more." `PageWriter`'s actual check is a `<?` **count**
   against the same template rendered with every field empty, which a literal in the
   template passes — and §5 of the same document already listed `papyr_plugin('name')` as
   a safe call for hand-made pages. Per Q6 the rule now says what it enforces: fixed
   engine calls written into the template are allowed; nothing from a field ever is; and
   a band that emits PHP must be **unconditional** in the starter, or the two counts
   differ and the page is refused.
2. **New §4.4–§4.6** — the modifier system, the section catalogue, and the plugin recipe.
3. **§2 rule 13** — `width: 100vw` overflows by 220px because `nav.php` sets
   `body { margin-left: 220px }`. Full-bleed bands use `width: 100%`.

`CLAUDE.md` gains a short "Template library" entry under *Existing Files* pointing here.

---

## 11. Philosophy check

- **Drop-in, no build step.** No Node, no bundler, no new CDN dependency. GSAP, Three.js
  and Vanta are the copies already vendored in `assets/`.
- **Plugins read and present; only the engine writes.** No plugin here writes to disk.
- **Degrades to plain PHP.** Every generated page starts `<?php`, renders without the
  engine, and every band is finished-looking before any JavaScript runs: the `canvas`
  band's real background is a CSS gradient, `reveal` only hides a band after GSAP has
  arrived, and the embed facade is local markup.
- **Site-owned, upgrade-safe.** Everything added lives in `_templates/`, `_plugins/` and
  `data/`. `_papyr/` is untouched.

---

## 12. Acceptance checks

Run from the site root; all green on `agent/mid-9-templates`.

```sh
php _templates/test.php                # 240 checks — the 8 real starters, rendered
php _plugins/research/test.php         #  43 checks — admin/visitor split; the boot
                                       #    provider against the real data/research/
php _papyr/tests/sections-test.php     #  26 checks
php _papyr/tests/starters-test.php     #  64 checks
php _papyr/tests/addpage-test.php      #  23 checks
php _papyr/tests/templates-test.php    #  10 checks
php _papyr/tests/plugins-test.php      #  67 checks
php _papyr/tests/deny-test.php         #  23 checks
```

The engine tests build scratch sites with invented starters, so they prove the engine
works and never read `_templates/`. `_templates/test.php` is the half that renders *these*
eight — twice each, once with only `title` and once with every field carrying PHP, script
and quote-breaking payloads — and it is where the "no PHP from a field" and "exactly one
`<main>`" rules are enforced rather than reviewed. It was mutation-checked: removing a type
from `list.html.twig`'s `known` list, or giving the live-map starter its own `<main>`, both
fail it.

### Not yet verified

- **No page from these starters has been served over HTTP.** Doing that means creating
  pages in the live site root, which needs Chuck's go-ahead. The request-time half
  (`blog`, `shop`, `research` output; the click-to-load facade; phone-width layout) is
  therefore covered by unit-level rendering and the research reader's tests, not by a
  real request.
- **`research-map` has never run on the live site.** It is boot-mode, and
  `_config/sites.json` has no `"plugins"` key, so `map.php` currently carries no claim
  nodes — confirmed by fetching it (0 `claim:` nodes, and no private text). That is the
  correct inert state, not a fault; see §7 for the one line that turns it on.

---

## 13. Explicitly NOT in this ADR

- Any change under `_papyr/`. §6 is proposals.
- Audiomack and Bandcamp embeds (Q4 — needs real links to test against).
- Any checkout, cart, price or inventory logic (Q5).
- Model loading on map nodes — that is ADR-003's `model` key.
- A second live mind-map band on one page (E3).
