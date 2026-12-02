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
without. **That line is now present on this install** (authorised 2026-11-30), `map.php`
serves 7 claim nodes to a visitor, and the private one is absent from both surfaces.
`_config/sites.json` is git-ignored, so the line is local — see §7.

### Which page a topic belongs to

One file, one page, and the join is by name. The direction that can be answered is
**page → topic**: a page key is its path with `/` as `_` and no extension, so
`demo/report.php` → `demo_report` → `demo-report.json`. `lib.php` owns that rule
(`topicForPage`, `topicForPagePath`) and both plugins use it.

The reverse cannot be answered, and the first version of `research-map` tried anyway: it
turned every `-` in a topic back into `/` and fell back to the flat name. That reads a
topic exactly two ways, so a page that is **in a folder and has a `-` in its own file
name** matched neither and was dropped — cards on the page, nothing on the map, one line
in the error log. `demo-rnd-report` has four readings; the guess checked two of them.

That is not a hypothetical. `demo/rnd-report.php` is the obvious name for a page built
from the `rnd-report` starter, and it was the name this demo nearly used. The flagship
integration would have rendered nothing, in the one state that looks like a design
choice.

`research-map` now asks every page on the map for its own topic
(`pagesByTopic()`) and keeps the answers. No guess, every spelling resolves, and the
first page wins a tie so the graph does not depend on `Scanner`'s ordering.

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

**Update, MID-10 (2026-12-02).** E1 and E2 are done in the engine (§6), but they did not
remove the fork, because the `known` list was the smallest of its differences. What
changed:

- The copy's `known` line is now `{% set known = papyr_sections() %}` (`315b997`), so a
  new site section is just its files — no list to edit. Proven with no output change:
  `demo/` rebuilt before and after, all eight pages byte-identical.
- What keeps the fork: the `ps-slot` wrapper and its modifiers (tone, width, pad, align,
  flip, overlap), the scroll reveal (`_reveal.css`/`.js` and GSAP), and the `jsFor` map
  that shares one script between section types. It passes `i` (as before) but not `n`.
- **Per-type section scripts are deferred** — MID-10's item "E4" (emit `{type}.js` once
  per page for each used type). This site's `jsFor` maps `split` to `media.js`, because a
  `split` band can carry an embed facade too; one-script-per-type cannot express that,
  so a page with only `split` bands would lose its embed script. It is the wrong shape,
  and it will be designed together with moving the slot modifiers and `jsFor` script
  sharing into the engine. Its second step — moving section scripts that use a
  `window.__ps_*` "already ran" guard into `{type}.js` — has **nothing to migrate**: no
  section script on this site uses such a guard.

---

## 6. Engine changes — proposals, and what MID-10 made

Written as proposals, with the site-side workaround named so the trade is visible. The
MID-10 engine pass (branch `agent/mid-10-engine`) made E1, E2 and E9, and a `select`
field type; the rest are still proposals.

**Numbering.** MID-10's ticket numbered two of its items differently from this table. Its
"E4" was *section scripts once per page*, which is not a row here (this table's E4 is the
`data/research/` deny rule, untouched); it is recorded in §5 as deferred. Its "E7" was
*`select` and `repeat` field types*; this table's E7 is `Scanner::extractMeta()`, and
the nearest row is **E5** (`repeat`). `select` is added below as **E7s**, so no existing
number changes meaning; `repeat` stays E5, still a proposal.

