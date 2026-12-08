# TEMPLATES.md — building pages and templates for PapyrCMS

This guide is for an AI agent (or a person) making **website updates** and
**new page templates** on a PapyrCMS site. Read it in full before you change
anything. `CLAUDE.md` covers the whole engine; this file covers only the
template and page work, and says exactly where your files go.

Everything here was checked against the engine on `master`
(ADR-002 Phase E2, November 2026).

---

## 1. First, decide what kind of job this is

| The ticket asks for… | You make… | Where it goes |
|---|---|---|
| A new **kind of page** Chuck can pick in Admin → Add Page | a **starter** | `_templates/starters/{name}/` |
| A new **reusable band** (hero, quote, gallery…) for starters | a **section** | `_templates/sections/{type}.html.twig` + `{type}.css` |
| A page showing a **list that grows** (posts, products, claims) | a **plugin** | `_plugins/{name}/` — see §4.6 |
| A change to an **existing page**, or one hand-made page | an edit to a **page file** | the `.php` file itself, e.g. `about.php`, `docs/overview.php` |

Before building any of them, read §3.6: eight starters and fifteen section
types already exist, and the usual right answer is one of those plus an edit
to the generated file.

`_templates/` is at the **site root**, next to `_papyr/`. It is site-owned:
it survives engine upgrades, and a file there wins over the engine file of
the same name. Create the folder if it does not exist; the engine adds its
own `.htaccess` the first time it sees it.

If the ticket is none of these (an engine feature, a fix in `_papyr/`), stop
and say so in the ticket. Do not guess.

---

## 2. Hard rules

These are not style preferences. Breaking one breaks the site or its security.

1. **Never edit anything under `_papyr/` for site work.** That folder is the
   engine; it is replaced on upgrade and your change would vanish. Put site
   starters and sections in `_templates/`. Change the engine only when the
   ticket explicitly says "engine change".
2. **Never touch:** `_config/` (site config and secrets), `data/comments/`,
   `data/invites/`, `nav.php` (the site spine; Chuck writes it by hand) unless
   the ticket names that file, or Chuck says so on the ticket in that run.
   Rule still stands — one one-off exception has been granted so far, logged in
   ADR-004 §7: adding `"plugins": ["research-map"]` to this site's entry. Ask;
   do not infer a standing permission from that precedent.
   **`.htaccess` is the exception to the exception:** a *deny* rule that makes
   something unreachable is yours to add or widen without asking, because the
   failure mode of getting it wrong is a 403 rather than an exposure. Loosening
   one is not — that needs the ticket to say so. `_templates/.htaccess` was
   widened from `.twig` to `.twig|.php|.phtml|.json` under this rule, since
   `make-demo.php` lives there and writes pages. The engine now writes that
   wide rule itself for a new `_templates/` (ADR-004 E9).
3. **`_papyr/templates/sites/*` is legacy.** Those templates are not used by
   Add Page. Do not copy from them or add to them.
4. **A page file must begin with the bytes `<?php`.** Nothing before it, not
   even a blank line or a BOM. Any output before the boot block breaks the
   session (admin login, comments).
5. **No PHP from fields, ever — but fixed engine calls in the template are
   fine.** This rule used to read as a blanket ban on PHP in starters; it is
   not, and ADR-004 §10 (Q6) settled the wording. What `PageWriter::create()`
   actually enforces: it turns `<?` in **any field** into `&lt;?`, then renders
   the template a second time with every field empty and refuses the page if
   the real render holds **more `<?` than that baseline**. So:
   - A `<?php papyr_plugin('blog'); ?>` or `<?php papyr_comments('x'); ?>`
     written literally into a template passes, because it is in both counts.
     `_base.html.twig` already ships `papyr_nav()` this way.
   - A band that emits PHP must be **unconditional** in the starter, and any
     key that selects which PHP it emits must be a **literal** there. Put it
     behind `{% if some_field %}` and the two counts differ: page refused.
   - **Never interpolate a field into PHP.** `PageWriter` escapes `<?` but not
     quotes, so `papyr_plugin('{{ name }}')` would be a code-injection hole
     that its `<?`-count check cannot catch. The `feed` section writes one
     literal call per branch for exactly this reason.
   Do not try to work around the `<?` check itself.
6. **Escape by default.** Twig escapes `{{ value }}` for you. Use `|raw` only
   on a field whose type is `html`, and only like the engine starters do:
   `{{ (body_content|default('') ?: '<p>…</p>')|raw }}`.
7. **Links and images the author types go through the `href` macro**:
   `{{ m.href(link, root) }}`. It keeps full URLs, turns `javascript:` and
   other schemes into `#`, and prefixes site-relative paths with `root` so
   the page works in any folder and on any base path. **Never hardcode a
   path prefix** like `/papyr-cms/` or a domain.
8. **Colours come from theme tokens only**, always with a literal fallback so
   the page still renders without the engine:
   `color: var(--accent, #2bb8d6);`. Never write a bare colour that the theme
   panel cannot change. See the token list in §8.
