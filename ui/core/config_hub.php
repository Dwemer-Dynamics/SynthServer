<?php

$enginePath = __DIR__ . DIRECTORY_SEPARATOR . "../../";

// A tab ported to the Slim/Twig dashboard opens there (ui/public/legacy-redirects.php), before any bootstrap work.
require_once __DIR__ . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . 'tmpl' . DIRECTORY_SEPARATOR . 'nav_bridge.php';
synth_legacy_redirect_send();

require_once($enginePath . "lib" . DIRECTORY_SEPARATOR . "runtime_bootstrap.php");
synthRuntimeBootstrap($enginePath, [
    'load_general_settings' => true,
    'load_player_name' => true,
    'load_narrator' => true,
]);

require_once($enginePath . "lib" . DIRECTORY_SEPARATOR . "logger.php");

$scriptPath = $_SERVER['SCRIPT_NAME'];
$uiPos = strpos($scriptPath, '/ui/');
if ($uiPos !== false) {
    $webRoot = substr($scriptPath, 0, $uiPos);
} else {
    $webRoot = '';
}
if ($webRoot == '/') {
    $webRoot = '';
}
$webRoot = rtrim($webRoot, '/');

require_once(__DIR__ . DIRECTORY_SEPARATOR . "../profile_loader.php");
$TITLE = "Configuration";
$BODY_CLASS = 'hub-page synth-hub-flow';
// The tab row below is this page's section row, drawn from ui/nav.php; the shared navbar does not draw another.
$SYNTH_NAV_OWN_ROW = true;
ob_start();
include(__DIR__ . DIRECTORY_SEPARATOR . "../tmpl/head.html");

// The hub's groups, tabs, labels and icons are ui/nav.php's `hub` list (also the Configuration menu).
require_once __DIR__ . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . 'tmpl' . DIRECTORY_SEPARATOR . 'nav_bridge.php';
$configSections = [];
$tabIcons = [];
$validTabs = [];
$tabRoutes = [];
$defaultTab = 'npc';
foreach (synth_nav()['hub'] ?? [] as $group) {
    $configSections[$group['key']] = ['label' => $group['label'], 'tabs' => []];
    foreach ($group['items'] as $item) {
        $configSections[$group['key']]['tabs'][$item['key']] = $item['label'];
        $tabIcons[$item['key']] = htmlspecialchars((string) ($item['icon'] ?? ''), ENT_QUOTES, 'UTF-8');
        $validTabs[] = $item['key'];
        if (!empty($item['route'])) {
            $tabRoutes[$item['key']] = $webRoot . '/ui' . $item['href'];
        }
        if (!empty($item['default'])) {
            $defaultTab = $item['key'];
        }
    }
}
$initialTab = isset($_GET['tab']) ? trim((string)$_GET['tab']) : $defaultTab;
if (!in_array($initialTab, $validTabs, true)) {
    $initialTab = $defaultTab;
}

function synthConfigHubActiveClass($tabId)
{
    $initialTab = &\Synth\Bootstrap::ref('initialTab');
    return $initialTab === $tabId ? ' active' : '';
}

function synthConfigHubIframeAttrs($tabId, $src, $loading = 'lazy')
{
    $initialTab = &\Synth\Bootstrap::ref('initialTab');
    $escapedSrc = htmlspecialchars($src, ENT_QUOTES, 'UTF-8');
    if ($initialTab === $tabId) {
        return 'loading="eager" src="' . $escapedSrc . '"';
    }

    return 'loading="' . htmlspecialchars($loading, ENT_QUOTES, 'UTF-8') . '" src="about:blank" data-src="' . $escapedSrc . '"';
}
?>