| | Proposal | Status | Workaround in place |
|---|---|---|---|
| **E1** | `list.html.twig` discovers section types instead of `known = ['hero','cards','features','cta']` | **Done** `40a3b7f` — `papyr_sections()`; this site's copy uses it since `315b997` | — (the site copy remains for its other differences, §5) |
| **E2** | pass `loop.index0` to each included section (one line) | **Done** `d401dd8` — `i` and `n` beside `s`; engine sections get `id="ps-{type}-{i}"` | the site copy passes `i` |
| **E3** | `papyr_plugin('site-map', ['embed' => true])` — emit `<section>`, not `<main>`, and size to its container | Proposal | the `mindmap` starter omits its own `<main>` and the band's CSS un-fixes `#psm-stage`; works, but only that one starter may carry a live map |
| **E4** | `DenyRule` covers `data/research/` the way it covers `data/comments/` | Proposal | a hand-written `data/research/.htaccess`, plus a `.gitignore` un-ignore so it ships |
| **E5** | a `repeat`/group field type for Add Page | Proposal | repeating content is placeholder rows in the generated file, or lives in JSON behind a plugin |
| **E6** | one shared `assets/three/` | Proposal | `canvas.js` reuses an existing `window.THREE` rather than loading a second copy |
| **E7** | `Scanner::extractMeta()` captures a date and an excerpt | Proposal | post metadata lives in the post's JSON |
| **E7s** | a `select` field type for starters (MID-10 "E7 select") | **Done** `f2e5ac6` — validated `options`; `vars()` never passes an unlisted value; used by `showcase`'s `effect` | — |
| **E8** | let a plugin set an HTTP status before output (`papyr_status()`), so a missing blog post is a hard 404 | Proposal | soft 404: a band renders after `<head>` is already sent, so `http_response_code()` cannot take effect |
| **E9** | `TemplateEngine::siteDir()` wrote `_templates/.htaccess` denying `\.twig$` only. Widen it to `\.(twig\|php\|phtml\|json)$`, as `_papyr/plugins/.htaccess` already does for code | **Done** `35321d2` — `TemplateEngine::SITE_DENY`; an existing `.htaccess` is still never touched, so UPGRADING.md tells site owners to check theirs | the hand-written rule this site ships stays (identical pattern), plus its `.gitignore` un-ignore |

**E5 is the one that most limits how useful the starter library can be**, and it is worth
reading §1 again with that in mind before judging the catalogue as thin.

**E9 is the one with a security edge** (done in MID-10, `35321d2`: the engine now writes
the wide rule; what follows is why it was needed), and it only appeared once `_templates/`
held a script rather than only templates. `make-demo.php` writes pages. Under the engine's default
rule that file is reachable over HTTP, and the only thing stopping a request from running a
page writer is the `PHP_SAPI !== 'cli'` guard before any file is loaded or written. One
guard clause is not where that decision belongs, hence the hand-written rule — and hence
this proposal, because the next site to grow a script in `_templates/` will not know to
write one.

**`make-demo.php` stays in `_templates/`**, next to the starters it builds from, on two
layers rather than one (reviewed 2026-12-01). The guard is the script's
`if (PHP_SAPI !== 'cli') { exit("CLI only.\n"); }`, after the docblock and before the
first `require`, so nothing loads under a web request; `test.php` and `http-test.php`
carry the same guard ahead of any code that loads or fetches anything. The
deny rule is the layer that does not depend on reading the file: all three answer **403**
over HTTP, asserted in `http-test.php`. Moving the script outside the document root would
remove the second layer and leave the first, which is the weaker of the two.

---

## 7. What Chuck has to do by hand

1. ~~**To put research claims on the site map**, add the boot plugin to this site's
   entry in `_config/sites.json`.~~ **Done on this install** (authorised 2026-11-30,
   one-time exception to the rule that agents never touch `_config/`):

   ```json
   "sites": { "mid_awe": { "…": "…", "plugins": ["research-map"] } }
   ```

   **`_config/sites.json` is git-ignored**, so this line is local to this machine and
   is *not* on the branch. Any other deployment needs it added again by hand, and
   nothing in a clone will remind anyone — the map simply renders without claims, which
   is a valid state and so looks like a design choice rather than a missing line.
   `_templates/http-test.php` counts the claim nodes and fails when they are absent, so
   run it after deploying.

   Two places now carry the line where a clone *will* see it (authorised 2026-12-01):
   `_papyr/config/sites.json.example`, which is the only list of which plugins exist,
   and a new **"Boot plugins are opt-in"** section in `UPGRADING.md` with step 6 of the
   upgrade pointing at it. An upgrade never edits a site's `sites.json`, so a release
   that ships a boot plugin leaves it switched off — that is the part worth writing
   down. A name with no matching folder is skipped by `Plugins::boot()` with a line in
   the error log, so the example is harmless on a site that lacks the plugin.