9. **Do not invent new `--something-h/-s/-l` triplets** unless the ticket asks.
   The panel will show sliders for them, but only the keys in
   `ThemeStore::KEYS` are saved, so the colour would reset on reload.
10. **No build step, no Node, no new CDN dependencies.** Plain PHP, HTML, CSS
    and a little vanilla JS. GSAP is already vendored in `assets/gsap/`;
    reference it as `{{ root }}assets/gsap/gsap.min.js`.
11. **Generated output is plain PHP/HTML.** Twig runs once, when the page is
    created. Nothing you write may need Twig at request time.
12. **Work on a branch, never on `master`.** Do not merge, do not push to
    `master`, do not deploy. Chuck reviews and merges.
13. **A full-bleed band uses `width: 100%`, never `100vw`.** `nav.php` sets
    `body { margin-left: 220px }` on desktop, so `100vw` overflows by exactly
    220 px and gives the page a horizontal scrollbar. Below 640 px the sidebar
    becomes a 42 px hamburger pinned at `top: 10px; left: 10px`; the first band
    on a page has to clear it (`sections/_base.css` does this for every band
    rendered through `list.html.twig`).
14. **Asset paths use `root`, never `$_papyrBasePath`.** In a template, a
    site asset is `{{ root }}assets/…` (or `m.href()` for a typed link), so the
    generated page works at any folder depth with no engine at request time.
    `$_papyrBasePath` is a deprecated global (removed in 0.3) that only exists
    when `nav.php` has booted. In a hand-made page, the same rule is a plain
    relative path: `about.php` loads `assets/gsap/gsap.min.js`.

---

## 3. Recipe: a new starter

A starter is a folder with exactly two files:

```
_templates/starters/{name}/
├── starter.json      ← label, description, the fields Add Page shows
└── page.html.twig    ← extends starters/_base.html.twig
```

### 3.1 Naming rules (the engine refuses anything else)

- Folder name: lowercase letters, digits, hyphens, 1–40 chars: `^[a-z0-9-]{1,40}$`.
  A folder starting with `_` or `.` is skipped.
- Field `name`: `^[a-z][a-z0-9_]{0,39}$`, unique within the starter.
- Field `type`: one of `text`, `textarea`, `html`, `url`, `select` (default `text`).
- A `select` field needs `"options"`: a non-empty list of unique strings, 1–80
  characters each. Its `default`, if given, must be one of them; without one,
  the first option is the default. Add Page shows a `<select>`, but the server
  is the gate: a submitted value that is not exactly an option becomes the
  default, so the template only ever sees a listed value. Example:
  `{ "name": "effect", "type": "select", "options": ["waves", "fog"], "default": "waves" }`.
- A field named **`title` is required**: it becomes the `<title>` and the nav label.
- Reserved, never use as a field name: `root`, `draft`, `starter`, `theme`, `sections`.
- Optional per field: `label`, `required` (true/false), `help`, `default`.
- Also offer `meta_description` (textarea); `_base.html.twig` writes it into `<head>`.

A starter that breaks a rule is **skipped and logged** to the PHP error log
("Starter 'x' (site) refused: …"). A broken site starter does **not** fall
back to the engine starter of the same name.

### 3.2 What the template receives

- every field from `starter.json` (empty fields get their `default`)
- `root`: the relative prefix back to the site root (`""` at top level,
  `"../"` one folder down). Use it through `m.href()`.
- `draft`: true/false. `_base.html.twig` writes the draft marker for you.

### 3.3 Template shape

- `{% extends 'starters/_base.html.twig' %}`: it supplies the `<?php` boot
  block, `<head>`, the draft marker and `papyr_nav()`. Do not write your own
  page shell, and do not override `_base.html.twig` in `_templates/`.
- Fill two blocks: `content` (the markup, inside one `<main>`) and `style`
  (one `<style>` element).
- Pick a **class prefix** no other starter uses (`pa-` article, `pd-` docs,
  `pb-` blank, `ps-` sections are taken) and prefix every class with it.
- Import the macros if you need links, images or icons:
  `{% import 'sections/_macros.html.twig' as m %}`.
- Guard optional fields: `{% if summary|default('') %}…{% endif %}`.

### 3.4 Worked example: `release`

This exact starter was rendered and served while writing this guide.

`_templates/starters/release/starter.json`

```json
{
    "label": "Release",
    "description": "A single release: cover art, a short summary, notes and one listen/buy link.",
    "fields": [
        { "name": "title", "label": "Release title", "type": "text", "required": true },
        { "name": "meta_description", "label": "Meta description", "type": "textarea" },
        { "name": "kicker", "label": "Kicker", "type": "text", "help": "Small line above the title, e.g. the artist name." },
        { "name": "cover_image", "label": "Cover image", "type": "url", "help": "Site-relative (assets/img/…) or a full URL." },
        { "name": "cover_alt", "label": "Cover description", "type": "text" },
        { "name": "summary", "label": "Summary", "type": "textarea" },
        { "name": "body_content", "label": "Notes", "type": "html", "help": "HTML. Written into the page as-is." },
        { "name": "link_label", "label": "Button label", "type": "text", "default": "Listen" },
        { "name": "link_href", "label": "Button link", "type": "url" }
    ]
}
```

