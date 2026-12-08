<?php
declare(strict_types=1);

/*
 * PapyrCMS site spine. Two halves (ADR-002 Phase A):
 *
 *   BOOT   — this file's top level. Engine requires, session, roles, page
 *            key, theme lookup, nav tree. Prints nothing, so it can (and
 *            should) run before any output:
 *
 *              <?php declare(strict_types=1);
 *              define('PAPYR_DEFER_NAV', true);
 *              for ($_d = __DIR__; !file_exists($_d . '/nav.php') && dirname($_d) !== $_d; $_d = dirname($_d));
 *              require_once $_d . '/nav.php';
 *              unset($_d);
 *              ?>
 *              <!DOCTYPE html> … <body>
 *              <?php papyr_nav(); ?>
 *
 *   RENDER — papyr_nav(): sidebar, drawer, theme panel, comments assets.
 *
 * Older pages that include this file inside <body> without defining
 * PAPYR_DEFER_NAV still work: the last line renders immediately. They only
 * get a session while PHP is still buffering output (see papyr_nav()).
 *
 * The engine always lives at _papyr/ relative to this file's directory.
 */

use Papyr\Core\Context;
use Papyr\Core\Comments;
use Papyr\Core\MemberAuth;
use Papyr\Core\NavBuilder;
use Papyr\Core\Session;
use Papyr\Core\TemplateEngine;
use Papyr\Core\UrlResolver;
use Papyr\Core\Version;

$_papyrEngine = __DIR__ . '/_papyr';
$_papyrReady  = false;   // flips true once boot completes; papyr_nav() renders nothing until then
if (!is_dir($_papyrEngine)) {
    // Degrade to plain PHP pages rather than a fatal: papyr_nav() is still
    // defined (top-level functions bind at compile time) and renders nothing.
    error_log('[PapyrCMS] Engine not found at ' . $_papyrEngine . ' — pages render without nav.');
    return;
}

require_once $_papyrEngine . '/vendor/autoload.php';
require_once $_papyrEngine . '/bootstrap.php';   // $sites, $scanner, $config
require_once $_papyrEngine . '/api/load-theme.php';

// Single managed site
$_papyrSiteKey  = (string) array_key_first($sites);
$_papyrSiteConf = $sites[$_papyrSiteKey] ?? [];
$_papyrSiteRoot = rtrim($_papyrSiteConf['root'] ?? __DIR__, '/');
$_papyrLabel    = $_papyrSiteConf['label'] ?? ($config['cms']['name'] ?? 'Papyr CMS');

// A hand-made _templates/ gets its deny-Twig-source rule the first time any
// page boots (one is_dir per request; an existing .htaccess is never touched).
TemplateEngine::siteDir($_papyrSiteRoot);

// URL base path for nav links, assets, and API calls — resolved once from
// the request environment (SCRIPT_NAME vs. the site root's filesystem path),
// never from sites.json's "url" field. Same code yields "/papyr-cms" locally
// and "" on a production vhost rooted at the site.
$_papyrBasePath = UrlResolver::basePath($_papyrSiteRoot);
$_papyrUrlBase  = $_papyrBasePath . '/';

// Session — per-install name, cookie scoped to the base path. Must run
// before output; if it can't, the visitor is treated as signed out and
// papyr_nav() logs which page needs migrating to the boot-first pattern.
Session::start($_papyrBasePath);

// Roles. Participants unlock comments with the invite password (never admin
// rights); admins count as participants. See Papyr\Core\MemberAuth.
$_papyrIsAdmin = Session::isAdmin();
$_papyrIsMember = MemberAuth::isMember();
$_papyrRole     = $_papyrIsAdmin ? 'admin' : ($_papyrIsMember ? 'member' : 'visitor');