2. **Delete the sample data files** before publishing: `data/blog/posts/example-first-post.json`,
   `data/shop/products.json`, `data/research/demo-report.json`. They exist so the
   plugins have something to render locally; each says so in its own title. All three
   are git-ignored, so a fresh clone starts with empty feeds rather than these.

3. **Under nginx**, add `data/research/` to the denied locations in `UPGRADING.md`
   alongside `_config/` and `data/comments/`, and `_plugins/` **and `_templates/`**
   alongside `_papyr/plugins/`. `.htaccess` files are Apache-only, and `_templates/`
   now holds three CLI scripts as well as the Twig sources — one of which writes pages.
   **Done** (authorised 2026-12-02). `UPGRADING.md`'s prose was corrected earlier to
   describe the wider `_templates/` rule; its `nginx` block now has the two `location`
   lines. `_plugins/` was already there. `_templates/` is a `^~` prefix with a nested
   deny, not a bare regex, so a site's own `\.php$` handler cannot win on order.
   Untested: no nginx here, so these lines have been read, not run.

4. **Nothing, to keep `demo/` off production** — but know why. The eight demo pages are
   written as drafts (`make-demo.php` default; `--publish` overrides), so they are
   absent from the nav sidebar and from a visitor's site map. A draft is *unlisted, not
   unreachable*: Apache still serves `demo/report.php` to anyone with the URL, because
   the marker only governs the surfaces Papyr builds from the manifest. What actually
   keeps the demo off a production box is that `/demo/` is git-ignored and only
   `make-demo.php` creates it — it cannot arrive by deploying. `--remove` takes it away
   and rescans, which matters because `Scanner` caches for `scan_ttl_seconds`.

   The cost is in §12: while `demo/report.php` is a draft the public map has no claim
   nodes, so the strongest HTTP check has nothing to count.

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

Three disagreements found and fixed while closing the HTTP gap, recorded because each was
a case of a comment or a doc describing an intention rather than the behaviour:

4. **`_plugins/blog/plugin.php` cited "proposal E10"** for the soft-404; this ADR calls
   it **E8**. There is no E10. The number was corrected and the claim narrowed — the
   file's header said an unknown slug "is a 404", which only the branch comment twenty
   lines down qualified as soft. `http-test.php` now asserts the 200 and the message, so
   the doc and the wire agree.
5. **§12 listed 8 of the 14 unit suites** and totalled 496 checks. Running all of them
   gave **776** then and **796** now, the difference being the draft section added to
   `_templates/test.php`. The missing six (`pages`, `panel`, `comments`, `mapcard`,
   `themes`, `hsl`) are engine suites this library does not touch, but a total that omits
   them is not a total.
6. **§7 item 1 told Chuck to add a line that is now added**, and said nothing about
   `_config/sites.json` being git-ignored — which is the part that matters for anyone
   deploying this anywhere else.
7. **`UPGRADING.md` described the `_templates/` deny rule as twig-only.** True of the
   rule the engine writes, false of the one this branch ships (E9), and the sentence sat
   under *Web server permissions* where somebody would act on it. Corrected to name all
   four extensions and to say that deleting the file gets the weaker rule back. Found
   while adding the boot-plugin note to the same file, not by looking for it.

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

**Unit level — no web server needed.** Two totals, because some checks read files that
are site-owned and git-ignored, so a clone never has them:

| Where | Run | Skipped | Failed |
|---|---|---|---|
| A fresh clone (`composer install` in `_papyr/`, nothing else) | 783 | 13 | 0 |
| This install (`_config/sites.json` and a `data/research/` topic present) | 796 | 0 | 0 |

