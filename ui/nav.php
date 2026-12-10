<?php

/**
 * Every tab list and top menu of the SYNTH web UI, in one place.
 *
 * Two readers draw the same navigation from it:
 *  - the Slim/Twig dashboard: ui/public/index.php gives it to every template as the Twig global `nav`
 *    (components/top-nav.twig draws the bar, components/synth-nav.twig the row under it);
 *  - the legacy ui/*.php pages: ui/tmpl/nav_bridge.php draws the same bar and row in PHP, and the hub pages
 *    (Configuration, Control Panel, Roleplay) draw their own tab rows from the lists below.
 * A tab added here therefore appears in every menu without editing another list.
 *
 * Hrefs are relative to the UI base path (/ui) and point at each page's current URL. `page` is the script a tab
 * shows (relative to ui/), so a page opened on its own still marks its tab and menu. `default` marks the tab a hub
 * opens with no ?tab=. `route` marks a tab ported to the Slim/Twig dashboard: its href is the Slim URL, ui/public/index.php
 * has a page for it, and the legacy hubs open it as a page instead of switching an iframe to it. Icons are shown in
 * navigation only.
 *
 * This file is include-only: .htaccess does not serve it.
 */
declare(strict_types=1);

$navigation = [
    // Where the DwemerDistro Home link goes (the distro dashboard, outside this application).
    'distro_home' => '/Dwemer-Dashboard/index.php',

    // The Configuration hub's Settings group (ui/core/config_hub.php). SYNTH has no separate Global categories page,
    // so this list is that group; the hub list below uses it as its first group.
    'settings' => [
        ['key' => 'globals', 'icon' => '🌐', 'label' => 'Global Settings', 'href' => '/configuration?tab=settings', 'page' => 'global_settings.php', 'route' => true],
        ['key' => 'profiles', 'icon' => '🗃️', 'label' => 'Profiles', 'href' => '/configuration?tab=profiles', 'page' => 'core/core_profiles.php', 'route' => true],
        ['key' => 'npc', 'icon' => '🌟', 'label' => 'SYNTH NPCs', 'href' => '/configuration?tab=npc', 'page' => 'core/npc_master.php', 'default' => true, 'route' => true],
        ['key' => 'player', 'icon' => '👤', 'label' => 'Player', 'href' => '/configuration?tab=player', 'page' => 'core/player_management.php', 'route' => true],
        ['key' => 'narrator', 'icon' => '🗣️', 'label' => 'Narration', 'href' => '/core/config_hub.php?tab=narrator', 'page' => 'core/narrator_management.php'],
    ],
];

// The Configuration hub tabs (ui/core/config_hub.php?tab=), in its groups and order. The hub loads `page` in an
// iframe with ?embed=1.
$navigation['hub'] = [
    ['key' => 'settings', 'label' => 'Settings', 'items' => $navigation['settings']],
    ['key' => 'ai-voice', 'label' => 'AI & Voice', 'items' => [
        ['key' => 'llm', 'icon' => '🧠', 'label' => 'LLM', 'href' => '/configuration?tab=llm', 'page' => 'core/llm_connectors.php', 'route' => true],
        ['key' => 'ttscfg', 'icon' => '🔊', 'label' => 'TTS', 'href' => '/configuration?tab=ttscfg', 'page' => 'core/tts_connectors.php', 'route' => true],
        ['key' => 'xtts', 'icon' => '📢', 'label' => 'TTS Studio', 'href' => '/tts-studio', 'page' => 'xtts_clone.php', 'route' => true],
        ['key' => 'sttcfg', 'icon' => '🎤', 'label' => 'STT', 'href' => '/configuration?tab=sttcfg', 'page' => 'stt_connectors.php', 'route' => true],
        ['key' => 'pipvision', 'icon' => '🖼️', 'label' => 'ITT/PipVision', 'href' => '/configuration?tab=pipvision', 'page' => 'itt_connectors.php', 'route' => true],
        ['key' => 'keys', 'icon' => '🔑', 'label' => 'API Keys', 'href' => '/configuration?tab=keys', 'page' => 'core/api_badge.php', 'route' => true],
    ]],
    ['key' => 'world-behavior', 'label' => 'World & Behavior', 'items' => [
        ['key' => 'npcbio', 'icon' => '🪪', 'label' => 'NPC Biographies', 'href' => '/configuration?tab=npcbio', 'page' => 'npc_upload.php', 'route' => true],
        ['key' => 'worldknowledge', 'icon' => '📜', 'label' => 'World Knowledge', 'href' => '/configuration?tab=worldknowledge', 'page' => 'worldknowledge_upload.php', 'route' => true],
        ['key' => 'items', 'icon' => '📖', 'label' => 'Descriptions', 'href' => '/configuration?tab=items', 'page' => 'description_upload.php', 'route' => true],
        ['key' => 'locations', 'icon' => '📍', 'label' => 'Locations', 'href' => '/configuration?tab=locations', 'route' => true],
        ['key' => 'actions', 'icon' => '⚔️', 'label' => 'Action Editor', 'href' => '/core/config_hub.php?tab=actions', 'page' => 'function_editor.php'],
        ['key' => 'actioncatalog', 'icon' => '📋', 'label' => 'Action Catalog', 'href' => '/configuration?tab=actioncatalog', 'route' => true],
        ['key' => 'prompts', 'icon' => '💬', 'label' => 'Prompts Manager', 'href' => '/configuration?tab=prompts', 'page' => 'prompts_manager.php', 'route' => true],
        ['key' => 'serverplugins', 'icon' => '🧩', 'label' => 'Server Plugins', 'href' => '/core/config_hub.php?tab=serverplugins', 'page' => 'server_plugins.php'],
        ['key' => 'extensions', 'icon' => '🔌', 'label' => 'Extensions', 'href' => '/core/config_hub.php?tab=extensions', 'page' => 'extensions.php'],
    ]],
];

