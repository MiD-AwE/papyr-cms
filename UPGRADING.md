# Upgrading Papyr

1. Back up the site folder.
2. First time only (0.1.x → 0.2.0): `php _papyr/bin/migrate-config.php` — moves `sites.json`,
   `secret.php`, `invite.php` from `_papyr/config/` to `_config/` and writes `_config/.htaccess`.
   Use `--dry-run` to preview. Safe to re-run.
3. Replace `_papyr/` with the new release.
4. In `_papyr/`: `composer install`, then `composer dump-autoload -o`. No shell on the host
   (FTP only)? Run them locally and upload the changed `vendor/` files — see
   *Uploading by FTP* below.
5. Open the site, sign in, confirm the theme panel's Commit button shows.
6. Check your site's `"plugins"` list against `_papyr/config/sites.json.example` — see
   below. An upgrade never edits your `sites.json`, so a release that ships a new boot
   plugin leaves it switched off.

## Uploading by FTP: the `vendor/` files a release changes

`_papyr/vendor/` is git-ignored, so a clone or a release archive does not carry it, and
uploading `_papyr/` from a git checkout leaves the server's old copy in place. Run
`composer install` in `_papyr/` locally, then upload the files the release changed:

**0.2.1** adds one engine class, `Papyr\Core\Sections`. Against 0.2.0, exactly two files
under `vendor/` change, each by one line mapping that class to `core/Sections.php`:

- `_papyr/vendor/composer/autoload_classmap.php`
- `_papyr/vendor/composer/autoload_static.php`

Upload both, together with `_papyr/core/Sections.php`. (`vendor/composer/installed.php`
also differs, but only in the git commit it records for the root package; nothing reads
it at runtime, so uploading it is optional.) No library under `vendor/` changed — Twig
and the Symfony polyfills are the same versions.

