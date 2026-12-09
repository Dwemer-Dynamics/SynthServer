<?php

$enginePath = __DIR__ . DIRECTORY_SEPARATOR . ".." . DIRECTORY_SEPARATOR;

// A tab ported to the Slim/Twig dashboard opens there (ui/public/legacy-redirects.php), before any bootstrap work.
require_once __DIR__ . DIRECTORY_SEPARATOR . 'tmpl' . DIRECTORY_SEPARATOR . 'nav_bridge.php';
synth_legacy_redirect_send();

require_once($enginePath . "lib" . DIRECTORY_SEPARATOR . "runtime_bootstrap.php");
synthRuntimeBootstrap($enginePath, [
 'load_general_settings' => true,
 'load_player_name' => true,
 'load_narrator' => true,
]);

require_once($enginePath . "lib" . DIRECTORY_SEPARATOR . "logger.php");
require_once(__DIR__.DIRECTORY_SEPARATOR."profile_loader.php");

// Determine web root (match core pages)
$scriptPath = $_SERVER['SCRIPT_NAME'];
$uiPos = strpos($scriptPath, '/ui/');
if ($uiPos !== false) { $webRoot = substr($scriptPath, 0, $uiPos); } else { $webRoot = ''; }
if ($webRoot == '/') $webRoot = '';
$webRoot = rtrim($webRoot, '/');
$distroDashboardRoot = preg_replace('#/Synthserver$#', '/Dwemer-Dashboard', $webRoot);
if (!is_string($distroDashboardRoot) || trim($distroDashboardRoot) === '' || $distroDashboardRoot === $webRoot) {
 $distroDashboardRoot = '/Dwemer-Dashboard';
}
$distroDatabaseManagerUrl = rtrim($distroDashboardRoot, '/') . '/database_manager.php?server=Synthserver&embed=1';

$TITLE = "Control Panel";
$BODY_CLASS = 'hub-page synth-hub-flow';
// The tab row below is this page's section row, drawn from ui/nav.php's `control` list (also the Control Panel menu);
// the shared navbar does not draw another.
$SYNTH_NAV_OWN_ROW = true;
require_once __DIR__ . DIRECTORY_SEPARATOR . 'tmpl' . DIRECTORY_SEPARATOR . 'nav_bridge.php';
$controlGroups = synth_nav()['control'] ?? [];
$controlDefaultTab = 'srvlogs';
foreach ($controlGroups as $controlGroup) {
 foreach ($controlGroup['items'] as $controlItem) {
  if (!empty($controlItem['default'])) {
   $controlDefaultTab = $controlItem['key'];
  }
 }
}
ob_start();
include(__DIR__.DIRECTORY_SEPARATOR."tmpl".DIRECTORY_SEPARATOR."head.html");
?><link rel="stylesheet" href="<?php echo $webRoot; ?>/ui/css/main.css"><style>
.tab-container { margin: 20px 0; }

.tab-buttons {
 display: flex;
 flex-wrap: wrap;
 margin-bottom: 20px;
 border-bottom: 2px solid var(--synth-accent-line);
 gap: 5px;
 word-spacing: 5px;
}

.tab-button {
 background: linear-gradient(180deg, rgba(42, 42, 42, 0.8), rgba(34, 34, 34, 0.9));
 border: 2px solid #3a3a3a;
 border-bottom: none;
 padding: 12px 18px;
 color: #f8f9fa;
 cursor: pointer;
 border-top-left-radius: 8px;
 border-top-right-radius: 8px;
 transition: all 0.3s ease;
 font-size: 1em;
 white-space: nowrap;
 display: inline-flex;
 align-items: center;
 gap: 10px;
 margin-bottom: -2px;
 box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
}

.tab-button .tab-icon {
 display: inline-flex;
 align-items: center;
 justify-content: center;
 font-family: "Segoe UI Emoji", "Apple Color Emoji", "Noto Color Emoji", sans-serif;
 font-size: 1.1em;
 line-height: 1;
}

.tab-button .tab-label {
 font-family: 'Gothic821', sans-serif;
 word-spacing: 5px;
 letter-spacing: 1.5px;
}

.tab-button:hover {
 background: linear-gradient(180deg, rgba(58, 58, 58, 0.9), rgba(48, 48, 48, 1));
 color: var(--synth-accent);
 border-color: rgba(var(--synth-accent-rgb), 0.3);
 box-shadow: 0 4px 8px rgba(0, 0, 0, 0.2);
}