// TTS Studio's own tab row (/tts-studio?tab=, P43), in chevo's order: the server's voice samples, the cloning providers,
// Higgs TTS 3 (no SYNTH driver yet), Fallback Voices and Pronunciations (/tts-studio/pronunciations). The provider tabs hold
// their upload, sync and clean-up actions (P43b); the classic ui/xtts_clone.php only redirects here.
$navigation['studio'] = [
    ['key' => 'studio', 'label' => 'TTS Studio', 'items' => [
        ['key' => 'samples', 'icon' => '🎙️', 'label' => 'Voice Samples', 'href' => '/tts-studio?tab=samples', 'route' => true],
        ['key' => 'xtts', 'icon' => '🔊', 'label' => 'XTTS', 'href' => '/tts-studio?tab=xtts', 'driver' => 'xtts-fastapi', 'route' => true],
        ['key' => 'chatterbox', 'icon' => '🔊', 'label' => 'Chatterbox', 'href' => '/tts-studio?tab=chatterbox', 'driver' => 'chatterbox', 'route' => true],
        ['key' => 'pockettts', 'icon' => '🔊', 'label' => 'PocketTTS', 'href' => '/tts-studio?tab=pockettts', 'driver' => 'pockettts', 'route' => true],
        ['key' => 'higgs', 'icon' => '🔊', 'label' => 'Higgs TTS 3', 'href' => '/tts-studio?tab=higgs', 'route' => true],
        ['key' => 'omnivoice', 'icon' => '🔊', 'label' => 'OmniVoice', 'href' => '/tts-studio?tab=omnivoice', 'driver' => 'omnivoice', 'route' => true],
        ['key' => 'cartesia', 'icon' => '☁️', 'label' => 'Cartesia', 'href' => '/tts-studio?tab=cartesia', 'driver' => 'cartesia', 'route' => true],
        ['key' => 'inworld', 'icon' => '☁️', 'label' => 'Inworld', 'href' => '/tts-studio?tab=inworld', 'driver' => 'inworld', 'route' => true],
        ['key' => 'fallbacks', 'icon' => '🧭', 'label' => 'Fallback Voices', 'href' => '/tts-studio?tab=fallbacks', 'route' => true],
        ['key' => 'pronunciations', 'icon' => '🗣️', 'label' => 'Pronunciations', 'href' => '/tts-studio/pronunciations', 'route' => true],
    ]],
];