// Live page tree (Scanner respects TTL; won't re-scan within scan_ttl_seconds).
// $_papyrPages is the raw manifest (drafts included) for server-side use; the
// context only carries drafts when the viewer is admin.
$_papyrPages     = $scanner->getPages($_papyrSiteKey);
$_papyrCtxPages  = $_papyrIsAdmin ? $_papyrPages : array_filter($_papyrPages, fn($pg) => empty($pg['draft']));

// This page: key (shared by themes and comments), path, saved theme.
$_papyrPageFile = $_SERVER['SCRIPT_FILENAME'] ?? __FILE__;
$_papyrPageKey  = papyr_page_key($_papyrPageFile, $_papyrSiteRoot);
$_papyrActive   = ltrim(str_replace($_papyrSiteRoot, '', realpath($_papyrPageFile) ?: ''), '/');
$_papyrTheme    = papyr_load_theme($_papyrPageFile, $_papyrSiteRoot);   // saved values, [] if none
$_papyrPageRow  = $_papyrPages[$_papyrActive] ?? [];

// One read-only context (ADR-002 §5.1). Everything that renders reads this
// through papyr(); it works however this file was required.
Context::boot(new Context(
    ready: true,
    site: [
        'key'           => $_papyrSiteKey,
        'label'         => (string) $_papyrLabel,
        'basePath'      => $_papyrBasePath,
        'url'           => (string) ($_papyrSiteConf['url'] ?? ''),
        'engineVersion' => Version::ENGINE,
        'invites'       => MemberAuth::configured(),
        'comments'      => Comments::invitation($_papyrSiteConf),
    ],
    page: [
        'key'        => (string) $_papyrPageKey,
        'path'       => $_papyrActive,
        'title'      => (string) ($_papyrPageRow['title'] ?? ''),
        'draft'      => !empty($_papyrPageRow['draft']),
        'cmsManaged' => !empty($_papyrPageRow['cms_managed']),
        'modified'   => (int) ($_papyrPageRow['mtime'] ?? 0),
        'theme'      => [
            'values' => array_merge(papyr_theme_defaults(), $_papyrTheme),
            'source' => $_papyrTheme === [] ? 'default' : 'page',
        ],
    ],
    tree: [
        'pages'  => $_papyrCtxPages,
        'nested' => NavBuilder::tree($_papyrCtxPages, includeDrafts: $_papyrIsAdmin),
    ],
    user: [
        'role'        => $_papyrRole,
        'displayName' => $_papyrIsMember ? MemberAuth::displayName() : '',
        'csrf'        => $_papyrIsMember ? Session::csrfToken() : '',
    ],
    theme: [
        'tokens'   => array_keys(papyr_theme_defaults()),
        'defaults' => papyr_theme_defaults(),
        'swatches' => papyr_swatches_enumerate($_papyrSiteRoot . '/data/swatches'),
    ],
    ai: $ai->configured(),
    root: $_papyrSiteRoot,
));

// Boot-only plugins (ADR-002 §6.3): the one config-driven case, because their
// providers must exist before any page renders. sites.json → "plugins": [...]
// at the top level, or inside this site's entry.
Papyr\Core\Plugins::boot(
    array_merge((array) ($config['plugins'] ?? []), (array) ($_papyrSiteConf['plugins'] ?? [])),
    Context::current()
);
unset($_papyrCtxPages, $_papyrPageRow);

// DEPRECATED aliases (0.2.x, removed in 0.3) for pages and partials written
// before papyr(). Populated from the context; only visible when this file
// was required at file scope. New code: papyr().
$_papyrCsrf        = papyr()->user['csrf'];
$_papyrInviteReady = papyr()->site['invites'];
$_papyrTree        = NavBuilder::tree($_papyrPages);   // nav tree, drafts never shown

$_papyrReady = true;

/**
 * Pins (ADR-005 §3b), applied per directory level, in the nav only: pinned
 * pages first — numbered pins by number, then unnumbered pins — then
 * everything else exactly as NavBuilder ordered it. Stable, so equal pins and
 * all unpinned items keep their alphabetical order. Folders are never pinned.
 */
