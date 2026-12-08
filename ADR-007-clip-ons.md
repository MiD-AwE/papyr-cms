# ADR-007 — `_clip-ons/`: one folder for everything that is the site's own

**Status:** Proposed. No code written yet. · **Date:** 2026-12-08
**Author intent captured by:** design conversation with Chuck (MiD-AwE). The name and the goal in §2 are his.
**Builds on:** ADR-001 §3 (the `_` prefix seals a folder from the Scanner and the writer), ADR-002 Phase B (`_config/` move: new location first, legacy fallback, a migration script), ADR-002 §6 (site plugins), ADR-004 (site templates).

> Read `CLAUDE.md` first. Nothing here overrides the Core Philosophy. Where this ADR and
> `CLAUDE.md` disagree, `CLAUDE.md` wins and this file is wrong. Flag it.

---

## 0. One-paragraph summary

A PapyrCMS site root has grown a row of sealed folders: `_config/`, `_papyr/`,
`_partials/`, `_plugins/`, `_templates/`, `_trash/` (and, on Chuck's server, `_scratch/`).
Each was a good decision on its own, but together they make the root harder to read than
the pages it holds. This ADR moves everything the **site** owns into one folder,
**`_clip-ons/`**, and leaves exactly two sealed folders at the root, each with a one-line
rule:

| Folder | What it is | On upgrade |
|---|---|---|
| `_papyr/` | The engine | Replace it |
| `_clip-ons/` | Papyr's clip-ons: your config, templates, plugins, partials, trash | Never touched |

The move is gradual: the engine looks in `_clip-ons/` first and falls back to the old
folders, exactly as the `_config/` move did, so no site breaks on the day the engine ships.

**The rule that governs this ADR: one folder is the engine, one folder is yours, and
nothing else at the root is sealed.**

---

## 1. Why

Chuck: *"I like the standard frame of PapyrCMS, rigidly attached to the directories. With
our latest state it's getting ugly."*

- **Readability.** An FTP view of the root (FileZilla, 2026-12-08) shows seven `_` folders
  above the first content folder. A newcomer can't tell which are the engine's, which are
  theirs, and which are safe to delete.
- **Upgrades.** Today "replace `_papyr/`, keep everything else that starts with `_`" is a
  rule people must remember. After this ADR it's "replace `_papyr/`, keep `_clip-ons/`".
- **Backups.** "Back up `_clip-ons/` and your content" is one folder, not five.
- **The pun.** Papyr's clip-ons: things you clip onto the paper. It reads as what it is.

---

## 2. Decisions (2026-12-08)

1. **Name: `_clip-ons/`.** Chuck's choice. The leading `_` keeps the whole tree
   Scanner-invisible and write-protected (`guardPath()` refuses any segment starting with
   `_`). The hyphen is fine in paths and URLs.
2. **The name is fixed, not configurable.** Config lives *inside* `_clip-ons/`, so it can't
   say where `_clip-ons/` is. A fixed name is also the "rigid frame" Chuck wants.
3. **Inside, folders lose their underscore.** The parent already seals the tree, so the
   children are plain names: `config/`, `templates/`, `plugins/`, `partials/`, `trash/`.
4. **Gradual, never a flag day.** The new location wins and the old one is still read
   (§4), until a later minor version removes the fallback with notice (§7).
5. **`_clip-ons/` is the bridge between the site and the engine, not a home for content**
   (Chuck, 2026-12-08). It holds what tells `_papyr/` how to serve *this* site: config,
   templates, plugins, partials. Content stays where "the web guy" finds it without opening
   a protected `_` folder, so **`data/` stays at the root**.

---

## 3. The layout

```
site-root/
├── _papyr/                 the engine (replace on upgrade)
├── _clip-ons/              everything the site owns (never touched by an upgrade)
│   ├── config/             was _config/       sites.json, secret.php, invite.php
│   ├── templates/          was _templates/    starters, sections, CLI test tools
│   ├── plugins/            was _plugins/      site plugins (+ _lib/)
│   ├── partials/           was _partials/     include files for pages (e.g. github-ribbon.html)
│   └── trash/              was _trash/        pages moved aside by "trash"
├── assets/  data/  docs/  blog/  …          public folders and pages, unchanged
└── index.php  nav.php  map.php  …
```

**Not moving (deliberately):**

- `data/`: it's *content* (themes, blog posts, products, research claims, comments),
  not configuration. It stays at the root where pages and people expect it (decision 5).
  Its private parts keep their own deny rules (`data/comments/`, `data/research/`).
- `assets/`: public files, served as they are.
- `nav.php`: the site spine every page includes by walking up to it. Moving it would
  change every page's boot line. *(Open question 2.)*
- `_scratch/` and other personal folders: not the engine's business. Anything placed
  under `_clip-ons/` is sealed too, so `_clip-ons/scratch/` works if you want it there.

---

## 4. How the engine finds things

One small resolver replaces the folder constants now scattered across four classes
(working name `Papyr\Core\SiteDirs`):

```php
SiteDirs::path('templates')   // → {root}/_clip-ons/templates  if it exists
                              //   else {root}/_templates      if it exists (legacy)
                              //   else {root}/_clip-ons/templates (where new ones go)
SiteDirs::url('plugins')      // the matching URL prefix, for plugin assets
```

| Kind | New | Legacy fallback | Resolution |
|---|---|---|---|
| `config` | `_clip-ons/config/` | `_config/`, then `_papyr/config/` | **Per file**, as `SiteConfig` does today: a half-moved install never loses a secret |
| `templates` | `_clip-ons/templates/` | `_templates/` | Per folder |
| `plugins` | `_clip-ons/plugins/` | `_plugins/` | Per folder |
| `partials` | `_clip-ons/partials/` | `_partials/` | Per folder (used by the site's own pages, not the engine) |
| `trash` | `_clip-ons/trash/` | `_trash/` | Writes always go to the new folder; the old one is left for hand restores |

- **Both present:** the new folder wins. The legacy one is ignored, logged once, and shown
  in the dashboard (§6). Nothing is merged: two half-copies of `templates/` silently mixing
  would be the "out of sync" state Core Philosophy rule 2 forbids.
- **Writes** (`SiteConfig::writePath()`, `PageWriter::trashDir()`, new deny rules) always
  target `_clip-ons/`. Reads follow the table.
- **Order of precedence between site and engine is unchanged:** a site template still wins
  over an engine template of the same name, and a site plugin over a core plugin.

### 4.1 Code that names a folder today (the complete list, 2026-12-08)

| Where | Today | Change |
|---|---|---|
| `SiteConfig::DIR` | `'_config'` | `SiteDirs::path('config')`; legacy list gains `_config/` |
| `TemplateEngine::SITE_DIR` | `'_templates'` | `SiteDirs::path('templates')` |
| `Plugins::siteDir()` + asset URL | `'/_plugins'`, `'/_plugins/'` | `SiteDirs::path/url('plugins')` |
| `PageWriter::TRASH_DIR` | `'_trash'` | `SiteDirs::path('trash')`; the returned trash path names the real folder |
| `_plugins/_lib/bands.php` | `{$root}/_templates/sections/` (×2) | Ask the engine (`papyr()` or `SiteDirs`), never hard-code |
| `index.php` | `include __DIR__ . '/_partials/github-ribbon.html'` | Site's own edit when it moves `partials/` |
| `_papyr/bin/*` (migrate-config, set-admin-pass, set-invite-pass) | Messages naming `_config/` | Name `SiteDirs::path('config')` |
| `bootstrap.php`, `login.php`, `api/pages.php` | Messages naming `_config/` | Same |
| `_templates/test.php`, `make-demo.php`, `http-test.php` | Paths under `_templates/` | Resolve through `SiteDirs`, so they work from either place |
| `.gitignore` | `/_config/secret.php`, `/_config/invite.php` | Add the `_clip-ons/config/` equivalents (keep the old lines) |

Comments and docs that mention the old names are updated with the move (§8).

---

## 5. Protection (deny rules)

Today each folder carries its own rule, and they differ: `_config/` and `_trash/` deny
everything; `_templates/` denies source and scripts but serves the band kit's CSS/JS;
`_plugins/` denies code and manifests but serves plugin assets.

Under `_clip-ons/` this becomes **one shared rule plus three stricter ones**:

| Path | Rule |
|---|---|
| `_clip-ons/.htaccess` | Deny `\.(twig|php|phtml|json)$` everywhere below. CSS, JS, images and fonts stay served. This is the rule `_templates/` and `_plugins/` already share. |
| `_clip-ons/config/.htaccess` | Deny all |
| `_clip-ons/trash/.htaccess` | Deny all |
| `_clip-ons/partials/.htaccess` | Deny all: partials are included by PHP from disk, never fetched over HTTP |

**There is deliberately no "deny all" at the top of `_clip-ons/`**: plugin styles and
scripts and the band kit's CSS/JS are served from inside it. `DenyRule::ensure()` writes
each rule when the engine creates the folder, and never overwrites an existing one.

nginx (UPGRADING.md replaces the four old prefix lines with):

```nginx
location ^~ /_clip-ons/config/   { deny all; }
location ^~ /_clip-ons/trash/    { deny all; }
location ^~ /_clip-ons/partials/ { deny all; }
location ^~ /_clip-ons/          { location ~ \.(twig|php|phtml|json)$ { deny all; } }
```

The longest `^~` prefix wins in nginx, so the three deny-all folders beat the general rule.
Keep the old lines until the legacy folders are gone.

---

## 6. Migration

**By FTP (FileZilla), no shell needed:**

1. Create `_clip-ons/` at the site root.
2. Drag each folder in and drop its underscore: `_config` → `_clip-ons/config`,
   `_templates` → `_clip-ons/templates`, and so on. One at a time is fine: the engine finds
   each one in whichever place it is.
3. Upload the new `_clip-ons/.htaccess` and the three deny-all ones (shipped as
   `_papyr/config/clip-ons/*.htaccess.example`), or let the engine write them on the next
   admin page load.
4. Move `_partials/` last, together with the one-line edit to `index.php`.

**With a shell:** `php _papyr/bin/migrate-clip-ons.php` shows what it would do (dry run by
default). `--apply` moves each legacy folder that has no counterpart yet, writes the deny
rules, and prints anything it skipped. It refuses to move a folder whose target already
exists. It never deletes.

**The dashboard shows where things stand.** The health strip (`autoload ok · config parsed
· scan ok …`) gains one pill:

- `clip-ons ok`: everything in `_clip-ons/`.
- `clip-ons 3 legacy`: three folders still in the old places (hover lists them). Works,
  nothing to do today.
- `clip-ons conflict`: a folder exists in both places; the legacy copy is being ignored
  (hover names it).

---

## 7. Timeline

- **0.2.x (this change):** `_clip-ons/` read first, legacy folders still read, writes go to
  `_clip-ons/`. Fresh installs and the starter repo ship with `_clip-ons/`.
- **0.3.0:** the legacy fallback logs a deprecation line once per scan.
- **A later minor, announced in CHANGELOG and UPGRADING.md one release ahead:** the
  fallback is removed. The `_papyr/config/` fallback from ADR-002 goes in the same release.

---

## 8. Docs to keep in agreement

`CLAUDE.md` (project structure tree, SiteConfig/TemplateEngine/Plugins/PageWriter sections,
tests), `TEMPLATES.md` (every `_templates/` and `_plugins/` path, rule 2 about `_config/`),
`UPGRADING.md` (upgrade rule, nginx block, FTP section, writable folders), `README.md`,
`_papyr/config/sites.json.example` comments, ADR-002 and ADR-004 (a one-line "moved by
ADR-007" note, not a rewrite), `CHANGELOG.md`.

---

## 9. Philosophy check (must remain true)

- [ ] A site with no `_clip-ons/` works exactly as today.
- [ ] A half-moved site works, folder by folder, and config file by file.
- [ ] Removing `_papyr/` still leaves a working site: pages that include partials use a
      plain path, no engine call.
- [ ] Nothing under `_clip-ons/` is scanned as a page, and the writer can never write a
      page into it.
- [ ] No secret, template source or plugin code becomes fetchable at any step of the move.
- [ ] The migration never deletes and never overwrites.

---

## 10. Acceptance checks (to write with the code)

- `SiteDirs` resolution for each kind: new only, legacy only, both (new wins, logged once),
  neither (new path returned, nothing created until a write).
- Config resolved per file across `_clip-ons/config/`, `_config/`, `_papyr/config/`.
- `Starters`, `Sections`, `Plugins` (site wins over core, asset URLs) and `trash()` work
  from both layouts; every existing engine and site test suite passes in both layouts.
- `http-test.php` (real Apache, not `php -S`): `config/`, `trash/`, `partials/` deny all;
  `.php/.json/.twig` denied under `templates/` and `plugins/`; plugin CSS/JS and band-kit
  CSS/JS still 200.
- `migrate-clip-ons.php`: dry run changes nothing; `--apply` is idempotent; refuses an
  existing target; never deletes.
- The dashboard pill: ok / N legacy / conflict.

---

## 11. Open questions

1. ~~`data/`~~ **Settled 2026-12-08:** stays at the root (decision 5).
2. **`nav.php`.** It stays at the root for now. A later ADR could make it a clip-on with a
   tiny root shim, if the stage-two nav work wants that.
3. **Engine-written folders inside `_papyr/`** (`cache/`, `config/` legacy): unchanged
   here. `cache/` could move to `_clip-ons/cache/` so replacing `_papyr/` never drops it,
   but it's regenerable, so there's no urgency.

---

## 12. Explicitly NOT in this ADR

- Any change to how pages, templates or plugins *work*: only where they live.
- Renaming `_papyr/`.
- The floating admin panel (Typesetter-style), noted for the stage-two nav ADR.
