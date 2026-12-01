# data/blog/

Read at request time by `_plugins/blog/`, which a page opts into with a `feed`
band (`{type: 'feed', plugin: 'blog'}` — the **Blog** starter does this). One
page is both the feed and the post viewer: a post is shown when the URL carries
`?p=slug`.

```
data/blog/
├── index.json          optional, and only an optimisation
└── posts/{slug}.json   one post each — this is the actual content
```

`index.json` is a plain array (or `{"posts": [ … ]}`) of
`{slug, title, date, topic, excerpt}`. **It is optional:** with no index the
plugin discovers `posts/*.json` and reads the metadata out of each, so "drop a
file in" is literally true. Write an index once the folder gets big enough that
opening every file per request matters.

Either way the feed only lists slugs that resolve to a readable file in
`posts/`, so a stale index row cannot produce a dead link. Rows are sorted by
`date`, newest first.

A slug must match `[a-z0-9][a-z0-9_-]*`. Each post gets its own comment thread,
keyed `post-{slug}`, so comments follow the post rather than the page it is
being read through.

Block types, with anything else rendering nothing: `p` · `heading` ·
`subheading` · `quote` · `list` · `code` · `hr` · `image` · `media`.
`media` takes a provider and an id (`youtube` or `soundcloud`), never a pasted
iframe, and loads nothing third-party until a visitor clicks.

`_plugins/blog/plugin.php` is the authority on this format.
`data/blog/posts/example-first-post.json` is a sample — **delete it before you
publish.**

Unlike the sketch in `DESIGN-json-driven-blog.md` §2, the data lives in `data/`
rather than `assets/data/`: `data/` is where this engine keeps flat-file state,
and both folders are already invisible to the Scanner.