The 13 that need local files, each printed as `SKIP` with the reason, exit code still 0:

- **`_templates/test.php`, 2 checks** — `make-demo.php --dry-run`, run both ways to pin the
  default publication state. They need **`_config/sites.json`** (or the legacy
  `_papyr/config/sites.json`): `make-demo.php` boots the engine, and `bootstrap.php`
  exits without one.
- **`_plugins/research/test.php`, 11 checks** — the whole boot-provider section, which reads
  the site's real `data/research/`. They need **at least one `data/research/*.json` topic
  file**; with none there is nothing to give the provider.

Everything else — all 12 engine suites (482 checks), the other 258 in `_templates/test.php`
and the other 43 in `_plugins/research/test.php` — builds its own scratch data and needs
neither.

```sh
php _templates/test.php                # 260 checks (258 + 2 SKIP on a fresh clone)
                                       #    — the 8 real starters, rendered
php _plugins/research/test.php         #  54 checks (43 + 11 SKIP on a fresh clone)
                                       #    — admin/visitor split; the boot provider
                                       #    against the real data/research/;
                                       #    topic <-> page mapping both ways
php _papyr/tests/sections-test.php     #  26 checks
php _papyr/tests/starters-test.php     #  64 checks
php _papyr/tests/addpage-test.php      #  23 checks
php _papyr/tests/templates-test.php    #  10 checks
php _papyr/tests/plugins-test.php      #  67 checks
php _papyr/tests/deny-test.php         #  23 checks
php _papyr/tests/pages-test.php        #  78 checks
php _papyr/tests/panel-test.php        #  57 checks
php _papyr/tests/comments-test.php     #  47 checks
php _papyr/tests/mapcard-test.php      #  28 checks
php _papyr/tests/themes-test.php       #  26 checks
php _papyr/tests/hsl-test.php          #  33 checks
```

The engine tests build scratch sites with invented starters, so they prove the engine
works and never read `_templates/`. `_templates/test.php` is the half that renders *these*
eight — twice each, once with only `title` and once with every field carrying PHP, script
and quote-breaking payloads — and it is where the "no PHP from a field" and "exactly one
`<main>`" rules are enforced rather than reviewed. It was mutation-checked: removing a type
from `list.html.twig`'s `known` list, or giving the live-map starter its own `<main>`, both
fail it.

Its last section is about drafts, and it is there because `http-test.php` cannot do the
job: that test asserts whichever publication state it is handed, so it would never notice
the default changing. So the default is pinned at the unit level — every starter rendered
with `draft` set lands the marker inside the 4 KB window `Scanner` reads *and* comes back
flagged from `Scanner` itself, one without it comes back unflagged, and
`make-demo.php --dry-run` is run twice to confirm which flag means which. Mutation-checked
by flipping that default: 1 fail, naming the state it found.

**Over HTTP — against the running install.** `140 checks, 0 failed` as `make-demo.php`
leaves things; `148 checks, 0 failed` with the demo published.

This install only. The HTTP pass needs Apache serving the site, a base URL (the site's
`url` in `_config/sites.json`, or `--base=`), and the `demo/` that `make-demo.php` writes —
which needs `sites.json` too. On a fresh clone `http-test.php` stops at *No site url in
_config/sites.json* and runs nothing, so it is in neither unit total above.

```sh
php _templates/make-demo.php           # writes demo/ — one page per starter, as drafts
php _templates/http-test.php           # 140 checks — fetches each one as a visitor

php _templates/make-demo.php --force --publish   # and the stronger pass:
php _templates/http-test.php           # 148 checks — adds the live map integration
```

The two runs are not interchangeable, and this is the one trade in the library worth
reading twice. `nav.php` drops drafts from the plugin context for a non-admin viewer, and
`research-map` parents its claim nodes to whichever page owns the topic — so while
`demo/report.php` is a draft it is not on a visitor's map, the topic is skipped, and the
public map carries **no claim nodes**. That is the correct privacy behaviour and it is
byte-identical to the plugin not being installed: drafting the demo fails exactly the same
three checks as deleting `"plugins": ["research-map"]` from `_config/sites.json`. So the
claim-node count is only evidence of a working provider in the published state.
`http-test.php` branches on the marker in the bytes it fetched, asserts the state it
found, and prints which one — including a note that the provider is unverified in the
drafted state, with the command to verify it.

