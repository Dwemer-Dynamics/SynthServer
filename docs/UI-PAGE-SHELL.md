# UI page shell and navigation

Every SYNTH Configuration, Roleplay, Diaries and Control Panel page shares one
shell: the SYNTH top bar, the row of the page's own menu, 10% frame gutters and
one compact header bar. Home is the only exception: it keeps its own dashboard
hero inside the gutters.

## Navigation: `ui/nav.php`

`ui/nav.php` holds every tab list (`settings`, `hub`, `control`, `roleplay`,
`diaries`) and the top menus in chevo's shape (`menus`): Playthrough, Diaries
(a top-level menu by owner decision), World (Characters; Places & Lore),
Settings (Settings; AI & Voice) and Control Panel (Diagnostics; Monitoring;
Data & Tools). The menus only regroup the lists' items by key (`$pick`); the
lists stay the legacy hubs' own tab rows. It is include-only. Two readers draw
from it:

- the Slim/Twig dashboard, as the Twig global `nav`
  (`ui/templates/components/top-nav.twig` and `synth-nav.twig`);
- the legacy `ui/*.php` pages, through `ui/tmpl/nav_bridge.php`, which
  `ui/tmpl/navbar.php` calls. The Configuration hub, Control Panel and Roleplay
  rows are drawn from the same lists, with their `data-tab` and `data-category`
  hooks.

Each tab's `href` is its current URL below `/ui`. `page` names the script the
tab shows, so a page opened on its own still marks its menu and tab; `default`
is the tab a hub opens without `?tab=`; a menu's `also` lists pages without a
tab of their own; `route` marks a tab ported to the Slim/Twig dashboard (its
`href` is the Slim URL, and the Control Panel hub opens it as a page instead of
an iframe). No filename list lives anywhere else. Add a tab here once.

## Slim/Twig pages (R11 foundation)

The SYNTH counterpart of chevo's `ui/public/index.php`, `ui/assets/lib` and
`ui/assets/css`:

- **Routes and page tables** (`ui/public/index.php`): `/configuration?tab=`
  (`$configurationPages`), `/?section=home|roleplay|control&tab=`
  (`$sectionPages`), `/tts-studio` (`$studioPage`) and `/entity/{entity}` (a
  read-only record browser for any generic edit API entity). An entry names its
  template, the menu and tab it marks, `no_store` and an optional named
  `loader` (`$dataLoaders`). A tab with no page yet answers 302 to its legacy
  page, and an unknown tab to the section's legacy home. Until the cutover
  (R13) the bare `/ui/` stays legacy; `ui/index.php` hands a request with
  `?section=` to the Slim app.
- **Legacy redirects** (`ui/public/legacy-redirects.php`): one table of old
  URLs that now open a Slim page. The Slim side reads it as `$legacyRedirect`;
  an old `ui/*.php` script calls `synth_legacy_redirect_send()` before any
  bootstrap work. Each port adds its rows.
- **Templates**: a page extends `layouts/page.twig` and sets `page.key`, which
  becomes `data-page` on the root next to `data-ui-base`, `data-api-base`
  (`/api/v1/edit`) and `data-api-root` (`/api/v1`).
- **Script**: one `SynthUi.page(key, ctx => …)` module per page
  (`ui/assets/lib/README.md`); the module fetches its data from `/api/v1`.
  Writes to the edit API carry `X-Synth-Request: edit-api`
  (`{purpose: SynthUi.api.EDIT}`).
- **Styles**: `ui/assets/css/tokens.css` (all `--synth-*` tokens, including the
  space, radius and font steps; `synth-theme.css` imports it), then
  `ui/assets/app.css` (36px controls, buttons, tables, dialogs, callouts, pills
  and the toast; Slim pages only), the page's own CSS, then `page-shell.css`.
- **Check**: `node tools/ui-browser-check.mjs --base <dev server> <routes…>`
  loads each route at 1920px and 390px and fails on console errors, failed
  loads, sideways scroll, unfolded menus at 1000px and below, or menus that move
  between routes.