<link rel="stylesheet" href="<?php echo $webRoot; ?>/ui/css/main.css">
<style>
main { height: calc(100vh - var(--hub-navbar-offset) - var(--synth-page-top, 10px) - var(--synth-page-bottom, 24px)); }
.tab-buttons { display: flex; flex-wrap: wrap; margin: 20px 0; border-bottom: 2px solid var(--synth-accent-line); gap: 5px; word-spacing: 5px; }
.tab-button { background: linear-gradient(180deg, rgba(42, 42, 42, 0.8), rgba(34, 34, 34, 0.9)); border: 2px solid #3a3a3a; border-bottom: none; padding: 12px 18px; color: #f8f9fa; cursor: pointer; border-top-left-radius: 8px; border-top-right-radius: 8px; transition: all 0.3s ease; font-size: 1em; white-space: nowrap; font-family: 'Gothic821', sans-serif; word-spacing: 5px; letter-spacing: 1.5px; margin-bottom: -2px; box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1); }
.tab-button:hover { background: linear-gradient(180deg, rgba(58, 58, 58, 0.9), rgba(48, 48, 48, 1)); color: var(--synth-accent); border-color: rgba(var(--synth-accent-rgb), 0.3); box-shadow: 0 4px 8px rgba(0, 0, 0, 0.2); }
.tab-button.active { background: linear-gradient(180deg, rgba(42, 42, 42, 0.95), rgba(34, 34, 34, 0.98)); border-color: rgba(var(--synth-accent-rgb), 0.5); border-bottom: 2px solid rgba(42, 42, 42, 0.95); color: var(--synth-accent); box-shadow: 0 4px 8px var(--synth-accent-line); }
.tab-content { display: none; background: linear-gradient(135deg, rgba(42, 42, 42, 0.95), rgba(34, 34, 34, 0.98)); border-radius: 8px; border-top-left-radius: 0; border: 1px solid #3a3a3a; box-shadow: 0 2px 8px rgba(0, 0, 0, 0.15), inset 0 1px rgba(255, 255, 255, 0.03); }
.tab-content.active { display: flex; flex-grow: 1; }
.embed-wrap { height: 100%; width: 100%; border: 1px solid #4a4a4a; border-radius: 8px; overflow: hidden; background: #2a2a2a; }
.embed { width: 100%; height: 100%; border: 0; background: transparent; }
@media (max-height: 800px) { .embed-wrap { min-height: 420px; } }
</style>
<link rel="stylesheet" href="<?php echo $webRoot; ?>/ui/css/hub-navigation.css?v=<?php echo filemtime(dirname(__DIR__) . DIRECTORY_SEPARATOR . 'css' . DIRECTORY_SEPARATOR . 'hub-navigation.css'); ?>">

<main class="d-flex flex-column">
    <div id="toast" class="toast-notification">
        <span class="message"></span>
    </div>

    <div class="top-area">
        <div class="config-navigation" aria-label="Configuration sections">
            <div class="tab-groups">
                <?php foreach ($configSections as $sectionId => $section): ?>
                    <section class="tab-group <?php echo array_key_exists($initialTab, $section['tabs']) ? 'active' : ''; ?>" data-category="<?php echo htmlspecialchars($sectionId, ENT_QUOTES, 'UTF-8'); ?>">
                        <div class="tab-group-label"><?php echo htmlspecialchars($section['label'], ENT_QUOTES, 'UTF-8'); ?></div>
                        <div class="tab-buttons" role="tablist" aria-label="<?php echo htmlspecialchars($section['label'], ENT_QUOTES, 'UTF-8'); ?> configuration pages">
                            <?php foreach ($section['tabs'] as $tabId => $tabLabel): ?>
                                <button class="tab-button<?php echo synthConfigHubActiveClass($tabId); ?>" type="button" role="tab" id="tab-<?php echo htmlspecialchars($tabId, ENT_QUOTES, 'UTF-8'); ?>" aria-controls="<?php echo htmlspecialchars($tabId, ENT_QUOTES, 'UTF-8'); ?>" aria-selected="<?php echo $initialTab === $tabId ? 'true' : 'false'; ?>" tabindex="<?php echo $initialTab === $tabId ? '0' : '-1'; ?>" data-tab="<?php echo htmlspecialchars($tabId, ENT_QUOTES, 'UTF-8'); ?>" data-category="<?php echo htmlspecialchars($sectionId, ENT_QUOTES, 'UTF-8'); ?>"<?php if (isset($tabRoutes[$tabId])): ?> data-href="<?php echo htmlspecialchars($tabRoutes[$tabId], ENT_QUOTES, 'UTF-8'); ?>"<?php endif; ?>><span class="tab-icon" aria-hidden="true"><?php echo $tabIcons[$tabId] ?? ''; ?></span><span><?php echo htmlspecialchars($tabLabel, ENT_QUOTES, 'UTF-8'); ?></span></button>
                            <?php endforeach; ?>
                        </div>
                    </section>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <div class="content-area flex-grow-1 d-flex overflow-hidden" style="min-height: 0;">
        <div id="npc" class="tab-content<?php echo synthConfigHubActiveClass('npc'); ?>">
            <div class="embed-wrap">
                <iframe class="embed" <?php echo synthConfigHubIframeAttrs('npc', $webRoot . '/ui/core/npc_master.php?embed=1'); ?>></iframe>
            </div>
        </div>
        <div id="player" class="tab-content">
            <div class="embed-wrap">
                <iframe class="embed" loading="lazy" src="about:blank" data-src="<?php echo $webRoot; ?>/ui/core/player_management.php?embed=1"></iframe>
            </div>
        </div>
        <div id="narrator" class="tab-content">
            <div class="embed-wrap">
                <iframe class="embed" loading="lazy" src="about:blank" data-src="<?php echo $webRoot; ?>/ui/core/narrator_management.php?embed=1"></iframe>
            </div>
        </div>
        <div id="profiles" class="tab-content">
            <div class="embed-wrap">
                <iframe class="embed" loading="lazy" src="about:blank" data-src="<?php echo $webRoot; ?>/ui/core/core_profiles.php?embed=1"></iframe>
            </div>
        </div>
        <div id="llm" class="tab-content">
            <div class="embed-wrap">
                <iframe class="embed" loading="lazy" src="about:blank" data-src="<?php echo $webRoot; ?>/ui/core/llm_connectors.php?embed=1"></iframe>
            </div>
        </div>
        <div id="ttscfg" class="tab-content">
            <div class="embed-wrap">
                <iframe class="embed" loading="lazy" src="about:blank" data-src="<?php echo $webRoot; ?>/ui/core/tts_connectors.php?embed=1"></iframe>
            </div>
        </div>
        <div id="worldknowledge" class="tab-content">
            <div class="embed-wrap">
                <iframe class="embed" loading="lazy" src="about:blank" data-src="<?php echo $webRoot; ?>/ui/worldknowledge_upload.php?embed=1"></iframe>
            </div>
        </div>
        <div id="npcbio" class="tab-content<?php echo synthConfigHubActiveClass('npcbio'); ?>">
            <div class="embed-wrap">
                <iframe class="embed" <?php echo synthConfigHubIframeAttrs('npcbio', $webRoot . '/ui/npc_upload.php?embed=1'); ?>></iframe>
            </div>
        </div>
        <div id="items" class="tab-content">
            <div class="embed-wrap">
                <iframe class="embed" loading="lazy" src="about:blank" data-src="<?php echo $webRoot; ?>/ui/description_upload.php?embed=1"></iframe>
            </div>
        </div>
        <div id="actions" class="tab-content">
            <div class="embed-wrap">
                <iframe class="embed" loading="lazy" src="about:blank" data-src="<?php echo $webRoot; ?>/ui/function_editor.php?embed=1"></iframe>
            </div>
        </div>
        <div id="xtts" class="tab-content">
            <div class="embed-wrap">
                <iframe class="embed" loading="lazy" src="about:blank" data-src="<?php echo $webRoot; ?>/ui/xtts_clone.php?embed=1"></iframe>
            </div>
        </div>
        <div id="sttcfg" class="tab-content">
            <div class="embed-wrap">
                <iframe class="embed" loading="lazy" src="about:blank" data-src="<?php echo $webRoot; ?>/ui/stt_connectors.php?embed=1"></iframe>
            </div>
        </div>
        <div id="pipvision" class="tab-content">
            <div class="embed-wrap">
                <iframe class="embed" loading="lazy" src="about:blank" data-src="<?php echo $webRoot; ?>/ui/itt_connectors.php?embed=1"></iframe>
            </div>
        </div>
        <div id="keys" class="tab-content">
            <div class="embed-wrap">
                <iframe class="embed" loading="lazy" src="about:blank" data-src="<?php echo $webRoot; ?>/ui/core/api_badge.php?embed=1"></iframe>
            </div>
        </div>
        <div id="globals" class="tab-content">
            <div class="embed-wrap">
                <iframe class="embed" loading="lazy" src="about:blank" data-src="<?php echo $webRoot; ?>/ui/global_settings.php?embed=1"></iframe>
            </div>
        </div>
        <div id="prompts" class="tab-content">
            <div class="embed-wrap">
                <iframe class="embed" loading="lazy" src="about:blank" data-src="<?php echo $webRoot; ?>/ui/prompts_manager.php?embed=1"></iframe>
            </div>
        </div>
        <div id="serverplugins" class="tab-content">
            <div class="embed-wrap">
                <iframe class="embed" loading="lazy" src="about:blank" data-src="<?php echo $webRoot; ?>/ui/server_plugins.php?embed=1"></iframe>
            </div>
        </div>
        <div id="extensions" class="tab-content">
            <div class="embed-wrap">
                <iframe class="embed" loading="lazy" src="about:blank" data-src="<?php echo $webRoot; ?>/ui/extensions.php?embed=1"></iframe>
            </div>
        </div>
    </div>
</main>

<script>
(function(){
    const buttons = document.querySelectorAll('.tab-button');
    const groups = document.querySelectorAll('.tab-group');
    const tabs = document.querySelectorAll('.tab-content');

    function reloadIframe(container) {
        const iframe = container.querySelector('iframe');
        if (!iframe) return;
        const base = iframe.getAttribute('data-src') || iframe.getAttribute('src');
        if (!base) return;
        const url = new URL(base, window.location.origin);
        url.searchParams.set('_', String(Date.now()));
        iframe.src = url.toString();
    }

    function activate(id) {
        const selected = Array.from(buttons).find(function(button){ return button.dataset.tab === id; });
        // A tab ported to the Slim/Twig dashboard (ui/nav.php `route`) is its own page: open it instead of an iframe.
        if (selected && selected.dataset.href) { window.location.assign(selected.dataset.href); return; }
        const category = selected ? selected.dataset.category : '';
        groups.forEach(function(group){ group.classList.toggle('active', group.dataset.category === category); });
        buttons.forEach(function(button){
            const active = button.dataset.tab === id;
            button.classList.toggle('active', active);
            button.setAttribute('aria-selected', active ? 'true' : 'false');
            button.tabIndex = active ? 0 : -1;
        });
        tabs.forEach(function(tab){
            const active = tab.id === id;
            tab.classList.toggle('active', active);
            tab.setAttribute('role', 'tabpanel');
            tab.setAttribute('aria-labelledby', 'tab-' + tab.id);
            tab.hidden = !active;
            if (active) {
                reloadIframe(tab);
            }
        });
        const url = new URL(window.location);
        url.searchParams.set('tab', id);
        window.history.replaceState({}, '', url);
    }

    buttons.forEach(function(button){
        button.addEventListener('click', function(){
            activate(button.dataset.tab);
        });
        button.addEventListener('keydown', function(event){
            if (!['ArrowLeft', 'ArrowRight', 'ArrowUp', 'ArrowDown', 'Home', 'End'].includes(event.key)) return;
            event.preventDefault();
            const groupButtons = Array.from(button.closest('[role="tablist"]').querySelectorAll('[role="tab"]'));
            const current = groupButtons.indexOf(button);
            let next = current;
            if (event.key === 'Home') next = 0;
            else if (event.key === 'End') next = groupButtons.length - 1;
            else if (event.key === 'ArrowLeft' || event.key === 'ArrowUp') next = (current - 1 + groupButtons.length) % groupButtons.length;
            else next = (current + 1) % groupButtons.length;
            groupButtons[next].focus();
            activate(groupButtons[next].dataset.tab);
        });
    });

    const initialTab = new URL(window.location).searchParams.get('tab');
    if (initialTab && document.getElementById(initialTab)) {
        activate(initialTab);
    } else {
        const activeButton = document.querySelector('.tab-button.active');
        if (activeButton) activate(activeButton.dataset.tab);
    }
})();
</script>

<?php
include(__DIR__ . DIRECTORY_SEPARATOR . "../tmpl/footer.html");
$buffer = ob_get_contents();
ob_end_clean();
$buffer = preg_replace('/(<title>)(.*?)(<\/title>)/i', '$1' . $TITLE . '$3', $buffer);
echo $buffer;
?>