`demo/` is git-ignored: generated output, rebuilt from `make-demo.php` in a second, and
not something to carry 200 KB of in a diff. `make-demo.php` calls
`Starters::vars()` then `PageWriter::create()` with the starter's own template — the same
two calls `_papyr/api/pages.php` makes, in the same order, with `draft` supplied by the
script because it is one of `Starters::RESERVED` and no field can reach it.

What the HTTP pass covers that no unit test could:

- a page in a **sub-folder** boots at all — `_base.html.twig` walks up from `__DIR__`
  looking for `nav.php`, which was plausible and had never once run
- **`root` resolves one level up**, so generation-time markup works at any depth; and
  request-time plugin markup uses an absolute `basePath` instead, which is a different
  mechanism and had to be accepted as equally correct
- **a boot plugin listed in `_config/sites.json` actually boots** — asserted by counting
  `claim:` nodes in `map.php`, because zero nodes is also what a *broken* provider looks
  like (published runs only; see above)
- **what the draft marker is and is not** — a drafted page is absent from the nav and
  carries no map nodes, and is still answered `200` to anyone with the URL. Both
  directions are asserted, because "the demo is unlisted" is worth nothing if the same
  test would not notice it being listed
- **what an anonymous visitor receives**, which is the only audience the privacy claims
  are about and the one a CLI test cannot impersonate: `EMBARGOED` appears in neither the
  report page nor the map, no `ps-st-private` badge is emitted, and every
  `data/research/*.json` answers 403
- **the library's own source is not downloadable** — `.twig`, `.php` and `.json` under
  `_templates/`, and the plugins' code — while the band kit's CSS and JS still are

Mutation-checked, four ways, each reverted afterwards: removing `"plugins":
["research-map"]` from `_config/sites.json` (3 fail), making the private claim public
(2 fail), reverting `_templates/.htaccess` to the engine's twig-only rule (3 fail), and
breaking nested-path topic resolution in `lib.php` (5 fail).

### Still not verified

- **The research → map provider, in the state the library ships in.** The drafted demo
  is the resting state and it cannot see the provider work; only the `--publish` run
  can. Both were run and both are green, but a single command does not cover both.

- **The Add Page form itself.** `make-demo.php` drives the same renderer and writer
  `pages.php` drives, but not the HTTP form in front of them, nor its admin + CSRF +
  same-origin gate. Driving that needs the admin password, which exists on disk only as
  a bcrypt hash. So a green run means "these starters produce correct pages", not
  "Add Page works".
- **No browser has rendered any of this.** Every check is on the bytes on the wire.
  Layout at phone width, whether the Vanta background actually paints, whether the 3D
  map is legible, and whether the click-to-load facade swaps in its iframe are all
  unverified — they need a human or a headless browser looking at pixels.
- **`data/blog/` and `data/shop/` are web-served** (200), unlike `data/research/` (403).
  That is deliberate today: neither plugin filters anything by viewer, so every byte in
  those files is already on the rendered page. It becomes a hole the moment either format
  grows a draft or private flag. `http-test.php` asserts the filter-free state, so the
  check starts failing exactly when the deny rule becomes necessary.

---

## 13. Explicitly NOT in this ADR

- Any change under `_papyr/` as part of this ADR's own work. §6 was written as proposals;
  the ones since made (E1, E2, E7s, E9) were made by MID-10 under its own authorisation.
- Audiomack and Bandcamp embeds (Q4 — needs real links to test against).
- Any checkout, cart, price or inventory logic (Q5).
- Model loading on map nodes — that is ADR-003's `model` key.
- A second live mind-map band on one page (E3).