// The Control Panel tabs (ui/control_panel.php?tab=), in its groups and order. `page` is the iframe's page; Database
// Manager is the DwemerDistro dashboard's page, so it has none here (control_panel.php builds its URL).
$navigation['control'] = [
    ['key' => 'diagnostics', 'label' => 'Diagnostics', 'aria' => 'Diagnostics pages', 'items' => [
        ['key' => 'srvlogs', 'icon' => '🌲', 'label' => 'Server Logs', 'href' => '/?section=control&tab=srvlogs', 'page' => 'server_logs.php', 'default' => true, 'route' => true],
        ['key' => 'requests', 'icon' => '🔍', 'label' => 'Request Logs', 'href' => '/?section=control&tab=requests', 'page' => 'request_logs.php', 'route' => true],
        ['key' => 'health', 'icon' => '❤️', 'label' => 'System Health', 'href' => '/?section=control&tab=health', 'page' => 'system_health.php', 'route' => true],
        ['key' => 'worldknowledgeaudit', 'icon' => '📖', 'label' => 'World Knowledge Audit', 'href' => '/?section=control&tab=worldknowledgeaudit', 'page' => 'worldknowledge_audit.php', 'route' => true],
        ['key' => 'rellogs', 'icon' => '🔗', 'label' => 'Relationship Logs', 'href' => '/?section=control&tab=rellogs', 'page' => 'relationship_logs.php', 'route' => true],
        ['key' => 'relationships', 'icon' => '🤝', 'label' => 'Relationships', 'href' => '/control_panel.php?tab=relationships', 'page' => 'relationships.php'],
    ]],
    ['key' => 'monitoring', 'label' => 'Monitoring', 'aria' => 'Monitoring pages', 'items' => [
        ['key' => 'audit', 'icon' => '📊', 'label' => 'Cost Breakdown', 'href' => '/?section=control&tab=audit', 'page' => 'audit.php', 'route' => true],
        ['key' => 'responses', 'icon' => '💬', 'label' => 'Response Queue', 'href' => '/?section=control&tab=responses', 'page' => 'response_queue.php', 'route' => true],
    ]],
    ['key' => 'data-tools', 'label' => 'Data & Tools', 'aria' => 'Data and tools pages', 'items' => [
        ['key' => 'cache', 'icon' => '🎼', 'label' => 'Audio & Image Cache', 'href' => '/?section=control&tab=cache', 'page' => 'cache_browser.php', 'route' => true],
        ['key' => 'playthrough', 'icon' => '🎮', 'label' => 'Playthrough Manager', 'href' => '/control_panel.php?tab=playthrough', 'page' => 'playthrough_manager.php'],
        ['key' => 'dbmgr', 'icon' => '🗄️', 'label' => 'Database Manager', 'href' => '/control_panel.php?tab=dbmgr'],
        ['key' => 'database', 'icon' => '💾', 'label' => 'Database', 'href' => '/?section=control&tab=database', 'route' => true],
    ]],
];

// The Roleplay tabs (ui/events-memories.php?tab=; ui/tmpl/events_memories_navigation.php draws them). AI Responses
// is its own page (`external`: a plain link, not switched in place), as is every `route` tab (P37: the Slim Roleplay
// pages, /?section=roleplay&tab=). The diaries tab marks the Diaries menu (`menu`), as it always has.
$navigation['roleplay'] = [
    ['key' => 'activity-logs', 'label' => 'Activity & Logs', 'aria' => 'Activity and log pages', 'items' => [
        ['key' => 'eventlog', 'icon' => '📝', 'label' => 'Events', 'href' => '/?section=roleplay&tab=eventlog', 'default' => true, 'route' => true],
        ['key' => 'responselog', 'icon' => '💬', 'label' => 'AI Responses', 'href' => '/?section=roleplay&tab=responselog', 'page' => 'ai-response.php', 'route' => true],
        ['key' => 'adventure', 'icon' => '📆', 'label' => 'Adventure Log', 'href' => '/?section=roleplay&tab=adventure', 'page' => 'adventurelog.php', 'route' => true],
    ]],
    ['key' => 'memories-records', 'label' => 'Memories & Records', 'aria' => 'Memory and record pages', 'items' => [
        ['key' => 'memory', 'icon' => '🧠', 'label' => 'Memories', 'href' => '/?section=roleplay&tab=memory', 'route' => true],
        ['key' => 'diaries', 'icon' => '📔', 'label' => 'SYNTH Diaries', 'href' => '/?section=roleplay&tab=diaries', 'menu' => 'diaries', 'route' => true],
        ['key' => 'pipvision', 'icon' => '👁️', 'label' => 'PipVision Gallery', 'href' => '/?section=roleplay&tab=pipvision', 'page' => 'pipvision_gallery.php', 'route' => true],
    ]],
    ['key' => 'world-quests', 'label' => 'World & Quests', 'aria' => 'World and quest pages', 'items' => [
        ['key' => 'quests', 'icon' => '🎯', 'label' => 'Active Quests', 'href' => '/events-memories.php?tab=quests'],
    ]],
];