If those two files are left stale, the engine still works: the autoloader is optimised
but not authoritative, so a class missing from the map is found through the PSR-4 rule
(`Papyr\Core\` → `core/`), which was checked with 0.2.0's `vendor/` against 0.2.1's
code. Upload them anyway — the map is what an optimised autoloader is for — and they
become **required** if you ever build with `composer dump-autoload --classmap-authoritative`.

## Boot plugins are opt-in, and your config is not upgraded

A plugin that registers data for another plugin to draw runs at boot, which only happens
if your site's entry in `_config/sites.json` lists it:

```json
"plugins": ["research-map"]
```

`sites.json` is yours — `migrate-config.php` moves it from `_papyr/config/` to `_config/`
once and nothing touches it again, and `_config/sites.json` is git-ignored so it never
arrives in a clone. **So this list does not travel.** Every new install and every other
deployment needs the line added by hand, and `sites.json.example` is the only place to
find out which plugins exist.

`research-map` is the one that ships today. Without it, R&D report pages still render
their claim cards and the 3D site map simply has no claim nodes on it — which is a
perfectly valid-looking map, so nothing tells you the line is missing.
`php _templates/http-test.php` counts the nodes and fails at zero; run it after
deploying. A name in the list with no matching folder in `_plugins/` or
`_papyr/plugins/` is skipped with a line in the PHP error log, so copying the example
onto a site that lacks the plugin is harmless.

Claim nodes hang off the page that owns the topic, and a **draft** page is not on a
visitor's map — so a drafted report page shows no claim nodes to anyone but a signed-in
admin. That is by design, and it is why `demo/` is written as drafts (ADR-004 §7).

## A site copy of `list.html.twig` that calls `papyr_sections()`

A site copy of `_templates/sections/list.html.twig` that sets
`{% set known = papyr_sections() %}` needs an engine that has `papyr_sections()` — **0.2.1** or later
(`Version::ENGINE`; see `CHANGELOG.md`). Against an older engine every
page built from sections fails to render (*Unknown "papyr_sections" function*), so Add
Page refuses it. Upgrade the engine before deploying such a copy; going back, put a fixed
`known` list in its place.

## Web server permissions

Secret files are `0640`, group = the web server's group (XAMPP: `daemon`; Debian/Ubuntu: `www-data`).
If login says the secret file is *unreadable*: `sudo chgrp <web-group> _config/secret.php`.
Apache: the engine writes the deny rules itself, never overwriting an existing `.htaccess`.
`_config/`, `data/comments/` and `_trash/` deny everything; `_papyr/templates/` (shipped)
denies `*.twig` sources. `_templates/` denies `.twig`, `.php`, `.phtml` and `.json`, because
that folder can hold CLI scripts as well as sources (this site's `make-demo.php` writes
pages); the engine writes that rule the first time a page boots, and CSS, JS and images
there are still served (ADR-004 E9).

**Check `_templates/.htaccess` when you upgrade.** Engines before **0.2.1** wrote a
twig-only rule there, and the engine never overwrites an existing `.htaccess` — so a site
that already has one keeps the old rule, and any `.php` in `_templates/` stays runnable by
a request. If yours reads `<FilesMatch "\.twig$">`,
delete it and load any page (the engine writes the wide rule), or change the pattern to
`\.(twig|php|phtml|json)$` by hand.
Nginx ignores `.htaccess`; add the equivalents yourself:

```nginx
location ^~ /_config/       { deny all; }
location ^~ /data/comments/ { deny all; }
location ^~ /_trash/        { deny all; }
location ~ \.twig$          { deny all; }
location ^~ /_papyr/plugins/  { location ~ \.(twig|php|phtml|json)$ { deny all; } }
location ^~ /_plugins/         { location ~ \.(twig|php|phtml|json)$ { deny all; } }
location ^~ /data/research/    { deny all; }
location ^~ /_templates/       { location ~ \.(twig|php|phtml|json)$ { deny all; } }
```

`data/research/` holds claims that may be private, so it is denied outright, like
`_config/`. `_templates/` holds the starters, the band kit and CLI scripts, one of which
writes pages: the `^~` prefix keeps any `location ~ \.php$` handler elsewhere in your
config from ever running a script there, and the nested rule denies source and scripts
while the band kit's CSS and JS stay served — the same split as `_templates/.htaccess`.
The two plugin folders work the same way: plugin code and `plugin.json` are denied, the
plugins' own assets are served. Under `^~` the top-level `\.twig$` rule no longer reaches
inside these three folders, which is why each nested rule lists `twig` itself.

Writable by the web server's group (`daemon` / `www-data` below; it's the same lesson as the
secret files, and the next install shouldn't have to rediscover it):

- `data/themes/`, `data/comments/` and `_papyr/cache/`.
- Add Page: the site root and every folder pages are created in (e.g. `docs/`), so the engine
  can create files there and `_trash/` at the root.

```sh
sudo chgrp daemon . docs data/themes data/comments _papyr/cache
sudo chmod 775    . docs data/themes data/comments _papyr/cache
```

`_papyr/` and `_config/` stay **non-writable** by the web server (`755` / `750`, owned by you):
the engine never writes its own code, and `_config/` is written only by the CLI tools. Only
`_papyr/cache/` inside the engine is writable. If Add Page reports *could not write* or *could not
create folder*, the message names the site-relative path; the full path is in the PHP error log.

### Hand-made pages

Pages you wrote yourself (uploaded over SFTP, or edited in your editor) are usually owned by
you with mode `644`, so the web server can read them but not write them. Publish and Make draft
edit the page file in place, so on those pages the site map's card disables both buttons and
says the file isn't writable. Papyr never changes ownership itself. To let it toggle drafts on a
hand-made page, give that file to the web server's group:

```sh
sudo chgrp daemon about.php
chmod 664         about.php
```

You keep ownership and can still edit the file by hand. Or skip this and add or remove
`<!-- papyr:draft -->` in your editor; Papyr picks it up on the next scan. Pages made with Add
Page or "New page here" are created by the web server, so they are writable already.