function papyrNavPinOrder(array $nodes): array
{
    $rank = static function (array $n): int {
        $pin = empty($n['is_dir']) ? ($n['pin'] ?? false) : false;
        if (is_int($pin)) return $pin;          // 1–99
        return $pin === true ? 100 : 1000;      // unnumbered pins, then the rest
    };
    $list = array_values($nodes);
    $keys = array_keys($list);
    usort($keys, static fn(int $a, int $b): int => [$rank($list[$a]), $a] <=> [$rank($list[$b]), $b]);
    return array_map(static fn(int $k): array => $list[$k], $keys);
}

// Recursive renderer — outputs <li> elements into the <ul> below
function papyrNavTree(array $nodes, string $active, int $depth = 0, string $urlBase = '/'): void
{
    foreach (papyrNavPinOrder($nodes) as $node) {
        if ($node['is_dir']) {
            echo '<li class="pn-dir">';
            echo '<span class="pn-dir-label">'
                . htmlspecialchars($node['title'], ENT_QUOTES, 'UTF-8')
                . '</span>';
            if (!empty($node['children'])) {
                echo '<ul>';
                papyrNavTree($node['children'], $active, $depth + 1, $urlBase);
                echo '</ul>';
            }
            echo '</li>';
        } else {
            $href  = $urlBase . htmlspecialchars($node['path'], ENT_QUOTES, 'UTF-8');
            $label = htmlspecialchars($node['title'], ENT_QUOTES, 'UTF-8');
            $classes = array_filter([
                $node['path'] === $active ? 'pn-active' : '',
                !empty($node['pin']) ? 'pn-pinned' : '',     // position only; unstyled by default
                !empty($node['draft']) ? 'pn-draft' : '',    // only ever present for the admin
            ]);
            $cls   = $classes === [] ? '' : ' class="' . implode(' ', $classes) . '"';
            // Tags for the nav filter (ADR-005 §5.1). Empty until the Scanner reads
            // papyr:tags; the attribute is simply left off when there are none.
            $tags  = array_filter((array) ($node['tags'] ?? []), 'is_string');
            $data  = $tags === [] ? '' : ' data-tags="' . htmlspecialchars(implode(' ', $tags), ENT_QUOTES, 'UTF-8') . '"';
            if (!empty($node['draft'])) {
                // The title may be shortened to fit; the badge never is.
                $label = '<span class="pn-label">' . $label . '</span><span class="pn-badge">draft</span>';
            }
            echo "<li{$cls}{$data}><a href=\"{$href}\">{$label}</a></li>";
        }
    }
}
/** The read-only request context (ADR-002 Phase C). Safe to call from any scope. */
function papyr(): Context
{
    return Context::current();
}

/**
 * Render a plugin where called (ADR-002 §6.3) — calling it is the opt-in.
 *   <?php papyr_plugin('site-map'); ?>
 *   <?php papyr_plugin('site-map', ['height' => '80vh']); ?>
 * Renders nothing (never a fatal) when the engine or the plugin is missing.
 */
function papyr_plugin(string $name, array $options = []): void
{
    if (!class_exists(Context::class) || !Context::current()->ready) {
        return;
    }
    Papyr\Core\Plugins::render($name, Context::current(), $options);
}

/**
 * Render a comment thread where called — one per block, unique id per page:
 *   <?php papyr_comments('pricing'); ?>
 * Renders nothing (never a fatal) when the engine is missing, so pages may
 * call it unguarded. The implementation lives in the comments partial.
 */
function papyr_comments(string $block): void
{
    if (!class_exists(Context::class) || !Context::current()->ready) {
        return;
    }
    include_once __DIR__ . '/_papyr/templates/partials/comments.php';
    papyr_comments_render($block);
}

/**
 * Render half: sidebar, mobile drawer, theme panel, comments assets.
 * Call once, right after <body>. Safe to call twice (second call is a no-op).
 */