// The Diaries menu: a top-level menu (owner decision), beside the four chevo menus.
$navigation['diaries'] = [
    ['key' => 'diaries', 'label' => 'Diaries', 'items' => [
        ['key' => 'diaries', 'icon' => '📔', 'label' => 'SYNTH Diaries', 'href' => '/diaries.php', 'page' => 'diaries.php', 'default' => true],
    ]],
];

// The SYNTH top menus, regrouped in chevo's shape (abeiro/chevo ui/nav.php): Playthrough, World (Characters; Places &
// Lore), Settings (Settings; AI & Voice) and Control Panel (Diagnostics; Monitoring; Data & Tools), plus Diaries, which
// stays a top-level menu (owner decision). The hub, Control Panel, Roleplay and Diaries lists above stay the routing
// source and the legacy hubs' own tab rows; `$pick` only regroups their items by key, so each tab keeps one label,
// icon and href. A key is looked up in the named list only, so the two `pipvision` tabs (ITT and the gallery) never
// collide.
$pick = static function (string $list, array $keys) use (&$navigation): array {
    $source = [];
    foreach ($navigation[$list] as $entry) {
        foreach ($entry['items'] ?? [$entry] as $item) {
            $source[$item['key']] = $item;
        }
    }
    $items = [];
    foreach ($keys as $key) {
        if (!isset($source[$key])) {
            throw new LogicException('ui/nav.php: a SYNTH menu names an unknown ' . $list . ' tab: ' . $key);
        }
        $items[] = $source[$key];
    }
    return $items;
};
$navigation['synth'] = [
    // The playthrough's own pages: the player, then every Roleplay tab. SYNTH Diaries keeps marking the Diaries menu.
    ['key' => 'playthrough', 'menu' => 'playthrough', 'label' => 'Playthrough', 'items' => array_merge(
        $pick('settings', ['player']),
        $pick('roleplay', ['eventlog', 'responselog', 'adventure', 'memory', 'diaries', 'pipvision', 'quests'])
    )],
    ['key' => 'characters', 'menu' => 'world', 'label' => 'Characters', 'items' => array_merge(
        $pick('settings', ['npc', 'narrator', 'profiles']),
        $pick('hub', ['npcbio'])
    )],
    ['key' => 'places-lore', 'menu' => 'world', 'label' => 'Places & Lore', 'items' => $pick('hub',
        ['worldknowledge', 'items', 'locations', 'actions', 'actioncatalog'])],
    ['key' => 'settings', 'menu' => 'settings', 'label' => 'Settings', 'items' => array_merge(
        $pick('settings', ['globals']),
        $pick('hub', ['prompts', 'serverplugins', 'extensions'])
    )],
    ['key' => 'ai-voice', 'menu' => 'settings', 'label' => 'AI & Voice', 'items' => $pick('hub',
        ['llm', 'ttscfg', 'xtts', 'sttcfg', 'pipvision', 'keys'])],
];

// The top bar's menus in bar order (components/top-nav.twig, ui/tmpl/nav_bridge.php), each with its icon and sections.
// Home is the brand image. The "Pages" menu of narrow screens lists the same sections in the same order, and the row
// under the bar shows the sections of the page's own menu. `also` lists the pages (relative to ui/) that have no tab of
// their own but belong to the menu, so the bar still marks it there.
$navigation['menus'] = [];
foreach ([
    'playthrough' => ['label' => 'Playthrough', 'icon' => '🎮', 'also' => ['diarylog.php', 'diary_book.php', 'image_gallery.php']],
    'diaries' => ['label' => 'Diaries', 'icon' => '📔'],
    'world' => ['label' => 'World', 'icon' => '🗺️'],
    'settings' => ['label' => 'Settings', 'icon' => '⚙️', 'also' => ['synth_setup.php', 'quickstart.php']],
    'control' => ['label' => 'Control Panel', 'icon' => '🛠️', 'also' => ['index.php', 'tests/tts-test.php', 'tests/stt-test.php']],
] as $key => $menu) {
    if ($key === 'control' || $key === 'diaries') {
        $sections = $navigation[$key];
    } else {
        $sections = array_values(array_filter($navigation['synth'], static fn (array $section): bool => $section['menu'] === $key));
    }
    $navigation['menus'][] = $menu + ['key' => $key, 'sections' => $sections];
}

return $navigation;
