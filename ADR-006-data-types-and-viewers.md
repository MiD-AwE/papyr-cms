# ADR-006 — Data Types and Viewers

**Status:** Draft. Exploratory, not accepted, no code. · **Date:** 2026-12-07
**Author intent captured by:** design conversation with Chuck (MiD-AwE), following his draft post `ui-viewers.php`.
**Builds on:** ADR-001 (filesystem is truth), ADR-002 §6 (plugins), ADR-004 (one block vocabulary, two renderers), ADR-005 (the marker family: `papyr:draft`, `papyr:tags`, `papyr:title`).

> Read `CLAUDE.md` first. Nothing here overrides the Core Philosophy. Where this ADR and
> `CLAUDE.md` disagree, `CLAUDE.md` wins and this file is wrong. Flag it.
>
> This is a direction to discuss, not a plan to build. §9 lists the open questions that
> have to be answered before it can be accepted.

---

## 0. One-paragraph summary

Chuck: *"Content should identify its data-type too. PapyrCMS assumes html/php/twig, but
what if we could send out the site map as JSON and provide the 3D map data-type with the
title and tree, and let PapyrCMS call the 3D mind map with the data to visualize?"* The
proposal is that **data declares what it is, and viewers declare what they can show.**
A data file carries one reserved `papyr` key, which is the JSON version of the
draft/tags/title markers. A viewer is a plugin that says which types or shapes it accepts.
Then one set of files (the album JSON, say) can feed the album player, a blog band, a
table, a timeline and the 3D mind map grouped by year or by tag, and no view owns the
data. This is where PapyrCMS starts managing *data* as well as pages, so it inherits the
strictest form of the founding rule.

**The rule that governs this ADR: data lives in files; every view is derived; deleting
any view loses nothing.**

---

## 1. What already exists (the pattern, in pieces)

PapyrCMS already does this in several separate places:

| Piece | Where | What it shows |
|---|---|---|
| Page tree → JSON → 3D map | `MapTree::fromNav()` → `_papyr/plugins/site-map/` | A data shape (tree) drawn by a viewer that knows nothing about pages |
| Extra nodes on that map | `research-map` → `MapTree::attach()` | A second data source joining an existing viewer |
| Flat-file JSON content | `data/blog/`, `data/shop/`, `data/research/` | Drop a file in, and it is published |
| Tolerant reading | `readJson()` / `readJsonDir()` in `_plugins/_lib/bands.php` | A missing or broken file gives nothing, logged rather than fatal |
| Unknown parts ignored | Blog block types, shop optional fields, research rows | Anything not understood renders nothing |
| Album JSON + one shell | n01z `player.php` | The original "one viewer, many data files" |

What's missing is a **shared contract**. Each plugin defines its own format and enforces
its own tolerance. Nothing lets a viewer ask "what data here can I show?"

---

## 2. Declaring a type

### 2.1 In a data file: the reserved `papyr` key

JSON has no comments, so the marker family becomes one reserved top-level key:

```json
{
  "papyr": {
    "type":  "album",
    "title": "TREMBLE",
    "draft": false,
    "tags":  ["hope-punk", "2026"]
  },
  "year": 2026,
  "tracks": [ … ]
}
```

- **Everything outside `papyr` belongs to the type**, and Papyr never interprets it.
- **Every field inside `papyr` is optional.** Without `type`, the type is taken from the
  folder (§2.3). Without `title`, the file name is humanised, matching ADR-005 §3a. With
  `draft: true`, the file is hidden from non-admins, exactly as a draft page is.
- `tags` follow ADR-005 §3's normalisation rules exactly, so one filter and one chip row
  can work across pages and data.

### 2.2 In a page: an optional `papyr:type` marker

```html
<!-- papyr:type: landing -->
```

This uses the same 4KB read and the same "first one wins" rule as the other markers. A
page with no marker has the type `page`. It's mainly useful when a viewer wants "all
landing pages" or "all store pages."

### 2.3 Folder convention

`data/albums/*.json` is of type `album` unless the file says otherwise. This keeps
"drop a file in" working with no `papyr` key at all, which also means today's
`data/blog/posts/*.json` files already have a type (`post`) without being edited.
**Open question 1** (§9) is whether the folder or the key wins when they disagree.

---

## 3. The graceful-data contract (made engine-wide)

Today this is a habit the plugins share. It becomes a rule every reader and viewer must
follow:

| Situation | Behaviour |
|---|---|
| File missing | Nothing. A visitor sees the viewer's empty state, and an admin is told which file. |
| File unparseable | Nothing, and the parse error goes to `error_log()` |
| Unknown `type` | Skipped by any viewer that doesn't accept it |
| Missing optional field | The type's default, or the part is omitted |
| Unknown field | Ignored, never an error |
| `papyr.draft: true` | Hidden from non-admins |
| A row or item the viewer can't use | That item is skipped. The rest still render. |

**Engine change:** promote `readJson()` / `readJsonDir()` from `_plugins/_lib/` to an
engine service (working name `Papyr\Core\Data`). It would add type discovery
(`Data::ofType('album')`) and draft filtering by role, so no viewer can forget either.

---

## 4. Shapes: what a viewer actually understands

Viewers shouldn't need to know about albums. They need to know about **shapes**. Three
cover almost everything Papyr has:

