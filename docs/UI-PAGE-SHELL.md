# UI page shell and navigation

Every SYNTH Configuration, Roleplay, Diaries and Control Panel page shares one
shell: the SYNTH top bar, the row of the page's own menu, 10% frame gutters and
one compact header bar. Home is the only exception: it keeps its own dashboard
hero inside the gutters.

## Navigation: `ui/nav.php`

`ui/nav.php` holds every tab list (`settings`, `hub`, `control`, `roleplay`,
`diaries`) and the top menus (`menus`: Roleplay, Diaries, Configuration, Control
Panel). It is include-only. Two readers draw from it:

- the Slim/Twig dashboard, as the Twig global `nav`
  (`ui/templates/components/top-nav.twig` and `synth-nav.twig`);
- the legacy `ui/*.php` pages, through `ui/tmpl/nav_bridge.php`, which
  `ui/tmpl/navbar.php` calls. The Configuration hub, Control Panel and Roleplay
  rows are drawn from the same lists, with their `data-tab` and `data-category`
  hooks.

Each tab's `href` is its current URL below `/ui`. `page` names the script the
tab shows, so a page opened on its own still marks its menu and tab; `default`
is the tab a hub opens without `?tab=`; a menu's `also` lists pages without a
tab of their own. No filename list lives anywhere else. Add a tab here once.

## Page shell: `ui/assets/page-shell.css`

Both shells load it last (`layouts/shell.twig`, and `ui/tmpl/head.html` for
legacy pages).

- **The frame owns the gutters.** `main.synth-page-frame` in the Twig shell, and
  the body of a legacy page (`body.synth-shell`), carry 10% side gutters on
  desktop (`--synth-page-gutter`), 4% below 1200px and 10px at 760px and below,
  plus 10px top spacing below the bar. A page root adds no horizontal padding,
  side margin, centring or `max-width`, and no top padding. Inner pieces may
  still limit their own width.
- **Hub iframes.** A page inside a hub iframe (`?embed=1`, `body.synth-embedded`)
  draws no menu, and keeps only a 10px edge: the hub page is its frame.
- **One header bar.** Every page opens with one header: `components/ui.twig`
  `page_head(title, note, opts)` on Twig pages, `synth_page_head($title, $note,
  $actions)` on legacy pages. Both write `.page-header.chim-page-head.synth-page-head`
  with the title (`.chim-page-head-title.synth-page-head-title`), a one-line
  purpose and optional actions at the right end. The hub pages (Configuration,
  Control Panel) are frames: the page in the open tab's iframe brings the header.
- The active menu and tab are marked by colour and an inset underline only, so
  marking one never moves the layout.

Check a new or changed page at 1920px and 390px wide: the header sits 10% from
each side on desktop, and nothing scrolls sideways on a phone.
