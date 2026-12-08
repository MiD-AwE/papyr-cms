# Changelog

## Unreleased

### Added
- **Drafts in the admin's nav.** Signed in as admin, the sidebar lists drafts where they
  live, in italics with a dashed `draft` badge, and the filter gains a `drafts · N` chip
  that narrows to them. Visitors still never see a draft (ADR-001 §5 unchanged for them).
- **`soft` tone** for sections: a dark band one step lighter than `ink`, using the theme's
  hue, for reading under a dark hero without the glare of a light band. The Blog starter's
  feed now uses it. An existing blog page keeps its old band until you change `ps-t-band` to
  `ps-t-soft` in its file (or re-run `make-demo.php --force` for the demo).
- **Nav filter box** (ADR-005 §5, step 1): a "Filter pages…" box at the top of the sidebar
  narrows the tree as you type, matching page titles and the folder names above them. It
  only hides pages and never reorders them. Matching folders stay, empty ones fold away,
  the current page always stays visible, and "No pages match" offers *Show all*. Escape
  clears the box first; a second Escape still closes the mobile drawer. The filter lasts for
  the browser tab (`sessionStorage`) and is never put in the URL or sent to the server.
  Without JavaScript the box stays hidden and the full nav shows.
- Tag chips are wired but stay hidden until pages carry tags: `papyrNavTree()` writes
  `data-tags` on a page item when its node has `tags`, which the Scanner will supply in the
  next ADR-005 step.

- **Page markers** (ADR-005 step 2): the Scanner reads `<!-- papyr:tags: a, b -->` (lowercased,
  spaces become `-`, only `a–z 0–9 -`, 12 tags of up to 32 characters) and `<!-- papyr:pin -->`
  / `<!-- papyr:pin: N -->` (N = 1–99; anything else counts as an unnumbered pin). Both go into
  the manifest only when present and are removed when the marker is deleted. NavBuilder carries
  `tags` and `pin` on page nodes and keeps its alphabetical order; tag chips now appear in the
  nav filter for any site whose pages carry tags.
- **Pins in the nav** (ADR-005 §3b): within each folder, pinned pages come first — numbered pins
  by number, then unnumbered pins — and everything else stays where it was. Pins never move a
  page out of its folder and affect only the sidebar, not the 3D map or the dashboard.
  Pinned items carry a `pn-pinned` class (unstyled).

- **`PageWriter::setMarker($relPath, $name, ?$value)`** (ADR-005 step 3): sets, replaces or
  removes one `draft` / `pin` / `title` / `tags` marker and changes nothing else in the file.
  An existing marker is replaced in place; a new one joins the page's other Papyr markers, or
  goes where the draft marker always went. Values are cleaned before writing (no `-->`, `<?`,
  line breaks); a title or tags value that is empty after cleaning removes the marker. After
  writing, the page is rescanned and the original bytes are restored if the change was not
  picked up. A malformed existing marker (spanning lines or holding markup) is refused rather
  than risk deleting page content. `setDraft()` is now a wrapper with unchanged behaviour.
  No UI calls the new names yet.

### Changed
- **Title order** (ADR-005 §3a): `<!-- papyr:title: … -->` now wins over `<title>`, then
  `<h1>`, then the filename. It was third. Only a page that has both the marker and a
  `<title>` changes label. Marker labels are cleaned when read: HTML tags, `<`, `>`, `--`,
  line breaks and control characters are removed, 80 characters at most; a label that is
  empty after cleaning falls through to `<title>`.
- The manifest records `meta_version` (2). An older manifest is re-read once on the next scan
  so existing pages pick up their markers; nothing is reported as modified.

### Upgrade notes
- Nothing to do for the markers: the first scan after upgrading re-reads every page.
- `nav.php` is site-owned. A site with its own `nav.php` gets no filter until it copies the
  filter region, its CSS block and its script from this one, and pins only if it also takes
  `papyrNavPinOrder()`. Nothing else changes.

## 0.2.1 — 2026-12-02

Engine pass (MID-10): section discovery, section position, the `select` field type, and the
wider `_templates/` deny rule. `Version::ENGINE` is `0.2.1`, so a plugin can require
`>=0.2.1` for any of these.

### Added
- **Section discovery** (ADR-004 E1): `sections/list.html.twig` renders any section type whose
  `{type}.html.twig` exists in `{siteRoot}/_templates/sections/` or the engine's
  `templates/sections/` (site first; `^[a-z0-9-]{1,40}$`, no `_`-prefixed names, not `list`).
  New `Papyr\Core\Sections`, exposed to Twig as `papyr_sections()`. A site no longer copies
  `list.html.twig` to add a section; a type with no `.css` is fine.