.tab-button.active {
 background: linear-gradient(180deg, rgba(42, 42, 42, 0.95), rgba(34, 34, 34, 0.98));
 border-color: rgba(var(--synth-accent-rgb), 0.5);
 border-bottom: 2px solid rgba(42, 42, 42, 0.95);
 color: var(--synth-accent);
 box-shadow: 0 4px 8px var(--synth-accent-line);
}

.tab-content {
 display: none;
 background: linear-gradient(135deg, rgba(42, 42, 42, 0.95), rgba(34, 34, 34, 0.98));
 border-radius: 8px;
 border-top-left-radius: 0;
 border: 1px solid #3a3a3a;
 box-shadow: 0 2px 8px rgba(0, 0, 0, 0.15), inset 0 1px rgba(255, 255, 255, 0.03);
}

.tab-content.active { display: block; }

.embed-wrap {
 height: calc(100vh - 220px);
 min-height: 520px;
 border: 1px solid #4a4a4a;
 border-radius: 8px;
 overflow: hidden;
 background: #2a2a2a;
}

.embed {
 width: 100%;
 height: 100%;
 border: 0;
 background: transparent;
}

@media (max-height: 800px) {
 .embed-wrap {
 min-height: 420px;
 }
}

/* Actions in header */
.cp-title .cp-actions {
 display: flex;
 align-items: center;
 gap: 8px;
}
</style><link rel="stylesheet" href="<?php echo $webRoot; ?>/ui/css/hub-navigation.css?v=<?php echo filemtime(__DIR__ . DIRECTORY_SEPARATOR . 'css' . DIRECTORY_SEPARATOR . 'hub-navigation.css'); ?>"><main><div class="config-navigation" aria-label="Control Panel sections"><div class="tab-groups">
<?php foreach ($controlGroups as $controlGroup): ?>
<?php $controlKeys = array_column($controlGroup['items'], 'key'); ?>
<section class="tab-group<?php echo in_array($controlDefaultTab, $controlKeys, true) ? ' active' : ''; ?>" data-category="<?php echo synth_nav_e($controlGroup['key']); ?>"><div class="tab-group-label"><?php echo synth_nav_e($controlGroup['label']); ?></div><div class="tab-buttons" role="tablist" aria-label="<?php echo synth_nav_e($controlGroup['aria'] ?? $controlGroup['label']); ?>">
<?php foreach ($controlGroup['items'] as $controlItem): ?>
<?php $controlOn = $controlItem['key'] === $controlDefaultTab; ?>
<button class="tab-button<?php echo $controlOn ? ' active' : ''; ?>" type="button" role="tab" id="tab-<?php echo synth_nav_e($controlItem['key']); ?>" aria-controls="<?php echo synth_nav_e($controlItem['key']); ?>" aria-selected="<?php echo $controlOn ? 'true' : 'false'; ?>" tabindex="<?php echo $controlOn ? '0' : '-1'; ?>" data-tab="<?php echo synth_nav_e($controlItem['key']); ?>" data-category="<?php echo synth_nav_e($controlGroup['key']); ?>"<?php if (!empty($controlItem['route'])): ?> data-href="<?php echo synth_nav_e($webRoot . '/ui' . $controlItem['href']); ?>"<?php endif; ?>><span class="tab-icon" aria-hidden="true"><?php echo synth_nav_e($controlItem['icon'] ?? ''); ?></span><span class="tab-label"><?php echo synth_nav_e($controlItem['label']); ?></span></button>
<?php endforeach; ?>
</div></section>
<?php endforeach; ?>
</div></div><div id="srvlogs" class="tab-content active"><div class="embed-wrap"><iframe class="embed" loading="eager" src="<?php echo $webRoot; ?>/ui/server_logs.php?embed=1"></iframe></div></div><div id="cache" class="tab-content"><div class="embed-wrap"><iframe class="embed" loading="lazy" src="about:blank" data-src="<?php echo $webRoot; ?>/soundcache/"></iframe></div></div><div id="requests" class="tab-content"><div class="embed-wrap"><iframe class="embed" loading="lazy" src="about:blank" data-src="<?php echo $webRoot; ?>/ui/request_logs.php?embed=1"></iframe></div></div><div id="worldknowledgeaudit" class="tab-content"><div class="embed-wrap"><iframe class="embed" loading="lazy" src="about:blank" data-src="<?php echo $webRoot; ?>/ui/worldknowledge_audit.php?embed=1"></iframe></div></div><div id="audit" class="tab-content"><div class="embed-wrap"><iframe class="embed" loading="lazy" src="about:blank" data-src="<?php echo $webRoot; ?>/ui/audit.php?embed=1"></iframe></div></div><div id="responses" class="tab-content"><div class="embed-wrap"><iframe class="embed" loading="lazy" src="about:blank" data-src="<?php echo $webRoot; ?>/ui/index.php?table=responselog&embed=1"></iframe></div></div><div id="rellogs" class="tab-content"><div class="embed-wrap"><iframe class="embed" loading="lazy" src="about:blank" data-src="<?php echo $webRoot; ?>/ui/relationship_logs.php?embed=1"></iframe></div></div><div id="relationships" class="tab-content"><div class="embed-wrap"><iframe class="embed" loading="lazy" src="about:blank" data-src="<?php echo $webRoot; ?>/ui/relationships.php?embed=1"></iframe></div></div><div id="playthrough" class="tab-content"><div class="embed-wrap"><iframe class="embed" loading="lazy" src="about:blank" data-src="<?php echo $webRoot; ?>/ui/playthrough_manager.php?embed=1"></iframe></div></div><div id="dbmgr" class="tab-content"><div class="embed-wrap"><iframe class="embed" loading="lazy" src="about:blank" data-src="<?php echo htmlspecialchars($distroDatabaseManagerUrl, ENT_QUOTES, 'UTF-8'); ?>"></iframe></div></div></main><script>
(function(){
 const buttons = document.querySelectorAll('.tab-button');
 const groups = document.querySelectorAll('.tab-group');
 const tabs = document.querySelectorAll('.tab-content');
 function activate(id){
 const selected = Array.from(buttons).find(button=>button.dataset.tab===id);
 // A tab ported to the Slim/Twig dashboard (ui/nav.php `route`) is its own page: open it instead of an iframe.
 if (selected && selected.dataset.href) { window.location.assign(selected.dataset.href); return; }
 const category = selected ? selected.dataset.category : '';
 groups.forEach(group=>group.classList.toggle('active', group.dataset.category===category));
 buttons.forEach(b=>{ const active=b.dataset.tab===id; b.classList.toggle('active', active); b.setAttribute('aria-selected', active?'true':'false'); b.tabIndex=active?0:-1; });
 tabs.forEach(t=>{
 const on = (t.id===id);
 t.classList.toggle('active', on);
 t.hidden=!on;
 t.setAttribute('role','tabpanel');
 t.setAttribute('aria-labelledby','tab-'+t.id);
 if (on){
 const iframe = t.querySelector('iframe[data-src]');
 if (iframe && (!iframe.src || iframe.src==='about:blank')){
 iframe.src = iframe.getAttribute('data-src');
 }
 }
 });
 const url = new URL(window.location);
 url.searchParams.set('tab', id);
 window.history.replaceState({}, '', url);
 }
 buttons.forEach(b=> { b.addEventListener('click', ()=> activate(b.dataset.tab)); b.addEventListener('keydown', event=>{ if(!['ArrowLeft','ArrowRight','ArrowUp','ArrowDown','Home','End'].includes(event.key)) return; event.preventDefault(); const peers=Array.from(b.closest('[role="tablist"]').querySelectorAll('[role="tab"]')); const current=peers.indexOf(b); let next=current; if(event.key==='Home') next=0; else if(event.key==='End') next=peers.length-1; else if(event.key==='ArrowLeft'||event.key==='ArrowUp') next=(current-1+peers.length)%peers.length; else next=(current+1)%peers.length; peers[next].focus(); activate(peers[next].dataset.tab); }); });
 const qp = new URL(window.location).searchParams.get('tab');
 if (qp && document.getElementById(qp)) activate(qp);
 else activate(<?php echo json_encode($controlDefaultTab); ?>);
 })();
</script><?php
include(__DIR__.DIRECTORY_SEPARATOR."tmpl".DIRECTORY_SEPARATOR."footer.html");
$buffer = ob_get_contents();
ob_end_clean();
$title = $TITLE;
$buffer = str_replace(
 'data-src="' . $webRoot . '/soundcache/"',
 'data-src="' . $webRoot . '/ui/cache_browser.php?embed=1"',
 $buffer
);
$buffer = str_replace(
 'data-src="' . $webRoot . '/ui/index.php?table=responselog&embed=1"',
 'data-src="' . $webRoot . '/ui/response_queue.php?embed=1"',
 $buffer
);
$buffer = preg_replace('/(<title>)(.*?)(<\/title>)/i', '$1' . $title . '$3', $buffer);
echo $buffer;
?>