function papyr_nav(): void
{
    static $rendered = false;
    if (!class_exists(Context::class)) {   // engine folder missing → plain pages, no nav, no fatal
        return;
    }
    $p = Context::current();
    if ($rendered || !$p->ready) {
        return;
    }
    $rendered = true;

    // Local names for the template below — read from the context, never from
    // globals, so this works however nav.php was required.
    $_papyrEngine      = __DIR__ . '/_papyr';
    $_papyrTheme       = $p->page['theme']['values'];
    $_papyrUrlBase     = $p->url();
    $_papyrLabel       = $p->site['label'];
    // Visitors never see drafts. The admin sees them in place, marked, so the
    // list of unfinished pages is in view on every page (ADR-001 §5 badge).
    $_papyrTree        = NavBuilder::tree($p->tree['pages'], includeDrafts: $p->isAdmin());
    $_papyrActive      = $p->page['path'];
    $_papyrIsMember    = $p->isMember();
    $_papyrInviteReady = $p->site['invites'];

    if (!Session::active()) {
        error_log('[PapyrCMS] No session on ' . ($_SERVER['SCRIPT_NAME'] ?? '?')
            . ' (' . (Session::failure() ?? 'not started') . '). Admin and invite sign-ins'
            . ' are ignored on this page — boot nav.php before output (see the top of nav.php).');
    }
?>
<script>
/* Papyr browser context (ADR-002 §5.2). Read-only: the theme panel, comments
   and plugins read this instead of building their own config objects. */
window.PAPYR = Object.freeze(<?= json_encode(
    $p->browser(), JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
) ?>);
Object.freeze(window.PAPYR.api);
</script>
<style>
/* Token defaults — canonical source (cascade: papyr_theme_css() overrides below) */
<?php echo file_get_contents($_papyrEngine . '/templates/cms/tokens.css'); ?>

/* Component overrides: saved theme or defaults from papyr_theme_css() */
:root {
  /* theme tokens — injected by papyr_theme_css() */
<?php echo papyr_theme_css($_papyrTheme); ?>
}

/* ==============================================================
   Nav sidebar
   ============================================================== */
#papyr-nav {
  position: fixed; top: 0; left: 0; bottom: 0; z-index: 100;
  width: 220px;
  background: var(--card-bg);
  border-right: 1px solid var(--border-bright);
  backdrop-filter: blur(16px); -webkit-backdrop-filter: blur(16px);
  display: flex; flex-direction: column;
  font-family: 'SFMono-Regular', Consolas, 'Liberation Mono', monospace;
  overflow-y: auto;
  padding-bottom: 3.5rem;
}

.pn-brand {
  padding: 1.2rem 1rem 1rem;
  border-bottom: 1px solid var(--border);
  flex-shrink: 0;
}
.pn-brand a {
  color: var(--accent);
  text-decoration: none;
  font-size: .6rem;
  letter-spacing: .38em;
  text-transform: uppercase;
  font-weight: 700;
  text-shadow: 0 0 14px color-mix(in srgb, var(--accent) 45%, transparent);
  display: block;
}
.pn-brand a:hover { opacity: .8; }

.pn-tree, .pn-tree ul { list-style: none; margin: 0; padding: 0; }
.pn-tree { padding: .4rem 0; flex: 1; }

.pn-tree a {
  display: block;
  padding: .38rem .9rem .38rem 1rem;
  font-size: .68rem;
  letter-spacing: .05em;
  color: var(--text-dim);
  text-decoration: none;
  border-left: 2px solid transparent;
  transition: color .15s, border-color .15s, background .15s;
  white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
  animation: pn-slide-in .35s ease backwards;
}