`_templates/starters/release/page.html.twig`

```twig
{#- Starter: release (site-owned). Class prefix: pr- -#}
{% extends 'starters/_base.html.twig' %}
{% import 'sections/_macros.html.twig' as m %}
{% block content %}
<main class="pr-page">
  <div class="pr-grid">
{% if cover_image|default('') %}
    <figure class="pr-cover">
      <img src="{{ m.href(cover_image, root) }}" alt="{{ cover_alt|default('') }}" loading="eager" decoding="async" />
    </figure>
{% endif %}
    <header class="pr-head">
{% if kicker|default('') %}
      <p class="pr-kicker">{{ kicker }}</p>
{% endif %}
      <h1>{{ title }}</h1>
{% if summary|default('') %}
      <p class="pr-summary">{{ summary }}</p>
{% endif %}
{% if link_href|default('') %}
      <p><a class="pr-btn" href="{{ m.href(link_href, root) }}">{{ link_label|default('Listen') }} {{ m.icon('arrow', 16) }}</a></p>
{% endif %}
    </header>
  </div>
  <div class="pr-body">
{{ (body_content|default('') ?: '<p>Notes about this release.</p>')|raw }}
  </div>
</main>
{% endblock %}
{% block style %}
<style>
  .pr-page { font-family: system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif; max-width: 960px; margin: 0 auto; padding: clamp(2rem, 5vw, 4rem) 1.25rem 4rem; color: var(--text, #e8edf2); }
  .pr-grid { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1.2fr); gap: clamp(1.5rem, 4vw, 3rem); align-items: center; }
  .pr-grid:has(> :only-child) { grid-template-columns: 1fr; }
  .pr-cover { margin: 0; }
  .pr-cover img { width: 100%; height: auto; border-radius: 6px; border: 1px solid var(--border-bright, rgba(120,150,170,.3)); }
  .pr-kicker { color: var(--accent2, #e0672a); text-transform: uppercase; letter-spacing: .2em; font-size: .75rem; margin: 0 0 .5rem; }
  .pr-head h1 { color: var(--accent, #2bb8d6); font-size: clamp(2rem, 5vw, 3rem); line-height: 1.05; margin: 0 0 1rem; }
  .pr-summary { color: var(--text-dim, #9fb0bd); line-height: 1.6; margin: 0 0 1.4rem; }
  .pr-btn { display: inline-flex; gap: .5rem; align-items: center; padding: .6rem 1.1rem; border-radius: 4px; background: var(--accent, #2bb8d6); color: var(--bg-deep, #0a0e14); text-decoration: none; font-weight: 700; }
  .pr-body { margin-top: 2.5rem; line-height: 1.75; border-top: 1px solid var(--border, rgba(120,150,170,.22)); padding-top: 2rem; }
  .pr-body a { color: var(--accent, #2bb8d6); }
  @media (max-width: 720px) { .pr-grid { grid-template-columns: 1fr; } }
</style>
{% endblock %}
```

### 3.5 A starter built from sections

To reuse the landing page's bands, build a `sections` list and include
`sections/list.html.twig`, exactly like `_papyr/templates/starters/landing/page.html.twig`:

```twig
{% block content %}
{%- set sections = [
  {type: 'hero', kicker: kicker|default(''), headline: headline|default('') ?: title, lede: lede|default('')},
  {type: 'cta', title: cta_title|default('') ?: 'Ready when you are',
   button: {label: cta_label|default('') ?: 'Get started', href: cta_href|default('') ?: '#'}},
] -%}
<main class="ps-page">
{% include 'sections/list.html.twig' with {sections: sections, root: root} only %}
</main>
{% endblock %}
```

`list.html.twig` writes the sections' CSS itself, so this starter needs no
`style` block. Read each section's header comment (`s: {…}`) in
`_templates/sections/` (site) and `_papyr/templates/sections/` (engine) for the
keys each one accepts.

### 3.6 What already exists — pick before you build

Eight starters ship in `_templates/starters/`. Check whether one of them, or
one of them plus an edit to the generated file, already does the job.

| Starter | For | Notes |
|---|---|---|
| `release` | one record, film, build — cover, summary, notes, one link | hand-styled, no sections; the simplest shape |
| `media-post` | a post built around one video or track | click-to-load player; nothing loads until a click |
| `research` | a finished piece of research, read top to bottom | frozen when written; claims are editable rows in the file |
| `rnd-report` | a progress report whose claims keep changing | **live** — reads `data/research/{page}.json` each view |
| `blog-index` | the blog: feed *and* post viewer in one page | **live** — reads `data/blog/` |
| `shop` | merch, as a link-out grid | **live** — reads `data/shop/products.json` |
| `showcase` | a landing page with motion | the only starter that loads Three.js and GSAP |
| `mindmap` | a framed page whose body is the live 3D site map | the only starter with no `<main>` of its own — the plugin supplies it |

Plus the engine's four: `article`, `blank`, `docs`, `landing`.