| Shape | Looks like | Examples |
|---|---|---|
| **tree** | Nodes with `children` | The page tree, research claims (`parent`), a nested list, any JSON object |
| **records** | An array of flat-ish objects | Albums, posts, products, tracks |
| **document** | An ordered array of typed blocks | A blog post's `content`, a landing page's bands (ADR-004) |

A type states its shape once, and any viewer that accepts the shape can draw it. Records
can be **grouped into a tree** by a field (`date:year`, `tags`, `topic`). That's how
"albums as a mind map by year" works: records of type `album`, grouped by year and drawn
by the map viewer.

**Grouping is allowed here, but not in the nav.** ADR-005 bans rearranging the *nav*,
because the nav is the site's structure and that structure is the filesystem. A viewer on
a page is content, so it may group, sort and arrange however it likes, **as long as it
writes nothing.**

---

## 5. Viewers

A viewer is an ordinary plugin (ADR-002 §6) whose `plugin.json` adds:

```json
"viewer": { "shapes": ["tree", "records"], "types": ["*"] }
```

and which is called like any plugin:

```php
<?php papyr_plugin('tree-view', ['source' => 'data:albums']); ?>
<?php papyr_plugin('site-map',  ['source' => 'data:albums', 'group' => 'date:year']); ?>
<?php papyr_plugin('tree-view', ['source' => 'pages']); ?>
```

`source` is either `pages` (the nav tree, drafts excluded for non-admins) or
`data:{folder}` / `type:{type}`. It is never a path the caller builds.

### 5.1 The easy first viewers (from `ui-viewers.php`)

Chuck's point: some viewers need no knowledge of any type at all, which makes them the
right ones to build first.

1. **Tree / outline view.** A plain collapsible tree, the "straight XML tree view" of
   lists. It accepts *any* JSON, so it proves the whole pipeline (source → contract →
   viewer) with zero type knowledge. On `pages` it's a nav-style outline. On a data file
   it's an inspector, which is also handy for admins debugging a data file.
2. **Table view.** Records become a sortable table, with columns from the keys the records
   have in common. Missing cells stay empty (§3).
3. **List / card view.** Records become cards showing title, excerpt or description, and
   image when present. The shop and blog feeds are already specialised versions of this.
4. **Timeline view.** Any records with a date field, in date order and grouped by year.
5. **Map view.** The existing 3D site map, taught to accept a `source` and `group` beyond
   the page tree. It's the largest change and is listed last for that reason.

Each one only reads and presents. None of them writes.

### 5.2 Data out (the site map as JSON)

Chuck's example of "sending out" the site map as JSON fits here: any viewer's input can
also be offered as JSON for other tools to consume. **Open question 4** (§9) is whether
that's a public endpoint at all, given drafts, the default plain-HTTP hosting, and fields a
site may not want published.

---

## 6. Worked example: one album folder, five views

```
data/albums/
├── tremble.json     { "papyr": { "type": "album", "tags": ["hope-punk"] }, "year": 2026, … }
├── axiom.json       { "papyr": { "draft": true }, "year": 2026, … }
└── …
```

- `player.php` reads one file, as it does today.
- A **card** band lists every album. AXIOM is hidden from visitors because it's a draft.
- A **timeline** groups the albums by year.
- The **map** draws albums grouped by year, or by tag.
- The **tree view** shows an admin the raw structure of `tremble.json`.

Delete any of those five pages and the albums are untouched. Delete `data/albums/` and
each view shows its empty state, and nothing breaks.

---

## 7. Phasing (if accepted)

- **A.** The `papyr` key, folder typing, and `Papyr\Core\Data` with the §3 contract. The
  existing blog, shop and research plugins move onto it with no change in output.
- **B.** The tree view on `pages` and on `data:*`, which proves the pipeline.
- **C.** The table, card and timeline views, plus grouping.
- **D.** The map accepts `source` and `group`.

---

## 8. Philosophy check (must remain true)

- [ ] Removing `_papyr/` leaves the data files as plain, readable JSON, and the pages that
      don't depend on the engine still work.
- [ ] Deleting any view, or the manifest, loses no data.
- [ ] Viewers never write. Only the engine writes, and only when asked.
- [ ] A data file with no `papyr` key works (the folder gives its type).
- [ ] Drafts are never shown to non-admins, in any viewer or in any JSON offered out.
- [ ] No build step and no new dependency. The map keeps the Three.js copy already
      vendored.

---

## 9. Open questions (answer before accepting)

1. **Folder vs key.** When `data/albums/x.json` says `"type": "post"`, which wins? Leaning
   towards the key, with a log line.
2. **Where types are defined.** Is a type just a name, or does it get a small site-owned
   definition (shape, defaults, which field holds the date), say `data/{folder}/_type.json`?
3. **The n01z album format.** Adopt it as the `album` type as-is, or map it? It's the one
   real dataset this must fit, and it shouldn't need rewriting.
4. **Data out.** Should there be a public JSON endpoint at all, or only per-view JSON
   embedded in the page that uses it? Consider drafts, private fields, and plain-HTTP
   hosting.
5. **Is `pages` just another source?** Treating the page tree as records of type `page`
   would let every viewer show pages for free. Check this against ADR-001 §4 so the nav
   stays a pure, filesystem-only derivation.

---

## 10. Explicitly NOT in this ADR

- Editing data in the admin, which is a separate write path through the engine.
- Custom menu ordering. Settled in ADR-005 §3b as nav-only pins, which viewers ignore.
- Relations between data files (an album pointing at its posts).
- Search across all data.