/* Staggered CSS animation — works without GSAP */
.pn-tree > li:nth-child(1)   a { animation-delay: .03s; }
.pn-tree > li:nth-child(2)   a { animation-delay: .07s; }
.pn-tree > li:nth-child(3)   a { animation-delay: .11s; }
.pn-tree > li:nth-child(4)   a { animation-delay: .15s; }
.pn-tree > li:nth-child(5)   a { animation-delay: .19s; }
.pn-tree > li:nth-child(6)   a { animation-delay: .23s; }
.pn-tree > li:nth-child(7)   a { animation-delay: .27s; }
.pn-tree > li:nth-child(8)   a { animation-delay: .31s; }
.pn-tree > li:nth-child(n+9) a { animation-delay: .34s; }

@keyframes pn-slide-in {
  from { opacity: 0; transform: translateX(-8px); }
  to   { opacity: 1; transform: none; }
}

.pn-tree a:hover {
  color: var(--text);
  border-left-color: color-mix(in srgb, var(--accent) 45%, transparent);
  background: color-mix(in srgb, var(--accent) 4%, transparent);
}
.pn-tree li.pn-active > a {
  color: var(--accent);
  border-left-color: var(--accent);
  background: color-mix(in srgb, var(--accent) 6%, transparent);
  text-shadow: 0 0 8px color-mix(in srgb, var(--accent) 30%, transparent);
}

.pn-dir-label {
  display: block;
  padding: .65rem .9rem .18rem 1rem;
  font-size: .5rem;
  letter-spacing: .3em;
  text-transform: uppercase;
  color: var(--text-dim);
  opacity: .42;
  cursor: default;
  user-select: none;
}
.pn-dir > ul { padding-left: .7rem; }

/* Offset page content to the right of the sidebar */
body {
  background: var(--bg);
  color: var(--text);
  margin-left: 220px;
}

/* ==============================================================
   Nav filter (ADR-005 §5) — hides pages, never rearranges them.
   Emitted hidden; the script below reveals it, so without JS the
   visitor sees the full tree and no dead control.
   ============================================================== */