**Live vs frozen is the choice that matters.** A starter's Twig runs *once*, at
Add Page, and `starter.json` fields are single values — there is no repeating
field type. So anything that is a **list that grows** (posts, products, claims)
cannot be a starter: it reads its data per request through a plugin. See §4.6
and ADR-004 §1.

---

## 4. Recipe: a new section type

1. Write `_templates/sections/{type}.html.twig`. Start it with a comment that
   states its data contract, then read only from `s`:

   ```twig
   {#
     Section: quote (site-owned).
     s: { text, cite? }
   #}
   <section class="ps-quote">
     <blockquote class="ps-quote-inner">
       <p>{{ s.text|default('') }}</p>
   {% if s.cite|default('') %}
       <cite>{{ s.cite }}</cite>
   {% endif %}
     </blockquote>
   </section>
   ```

2. Write `_templates/sections/{type}.css`. Use the shared section palette
   from `sections/_base.css` (`--ps-accent`, `--ps-ink`, `--ps-text`,
   `--ps-dim`, `--ps-accent-deep`, `--ps-band-bg`, `--ps-band-ink`,
   `--ps-band-text`, `--ps-display`, `--ps-mono`…). Prefix classes `ps-{type}`.

   ```css
   /* section: quote */
   .ps-quote { background: var(--ps-band-bg); padding: clamp(2rem, 5vw, 4rem) clamp(1.25rem, 5vw, 4rem); }
   .ps-quote-inner { max-width: 760px; margin: 0 auto; border-left: 4px solid var(--ps-accent-deep); padding-left: 1.4rem; color: var(--ps-band-ink); font-family: var(--ps-display); font-size: clamp(1.2rem, 2.4vw, 1.6rem); line-height: 1.4; }
   .ps-quote-inner cite { display: block; margin-top: .8rem; font-size: .9rem; color: var(--ps-band-text); font-style: normal; }
   ```

3. **Drop the files in — there is no step 3.** `list.html.twig` discovers
   section types from the files present (`papyr_sections()`, ADR-004 E1):
   a `{type}.html.twig` in `_templates/sections/` is a section type as soon
   as it exists. The name must match `^[a-z0-9-]{1,40}$`; files starting with
   `_` are partials, not types. Do **not** copy `list.html.twig` to add a
   type — that was the old recipe, and a copy stops receiving engine changes.

   Each section also receives `i` (its 0-based position) and `n` (how many
   bands the list holds) beside `s`. Use `i` for any element id
   (`id="ps-{type}-{{ i }}"`), and test `i is defined` first.

4. Use links, images and icons only through `m.href()` and `m.icon()`
   (`{% import 'sections/_macros.html.twig' as m %}`). Icon names available:
   `drop-in`, `database`, `database-check`, `code`, `lock`, `gear`, `pencil`,
   `branches`, `check`, `arrow`. An unknown name renders nothing.

To restyle an engine section for this site only, copy that one file
(`hero.html.twig` or `hero.css`) into `_templates/sections/` and edit the copy.

**This site has its own `list.html.twig`** (ADR-004 §5), for the `ps-slot`
wrapper and its modifiers, the scroll reveal and the shared section scripts —
not for registering types: its `known` line calls `papyr_sections()` too, so
step 3 holds here as well. It passes `i` but not `n`. Section scripts
(`{type}.js`) are still wired by hand in its `jsFor` map; there is no
automatic per-type script yet (ADR-004 §6, E4, deferred).

### 4.4 Modifiers — where the variety actually comes from

Do not reach for a new section type to get a different look. Every section
takes the same six keys, resolved to classes defined once in
`_templates/sections/_base.css`:

| Key | Values | What it changes |
|---|---|---|
| `tone` | `ink` · `soft` · `band` · `alt` · `accent` · `bare` | background **and** its matching ink (`soft`: a dark band one step lighter than `ink`, for reading under a dark hero) |
| `width` | `prose` (44rem) · `content` (1240px) · `wide` (1600px) · `full` | the inner measure |
| `pad` | `none` · `tight` · `normal` · `loose` | vertical rhythm |
| `align` | `start` · `center` | text alignment in the band |
| `flip` | `true` | reverse any two-column section |
| `overlap` | `true` | pull the band up over the one above |
| `reveal` | `true` | fade/rise on scroll (adds the GSAP tags once per page) |
| `id` | a string | the band's DOM id; defaults to `ps-b{index}` |

Set none of them and you still get a correct page: `list.html.twig` alternates
`band`/`alt` down the light bands and gives `hero`, `cta`, `canvas` and
`mindmap` the dark tone.

**The rule that makes tones safe:** a section never decides whether it is light
or dark. Raw colours are `--ps-c-*`; the role names your CSS reads
(`--ps-ink`, `--ps-text`, `--ps-band-ink`, …) are remapped by each tone class
onto a different pair. So **write section CSS against the role names, never
against a `--ps-c-*` or a literal**, and your band is correct in all five
tones for free. The ones to use inside a section:

