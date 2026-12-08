# ADR-005 — Page Tags, the Nav Filter, Title Order, Pins, and Marker Authoring

**Status:** Proposed. Built 2026-12-07: step 1, the nav filter box (§5); step 2, the Scanner, NavBuilder and nav pins (§3, §3a, §3b, §4, plus §6.4's read-side cleaning); step 3, `PageWriter::setMarker()` (§6.3–6.4). Not started: the admin fields (§6.1 Add Page, §6.2 dashboard rows) and the `pages.php` action that calls `setMarker()`. · **Date:** 2026-12-07
**Author intent captured by:** design conversation with Chuck (MiD-AwE). The decisions in §2 are his.
**Builds on:** ADR-001 §4 (NavBuilder is read-only and derived at render time), ADR-001 §5 (the in-file draft marker), ADR-002 §5 (the `papyr()` context and `window.PAPYR`).
**Context:** This is part of "stage two" of `nav.php`, which keeps what the nav does and redesigns how it looks, including a collapsible rail and a new home for Settings. That visual work gets its own ADR. This one covers only categorization.

> Read `CLAUDE.md` first. Nothing here overrides the Core Philosophy. Where this ADR and
> `CLAUDE.md` disagree, `CLAUDE.md` wins and this file is wrong. Flag it.

---

## 0. One-paragraph summary

Chuck wants visitors to be able to narrow the nav without giving up the rule that the
**filesystem is the truth, all the way to the menu**. The answer is to treat categorization
as a *view* and never as a *structure*. A page declares its tags with an in-file comment,
`<!-- papyr:tags: gospel, albums -->`, which the scanner reads in the same 4KB pass that
already finds the title and the draft marker. The sidebar gets a filter box and tag chips
that **only hide pages**. The tree's shape always comes from the folders. "All", the
default, is exactly today's nav. If no page on a site has tags, no chips appear, and a site
that ignores this feature looks the same as before.

The same ADR settles a question left open since the 3D site map: **where a page's
label comes from.** The explicit `papyr:title` marker now wins over the HTML it would
otherwise be guessed from (§3a). And it gives the admin a way to **write** these markers,
both in Add Page and on existing pages, through one guarded `setMarker()` (§6). Custom
menu ordering is handled as **pins**: a pinned page rises to the top of its own folder in
the nav, and nothing else moves (§3b).

**The rule that governs this ADR: a filter may hide, never rearrange.**

---

## 1. Why this is still "managing content"

ADR-001 §4 makes the nav a pure function of the filesystem, with no stored menu that could
drift. A categorization system crosses that line when it creates a **second hierarchy**:

| Crosses the line (rejected) | Stays inside it (adopted) |
|---|---|
| Virtual folders: a "Music" group that pulls pages out of several directories | Filtered pages stay in their real folders. Ancestors stay visible. |
| A `categories.json`, or categories assigned in an admin screen and stored elsewhere | Tags live in the page file itself, like the draft marker |
| Tag archive URLs (`/tag/gospel`) the engine has to route or generate | No new URLs. Filtering happens in the browser. |
| A filter the server remembers per site | The filter belongs to the visitor's tab only |

The draft marker already shows the pattern: metadata inside the page, picked up by an
existing read, cached in the manifest, and gone when the line is deleted. Tags reuse that
pattern exactly. Chuck: *"it's a standard that we can safely exploit."*

---

## 2. Decisions (2026-12-07)

1. **Categorization is allowed only as a hideable lens over the directory tree.** Folders
   remain the one source of truth for structure.
2. **Tags are declared in the page file**, following the draft-marker convention.
3. **The UI is one filter box plus tag chips, with an "All" option** that brings back
   today's unfiltered tree.
4. **Build the filter box first.** It works on titles alone with no tags anywhere, so it is
   useful on day one. Tags extend it.
5. **Title order: the explicit marker wins.** A page's label, used by the nav, the filter
   and the 3D map, is taken from `papyr:title` first, then `<title>`, then `<h1>`, then
   the filename (§3a). A deliberate signal written for the CMS outranks anything the CMS
   infers.
6. **Markers are editable from the admin**, not only by hand. Add Page gets a "How Papyr
   lists this page" section, and dashboard rows can edit the markers of existing pages.
   Both go through one `PageWriter::setMarker()` with `setDraft()`'s verify-and-restore
   safety net (§6). Hand-editing stays fully supported.
7. **Menu ordering is a pin, not an order.** `<!-- papyr:pin -->` lifts a page to the top
   of **its own directory** in the nav display only. The number (`papyr:pin: 1`) is
   optional and orders pins among themselves. Unpinned pages keep today's order, and
   nothing ever moves to another folder (§3b).

---

## 3. The marker

```html
<!-- papyr:tags: gospel, albums, hope-punk -->
```

- **Canonical form uses a colon**, matching the other value-carrying marker
  (`<!-- papyr:title: … -->`). The scanner also accepts the form without a colon
  (`papyr:tags gospel`), because hand-typed markers will vary.
- **Placement and limit:** it must sit within the first 4KB of the file
  (`Scanner::TITLE_READ_BYTES`), the same limit as the draft marker. Document it the same
  way. Recommended spot: right after the draft marker's position (after `<body>`), or
  directly under the boot block.
- **Only the first `papyr:tags` marker counts.** Write one line, not several.
- **Normalisation:** split on commas, trim, lowercase, and collapse inner whitespace to a
  single hyphen (`Hope Punk` → `hope-punk`). Drop anything left that is outside
  `[a-z0-9-]`, drop empty entries, and remove duplicates. Cap: 12 tags per page,
  32 characters per tag. Extra tags are ignored, and `error_log()` notes the page once
  per scan.
- **Output:** like the draft marker, this is an ordinary HTML comment and ends up in the
  page source. That is acceptable because tags are public labels. **Never put anything
  private in a tag.**
- **Without the engine:** remove `_papyr/` and the line is an inert comment.

---

## 3a. Title order

**Today** `Scanner::extractMeta()` takes the first match in this order: `<title>`, `<h1>`,
`<!-- papyr:title: … -->`, then the humanised filename. Because nearly every real page
has a `<title>`, the marker almost never wins, so an author cannot give a page a short
nav label when its browser-tab title is long ("About — MiD-AwE").

**Decided order:**

| # | Source | Why it sits here |
|---|---|---|
| 1 | `<!-- papyr:title: Short Label -->` | Written *for* the CMS. Deliberate beats inferred. |
| 2 | `<title>` | The page's own name for itself |
| 3 | `<h1>` | A reasonable guess when there is no `<title>` |
| 4 | Filename, humanised | Always available |

- **One label everywhere.** The result is the one title the manifest stores. The nav, the
  filter's text match and the 3D map's node labels all read it, so they can never
  disagree.
- **The marker family.** `papyr:draft`, `papyr:tags` and `papyr:title` are now all
  explicit signals that outrank whatever the page's HTML implies. ADR-006 extends the same
  family to data files.
- **The browser tab is untouched.** The marker changes only what Papyr calls the page, not
  the `<title>` a visitor sees.
- **Compatibility:** a page with no marker gets exactly the label it gets today. Only pages
  that already carry `papyr:title` *and* a `<title>` change, and for them the change is
  the point. List any such pages in the CHANGELOG entry.
- **Same 4KB limit** as the other markers.

---

## 3b. Pins (custom menu ordering)

Chuck: the order marker "would behave more like a pin or several pins." A full ordering
system (numbering every page, or keeping a per-folder order file) is a second structure
that has to be maintained. A pin only states an exception: *this page first*.

```html
<!-- papyr:pin -->        pinned, no number
<!-- papyr:pin: 1 -->     pinned, first among the numbered pins
```

**Today's order**, for reference: `NavBuilder::tree()` sorts by full path (`ksort`), so
pages and sub-folders in a directory appear alphabetically, mixed together.

**Rules, applied separately at each directory level of the nav:**

1. **Pinned pages come first** in their directory, above that directory's unpinned pages
   **and** its sub-folders.
2. **Numbered pins** come before unnumbered ones, lowest number first. Equal numbers fall
   back to today's alphabetical order.
3. **Unnumbered pins** follow the numbered ones, in today's alphabetical order.
4. **Everything unpinned** stays exactly where it is today.
5. **A pin never leaves its folder.** `docs/intro.php` pinned rises to the top of `docs/`,
   never to the top of the site. Folders themselves can't be pinned. A pin in a folder's
   `index.php` pins that page *inside* the folder, not the folder in its parent. (Pinning
   folders is out of scope; see §10.)

**Scope: the nav display only.** Pins change the sidebar order and nothing else. The 3D
map, the dashboard table and any ADR-006 viewer keep the plain alphabetical order. So
`NavBuilder::tree()` keeps sorting exactly as now and only *carries* the pin on each page
node. `nav.php` does the reordering when it renders (§5.1).

**With the other markers:**

- **Draft:** a pinned draft is still hidden from visitors. The pin takes effect when it's
  published.
- **Filter:** pins keep their place at the top of each folder within the filtered results.
  A pin never forces a non-matching page to show. (The active page is still always shown,
  per §5.3.)

**Number format:** an integer from 1 to 99. Anything else (`pin: first`, `pin: -3`,
`pin: 2.5`) is treated as an unnumbered pin and logged once per scan, never as an error.
Same 4KB limit, and the first `papyr:pin` marker wins.

---

## 4. Engine changes (`_papyr/`)

Proposals. Each one is small and mirrors existing draft handling.

### 4.1 `Scanner::extractMeta()`

- Return `['title' => …, 'draft' => …, 'tags' => string[]]`.
- **Watch the early returns.** The draft flag is worked out *before* the title branches,
  and each branch returns as soon as it finds a title. Tags must be worked out at the same
  point, before any branch, and included in **every** return, including the two
  failed-read returns, which get `tags: []`.

- **Read `papyr:pin`** in the same place as tags. Return `pin: false | true | int`
  (`true` = pinned without a number).
- **Manifest upgrade (added while building):** `Scanner::META_VERSION` (now 2) is stored in
  the manifest. An older manifest makes the next scan re-read every page's markers once,
  even if no file changed, without reporting pages as modified or setting
  `manually_edited`. Without this, existing pages would only pick up a marker after their
  next edit.
- **Reorder the title branches** to match §3a: test the `papyr:title` pattern first. This
  is the same function and the same pass, so no extra I/O.

### 4.2 Manifest rows

- Write `tags` only when non-empty, as `draft` is written only when true. Write `pin` only
  when the page is pinned (`true` or the number).
- On update, **`unset` `tags` and `pin` when their markers are removed**. This mirrors the existing
  `unset($update['draft'])`. Without it, deleted tags would survive in the cache, and the
  cache would disagree with the file.
- Deleting `cache/manifest.json` must still break nothing (ADR-001 §9).

### 4.3 `NavBuilder::insert()`

- Copy `tags` onto each page node (`[]` when absent), and `pin` (`false` when absent).
  **Don't change the sort.** `ksort` stays, so every consumer other than the nav sees
  today's order. Directory nodes get no tags of their
  own. A folder matches through its children (§5.3).
- `tree()` still excludes drafts unless `includeDrafts` is passed, so the filter can never
  reveal a draft. No extra check is needed.

### 4.4 Context

- No new keys. `tree.pages` and `tree.nested` already carry page rows and nodes, so tags
  ride along. `window.PAPYR` does not change either: tags are written into the nav's own
  markup (§5.1), not into a second copy of the tree in JavaScript.

---

## 5. The nav (`nav.php`, site-owned)

### 5.1 Markup

- `papyrNavTree()` adds `data-tags="gospel albums"` (space-separated, escaped) to each page
  `<li>`. The title is already in the link text.
- **Pins:** before printing a level, `papyrNavTree()` reorders that level's nodes per §3b,
  using a stable sort so everything unpinned keeps its existing order. Pinned items get a
  `pn-pinned` class so the stage-two design can mark them subtly if wanted. The default
  styling shows no difference: a pin is about position, not decoration.
- Above `.pn-tree`, a filter region:
  - a search input (`type="search"`, labelled "Filter pages"),
  - a chip row: **All** first, then the tags of the pages visible in this nav, sorted
    alphabetically,
  - a polite live region that reads out "N pages shown".
- **The chip row does not render when no visible page has a tag.** The box still renders.

### 5.2 Progressive enhancement

- The filter region is emitted with `hidden` and revealed by the script. Without
  JavaScript, the visitor sees the full tree, which is today's nav, and no control that
  does nothing.
- No new dependency. Plain JS, roughly 60 lines, and GSAP stays optional, as it is now.

### 5.3 Matching

- **Text:** case-insensitive substring match against the page title, its tags, and the
  names of the folders it sits in, so typing a folder name ("docs") shows that folder's
  pages. *(Folder names added while building, 2026-12-07.)*
- **Chips:** a single choice. Picking a chip shows only pages with that tag. Picking it
  again, or picking **All**, clears it. Text and chip combine with AND.
- **Folders:** a folder stays visible when any page below it matches, and is hidden when
  none do. When the stage-two collapsible folders land, a folder with matches is forced
  open while a filter is active and goes back to its saved state when the filter clears.
- **The active page** is always shown, even when it doesn't match, so the visitor never
  loses their place.
- **Nothing matches:** show "No pages match" with an "All" link. Never show an empty
  sidebar.
- **Clearing:** Escape in the box clears it first. A second Escape keeps the existing
  behaviour of closing the drawer.

### 5.4 State

- The filter is kept in `sessionStorage` (wrapped in try/catch), so it survives clicking
  between pages in the same tab. It is gone in a new tab or session. It is **never** sent
  to the server and never put in the URL.

---

## 6. Admin and authoring

Hand-editing stays the first-class path: open the page and change one line. The admin
writes the **same** lines and nothing else.

**Why this matters now:** the dashboard as of 2026-12-07 lists *"PapyrCMS- overview"*,
*"PapyrCMS- About"* and *"PapyrCMS- Site Map"*. Those are the pages' `<title>`s, and today
they're also the nav and map labels. Under §3a each page can keep its browser-tab title
and show as "About". Without an admin field, though, that means editing every page by
hand.

### 6.1 Add Page: "How Papyr lists this page"

A separate fieldset placed after the content fields (title, meta description, standfirst,
body) and before *Create page*. Grouping them makes it clear these fields change how Papyr
lists the page, not what the page says.

| Field | Writes | Notes |
|---|---|---|
| **Nav label** (optional) | `<!-- papyr:title: … -->` | Written only when non-empty **and** different from Title. Hint text: "Shown in the nav and on the map. Leave blank to use the title." |
| **Tags** (optional) | `<!-- papyr:tags: … -->` | Comma-separated. A `<datalist>` suggests the tags already used on this site, so `hope-punk` doesn't drift into `hopepunk`. Normalised per §3 before writing, and the cleaned result is shown back on the confirmation. |
| **Start as a draft** | `<!-- papyr:draft -->` | Already exists. It moves into this fieldset, unchanged. |
| **Pin to top of folder** | `<!-- papyr:pin -->` or `<!-- papyr:pin: N -->` | A checkbox, plus an optional small number field (1–99) that is enabled only when the box is ticked. Hint text: "Lists this page first in its folder's menu. Add a number to order several pins." |
| *Type* | — | **Not a field.** Once ADR-006 is accepted, the chosen starter implies the type (Release → `release`, Blog → `blog`). An advanced override may come later. |

**Page-name clash (decided 2026-12-08, from the mockup).** Today a name that is
taken is only refused on submit (409). Instead the "page name" field checks as you type,
against the pages the Scanner already knows in the chosen folder:

- A free name shows the current hint: "creates bit.php · never replaces an existing file".
- A taken name replaces it with a warning, **"bit.php already exists. Papyr never
  replaces a file."**, and a **Use bit-2.php** button offering the next free name: `-2`,
  `-3` … up to `-99`, skipping names that are also taken. `bit-2` taken offers `bit-3`, and
  a name that already ends in `-N` is counted from its base. A dash, not `_01`: page names
  allow only `a–z 0–9 -`, and `_` starts the sealed, scanner-invisible names.
- Nothing happens until it is clicked, or another name is typed. **Create page** stays
  disabled while the name is taken or invalid.
- The draft choice stays separate: the hint suggests ticking Draft for a version to compare,
  but never ticks it.
- **The server stays the gate.** `create()` still refuses to overwrite (409). On a 409,
  `pages.php` adds `suggest` (the next free name, worked out the same way at that moment) to
  its reply, so a race between two tabs ends with an offer, not a dead end.
- **Deferred:** saving automatically under a suffixed name. Not until admin page editing
  exists, and then only as an explicit choice.

The starter templates don't change. The markers are placed by the writer after rendering,
the same way the draft marker is placed today, so no starter needs a new variable.

### 6.2 Existing pages: the dashboard row

The page table already shows `draft`, `managed` and `edited` flags per row. Add an
**edit** control on each row that opens a small inline form with the same four fields
(Nav label, Tags, Pin, Draft) pre-filled from the manifest. Saving calls `setMarker()` once per
changed field. The row's flags column also shows the page's tags as small chips.

- This works on **any** page, including hand-made ones Papyr didn't create, because it
  only inserts, replaces or removes a marker line.
- Like `setDraft()` today, this edit is Papyr's own: it **doesn't** set the page's
  `manually_edited` flag.
- The 3D site map's existing publish/draft action stays as it is. It's another caller of
  the same writer.

### 6.3 `PageWriter::setMarker(string $relPath, string $name, ?string $value): bool`

This generalises `setDraft()`. `setDraft()` becomes a thin wrapper around it, so there's
one code path and one set of tests.

- **Names allowed:** `draft` (no value), `pin` (no value, or a number), `title`, `tags`. Anything else is refused. New
  names (such as ADR-006's `type`) are added deliberately, each in its own ADR.
- **`$value === null` removes the marker.** Removing an absent marker returns `false`
  ("nothing to change"), as `setDraft()` does now.
- **Placement:** an existing marker of that name is **replaced in place**. A new one goes
  where `insertMarker()` already puts the draft marker (after a leading PHP block, after
  `<body>`, after `<head>`, or at the top of plain HTML), and the markers stay grouped
  together there. If there's no room in the first 4KB, refuse with the same message
  `setDraft()` gives ("add … by hand").
- **Verify and restore:** write, force a rescan, and check that the manifest now shows the
  intended value (the title, the normalised tags, the draft flag). If it doesn't, **put
  the original bytes back** and fail. This is the safety net `setDraft()` already has.
- **Touches nothing else:** the rest of the file is byte-for-byte identical before and
  after.
- **Malformed markers are refused (added while building):** a marker of that name that
  spans lines or contains `<`/`>` has its `-->` somewhere later in the page, so replacing
  or removing it would delete the page content in between. `setMarker()` refuses (422,
  "fix it by hand") and leaves the file untouched. Other markers on the page still work.

### 6.4 Cleaning values (new safety rule)

The draft marker carries no text. `title` and `tags` carry text someone typed, written
**inside an HTML comment in a PHP file**. Before any value is written:

| Risk | Rule |
|---|---|
| `-->` closes the comment early and leaks the rest onto the page | Remove every `--` (replace with an en dash `–`) and every `>` |
| `<?` would start PHP in the page | Remove every `<`. This is the same principle as `create()`'s existing "PHP from a form field" refusal. |
| A line break splits the marker | Collapse all whitespace, including line breaks, to single spaces |
| Control characters | Removed |
| Length | Title is capped at 80 characters. Tags follow §3's caps. |
| Pin number | Digits only, 1–99. Anything else writes an unnumbered pin. |
| Empty after cleaning | Treated as "remove the marker" |

The cleaned value is what gets written **and** what is shown back to the admin, so what
they see is what the file says. Hand-typed markers get the same cleaning when the scanner
**reads** them, so a bad hand edit can never put markup into the nav.

## 7. Philosophy check (must remain true)

- [ ] Deleting `cache/manifest.json` breaks nothing. Tags are rebuilt from the files.
- [ ] Removing `_papyr/` leaves a working site. The marker is an inert comment.
- [ ] Hand-editing a page's tags is always safe. The next scan picks them up, including
      removal.
- [ ] No file outside the page itself stores a page's tags.
- [ ] The nav's structure with "All" selected is identical to the nav before this ADR.
- [ ] A site with no tags shows no chips.
- [ ] The filter never shows a draft.
- [ ] A page without a `papyr:title` marker keeps the label it has today.
- [ ] A site with no pins has exactly today's nav order. Pins never change the map's, the
      dashboard's or any viewer's order.
- [ ] The admin writes only marker lines. Every other byte of a page is unchanged by a
      marker edit.
- [ ] A failed marker write leaves the file exactly as it was.
- [ ] No build step and no new dependency.

---

## 8. Acceptance checks (to write with the code)

**Unit (`_papyr/tests/`):**

- `extractMeta` finds tags when the page has a `<title>`, an `<h1>`, a `papyr:title`, or
  no title at all (the early-return trap in §4.1).
- Normalisation: case, spaces to hyphens, bad characters dropped, duplicates removed, the
  12-tag and 32-character caps.
- First marker wins. A marker past 4KB is ignored.
- Title order: the marker beats `<title>` and `<h1>`. `<title>` beats `<h1>`. With nothing,
  the humanised filename. A marker past 4KB falls through to `<title>`.
- The manifest drops `tags` when the marker is removed. A rescan after deleting the
  manifest gives the same tags.
- `NavBuilder::tree()` carries tags on page nodes and still excludes drafts.

**Pins:**

- In one folder: `pin: 2`, `pin: 1`, an unnumbered pin, unpinned pages and a sub-folder
  come out in the order pin 1, pin 2, the unnumbered pin, then everything else in today's
  order.
- A pinned page in `docs/` stays in `docs/`. A pin in `docs/index.php` doesn't move the
  `docs` folder in its parent.
- `NavBuilder::tree()`'s order is identical with and without pins (only the nav reorders).
- A pinned draft is absent for visitors. Filtering keeps pins on top among the matches.
- `pin: abc` and `pin: 0` are read as unnumbered pins.

**Writer (`pages-test.php`):**

- `setMarker()` with `title` and `tags`: insert, replace in place, remove. The rest of the
  file is byte-identical in each case (compare against the original with the marker line
  taken out).
- Every placement case `setDraft()` already passes (leading PHP block, `<body class>`, no
  `<body>`, plain HTML, long `<head>`, inline marker) passes for the new names.
- Cleaning: `a --> b`, `<?php x ?>`, line breaks and over-long input are all written
  safely. Empty after cleaning removes the marker.
- Unknown marker names are refused. A forced verify failure restores the original bytes.
- `setDraft()` behaves exactly as before, now as a wrapper.
- Add Page: Nav label equal to Title writes no marker. Tags are written normalised.

**HTTP / browser:**

- An untagged site renders no chip row, and its sidebar matches the current markup apart
  from the hidden filter region.
- A tagged site: each chip filters correctly. Ancestor folders stay, empty folders hide,
  and the active page stays.
- No JavaScript: the full tree shows and the filter region stays hidden.
- A draft with a matching tag never appears for a visitor.

---

## 9. Docs to keep in agreement

- `CLAUDE.md`: the Scanner section (the tags marker, the new title order, the 4KB limit,
  the manifest `tags` field)
  and the NavBuilder section (tags on page nodes).
- `README.md`: one line under "Content pages" on tagging a page, and one on setting a
  short label with `papyr:title`.
- `UPGRADING.md`: a site with a custom `nav.php` gets nothing until it adds the filter
  region. Nothing breaks, because the extra data attribute is harmless.
- `CHANGELOG.md`.
- The dashboard's Add Page help text and the row edit form's hint lines.

---

## 10. Explicitly NOT in this ADR

- Virtual folders, or any grouping that differs from the directory tree.
- Tag archive pages or tag URLs.
- Ordering or sorting the nav by tag.
- Pinning folders, or moving a page above its folder. Revisit only with a real need.
- Pins anywhere other than the nav (map, dashboard, viewers).
- Multi-select chips (OR/AND across several tags). Revisit only if a site actually needs it.
- Tag colours or icons.
- Using tags in the 3D site map. A natural follow-up, but a separate change.
- The stage-two visual redesign (rail, Settings pocket), which gets its own ADR.
