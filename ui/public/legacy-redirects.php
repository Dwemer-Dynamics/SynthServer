<?php

/**
 * The legacy redirect table: old dashboard URLs that now open a Slim/Twig page. ui/public/index.php reads it as
 * $legacyRedirect (old Slim-side URLs), and the old ui/*.php scripts read it through synth_legacy_redirect_send()
 * (ui/tmpl/nav_bridge.php), so a bookmark of a ported page answers 302 whichever server path it takes.
 *
 * Keys are paths relative to ui/: a legacy script (control_panel.php) or a Slim path (configuration). Each rule:
 *   tab   optional: the rule applies only when ?tab= has this value; without it, to every request of that path.
 *   no_tab  optional: true makes the rule apply only to requests with no ?tab= (a hub's default tab).
 *   to    the new URL, relative to the UI base path (/ui), with its own query.
 *   drop  query names not carried to the new URL (default: tab and embed). Every other argument travels along,
 *         unless the new URL already names it.
 *
 * Each page port (R12) adds its rows here; the cutover (R13) retires the legacy scripts these rows point away from.
 * Include-only: ui/public/ serves only index.php.
 */
declare(strict_types=1);

return [
    // System Health (Control Panel > Diagnostics), the first page on the Slim/Twig pattern.
    'system_health.php' => [
        ['to' => '/?section=control&tab=health'],
    ],
    'control_panel.php' => [
        ['tab' => 'health', 'to' => '/?section=control&tab=health'],
        // P33a, the read-only Control Panel views. Their own scripts (request_logs.php, …) still answer until R13,
        // because they also hold clean-up actions this port leaves out.
        ['tab' => 'requests', 'to' => '/?section=control&tab=requests'],
        ['tab' => 'responses', 'to' => '/?section=control&tab=responses'],
        ['tab' => 'audit', 'to' => '/?section=control&tab=audit'],
        ['tab' => 'cache', 'to' => '/?section=control&tab=cache'],
        ['tab' => 'rellogs', 'to' => '/?section=control&tab=rellogs'],
        ['tab' => 'worldknowledgeaudit', 'to' => '/?section=control&tab=worldknowledgeaudit'],
        // P34, Server Logs; server_logs.php still answers until R13.
        ['tab' => 'srvlogs', 'to' => '/?section=control&tab=srvlogs'],
    ],
    // The LLM, TTS, STT and ITT connector workbench and API Keys (P36). The old pages themselves stay reachable until
    // the cutover (R13); only their Configuration hub tabs move.
    'core/config_hub.php' => [
        ['tab' => 'llm', 'to' => '/configuration?tab=llm'],
        ['tab' => 'ttscfg', 'to' => '/configuration?tab=ttscfg'],
        ['tab' => 'sttcfg', 'to' => '/configuration?tab=sttcfg'],
        ['tab' => 'pipvision', 'to' => '/configuration?tab=pipvision'],
        ['tab' => 'keys', 'to' => '/configuration?tab=keys'],
        // The library pages (P38); npc_upload.php, description_upload.php and worldknowledge_upload.php stay until R13.
        ['tab' => 'npcbio', 'to' => '/configuration?tab=npcbio'],
        ['tab' => 'worldknowledge', 'to' => '/configuration?tab=worldknowledge'],
        ['tab' => 'items', 'to' => '/configuration?tab=items'],
        // P40: the Player page. ui/core/player_management.php itself stays reachable until R13 (voice, stats, inventory).
        ['tab' => 'player', 'to' => '/configuration?tab=player'],
        // P41: Locations has no legacy page; its hub tab opens the Slim page.
        ['tab' => 'locations', 'to' => '/configuration?tab=locations'],
        // P39: the NPC list and editor. ui/core/npc_master.php itself stays reachable until R13 (bulk actions, import and
        // export, pictures, history restore, diary and memory controls), linked from the new page.
        ['tab' => 'npc', 'to' => '/configuration?tab=npc'],
        // P35: Settings, Profiles and the Prompts Manager. global_settings.php, core/core_profiles.php and
        // prompts_manager.php stay reachable until R13 (presets, connector tests, import/export, default changes).
        ['tab' => 'globals', 'to' => '/configuration?tab=settings'],
        ['tab' => 'profiles', 'to' => '/configuration?tab=profiles'],
        ['tab' => 'prompts', 'to' => '/configuration?tab=prompts'],
        // P43: TTS Studio.
        ['tab' => 'xtts', 'to' => '/tts-studio'],
    ],
    // P43, P43b: the classic studio is a redirect now; each tab opens its Studio tab, anything else the XTTS tab. The old
    // action, message and language arguments are dropped.
    'xtts_clone.php' => [
        ['tab' => 'samples', 'to' => '/tts-studio?tab=samples'],
        ['tab' => 'pronunciations', 'to' => '/tts-studio/pronunciations'],
        ['tab' => 'chatterbox', 'to' => '/tts-studio?tab=chatterbox', 'drop' => ['tab', 'embed', 'action', 'voice', 'provider', 'synced', 'deleted', 'language']],
        ['tab' => 'pockettts', 'to' => '/tts-studio?tab=pockettts', 'drop' => ['tab', 'embed', 'action', 'voice', 'provider', 'synced', 'deleted', 'language']],
        ['tab' => 'omnivoice', 'to' => '/tts-studio?tab=omnivoice', 'drop' => ['tab', 'embed', 'action', 'voice', 'provider', 'synced', 'deleted', 'language']],
        ['tab' => 'cartesia', 'to' => '/tts-studio?tab=cartesia', 'drop' => ['tab', 'embed', 'action', 'voice', 'provider', 'synced', 'deleted', 'language']],
        ['tab' => 'inworld', 'to' => '/tts-studio?tab=inworld', 'drop' => ['tab', 'embed', 'action', 'voice', 'provider', 'synced', 'deleted', 'language']],
        ['to' => '/tts-studio?tab=xtts', 'drop' => ['tab', 'embed', 'action', 'voice', 'provider', 'synced', 'deleted', 'language']],
    ],
    // P37: the Roleplay pages. events-memories.php keeps its other tabs (and its POST actions) until R13; with no tab it
    // opened the Event Log, so it still does.
    'events-memories.php' => [
        ['no_tab' => true, 'to' => '/?section=roleplay&tab=eventlog'],
        ['tab' => 'eventlog', 'to' => '/?section=roleplay&tab=eventlog'],
        ['tab' => 'adventure', 'to' => '/?section=roleplay&tab=adventure'],
        ['tab' => 'responselog', 'to' => '/?section=roleplay&tab=responselog'],
        ['tab' => 'memory', 'to' => '/?section=roleplay&tab=memory'],
        ['tab' => 'diaries', 'to' => '/?section=roleplay&tab=diaries'],
        ['tab' => 'pipvision', 'to' => '/?section=roleplay&tab=pipvision'],
    ],
    // P37c: one NPC's diary book (?person= travels; the new page reads it) and the PipVision gallery. ui/diaries.php, the
    // Diaries menu's archive and consent page, stays.
    'diary_book.php' => [
        ['to' => '/?section=roleplay&tab=diaries'],
    ],
    'pipvision_gallery.php' => [
        ['to' => '/?section=roleplay&tab=pipvision'],
    ],
    // P37b: AI Responses. ai-response.php keeps its ?export= download and Clean log (POST) until R13; its own paging
    // arguments do not travel.
    'ai-response.php' => [
        ['to' => '/?section=roleplay&tab=responselog', 'drop' => ['tab', 'embed', 'page', 'limit', 'offset']],
    ],
    // Its date and calendar arguments are not the journal's game days, so none travel. Its ?export= downloads stay on the
    // old script (adventurelog.php skips the redirect for them) until R13.
    'adventurelog.php' => [
        ['to' => '/?section=roleplay&tab=adventure', 'drop' => ['tab', 'embed', 'date', 'month', 'year', 'fallout']],
    ],
];