| | |
|---|---|
| `--ps-on` | body ink on this band |
| `--ps-on-dim` | secondary ink |
| `--ps-on-accent` | the accent that reads on this band |
| `--ps-on-line` | rules and borders |
| `--ps-on-card` | a panel sitting on this band |
| `--ps-ink` | the band's own background (use as *text* on an accent fill) |
| `--ps-st-proven` / `-caution` / `-disproven` / `-open` | the four research states; **never re-theme these** |

Two-column sections put their grid in `.ps-two` so `flip` works without the
section knowing about it. Put the band's content in `.ps-in` so `width` works.

### 4.5 The section catalogue

Engine (`_papyr/templates/sections/`): `hero` · `cards` · `features` · `cta`.

Site (`_templates/sections/`) — read each file's header comment for its `s: {…}`
contract:

| Type | For |
|---|---|
| `banner` | a thin strip: label, one line, at most one link |
| `prose` | body copy at a readable measure (the workhorse) |
| `split` | copy beside media; `flip`, `sticky`, image **or** embed |
| `quote` | one pull quote, optionally attributed |
| `gallery` | an image grid; no JS, each tile links to the full-size file |
| `media` | one or more click-to-load players |
| `stats` | a row of figures |
| `steps` | a numbered sequence — `row` for a process, `column` for a timeline |
| `status` | research claims in the four map states |
| `log` | dated entries: a progress log, a changelog |
| `links` | cards that go somewhere else (merch, downloads, further reading) |
| `table` | a comparison table that restacks into labelled rows on a phone |
| `canvas` | a Vanta WebGL background behind a scrim — the only Three.js band |
| `mindmap` | the 3D site map, live in the band or as a card linking to it |
| `feed` | hands off to a request-time plugin — see §4.6 |

**Embeds.** Never accept a pasted `<iframe>`. `m.href()` guards URL *schemes*
but not *hosts*, and `PageWriter` strips `<?` but not `<iframe>` — a free-text
embed field is arbitrary third-party HTML on the page. Take a provider name and
an id and run them through `sections/_embed.html.twig`, which allowlists
**youtube** and **soundcloud** and builds the URL itself. Nothing third-party
loads until a visitor clicks.

**Section JavaScript.** Ship it as `{type}.js` beside `{type}.css` and add the
type to `jsFor` in `list.html.twig`; it is then emitted once per page however
many of those bands there are. Guard it on a `window.__ps*` flag so a second
copy is inert.

**Three.js budget.** `assets/vanta/three.min.js` is ~615 KB, and there is a
second copy inside the `site-map` plugin — both claim `window.THREE`. A page is
allowed **one** WebGL instance: `canvas.js` reuses an already-loaded `THREE`
and initialises only the first `canvas` band, leaving any other on its CSS
gradient. Do not add a third copy, and do not animate for a visitor who asked
for reduced motion.

### 4.6 Recipe: a request-time plugin

Reach for this when the page shows a **list that grows**. A starter cannot:
its Twig runs once and its fields are single values.

```
_plugins/{name}/
├── plugin.json     {name, version, requires: {papyr}, entry, description}
└── plugin.php      runs in the loader's scope with $p, $options, $plugin
```

1. Start the entry with the guard every plugin here has, so a direct HTTP
   request to the file cannot run it:
   `if (!isset($p) || !$p instanceof \Papyr\Core\Context) { http_response_code(404); return; }`
2. `require_once __DIR__ . '/../_lib/bands.php'` for the shared helpers:
   `h()`, `href()`, `slug()`, `readJson()`, `readJsonDir()`, `css()`, `js()`,
   `block()`, `embed()`, `empty_state()`.
3. **Emit the `ps-*` markup the Twig sections emit**, and pull the CSS with
   `css(['log', 'links'])` — it reads the very same
   `_templates/sections/*.css` files, site copy first. One block vocabulary,
   two renderers; do not start a second design system.
4. Declare no functions in `plugin.php` — the loader may include it twice in
   one request. Put shared code in `_lib/`.
5. Never write to disk. Plugins read and present (ADR-002 §6.4).
6. Give it an empty state through `empty_state($visible, $adminHint, $admin)`:
   a visitor is never told which file is missing, an admin never has to guess.
7. Add the plugin's name as a **literal branch** in
   `sections/feed.html.twig` — read rule 5 before you do.

A plugin that registers a provider (`map.nodes`) instead of rendering is a
**boot** plugin, and only runs for names listed under `"plugins"` in
`_config/sites.json`. Agents do not edit that file (rule 2): build the plugin,
then say in your hand-back note exactly which line Chuck needs to add. A plugin
cannot do both — `Plugins::render()` returns early for anything already booted.

Two things about boot plugins that cost real time to find:

- **Build it additive.** Until the line exists, the plugin does nothing — so
  make "does nothing" a valid state rather than a broken one. `research-map` is
  the worked example: without the line the report page still renders its claims
  and only the map goes without them.
- **Its inert state is indistinguishable from a bug.** `map.php` answers 200
  with no claim nodes either way. So assert the *count*, not the status —
  `http-test.php` fails when the node count is zero, which is the only thing
  that tells the two apart.