.pn-filter {
  padding: .6rem .8rem .5rem;
  border-bottom: 1px solid var(--border);
  flex-shrink: 0;
}
.pn-filter[hidden] { display: none; }
.pn-filter input {
  width: 100%; box-sizing: border-box;
  font: inherit; font-size: .68rem; letter-spacing: .04em;
  color: var(--text);
  background: color-mix(in srgb, var(--text) 4%, transparent);
  border: 1px solid var(--border);
  border-radius: 6px;
  padding: .42rem .55rem;
}
.pn-filter input::placeholder { color: var(--text-dim); opacity: .7; }
.pn-filter input:focus {
  outline: none;
  border-color: color-mix(in srgb, var(--accent) 60%, transparent);
  box-shadow: 0 0 0 2px color-mix(in srgb, var(--accent) 18%, transparent);
}
.pn-chips { display: flex; flex-wrap: wrap; gap: .3rem; margin-top: .45rem; }
.pn-chips[hidden] { display: none; }
.pn-chips button {
  font: inherit; font-size: .58rem; letter-spacing: .06em;
  color: var(--text-dim); background: none; cursor: pointer;
  border: 1px solid var(--border); border-radius: 999px;
  padding: .16rem .5rem;
}
.pn-chips button:hover { color: var(--text); }
.pn-chips button[aria-pressed="true"] {
  color: var(--accent);
  border-color: color-mix(in srgb, var(--accent) 60%, transparent);
  background: color-mix(in srgb, var(--accent) 8%, transparent);
}
.pn-tree li.pn-draft > a { font-style: italic; opacity: .72; display: flex; align-items: center; gap: .35rem; }
.pn-tree li.pn-draft .pn-label { min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.pn-tree li.pn-draft > a:hover { opacity: 1; }
.pn-badge {
  flex-shrink: 0; padding: 0 .4rem;
  font-size: .55rem; font-style: normal; letter-spacing: .08em;
  border: 1px dashed color-mix(in srgb, var(--accent2, #e0672a) 70%, transparent);
  color: var(--accent2, #e0672a); border-radius: 999px; vertical-align: 1px;
}
.pn-chips button.pn-chip-draft { border-style: dashed; }
.pn-chips button.pn-chip-draft[aria-pressed="true"] {
  color: var(--accent2, #e0672a);
  border-color: color-mix(in srgb, var(--accent2, #e0672a) 70%, transparent);
  background: color-mix(in srgb, var(--accent2, #e0672a) 8%, transparent);
}
.pn-empty {
  padding: .6rem 1rem; font-size: .66rem; color: var(--text-dim);
}
.pn-empty[hidden] { display: none; }
.pn-empty button {
  font: inherit; color: var(--accent); background: none; border: 0;
  padding: 0; cursor: pointer; text-decoration: underline;
}
.pn-sr {
  position: absolute; width: 1px; height: 1px; overflow: hidden;
  clip: rect(0 0 0 0); white-space: nowrap;
}

/* Drawer footer: settings / unlock entry point (shown in the mobile drawer) */
.pn-foot { display: none; }
.pn-foot button {
  width: 100%; text-align: left; font: inherit; font-size: .68rem; letter-spacing: .05em;
  color: var(--text-dim); background: none; border: 0; border-top: 1px solid var(--border);
  padding: .8rem 1rem; cursor: pointer;
}
.pn-foot button:hover { color: var(--accent); }

#pn-burger, #pn-scrim { display: none; }

/* ==============================================================
   Mobile: off-canvas drawer behind a hamburger
   ============================================================== */
@media (max-width: 640px) {
  body { margin-left: 0; }

  #pn-burger {
    display: grid; place-items: center;
    position: fixed; top: 10px; left: 10px; z-index: 600;
    width: 42px; height: 42px; border-radius: 10px;
    background: var(--card-bg); color: var(--accent);
    border: 1px solid var(--border-bright);
    backdrop-filter: blur(12px); -webkit-backdrop-filter: blur(12px);
    font-size: 1.25rem; line-height: 1; cursor: pointer;
  }
  #papyr-nav {
    width: min(280px, 82vw); z-index: 550; padding-bottom: 0;
    transform: translateX(-100%); transition: transform .25s ease;
    padding-top: 52px; background: var(--bg-deep, var(--bg));
  }
  body.pn-open #papyr-nav { transform: none; box-shadow: 0 0 40px rgb(0 0 0 / .5); }
  body.pn-open #pn-scrim {
    display: block; position: fixed; inset: 0; z-index: 540; background: rgb(0 0 0 / .45);
  }
  .pn-tree a { font-size: .85rem; padding: .7rem 1rem; }
  .pn-filter input { font-size: 16px; }
  .pn-foot { display: block; }

  /* Settings live in the drawer on phones; the floating gear steps aside.
     (html body … so these beat theme-panel.php's own rules, which load later.) */
  html body #theme-toggle { display: none; }
  html body #theme-panel { left: 10px; right: 10px; bottom: 10px; width: auto; z-index: 610; }
}
@media (prefers-reduced-motion: reduce) { #papyr-nav { transition: none; } }
</style>

<button id="pn-burger" type="button" aria-label="Open menu" aria-controls="papyr-nav" aria-expanded="false" onclick="papyrToggleNav()">☰</button>
<div id="pn-scrim" onclick="papyrToggleNav(false)"></div>

<nav id="papyr-nav" aria-label="Site navigation">
  <div class="pn-brand">
    <a href="<?= htmlspecialchars($_papyrUrlBase, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($_papyrLabel, ENT_QUOTES, 'UTF-8') ?></a>
  </div>
  <div class="pn-filter" id="pn-filter" role="search" hidden>
    <input type="search" id="pn-filter-input" placeholder="Filter pages…" aria-label="Filter pages" aria-controls="pn-tree" autocomplete="off" spellcheck="false">
    <div class="pn-chips" id="pn-chips" role="group" aria-label="Filter by tag" hidden></div>
    <p class="pn-sr" id="pn-filter-status" role="status" aria-live="polite"></p>
  </div>
  <p class="pn-empty" id="pn-empty" hidden>No pages match. <button type="button" id="pn-empty-all">Show all</button></p>
  <ul class="pn-tree" id="pn-tree">
    <?php papyrNavTree($_papyrTree, $_papyrActive, 0, $_papyrUrlBase) ?>
  </ul>
  <div class="pn-foot">
    <button type="button" onclick="papyrToggleNav(false); toggleThemePanel()">⚙ Settings</button>
    <?php if (!$_papyrIsMember && $_papyrInviteReady): ?>
    <button type="button" onclick="papyrToggleNav(false); papyrOpenUnlock()">🔒 Unlock discussion</button>
    <?php endif; ?>
  </div>
</nav>

<?php include $_papyrEngine . '/templates/partials/theme-panel.php'; ?>
<?php include_once $_papyrEngine . '/templates/partials/comments.php'; ?>

<script>
/* Mobile drawer — no-op on desktop, where the sidebar is always visible. */
(function () {
  var btn = document.getElementById('pn-burger');
  window.papyrToggleNav = function (force) {
    var open = typeof force === 'boolean' ? force : !document.body.classList.contains('pn-open');
    document.body.classList.toggle('pn-open', open);
    if (btn) { btn.setAttribute('aria-expanded', String(open)); btn.textContent = open ? '✕' : '☰'; }
  };
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape') papyrToggleNav(false); });
}());
</script>

<script>
/* Nav filter (ADR-005 §5). Text matches a page's title, its tags and the names
   of the folders it sits in (so "docs" shows everything under Docs); a chip narrows
   to one tag; both combine with AND. Folders stay while any page below them
   matches. The active page always shows. Nothing leaves the browser tab: the
   filter lives in sessionStorage only, never in the URL or on the server. */
(function () {
  var box = document.getElementById('pn-filter');
  var input = document.getElementById('pn-filter-input');
  var chipRow = document.getElementById('pn-chips');
  var status = document.getElementById('pn-filter-status');
  var empty = document.getElementById('pn-empty');
  var tree = document.getElementById('pn-tree');
  if (!box || !input || !tree) return;

  var pages = Array.prototype.slice.call(tree.querySelectorAll('li:not(.pn-dir)'));
  var dirs = Array.prototype.slice.call(tree.querySelectorAll('li.pn-dir'));
  if (!pages.length) return;   // nothing to filter: leave the box hidden

  var key = 'papyr-nav-filter:' + ((window.PAPYR && window.PAPYR.basePath) || '');
  var state = { q: '', tag: '' };
  try {
    var saved = JSON.parse(sessionStorage.getItem(key) || 'null');
    if (saved && typeof saved.q === 'string') state.q = saved.q;
    if (saved && typeof saved.tag === 'string') state.tag = saved.tag;
  } catch (e) { /* storage blocked or corrupt: start clear */ }

  function tagsOf(li) {
    var t = li.getAttribute('data-tags');
    return t ? t.split(' ') : [];
  }

  // Searchable text per page, built once: title + folder names above it.
  var haystack = pages.map(function (li) {
    var parts = [li.textContent];
    for (var n = li.parentElement; n && n !== tree; n = n.parentElement) {
      if (n.classList && n.classList.contains('pn-dir')) {
        var label = n.querySelector(':scope > .pn-dir-label');
        if (label) parts.push(label.textContent);
      }
    }
    return parts.join(' ').toLowerCase();
  });

  // Chips: only when some visible page carries a tag (ADR-005 §5.1). Drafts
  // reach this nav only for the admin; when there are any, a "drafts · N"
  // chip (key DRAFTS, which no real tag can equal) narrows to them.
  var DRAFTS = ':drafts';
  var drafts = pages.filter(function (li) { return li.classList.contains('pn-draft'); }).length;
  var allTags = {};
  pages.forEach(function (li) { tagsOf(li).forEach(function (t) { allTags[t] = true; }); });
  var tagList = Object.keys(allTags).sort();
  if (drafts) { tagList.unshift(DRAFTS); allTags[DRAFTS] = true; }
  if (state.tag && !allTags[state.tag]) state.tag = '';
  var chips = [];
  if (tagList.length && chipRow) {
    [''].concat(tagList).forEach(function (t) {
      var b = document.createElement('button');
      b.type = 'button';
      b.textContent = t === DRAFTS ? 'drafts · ' + drafts : (t || 'All');
      if (t === DRAFTS) b.className = 'pn-chip-draft';
      b.setAttribute('data-tag', t);
      b.addEventListener('click', function () {
        if (t === '') { state.q = ''; input.value = ''; state.tag = ''; }
        else { state.tag = state.tag === t ? '' : t; }
        apply();
      });
      chipRow.appendChild(b);
      chips.push(b);
    });
    chipRow.hidden = false;
  }

  function save() {
    try {
      if (state.q || state.tag) sessionStorage.setItem(key, JSON.stringify(state));
      else sessionStorage.removeItem(key);
    } catch (e) { /* ignore */ }
  }

  function apply() {
    var q = state.q.trim().toLowerCase();
    var active = !!(q || state.tag);
    var matched = 0;

    pages.forEach(function (li, idx) {
      var ok = true;
      if (active) {
        var tags = tagsOf(li);
        var text = haystack[idx] + ' ' + tags.join(' ');
        var tagOk = !state.tag
          || (state.tag === DRAFTS ? li.classList.contains('pn-draft') : tags.indexOf(state.tag) !== -1);
        ok = (!q || text.indexOf(q) !== -1) && tagOk;
      }
      if (ok) matched++;
      // The active page always shows, so the visitor never loses their place.
      li.hidden = !(ok || li.classList.contains('pn-active'));
    });

    // Deepest folders first, so a parent sees its children's final state.
    for (var i = dirs.length - 1; i >= 0; i--) {
      var d = dirs[i];
      var visible = !active || !!d.querySelector('li:not(.pn-dir):not([hidden])');
      d.hidden = !visible;
    }

    chips.forEach(function (b) {
      var t = b.getAttribute('data-tag');
      b.setAttribute('aria-pressed', String(t === '' ? !active : t === state.tag));
    });

    if (empty) empty.hidden = !(active && matched === 0);
    if (status) status.textContent = active ? matched + (matched === 1 ? ' page matches' : ' pages match') : '';
    save();
  }

  input.value = state.q;
  input.addEventListener('input', function () { state.q = input.value; apply(); });
  input.addEventListener('keydown', function (e) {
    // First Escape clears the filter; with nothing to clear it falls through
    // to the drawer's own Escape handler (ADR-005 §5.3).
    if (e.key === 'Escape' && (input.value || state.tag)) {
      e.stopPropagation();
      input.value = ''; state.q = ''; state.tag = '';
      apply();
    }
  });
  var all = document.getElementById('pn-empty-all');
  if (all) all.addEventListener('click', function () {
    input.value = ''; state.q = ''; state.tag = '';
    apply(); input.focus();
  });

  box.hidden = false;
  apply();
}());
</script>

<script>
/* GSAP enhancement — progressive: the CSS animation above handles it if GSAP
   isn't available. If the page loads GSAP (e.g. an n01z album page), this
   takes over and runs a smoother stagger. */
(function () {
  if (typeof gsap === 'undefined') return;
  var items = document.querySelectorAll('#pn-tree li a');
  items.forEach(function (el) { el.style.animationName = 'none'; });
  gsap.from(items, {
    opacity: 0, x: -8, duration: 0.35,
    stagger: 0.04, ease: 'power2.out', clearProps: 'transform,opacity'
  });
}());
</script>
<?php
}

// Older pages (no PAPYR_DEFER_NAV) render where they include this file.
if (!defined('PAPYR_DEFER_NAV')) { papyr_nav(); }