The first page on this pattern is System Health
(`/ui/?section=control&tab=health`); `ui/system_health.php` and
`control_panel.php?tab=health` answer 302 there. P33a added the read-only
Control Panel views on the same pattern: Request Logs, Response Queue, Cost
Breakdown, Audio & Image Cache, Relationship Logs and World Knowledge Audit
(`?section=control&tab=requests|responses|audit|cache|rellogs|worldknowledgeaudit`,
styles in `ui/assets/control.css`, data from `/api/v1/control/*` and the edit
API). Only their `control_panel.php?tab=` URLs redirect; the legacy scripts
still answer, because they hold clean-up actions not ported yet.

P34 added Server Logs (`?section=control&tab=srvlogs`, `control-server-logs.twig`, `assets/server-logs.js`, data
from `/api/v1/control/server-logs`), with the Diagnose assistant beside the timeline. It is the Control Panel's
default tab; `control_panel.php?tab=srvlogs` answers 302 there and `ui/server_logs.php` stays until R13.

Control Panel > Data & Tools > Database (P44) is `/ui/?section=control&tab=database` (`control-database.twig`,
`assets/database.js`, `assets/database.css` on top of `control.css`), over `/api/v1/edit/database`
(`managers/DatabaseBackups/README.md`): backups (make, list, download, delete), restore, a size report with VACUUM
(ANALYZE), and the game-data reset. Delete, restore and reset ask for a typed confirmation; restore and reset are refused
while a game session is live and make a safety backup first. It is a new tab beside Database Manager (the DwemerDistro
dashboard's page), so nothing redirects. Playthrough copies stay with the paused legacy snapshots.

Settings > AI & Voice followed (P36): `/ui/configuration?tab=llm|ttscfg|sttcfg|pipvision` is one connector
workbench (`connectors.twig`, `assets/connectors.js`) and `/ui/configuration?tab=keys` the API Keys page
(`keys.twig`, `assets/keys.js`). Their Configuration hub tabs (`core/config_hub.php?tab=…`) answer 302 there; the
old connector and key pages themselves stay reachable until the cutover (R13).

Home and Player followed (P40). Home is `/ui/?section=home` (`home.twig`, `assets/home.js`), the section page with
no tab; the top bar's brand and Home item open it, and the classic `ui/home.php` stays reachable (linked from the
footer) until R13. It loads saved data and cheap checks only; Test LLM runs the Profiles page's connector test of the
default NPC profile's Standard LLM, and only when pressed. Player is `/ui/configuration?tab=player` (`player.twig`,
`assets/player.js`, both pages styled by `assets/home.css`); its hub tab answers 302 there, and
`ui/core/player_management.php` keeps voice, stats and inventory until R13. Data: `GET /api/v1/home/summary`,
`GET /api/v1/player/summary`, `PATCH /api/v1/player/background` and the read-only edit API.

The library pages followed (P38): `/ui/configuration?tab=npcbio|items|worldknowledge` (NPC Biographies, Descriptions,
World Knowledge) share `layouts/library.twig`, `assets/library.css` and `SynthUi.library` (`assets/lib/library.js`,
loaded by that layout only): one list of stock and your rows with a Source column, letter and source filters, search,
a pager and an edit dialog. Biographies and Descriptions read and write the edit API entities directly (stock rows are
the read-only `npc-biography-template` and `item-description`); World Knowledge reads `worldknowledge-article` and writes
through `/api/v1/edit/worldknowledge-library`. Their Configuration hub tabs answer 302 there; CSV upload, export,
delete-all and the catalog sync stay on the legacy pages until the cutover.

World > Places & Lore > Locations (P41) is `/ui/configuration?tab=locations` (`locations.twig`, `assets/locations.js`,
`assets/locations.css` on top of `control.css`), reading `/api/v1/locations/catalog`. It has no legacy page; its
Configuration hub tab answers 302 there. It is read-only (see [LOCATION-CATALOG.md](LOCATION-CATALOG.md)).

World > Places & Lore > Action Catalog (P42) is `/ui/configuration?tab=actioncatalog` (`action-catalog.twig`,
`assets/action-catalog.js`, data from `GET /api/v1/edit/action-catalog[/actor]`). It is a new tab beside the Action
Editor, which stays the place that changes an action's text and activation, so nothing redirects.