And if your plugin joins data to pages by name, resolve it **page → data**,
never the reverse. A page key is its path with `/` as `_`, so the join is
one-way by construction: `demo/report.php` → `demo-report`. Going backwards
means guessing which `-` used to be a `/`, and `demo-rnd-report` has four
readings. `research-map` guessed for exactly one day; see ADR-004 §4.

---

## 5. Recipe: editing or adding a hand-made page

Content pages are ordinary `.php` files at the site root and in its folders.
The folder structure is the navigation.

**Every page keeps this skeleton** (from `_papyr/templates/starters/_base.html.twig`):

```php
<?php declare(strict_types=1);
/* Boot the Papyr spine before any output (session, roles, theme); the nav renders after <body>.
   Guarded: without nav.php or _papyr/ this page still renders as plain PHP. */
define('PAPYR_DEFER_NAV', true);
for ($_d = __DIR__; !file_exists($_d . '/nav.php') && dirname($_d) !== $_d; $_d = dirname($_d));
if (file_exists($_d . '/nav.php')) { require_once $_d . '/nav.php'; }
unset($_d);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>Page title</title>
  <meta name="description" content="…" />
</head>
<body>
<!-- papyr:draft -->
<?php if (function_exists('papyr_nav')) { papyr_nav(); } ?>
<main class="xx-page">
  …
</main>
<style> … </style>
</body>
</html>
```

- **Keep `<title>` in the first 4 KB** of the file. The scanner reads only
  that much to find the page title and the draft marker.
- **New pages you write by hand start as drafts**: keep
  `<!-- papyr:draft -->` right after `<body>`. Chuck publishes from the site
  map.

### Drafts: unlisted, not unreachable

A draft is dropped from the nav sidebar, from a visitor's 3D map, and from the
plugin context a non-admin viewer gets. It is **still served**: Apache answers
`200` to anyone with the URL, because the marker only governs the surfaces
Papyr builds from the manifest. Never use a draft to keep something private —
that is what `data/research/`'s deny rule and `"visibility": "private"` are
for, and those drop the bytes rather than hide the link.

Two further consequences, both of which have already cost a debugging session:

- The marker must be inside the **first 4 KB**, where `Scanner` reads. A
  starter whose `<head>` grows past that publishes itself silently.
  `_templates/test.php` asserts the marker lands in the window *and* that
  `Scanner` reports it, for all eight starters.
- A plugin that parents nodes to a page sees drafts only for an admin. So
  drafting a report page removes its claims from the public map while leaving
  the cards on the page — correct, and indistinguishable from a broken
  provider. `research-map` logs the skip; `http-test.php` names the state.
- Pages you write by hand are not `cms_managed`, so Papyr will not trash
  them. That is expected.
- Safe engine calls, each a no-op when the engine is missing:
  `papyr_nav()`, `papyr_comments('thread-id')`, `papyr_plugin('name')`.
- Links between pages are relative (`docs/overview.php`, `../about.php`).
  Never a hardcoded prefix or domain.
- **Saved page colours** live in `data/themes/{pageKey}.json`, where the page
  key is the path with `/` turned into `_` and no `.php`
  (`docs/intro.php` → `docs_intro.json`). Do not edit or create these unless the
  ticket says to; Chuck sets colours with the theme panel.
- **Moving or renaming a page** changes its URL and its page key (its saved
  colours stop applying). Do it only when the ticket asks, and list both
  effects in your note.
- Pages are hand-editable on purpose. Change only what the ticket asks for,
  and keep the page's existing classes and style block unless asked.

---

## 6. Check your work before handing back

Run every step. Report the output in your hand-back note.

**1. Install the engine's dependencies once** (from the site root):

```sh
(cd _papyr && composer install --no-interaction)
```

**2. Lint every PHP file you changed:**

```sh
php -l path/to/page.php
```

**3. For a starter, render it with the preview script.** Save this as
`/tmp/papyr-preview.php`. Keep it outside the site: it must never be
web-reachable. It renders the starter the way Add Page would, writes the
result under `/tmp/papyr-preview/`, and checks that it begins with `<?php`,
holds no Twig, adds no PHP from fields and passes `php -l`.