- **Section position** (E2): each section receives `i` and `n` beside `s`; the engine's four
  sections carry `id="ps-{type}-{i}"`, so two bands of one type never share an id.
- **`select` field type** for starters (ADR-004 E7s): validated `options`, `default` among them;
  `Starters::vars()` never passes an unlisted value. Add Page renders a `<select>`.

### Changed
- **`_templates/.htaccess`** (E9): the engine now writes `\.(twig|php|phtml|json)$` instead of
  `\.twig$` for a new `_templates/`. An existing file is still never touched — **check yours**
  (UPGRADING.md, *Web server permissions*).
- Engine sections' root elements gain an `id` attribute when rendered through `list.html.twig`;
  their markup is otherwise unchanged.

### Upgrade notes
- A site copy of `list.html.twig` that calls `papyr_sections()` fails to render on an older
  engine (UPGRADING.md).

## 0.2.0 — not released on its own; included in 0.2.1

### Added
- **Site-owned `_config/`** (ADR-002 Phase B): `sites.json`, `secret.php` and `invite.php` live in
  `{siteRoot}/_config/`, so replacing `_papyr/` never wipes site config or passwords. Legacy
  `_papyr/config/` is still read (per file) with a one-time log notice.
- `php _papyr/bin/migrate-config.php [--dry-run]` — idempotent move to `_config/`, writes the deny `.htaccess`.
- `Papyr\Core\SiteConfig` (config/secret path resolution and secret writes), `Papyr\Core\Version::ENGINE`.
- Secret files are written `0640` with the web server's group (XAMPP: `daemon`); `--group=NAME`,
  `PAPYR_WEB_GROUP` or `cms.web_group` override detection. The CLI warns, with the exact `chgrp` command,
  when it is not allowed to set the group.
- Login page says whether the admin secret file is **missing**, **unreadable** or **invalid**.
- `_papyr/config/sites.json.example`.
- **`papyr()` request context** (ADR-002 Phase C): one read-only `Papyr\Core\Context` with
  `site`, `page`, `tree`, `user`, `theme`, `ai` groups; works from any scope. Drafts only for admin;
  no secrets or filesystem paths.
- **`window.PAPYR`** — `{basePath, pageKey, role, csrf, api}`, emitted once per page; the theme panel
  and comments read it instead of building their own config.
- `AIBridge::configured()` — which channels have a provider, without network calls.
- `_papyr/tests/panel-test.php` — HTTP test of the panel, context and cookie path.
- **Plugins** (ADR-002 Phase D): `Papyr\Core\Plugins` loader with `plugin.json` manifests
  (name, `requires.papyr`, entry), `{siteRoot}/_plugins/` overriding `_papyr/plugins/`,
  `papyr_plugin('name', $options)` to render, `sites.json` → `"plugins"` for boot-only plugins.
- Context hooks: `asset()`, `provide()`, `providers()`, plus `pageTheme()`.
- **`map.nodes`** provider hook: `MapTree::attach()` puts plugin-supplied nodes on the site map with
  fixed status colours; private nodes reach admin only.
- `_papyr/tests/plugins-test.php` (shared harness in `tests/lib.php`).

### Changed
- **Logout is a POST** with CSRF + same-origin (theme panel, dashboard, `login.php`). `GET login.php?action=logout` no longer logs anyone out.
- Theme panel: the Access section always renders; signed-out visitors always get "Site admin? Log in".
- PHP 8.1+ (Twig 3 already required it).

- **The 3D site map is a core plugin**: `_papyr/plugins/site-map/` (was `templates/partials/site-map.php`
  + `assets/js` + `assets/three`). `map.php` is now `papyr_plugin('site-map')`. Same map, same data.
- Plugin entries refuse direct HTTP requests (404) and plugin folders ship an `.htaccess` denying `.php`/`.json`.
- `about.php` renders without `_papyr/`.

### Deprecated
- `$_papyr*` globals and Context's flat properties (`basePath`, `label`, `pageKey`, `activePath`,
  `role`, `csrf`, `inviteReady`) — use `papyr()`. Removed in 0.3.

### Fixed
- Theme panel and comments showed an admin as signed out when nav.php was required inside a function.
- `core/AIBridge.php` is registered in Composer's classmap: it declares several classes, which PSR-4 cannot map.

## 0.1.x
See git history.