World > Characters > SYNTH NPCs (P39) is `/ui/configuration?tab=npc` (`npcs.twig`, `assets/npcs.js`, `assets/npcs.css`):
chevo's NPC list and editor. The list pages the edit API's `npc` entity 48 at a time by name, with search, the Profile,
Favorites and Locked filters and the name letters (`prefix[npc_name]`, a list parameter added to the edit API for it),
and First, Previous, a ten-number window, Next and Last. The view and the open NPC (`&npc=<id>` or `&npc=new`) live in
the address. The editor dialog has chevo's tabs: General (record fields plus the Private thoughts and Dynamic profile
overrides, stored in `extended_data.PRIVATE_THOUGHTS_ENABLED`, the `dynamic_profile` column and
`metadata.DYNAMIC_PROFILE_FIELDS`), Roleplay, Relationships (the legacy text, and the authored relationships of
[AUTHORED-RELATIONSHIPS.md](AUTHORED-RELATIONSHIPS.md) for the NPC's actor identity), Background Life (a placeholder
until the Background Life work), History (the newest save snapshots, read only) and Info.
`GET /api/v1/edit/npc/{id}/settings` (`api/v1/editing/npc-settings.php`, read only, the edit API's read guard) says what
Inherit means for each override and which playthrough the NPC's relationships belong to. The hub tab answers 302 there;
`ui/core/npc_master.php` stays reachable, linked from the page, for bulk actions, import and export, pictures, history
restore, AI generation and the diary and memory switches until R13. Context Selections are not ported: SYNTH has no
per-NPC prompt section store yet.

Settings, Profiles and the Prompts Manager followed (P35), styled by `assets/settings.css`:

- `/ui/configuration?tab=settings&settings_tab=prompt-rechat|global-connectors|ai-memory|context-knowledge|world` (`settings.twig`,
  `assets/settings.js`): the global settings in chevo's five categories (Dialogue, Models, Memory, Context, World rules), read
  from `/api/v1/edit/config` and its `_schema`. Categories switch in place; Save All sends one `PATCH /api/v1/edit/config/{key}`
  per changed setting, and leaving with drafts asks first. Labels come from the `settingLabels` loader (`lib/settings.php`).
- `/ui/configuration?tab=profiles` (`profiles.twig`, `assets/profiles.js`): the profile list beside one profile's editor over
  `/api/v1/edit/profile`, including the backup dialogue connectors and setting overrides. The default NPC profile is shown as
  the protected NPC defaults. Neither it nor the default Narrator profile can be deleted (the server refuses it too);
  Make NPC default and Make Narrator default move them with `PUT /api/v1/edit/profile/{id}/default`.
- `/ui/configuration?tab=prompts` (`prompts.twig`, `assets/prompts.js`): `GET /api/v1/prompts` and
  `PATCH /api/v1/prompts/{prompt_key}` (custom wording; null clears it).

Settings > AI & Voice > TTS Studio followed (P43): `/ui/tts-studio?tab=samples|xtts|chatterbox|pockettts|higgs|omnivoice|cartesia|inworld|fallbacks`
(`tts-studio.twig`, `assets/tts-studio.js`, `assets/tts-studio.css`), with its own tab row (`ui/nav.php` `studio`; the
`studioTab` loader picks the tab). Voice Samples lists `data/voices` (`POST /api/v1/voice/samples.php`), plays a stored sample
(`POST /api/v1/tts/voice-sample-audio`), auditions a voice through a chosen connector, previews an NPC's saved voice
(`POST /api/v1/voice/preview.php`) and uploads `.wav` samples or a `.zip` of them (`POST /api/v1/tts/voice-samples/upload`,
replacing a sample only when asked). A provider tab lists that driver's saved connectors and auditions through them, and
(P43b) clones voices with one of them: `GET /api/v1/tts/cloning/<tab>` lists the local samples against the cached clones
without calling the provider, and `POST /api/v1/tts/cloning/<tab>/check|speakers|sync|resync|delete|forget` act on one
voice per request (edit API write gate and the session token). The batch of missing voices runs one request per voice,
Cartesia and Inworld with a pause, and stops at a rate limit. Only those buttons reach a provider. Higgs TTS 3 has no
SYNTH driver, so its tab only says so. Fallback Voices edits each TTS connector's
`fallback_male` and `fallback_female` metadata through the edit API. `core/config_hub.php?tab=xtts` and
every `xtts_clone.php?tab=` URL answers 302 to its Studio tab (the classic page is only a redirect since P43b). Pronunciations is `/ui/tts-studio/pronunciations` (`pronunciations.twig`,
`assets/pronunciations.js`): the rules over `/api/v1/tts/pronunciations` (edit API write gate), with ▶ buttons that speak a
spelling through the Audition route; `xtts_clone.php?tab=pronunciations` answers 302 there.

Their Configuration hub tabs (`globals`, `profiles`, `prompts`) answer 302 there; `ui/global_settings.php`,
`ui/core/core_profiles.php` and `ui/prompts_manager.php` stay reachable until R13 for presets, connector tests, import
and export.

The Roleplay pages followed (P37), styled by `assets/roleplay.css` (and `assets/control.css` for the list pages), with
the Event Log's two views (`components/roleplay-views.twig`) under the header:

- `?section=roleplay&tab=eventlog` (`roleplay-events.twig`, `assets/roleplay-events.js`): `core_context_event` from the
  read-only edit API (`/api/v1/edit/context-event`, newest first) with the type list from `/api/v1/roleplay/event-types`.
  Delete chosen lines or the newest 5 to 100 through `/api/v1/edit/event-edits`; a bar offers Undo after each delete, and
  Recently deleted lists the deletes of the last 30 days.
- `?section=roleplay&tab=adventure` (`roleplay-adventure.twig`, `assets/roleplay-adventure.js`): one chapter per game day
  from `/api/v1/roleplay/adventure`, picked from a calendar of the Fallout dates that hold story events.

- `?section=roleplay&tab=responselog` (`roleplay-responses.twig`, `assets/roleplay-responses.js`): recorded replies
  (`core_log`) from `/api/v1/roleplay/responses`. Review shows one reply with its prompt; a 1 to 5 star rating and a note
  are saved through `/api/v1/edit/reply-ratings/{rowid}` (`core_reply_rating`); Explain asks the Summaries connector about
  the reply, only when pressed. Ratings shows the counts per score and the average per service.
- `?section=roleplay&tab=memory` (`roleplay-memories.twig`, `assets/roleplay-memories.js`): `core_memory` from the
  read-only edit API with Edit, Forget, Restore, Undo, Change history, Sync now and Rebuild digest over P10's
  `/api/v1/edit/memory-edits`.
- `?section=roleplay&tab=diaries[&npc=Name]` (`roleplay-diaries.twig`, `assets/roleplay-diaries.js`): a shelf of every NPC
  with diary entries and one book per NPC, read entry by entry (`/api/v1/roleplay/diaries`). Read-only; it marks the
  Diaries menu. `ui/diaries.php` (the archive, its filters and the automatic diary consent) stays, linked from the header.
- `?section=roleplay&tab=pipvision` (`roleplay-pipvision.twig`, `assets/roleplay-pipvision.js`): the PipVision captures
  (`/api/v1/roleplay/pipvision`), filtered to the kept looks (locked), used or unused ones; a capture's flags and legacy
  description change, or it is deleted, through `/api/v1/edit/pipvision/{id}`.

`events-memories.php` with no tab or `?tab=eventlog|adventure|responselog|memory|diaries|pipvision`, `adventurelog.php`,
`ai-response.php` (both except their `?export=` downloads), `diary_book.php` and `pipvision_gallery.php`
answer 302 there; a legacy redirect rule with `no_tab` matches only a request without `?tab=`. The other Roleplay tabs
stay on `events-memories.php` until their port.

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

Check a new or changed page at 1920px and 390px wide (`tools/ui-browser-check.mjs`):
the header sits 10% from each side on desktop, and nothing scrolls sideways on a
phone.