```php
<?php
declare(strict_types=1);
/*
 * Render a starter to a scratch file without touching the site.
 * Usage: php papyr-preview.php <siteRoot> <starter> <relPath> [fields.json]
 * Prints the output path; exits 1 on any problem.
 */
[$_, $siteRoot, $name, $relPath] = $argv + [null, null, null, null];
$fieldsFile = $argv[4] ?? null;
if (!$siteRoot || !$name || !$relPath) { fwrite(STDERR, "usage: php papyr-preview.php <siteRoot> <starter> <relPath> [fields.json]\n"); exit(1); }
$siteRoot = realpath($siteRoot) ?: exit("no such site root\n");
require "$siteRoot/_papyr/vendor/autoload.php";

$starters = new Papyr\Core\Starters($siteRoot, "$siteRoot/_papyr");
$starter  = $starters->get($name);
if ($starter === null) { fwrite(STDERR, "starter '$name' not found or refused (see the PHP error log)\n"); exit(1); }

$fields = $fieldsFile ? json_decode((string) file_get_contents($fieldsFile), true, 512, JSON_THROW_ON_ERROR) : [];
$fields += ['title' => 'Preview'];
try {
    $vars = $starters->vars($name, $fields);
} catch (InvalidArgumentException $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
}
foreach ($vars as $k => $v) { $vars[$k] = str_replace('<?', '&lt;?', $v); }   // as PageWriter::create does
$vars['draft'] = true;
$vars['root']  = str_repeat('../', substr_count(trim($relPath, '/'), '/'));

$engine = Papyr\Core\TemplateEngine::forSite($siteRoot, "$siteRoot/_papyr");
$out   = $engine->render($starter['template'], $vars);
$empty = $engine->render($starter['template'], array_map(fn() => '', $vars) + ['root' => $vars['root']]);

$problems = [];
if (!str_starts_with($out, '<?php')) { $problems[] = 'output does not begin with <?php'; }
if (substr_count($out, '<?') > substr_count($empty, '<?')) { $problems[] = 'output holds more <? than the template alone'; }
if (preg_match('/\{\{|\{%|\{#/', $out)) { $problems[] = 'Twig syntax left in the output'; }

$file = sys_get_temp_dir() . '/papyr-preview/' . $relPath;
@mkdir(dirname($file), 0755, true);
file_put_contents($file, $out);
exec('php -l ' . escapeshellarg($file) . ' 2>&1', $lint, $code);
if ($code !== 0) { $problems[] = 'php -l failed: ' . implode(' ', $lint); }

echo "source: {$starter['source']}  output: $file\n";
foreach ($problems as $p) { echo "PROBLEM: $p\n"; }
exit($problems ? 1 : 0);
```

Run it twice: once with only a title, once with every field filled
(include an unsafe link such as `javascript:alert(1)` in a `url` field and
`<?php echo 1; ?>` in an `html` field). Render one copy in a subfolder
(`music/test.php`) so `root` becomes `../`.

```sh
php /tmp/papyr-preview.php . release music/test.php
php /tmp/papyr-preview.php . release music/test.php /tmp/fields.json
```

Expected: `source: site`, exit code 0, no `PROBLEM:` lines; in the output file
the unsafe link became `href="#"`, the PHP became `&lt;?php`, and site-relative
images start with `../`.

**4. Serve it from the real web server and check it over HTTP.** This is what
the demo folder is for, and it replaces the old advice to copy a preview into
the site by hand and remember to delete it:

```sh
php _templates/make-demo.php --force    # writes demo/ as drafts — one per starter
php _templates/http-test.php            # fetches each one as an anonymous visitor
php _templates/make-demo.php --remove   # when you want it gone again
```

`demo/` is git-ignored generated output, so there is nothing to clean up and
nothing to forget. `make-demo.php` calls `Starters::vars()` then
`PageWriter::create()` with the starter's own template — the same two calls
Add Page makes. Add a case to its `$pages` list when you add a starter.

**The pages are written as drafts**, so the demo stays out of the nav sidebar
and off a visitor's site map. Read the warning under *Drafts* below before you
rely on that: a draft is unlisted, not unreachable. The thing that keeps `demo/`
off a production box is that `/demo/` is git-ignored and only this script
creates it.

One consequence is load-bearing. `nav.php` drops drafts from the plugin context
for a non-admin viewer, and `research-map` hangs its claim nodes off the page
that owns the topic — so while `demo/report.php` is a draft, **the public map
has no claim nodes**, which is byte-identical to the plugin not being installed.
So the research → map integration can only be verified published:

```sh
php _templates/make-demo.php --force --publish && php _templates/http-test.php
```

`http-test.php` asserts whichever state it finds and prints which one, with that
command in the output when it finds drafts. `140 checks` drafted, `148`
published; both green.

Use `--remove` rather than `rm -rf demo/`. Deleting the files is only half the
job: `Scanner` caches the page list for `scan_ttl_seconds` (300), so until it
rescans, `nav.php` keeps rendering links to pages that no longer exist — every
page on the site then carries eight dead links. `--remove` rescans as part of
removing. It leaves the sample data in `data/` alone.

`http-test.php` is the only check that sees things no unit test can: whether a
page in a sub-folder boots at all, whether `root` resolves one level up,
whether a request-time plugin finds `data/` during a real request, whether a
boot plugin listed in `_config/sites.json` booted, and — the one that matters
most — **what an anonymous visitor actually receives**, which is the audience
every privacy rule in this document is about.

Do not use `php -S` for this. The built-in server ignores `.htaccess`, so every
deny rule silently passes: `data/research/`, `_config/`, `_plugins/` code and
the Twig sources all appear to be protected when nothing is protecting them.
Use the real Apache at the site's configured url.

**4b. Then look at it in a browser**, because the two checks above read bytes
and cannot see pixels. Open `demo/showcase.php` and `demo/report.php`: the nav
and theme panel appear; moving the theme sliders recolours your page (proof you
used tokens); the Vanta background actually paints; the 3D map is legible; the
embed facade swaps in its player on click; it reads well at phone width. None
of that is covered by any test in this repo.

