# data/research/

One JSON file per research topic. Each is read at request time by two plugins
that never decide anything themselves, so a claim cannot look one way on its
page and another way on the map:

- `_plugins/research/` renders the claims as status cards on the page named
  after the file (`rnd-report.json` → `rnd-report.php`; `docs-decay.json` →
  `docs/decay.php`).
- `_plugins/research-map/` puts the same claims on the 3D site map as
  `map.nodes`, in the same four colours. It is a **boot** plugin, so it only
  runs once `"plugins": ["research-map"]` is listed for this site in
  `_config/sites.json` — a line deliberately left for Chuck, since
  `TEMPLATES.md` rule 2 says agents never touch `_config/`.

The four states are `MapTree::STATUS_COLORS` (ADR-002 §6.6) and are never
re-themed: **proven · caution · disproven · open**. Anything else, including a
typo, becomes `open` in both renderers.

**This folder is not web-served** (`.htaccess` above). It has to be, because a
claim marked `"visibility": "private"` is dropped server-side for non-admins —
which would mean nothing if the file itself could be fetched.

## Shape

```json
{
  "topic": "Decay model",
  "updated": "2026-11-30",
  "intro": "One or two sentences about the topic.",
  "claims": [
    {
      "id": "decay-holds",
      "claim": "The decay term holds below 40 °C.",
      "status": "proven",
      "note": "n=40, two rigs, same result.",
      "updated": "2026-11-20",
      "evidence": { "label": "Run log", "href": "docs/overview.php" }
    },
    {
      "id": "decay-above-40",
      "claim": "Above 40 °C the term drifts.",
      "status": "caution",
      "parent": "decay-holds"
    },
    {
      "id": "decay-internal",
      "claim": "An unpublished result.",
      "status": "open",
      "visibility": "private"
    }
  ]
}
```

`id` must match `[A-Za-z0-9_.:/#-]{1,200}` — the same pattern
`MapTree::cleanNode()` enforces, so a claim that renders is always also a legal
map node. `parent` nests a claim under a sibling claim in the same file; an
unknown parent falls back to the topic node rather than being dropped.

`_plugins/research/lib.php` is the one reader both plugins use; it is the
authority on this format.