**5. Run the tests that cover your area.** Start with the site's own, because
it is the only one that renders *these* starters:

```sh
php _templates/test.php                 # after ANY section or starter work
php _plugins/research/test.php          # after touching the research reader
php _templates/http-test.php            # after anything, once demo/ is built
```

`_templates/test.php` builds a throw-away copy of the site, then renders all
eight starters through the real `Starters` and `PageWriter` — twice each, once
with only `title` and once with every field holding PHP, script and
quote-breaking payloads. It asserts the page starts with `<?php`, that no field
can add PHP or a `papyr_plugin()` call, that every band resolves to a section
that exists, that each starter calls exactly the plugins it should, and that a
page has exactly one `<main>` (none when a live map band supplies it). It never
writes to the live site. Add a case to it when you add a starter.

On a fresh clone both suites print `SKIP` for a few checks and still exit 0:
`_templates/test.php`'s two `make-demo.php` checks need `_config/sites.json`, and
`_plugins/research/test.php`'s boot-provider section needs a `data/research/*.json`
topic. Both are git-ignored. On a working install, a `SKIP` means one of them has gone
missing.

Then the engine tests for what you touched:

```sh
php _papyr/tests/sections-test.php      # after any section work
php _papyr/tests/starters-test.php      # after any starter work
php _papyr/tests/templates-test.php     # after touching _templates/ resolution
php _papyr/tests/addpage-test.php       # after any starter work
php _papyr/tests/plugins-test.php       # after any plugin work
php _papyr/tests/deny-test.php          # after adding a folder that must not be served
```

Those build scratch sites with invented starters, so they prove the *engine*
works and never look at `_templates/`. Both halves matter.

On a machine where you run as root, the three "unwritable folder" checks in
`starters-test` fail because root can write anywhere; that is not caused by
your change. Report any other failure.

**6. Leave the tree clean:** `git status` shows only the files the ticket
needed. No preview copies, no `_papyr/vendor/`, no `_papyr/cache/` files.

---

## 7. Hand back

- Branch: `agent/{short-ticket-name}`, from an up-to-date `master`.
- Commit messages follow the repo style, area first:
  `Starters: release page`, `Sections: quote band`, `about.php: tighten intro`.
- Do not merge or push to `master`. Do not deploy.
- Your note on the ticket lists:
  1. files added or changed, one line each;
  2. the output of every check in §6;
  3. anything you did **not** do, and why;
  4. any engine change you think is needed, as a proposal only
     (for example "list.html.twig could discover section types instead of a
     hard-coded list").

Once Chuck merges a new starter, he will find it in Admin → Add Page and on
the site map's "New page here".

---

## 8. Quick reference

**Theme tokens** (defined in `_papyr/templates/cms/tokens.css`):

| Token | Use for |
|---|---|
| `--accent` | headings, links, buttons |
| `--accent2` | secondary highlight, kickers, quote rules |
| `--bg`, `--bg-deep` | backgrounds; `--bg-deep` also as text on accent buttons |
| `--text`, `--text-dim`, `--text-faint` | body copy, secondary copy |
| `--border`, `--border-bright` | rules and outlines |
| `--card-bg`, `--overlay-bg` | panels, overlays |
| `--accent-h/-s/-l`, `--accent2-h/-s/-l`, `--bg-h/-s/-l`, `--text-h/-s/-l` | building your own `hsl()` mixes |

Fallbacks the engine starters use: `--accent #2bb8d6`, `--accent2 #e0672a`,
`--text #e8edf2`, `--text-dim #9fb0bd`, `--bg-deep #060810`,
`--border rgba(120,150,170,.22)`.

**Paths:**

| What | Where |
|---|---|
| Site starters | `_templates/starters/{name}/` |
| Site sections | `_templates/sections/` |
| Site section list + modifiers | `_templates/sections/list.html.twig`, `_base.css` |
| Embed allowlist (Twig) | `_templates/sections/_embed.html.twig` |
| Engine starters (read, copy from; never edit) | `_papyr/templates/starters/` |
| Engine sections (read, copy from; never edit) | `_papyr/templates/sections/` |
| Shared page shell | `_papyr/templates/starters/_base.html.twig` |
| Macros (`href`, `icon`) | `_papyr/templates/sections/_macros.html.twig` |
| Site plugins | `_plugins/{name}/` |
| Shared plugin helpers (incl. the PHP embed allowlist) | `_plugins/_lib/bands.php` |
| Blog / shop / research data | `data/blog/`, `data/shop/`, `data/research/` (each has a README) |
| Saved page colours | `data/themes/{pageKey}.json` |
| Vendored JS | `assets/gsap/`, `assets/vanta/` |
| Images | `assets/img/` |
| Design decisions behind all of this | `ADR-004-template-library.md` |

**Field types:** `text` (one line), `textarea` (plain text, several lines),
`html` (written as-is; the only type you may `|raw`), `url` (always through `m.href`),
`select` (one of its `options`; anything else becomes the default).
