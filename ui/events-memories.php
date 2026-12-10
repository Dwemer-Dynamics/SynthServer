<?php
error_reporting(E_ERROR);
// A tab ported to the Slim/Twig dashboard opens there (ui/public/legacy-redirects.php), before any bootstrap work.
require_once __DIR__ . DIRECTORY_SEPARATOR . 'tmpl' . DIRECTORY_SEPARATOR . 'nav_bridge.php';
synth_legacy_redirect_send();
// Event and memory edits are confirmed same-origin POSTs with the dashboard form token. Former GET links are
// refused, and a POST without the token is refused, both before configuration or database work.
require_once(dirname(__DIR__) . DIRECTORY_SEPARATOR . "lib" . DIRECTORY_SEPARATOR . "management_request_guard.php");
$eventsAction = synthManagementActionGate(['clean', 'reset', 'cleanlog', 'delete_last', 'delete_memory',
 'hide_event_type', 'show_event_type', 'clear_hidden_event_types'], ['events_action'], ['value'])
 ? strval($_POST['events_action']) : '';
if (session_status() === PHP_SESSION_NONE) {
 session_start();
}

// Get the relative web path from document root to our application
$scriptPath = $_SERVER['SCRIPT_NAME'];
$webRoot = dirname(dirname($scriptPath)); // Go up two levels from the script location
if ($webRoot == '/') $webRoot = '';
$webRoot = rtrim($webRoot, '/');

// Define base paths
define('BASE_PATH', dirname(__DIR__));
define('CONFIG_PATH', BASE_PATH . DIRECTORY_SEPARATOR . 'conf');
define('LIB_PATH', BASE_PATH . DIRECTORY_SEPARATOR . 'lib');

// conf/conf.php is an optional operator override; the profile loader reads the tracked sample and environment.

// Load profiles through the centralized profile loader
require_once(__DIR__.DIRECTORY_SEPARATOR."profile_loader.php");

$TITLE = "Roleplay";
$BODY_CLASS = 'hub-page';
// The Roleplay tab row (tmpl/events_memories_navigation.php, from ui/nav.php) is this page's section row.
$SYNTH_NAV_OWN_ROW = true;

ob_start();

include(__DIR__.DIRECTORY_SEPARATOR."tmpl/head.html");
?><link rel="stylesheet" href="<?php echo $webRoot; ?>/ui/css/main.css"><style>
 main.events-memories-page {
 padding: 0 12px 8px;
 }

 /* Override footer styles */
 footer {
 position: fixed;
 bottom: 0;
 width: 100%;
 height: 20px; /* Reduced footer height */
 background: #031633;
 z-index: 100
 }

 /* Gothic821 font import */
 /* Apply Gothic821 font to titles */
 h1, h3 {
 font-family: 'Gothic821', sans-serif;
 letter-spacing: 1.5px;
 }

 /* Tab styles */
 .tab-container {
 margin: 0 0 6px;
 }

 .tab-buttons {
 display: flex;
 flex-wrap: wrap;
 margin-bottom: 10px;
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
 font-family: 'Gothic821', sans-serif;
 word-spacing: 5px;
 letter-spacing: 1.5px;
 margin-bottom: -2px;
 box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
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
 padding: 10px 12px 12px;
 border-radius: 8px;
 border-top-left-radius: 0;
 border: 1px solid #3a3a3a;
 box-shadow: 0 2px 8px rgba(0, 0, 0, 0.15), inset 0 1px rgba(255, 255, 255, 0.03);
 }

 .tab-content.active {
 display: block;
 }

 /* Table Container Styles */
 .table-container {
 max-height: calc(100vh - 310px) !important;
 margin-top: 8px;
 width: 100%;
 overflow-x: auto;
 background: linear-gradient(180deg, rgba(42, 42, 42, 0.95), rgba(34, 34, 34, 0.98));
 border-radius: 10px;
 border: 1px solid #3a3a3a;
 box-shadow: 0 2px 8px rgba(0, 0, 0, 0.15),
 inset 0 1px rgba(255, 255, 255, 0.03);
 padding: 8px;
 }

 /* Table Styles */
 .table-container table {
 width: 100%;
 table-layout: fixed;
 border-collapse: collapse;
 margin-bottom: 0;
 }

 table {
 width: 100%;
 border-collapse: collapse;
 margin-bottom: 20px;
 font-size: small;
 }

 /* Header Cells */
 .table-container th {
 padding: 12px 10px;
 font-weight: bold;
 text-align: left;
 vertical-align: top;
 color: var(--synth-accent);
 background: rgba(26, 26, 26, 0.6);
 border-bottom: 2px solid rgba(var(--synth-accent-rgb), 0.3);
 font-size: 0.95em;
 }

 th {
 padding: 12px;
 font-weight: bold;
 text-align: left;
 color: var(--synth-accent);
 background: rgba(26, 26, 26, 0.6);
 border-bottom: 2px solid rgba(var(--synth-accent-rgb), 0.3);
 }

 /* Data Cells */
 .table-container td {
 word-wrap: break-word;
 overflow-wrap: break-word;
 hyphens: auto;
 vertical-align: top;
 padding: 10px;
 line-height: 1.5;
 border-bottom: 1px solid rgba(74, 74, 74, 0.3);
 color: #d0d0d0;
 }

 td {
 padding: 10px;
 text-align: left;
 border-bottom: 1px solid rgba(74, 74, 74, 0.3);
 color: #f8f9fa;
 }

 /* Row hover effect */
 .table-container tr:hover td {
 background: rgba(var(--synth-accent-rgb), 0.05);
 }

 tr:hover td {
 background: rgba(var(--synth-accent-rgb), 0.05);
 }

 /* Row Alternating Colors - removed for consistency with WorldKnowledge */

 /* Button Cell Alignment */
 td:has(button), td:has(.btn-base) {
 text-align: center;
 }

 /* Event Log Table - People Present column should be 3x wider */
 #eventlog-tab table th:nth-child(4),
 #eventlog-tab table td:nth-child(4) {
 min-width: 300px;
 width: 20%;
 }

 /* Responsive Table */
 @media (max-width: 768px) {
 .table-container {
 margin: 10px -15px;
 border-radius: 0;
 }

 table {
 font-size: smaller;
 }

 th, td {
 padding: 8px;
 }

 .tab-button {
 padding: 10px 14px;
 font-size: 0.9em;
 }

 #eventlog-tab table th:nth-child(4),
 #eventlog-tab table td:nth-child(4) {
 min-width: 150px;
 width: auto;
 }
 }

 /* Modal styles */
 .modal {
 display: none;
 position: fixed;
 z-index: 100000;
 left: 0;
 top: 0;
 width: 100%;
 height: 100%;
 background-color: rgba(0,0,0,0.5);
 backdrop-filter: blur(5px);
 -webkit-backdrop-filter: blur(5px);
 }

 .modal-content {
 background: linear-gradient(135deg, rgba(42, 42, 42, 0.98), rgba(34, 34, 34, 0.98));
 margin: 3% auto;
 padding: 20px;
 border: 2px solid rgba(var(--synth-accent-rgb), 0.5);
 width: 90%;
 max-width: 1600px;
 max-height: 90vh;
 overflow-y: auto;
 border-radius: 10px;
 color: #fff;
 position: relative;
 box-shadow: 0 8px 32px rgba(0, 0, 0, 0.5), inset 0 1px rgba(255, 255, 255, 0.03);
 }

 .view-contents-btn {
 background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
 border: none;
 color: white;
 padding: 8px 16px;
 text-align: center;
 text-decoration: none;
 display: inline-block;
 font-size: 14px;
 margin: 2px;
 cursor: pointer;
 border-radius: 6px;
 transition: all 0.3s ease;
 font-weight: 600;
 box-shadow: 0 2px 4px rgba(0,0,0,0.2);
 }

 .view-contents-btn:hover {
 transform: translateY(-2px);
 box-shadow: 0 4px 8px rgba(102, 126, 234, 0.4);
 }

 .close {
 color: #aaa;
 float: right;
 font-size: 28px;
 font-weight: bold;
 cursor: pointer;
 position: sticky;
 z-index: 1;
 }

 .close:hover,
 .close:focus {
 color: #fff;
 text-decoration: none;
 }

 #modalText {
 white-space: pre-wrap;
 word-wrap: break-word;
 line-height: 1.8;
 padding: 20px;
 font-size: 13px;
 font-family: 'Consolas', 'Monaco', 'Sole Survivor New', monospace;
 background: #1a1a1a;
 border-radius: 8px;
 color: #e0e0e0;
 }

 /* Prevent background interaction when modal is open */
 body.modal-open {
 overflow: hidden;
 }

 /* Checkbox column styling */
 th:has(#selectAllCheckbox),
 td:has(.event-checkbox) {
 text-align: center !important;
 width: 40px !important;
 padding: 8px !important;
 }
</style>
<style>
 .tab-content.embed-tab { padding: 0; overflow: hidden; }
 .embed-frame { width: 100%; height: calc(100vh - 185px); min-height: 520px; border: 0; background: #202020; }
 @media (max-height: 800px) { .embed-frame { min-height: 420px; } }
</style>
<link rel="stylesheet" href="<?php echo $webRoot; ?>/ui/css/hub-navigation.css?v=<?php echo filemtime(__DIR__ . DIRECTORY_SEPARATOR . 'css' . DIRECTORY_SEPARATOR . 'hub-navigation.css'); ?>">
<link rel="stylesheet" href="<?php echo $webRoot; ?>/ui/css/relationship_timeline.css?v=<?php echo filemtime(__DIR__ . DIRECTORY_SEPARATOR . 'css' . DIRECTORY_SEPARATOR . 'relationship_timeline.css'); ?>">
<?php

require_once(LIB_PATH .DIRECTORY_SEPARATOR.(\Synth\Bootstrap::config('DBDRIVER') . ".class.php"));
require_once(LIB_PATH .DIRECTORY_SEPARATOR."misc_ui_functions.php");
require_once(LIB_PATH .DIRECTORY_SEPARATOR."chat_helper_functions.php");
require_once(BASE_PATH . "/managers/MessageHandler/Native/eventlog_helper.php");

// Include game timestamp utilities
require_once(dirname(__DIR__).DIRECTORY_SEPARATOR."managers/ContextManager/Native/utils_game_timestamp.php");

$db = \Synth\Bootstrap::db() ?? new sql();
\Synth\Bootstrap::set('db', $db);

$eventLogLimit = isset($_GET["limit"]) ? intval($_GET["limit"]) : 100;
$eventLogPage = isset($_GET["page"]) ? max(1, intval($_GET["page"])) : 1;
$eventLogAutoRefresh = isset($_GET["autorefresh"]) && $_GET["autorefresh"];
$eventLogHiddenTypes = synthGetPersistedEventLogHiddenTypes($db);

$eventLogHiddenTypes = synthNormalizeEventLogTypeList($eventLogHiddenTypes);
$eventLogExcludedTypes = array_values(array_unique(array_merge(synthGetVisibleEventLogExcludedTypes(), $eventLogHiddenTypes)));

// Read-only relationship changes derived from core_npc_history snapshots.
// They are virtual rows: nothing is written back into the eventlog table.
$eventLogRelationshipRows = synthRelationshipTimelineIsVisible('', $eventLogHiddenTypes)
 ? synthFetchRelationshipTimelineChanges($db, ['limit' => 200, 'scan_limit' => 800])
 : [];
$eventLogTypeOptions = synthGetEventLogTypeOptions($db, $eventLogHiddenTypes, count($eventLogRelationshipRows));

$eventLogBaseParams = [
 'tab' => 'eventlog',
 'limit' => $eventLogLimit,
];
if ($eventLogAutoRefresh) {
 $eventLogBaseParams['autorefresh'] = 'true';
}

$eventLogCurrentPageParams = $eventLogBaseParams;
$eventLogCurrentPageParams['page'] = $eventLogPage;
$eventLogCurrentPageUrl = 'events-memories.php?' . http_build_query($eventLogCurrentPageParams);

// Confirmed POST actions (token checked at the top of this page).
if ($eventsAction !== '') {
 $eventsValue = trim(strval($_POST['value'] ?? ''));
 $redirectParams = ['tab' => 'eventlog', 'page' => 1, 'limit' => $eventLogLimit];
 if ($eventLogAutoRefresh) {
 $redirectParams['autorefresh'] = 'true';
 }
 if ($eventsAction === 'hide_event_type' && $eventsValue !== '') {
 synthSavePersistedEventLogHiddenTypes($db, array_merge($eventLogHiddenTypes, [$eventsValue]));
 } elseif ($eventsAction === 'show_event_type') {
 synthSavePersistedEventLogHiddenTypes($db, array_values(array_filter($eventLogHiddenTypes,
 static fn($type) => $type !== $eventsValue)));
 } elseif ($eventsAction === 'clear_hidden_event_types') {
 synthSavePersistedEventLogHiddenTypes($db, []);
 } elseif ($eventsAction === 'delete_last' && in_array(intval($eventsValue), [20, 50, 100], true)) {
 $deleteResult = synthDeleteLatestVisibleEventLogRows($db, intval($eventsValue), '', $eventLogHiddenTypes);
 $redirectParams = $eventLogCurrentPageParams;
 $redirectParams['deleted'] = intval($deleteResult['deleted_count'] ?? 0);
 } elseif ($eventsAction === 'reset_events') {
 \Synth\Core\DbManager\Dao\ContextEventDao::current($db)->deleteAll();
 } elseif ($eventsAction === 'delete_memory' && intval($eventsValue) > 0) {
 \Synth\Core\DbManager\Dao\MemoryDao::current($db)->deleteRow(intval($eventsValue));
 $redirectParams = ['tab' => 'memory', 'deleted' => 1];
 } else {
 synthManagementRefuse(400, 'Unknown or incomplete Events and Memories action.');
 }
 header("Location: events-memories.php?" . http_build_query($redirectParams), true, 303);
 exit;
}

// Handle bulk delete of selected events
if (isset($_POST['delete_selected']) && !empty($_POST['rowids'])) {
 // Debug logging
 Logger::info("Bulk delete triggered. POST data: " . json_encode($_POST));

 $rowids = $_POST['rowids'];
 if (is_array($rowids)) {
 Logger::info("Rowids received as array: " . json_encode($rowids));

 // Sanitize and validate row IDs
 $sanitizedRowids = array_map('intval', $rowids);
 $sanitizedRowids = array_filter($sanitizedRowids, function($id) { return $id > 0; });

 Logger::info("Sanitized rowids: " . json_encode($sanitizedRowids));

 if (count($sanitizedRowids) > 0) {
 $eventDao = \Synth\Core\DbManager\Dao\ContextEventDao::current($db);
 $existingRowids = [];
 foreach ($eventDao->existingRowids(array_values($sanitizedRowids)) as $existingRowid) {
 if ($existingRowid > 0) {
 $existingRowids[] = $existingRowid;
 }
 }

 Logger::info("Existing rowids before delete: " . json_encode($existingRowids));

 if (count($existingRowids) > 0) {
 Logger::info("Deleting events by rowid: " . implode(',', $existingRowids));
 $eventDao->deleteRowids($existingRowids);
 }

 $deletedCount = count($existingRowids);
 Logger::info("Bulk delete executed: $deletedCount events deleted.");

 $redirectParams = $eventLogCurrentPageParams;
 $redirectParams['deleted'] = $deletedCount;
 header("Location: events-memories.php?" . http_build_query($redirectParams));
 exit;
 } else {
 Logger::warn("Bulk delete attempted but no valid rowids after sanitization");
 $redirectParams = $eventLogCurrentPageParams;
 $redirectParams['error'] = 'invalid_ids';
 header("Location: events-memories.php?" . http_build_query($redirectParams));
 exit;
 }
 } else {
 Logger::warn("Bulk delete attempted but rowids is not an array: " . json_encode($rowids));
 $redirectParams = $eventLogCurrentPageParams;
 $redirectParams['error'] = 'invalid_format';
 header("Location: events-memories.php?" . http_build_query($redirectParams));
 exit;
 }
} else if (isset($_POST['delete_selected'])) {
 Logger::warn("Bulk delete triggered but rowids empty or not set. POST: " . json_encode($_POST));
}

// Handle memory summary save edits
if (isset($_POST['save_memory_edit'])) {
 $rowid = isset($_POST['rowid']) ? intval($_POST['rowid']) : 0;
 $summary = isset($_POST['summary']) ? $_POST['summary'] : '';
 $tags = isset($_POST['tags']) ? $_POST['tags'] : '';
 $companions = isset($_POST['companions']) ? $_POST['companions'] : '';

 $editStatus = 'updated=1';
 if ($rowid > 0) {
 // Through MemoryEditor: the row must still be at the revision the form showed, and the change is recorded for undo.
 try {
 (new \Synth\Managers\MemoryManager\MemoryEditor($db, 'web', is_string($_SERVER['REMOTE_ADDR'] ?? null) ? substr($_SERVER['REMOTE_ADDR'], 0, 64) : null))
 ->edit($rowid, intval($_POST['revision'] ?? -1), ['summary' => strval($summary), 'tags' => strval($tags), 'companions' => strval($companions)]);
 } catch (\Synth\Managers\MemoryManager\MemoryEditRefused $refused) {
 $editStatus = 'edit_refused=' . rawurlencode($refused->reason);
 }
 }

 header("Location: events-memories.php?tab=memory&" . $editStatus);
 exit;
}

// Get active tab from URL parameter, default to 'eventlog'
$activeTab = isset($_GET['tab']) ? $_GET['tab'] : 'eventlog';
if ($activeTab === 'responselog') {
 $redirectParams = [];
 if (isset($_GET['page'])) {
 $redirectParams['page'] = max(1, intval($_GET['page']));
 }
 if (isset($_GET['limit'])) {
 $redirectParams['limit'] = max(10, intval($_GET['limit']));
 }

 $redirectUrl = 'ai-response.php';
 if (!empty($redirectParams)) {
 $redirectUrl .= '?' . http_build_query($redirectParams);
 }
 header('Location: ' . $redirectUrl);
 exit;
}
$validTabs = ['eventlog', 'responselog', 'adventure', 'memory', 'diaries', 'pipvision', 'quests'];
if (!in_array($activeTab, $validTabs, true)) {
 $activeTab = 'eventlog';
}

// Function to determine color based on time value
function getTimeColor($time) {
 if ($time <= 2) return "#88cc88"; // green
 if ($time <= 5) return "#ffff00"; // yellow
 if ($time <= 8) return "#ffa500"; // orange
 return "#ff6666"; // red
}
?><!-- Modal HTML --><div id="contentModal" class="modal"><div class="modal-content"><div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 15px;"><h2 style="margin: 0; color: var(--synth-accent); font-family: 'Gothic821', sans-serif;"> Prompt Viewer</h2><div><button id="copyPromptBtn" class="btn-base btn-primary" style="margin-right: 10px; padding: 8px 16px;"> Copy</button><span class="close">&times;</span></div></div><div id="modalText"></div></div></div><main class="container-fluid events-memories-page"><div class="tab-container"><?php
 $eventsMemoriesActiveTab = $activeTab;
 include(__DIR__ . DIRECTORY_SEPARATOR . 'tmpl' . DIRECTORY_SEPARATOR . 'events_memories_navigation.php');
 // One header bar for the open tab. The Adventure Log, Diaries and PipVision tabs are pages in an iframe that bring
 // their own header bar, so this page draws none for them.
 $eventsMemoriesHeads = [
  'eventlog' => ['Events', 'The events of the selected playthrough, as the game sent them.'],
  'memory' => ['Memories', 'Memory summaries the NPCs keep of what happened.'],
  'quests' => ['Active Quests', 'The quests the game reports as active.'],
 ];
 if (isset($eventsMemoriesHeads[$activeTab])) {
  echo synth_page_head($eventsMemoriesHeads[$activeTab][0], $eventsMemoriesHeads[$activeTab][1]);
 }
?><!-- Event Log Tab --><div id="eventlog-tab" class="tab-content <?php echo $activeTab === 'eventlog' ? 'active' : ''; ?>"><?php
 // Add subtitle description
 echo "<div style='background: #2a2a2a; border-left: 4px solid var(--synth-accent); padding: 12px 15px; border-radius: 5px; margin: 15px 0; font-size: 0.9em;'>";
 echo "<span style='color: var(--synth-accent); font-weight: bold;'> Events:</span> ";
 echo "<span style='color: #f8f9fa;'>Raw log of in-game events (combat, deaths, location changes, etc.) that provide context to the AI. These events are filtered and selectively added to AI prompts based on relevance.</span>";
 echo "</div>";

 // Show success message if events were deleted
 if (isset($_GET['deleted'])) {
 $deletedCount = intval($_GET['deleted']);
 echo "<div style='background: #28a745; color: white; padding: 10px; border-radius: 5px; margin: 10px 0;'>Successfully deleted $deletedCount event(s)!</div>";
 }

 // Event Log title with integrated monitor toggle and delete buttons
 $isAutoRefresh = $eventLogAutoRefresh;
 $eventLogUrlBuilder = function(array $overrides = []) use ($eventLogBaseParams) {
 return 'events-memories.php?' . http_build_query(array_merge($eventLogBaseParams, $overrides));
 };
 echo "<div style='display: flex; flex-wrap: wrap; align-items: center; gap: 10px; margin: 20px 0;'>";

 echo "<button id='live-toggle-btn-eventlog' onclick=\"toggleAutoRefreshEventLog()\" class='btn-base " . ($isAutoRefresh ? "btn-secondary" : "btn-primary") . "' style='padding: 8px 12px; font-size: 0.9em;' title='Toggle live monitoring'>";
 echo $isAutoRefresh ? " Stop Live" : "Auto Refresh";
 echo "</button>";

 if ($isAutoRefresh) {
 echo "<span id='live-indicator-eventlog' style='margin-left: 10px; color: #28a745; font-weight: bold; font-size: 0.9em;'> LIVE</span>";
 } else {
 echo "<span id='live-indicator-eventlog' style='margin-left: 10px; color: #28a745; font-weight: bold; font-size: 0.9em; display: none;'> LIVE</span>";
 }

 // Add delete buttons inline
 echo "<div style='margin-left: auto; display: flex; gap: 5px; flex-wrap: wrap; align-items: center;'>";
 echo "<button id='deleteSelectedBtn' onclick='deleteSelectedEvents()' class='btn-base btn-danger' style='padding: 6px 10px; font-size: 0.8em; display: none;'> Delete Selected (<span id='selectedCount'>0</span>)</button>";
 echo "<div style='display: inline-flex; gap: 5px; align-items: center; flex-wrap: nowrap; white-space: nowrap;'>";
 echo "<select id='delete-action-select' style='padding: 5px 8px; border-radius: 4px; border: 1px solid #666; background: #2a2a2a; color: #f8f9fa; min-width: 170px; font-size: 0.8em;'>";
 echo "<option value=''>Delete...</option>";
 echo "<option value='20'>Delete Latest 20</option>";
 echo "<option value='50'>Delete Latest 50</option>";
 echo "<option value='100'>Delete Latest 100</option>";
 echo "<option value='all'>Delete ALL</option>";
 echo "</select>";
 echo "<button onclick='handleDeletePresetAction()' class='btn-base btn-danger' style='padding: 6px 10px; font-size: 0.8em;'>Delete</button>";
 echo "</div>";
 echo "</div>";
 echo "</div>";

 // Add informational note about blacklist settings
 echo "<div style='background: #1a4d6d; color: #e0f2ff; padding: 12px 15px; border-radius: 5px; margin: 15px 0; border-left: 4px solid #3b82f6; font-size: 0.9em;'>";
 echo " <strong>Note:</strong> Not all events will show up in AI context. Any blacklist settings will not be used for context. This is a raw log of some of the more relevant events.";
 echo "</div>";

 $limit = $eventLogLimit;
 $page = $eventLogPage;
 $offset = ($page - 1) * $limit;

 // Total/pagination still describes the physical eventlog table only.
 $totalRecords = \Synth\Core\DbManager\Dao\ContextEventDao::current($db)->countVisible($eventLogExcludedTypes, null, null);
 $totalPages = ceil($totalRecords / $limit);

 $results = \Synth\Core\DbManager\Dao\ContextEventDao::current($db)->visible($eventLogExcludedTypes, null, null, $limit, $offset);

 // Virtual relationship rows join the page whose time window contains them, so
 // offsets, page counts and raw event rows are all left untouched.
 $results = synthMergeRelationshipTimelineRows(
 is_array($results) ? $results : [],
 $eventLogRelationshipRows,
 $page <= 1,
 $page >= max(1, (int)$totalPages)
 );

 $columnHeaders = [
 'type' => 'Event',
 'data' => 'Events',
 'gamets' => '<a href="https://fallout.fandom.com/wiki/Timeline" target="_blank" style="color: yellow;">Fallout Time</a>',
 'localts' => 'Time (UTC)',
 ];

 // Chat lines that keep an NPC's private thought (managers/PrivateThoughts) get a reveal button; the text is fetched only on click.
 $privateThoughtMarks = [];
 try {
 $privateThoughtRowids = [];
 foreach ((is_array($results) ? $results : []) as $privateThoughtRow) {
 if (empty($privateThoughtRow['virtual']) && ($privateThoughtRow['type'] ?? '') === 'chat' && intval($privateThoughtRow['rowid'] ?? 0) > 0) {
 $privateThoughtRowids[] = intval($privateThoughtRow['rowid']);
 }
 }
 $privateThoughtMarks = \Synth\Core\DbManager\Dao\PrivateThoughtDao::current()->markedRows($privateThoughtRowids);
 } catch (Throwable $privateThoughtError) {
 Logger::error('[private-thoughts] Event Log marks not read (' . get_class($privateThoughtError) . ')');
 }

 $mappedResults = array_map(function ($row) use ($columnHeaders, $privateThoughtMarks) {
 // Relationship rows are derived from NPC history snapshots: read-only, never deletable.
 if (!empty($row['virtual'])) {
 $relationshipPeople = array_merge([(string)($row['npc_name'] ?? '')], (array)($row['targets'] ?? []));
 $relationshipPeople = array_values(array_filter(array_map('trim', $relationshipPeople), 'strlen'));
 return [
 '' => synthRelationshipTimelineReadOnlyHtml(),
 'Event' => '<span class="rel-timeline-type">' . htmlspecialchars((string)($row['type'] ?? '')) . '</span>',
 'Events' => synthRelationshipTimelineTooltipHtml($row, 'eventlog-rel'),
 'People Present' => htmlspecialchars(implode(', ', $relationshipPeople)),
 $columnHeaders['gamets'] => htmlspecialchars((string)($row['fallout_time'] ?? '')),
 'Time (UTC)' => htmlspecialchars((string)($row['local_time'] ?? '')),
 'rowid' => '<span class="rel-timeline-virtual-id" title="Derived from NPC history, not stored in the event log">&mdash;</span>',
 ];
 }

 $mappedRow = [];
 // Add checkbox column first (PostgreSQL returns rowid in lowercase)
 $mappedRow[''] = '<input type="checkbox" class="event-checkbox" data-rowid="' . htmlspecialchars($row['rowid'] ?? '') . '" style="cursor: pointer; width: 18px; height: 18px;">';

 foreach ($row as $key => $value) {
 if ($key === 'data' && function_exists('synthRenderNarratorRoleplayText')) {
 $value = synthRenderNarratorRoleplayText($value);
 }
 if ($key === 'gamets' && !empty($value)) {
 $value = convert_gamets2fallout_long_date2($value);
 }
 else if ($key === 'localts' && !empty($value)) {
 $dt = new DateTime("@$value");
 $dt->setTimezone(new DateTimeZone('UTC'));
 $value = $dt->format('d-m-Y H:i:s');
 }

 // Special handling for chat events
 if ($row['type'] === 'chat' && ($key === 'data' || $key === 'type')) {
 $value = '<span style="color:rgb(255, 255, 255);">' . htmlspecialchars($value ?? '') . '</span>';
 } else {
 $value = htmlspecialchars($value ?? '');
 }

 if ($key === 'data') {
 $privateThoughtRowid = intval($row['rowid'] ?? 0);
 if (isset($privateThoughtMarks[$privateThoughtRowid])) {
 $value .= ' <button type="button" class="btn-base btn-secondary private-thought-reveal" data-rowid="' . $privateThoughtRowid
 . '" data-playthrough="' . htmlspecialchars($privateThoughtMarks[$privateThoughtRowid], ENT_QUOTES)
 . '" title="Show the private thought this NPC kept with this line">Private thought</button>'
 . '<div class="private-thought-text" hidden></div>';
 }
 // Assign Events value
 $mappedRow[$columnHeaders[$key] ?? $key] = $value;
 // Derive People Present from JSON in original data if available
 $peoplePresent = trim((string)($row['people'] ?? ''));
 $raw = $row['data'] ?? '';
 if ($peoplePresent === '' && is_string($raw) && $raw !== '') {
 $j = json_decode($raw, true);
 if (is_array($j)) {
 if (!empty($j['people'])) {
 if (is_array($j['people'])) { $peoplePresent = implode(', ', array_map('strval', $j['people'])); }
 else { $peoplePresent = (string)$j['people']; }
 } else if (!empty($j['companions'])) {
 if (is_array($j['companions'])) { $peoplePresent = implode(', ', array_map('strval', $j['companions'])); }
 else { $peoplePresent = (string)$j['companions']; }
 } else if (!empty($j['speaker'])) {
 $peoplePresent = (string)$j['speaker'];
 }
 }
 }
 if (function_exists('synthRenderNarratorRoleplayText')) {
 $peoplePresent = synthRenderNarratorRoleplayText($peoplePresent);
 }
 $mappedRow['People Present'] = htmlspecialchars($peoplePresent);
 } else if ($key === 'people' || $key === 'ts') {
 // Skip rendering raw people column; we show only 'People Present'
 continue;
 } else {
 $mappedRow[$columnHeaders[$key] ?? $key] = $value;
 }
 }
 return $mappedRow;
 }, $results);
 if (!empty($privateThoughtMarks)) {
 echo "<style>.private-thought-text{margin-top:6px;padding:6px 8px;border-left:3px solid #8b7cf6;font-style:italic;white-space:pre-wrap}.private-thought-reveal{padding:2px 8px;font-size:0.8em;margin-left:6px}</style>";
 echo "<script>(function () {
 const privateThoughtBase = " . json_encode($webRoot . '/api/index.php/v1/edit/context-event/', JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ";
 document.addEventListener('click', async function (event) {
 const button = event.target.closest('.private-thought-reveal');
 if (!button) return;
 const box = button.nextElementSibling;
 if (!box) return;
 if (!box.hidden) { box.hidden = true; button.textContent = 'Private thought'; return; }
 button.disabled = true;
 try {
 const url = privateThoughtBase + encodeURIComponent(button.dataset.rowid) + '/private-thought?playthrough_id=' + encodeURIComponent(button.dataset.playthrough);
 const response = await fetch(url, {method: 'GET', credentials: 'same-origin', cache: 'no-store'});
 const body = await response.json().catch(function () { return {}; });
 box.textContent = response.ok && body.ok ? String(body.text || '') : 'The private thought could not be shown.';
 } catch (error) {
 box.textContent = 'The private thought could not be shown.';
 }
 box.hidden = false;
 button.textContent = 'Hide thought';
 button.disabled = false;
 });
 })();</script>";
 }

 // Set the table parameter for delete functionality
 $_GET["table"] = "eventlog";

 // Generate pagination buttons
 $prevPage = max(1, $page - 1);
 $nextPage = $page + 1;

 // Get total count for pagination
 $totalRecords = \Synth\Core\DbManager\Dao\ContextEventDao::current($db)->countVisible($eventLogExcludedTypes, null, null);
 $totalPages = ceil($totalRecords / $limit);

 echo "<div class='pagination-buttons' style='margin: 10px 0; display: flex; gap: 8px; align-items: center; flex-wrap: wrap;'>";

 if ($page > 1) {
 echo "<button onclick=\"window.location.href='" . htmlspecialchars($eventLogUrlBuilder(['page' => $prevPage]), ENT_QUOTES) . "'\" class='btn-base btn-primary'>Previous</button> ";
 }

 // Smart pagination: show current page and surrounding pages
 if ($totalPages <= 10) {
 // Show all pages if 10 or fewer
 for ($i = 1; $i <= $totalPages; $i++) {
 if ($i == $page) {
 echo "<button onclick=\"window.location.href='" . htmlspecialchars($eventLogUrlBuilder(['page' => $i]), ENT_QUOTES) . "'\" class='btn-base btn-secondary' style='background-color: #6c757d;'>$i</button> ";
 } else {
 echo "<button onclick=\"window.location.href='" . htmlspecialchars($eventLogUrlBuilder(['page' => $i]), ENT_QUOTES) . "'\" class='btn-base btn-primary'>$i</button> ";
 }
 }
 } else {
 // Always show first page
 if ($page == 1) {
 echo "<button onclick=\"window.location.href='" . htmlspecialchars($eventLogUrlBuilder(['page' => 1]), ENT_QUOTES) . "'\" class='btn-base btn-secondary' style='background-color: #6c757d;'>1</button> ";
 } else {
 echo "<button onclick=\"window.location.href='" . htmlspecialchars($eventLogUrlBuilder(['page' => 1]), ENT_QUOTES) . "'\" class='btn-base btn-primary'>1</button> ";
 }

 // Show ellipsis if current page is far from start
 if ($page > 4) {
 echo "<span style='margin: 0 5px; color: #fff;'>...</span>";
 }

 // Show pages around current page
 $start = max(2, $page - 2);
 $end = min($totalPages - 1, $page + 2);

 for ($i = $start; $i <= $end; $i++) {
 if ($i == $page) {
 echo "<button onclick=\"window.location.href='" . htmlspecialchars($eventLogUrlBuilder(['page' => $i]), ENT_QUOTES) . "'\" class='btn-base btn-secondary' style='background-color: #6c757d;'>$i</button> ";
 } else {
 echo "<button onclick=\"window.location.href='" . htmlspecialchars($eventLogUrlBuilder(['page' => $i]), ENT_QUOTES) . "'\" class='btn-base btn-primary'>$i</button> ";
 }
 }

 // Show ellipsis if current page is far from end
 if ($page < $totalPages - 3) {
 echo "<span style='margin: 0 5px; color: #fff;'>...</span>";
 }

 // Always show last page
 if ($page == $totalPages) {
 echo "<button onclick=\"window.location.href='" . htmlspecialchars($eventLogUrlBuilder(['page' => $totalPages]), ENT_QUOTES) . "'\" class='btn-base btn-secondary' style='background-color: #6c757d;'>$totalPages</button> ";
 } else {
 echo "<button onclick=\"window.location.href='" . htmlspecialchars($eventLogUrlBuilder(['page' => $totalPages]), ENT_QUOTES) . "'\" class='btn-base btn-primary'>$totalPages</button> ";
 }
 }

 if ($page < $totalPages) {
 echo "<button onclick=\"window.location.href='" . htmlspecialchars($eventLogUrlBuilder(['page' => $nextPage]), ENT_QUOTES) . "'\" class='btn-base btn-primary'>Next</button>";
 }

 echo "<span style='margin-left: 8px; color: #9fb1c9; font-size: 0.85em;'>Hide:</span>";
 echo "<select id='event-type-filter' onchange='applyEventLogTypeFilter(this.value)' style='padding: 5px 8px; border-radius: 4px; border: 1px solid #666; background: #2a2a2a; color: #f8f9fa; min-width: 150px; max-width: 180px; font-size: 0.8em;'>";
 echo "<option value=''>Hide event...</option>";
 foreach ($eventLogTypeOptions as $eventLogTypeOption) {
 $eventTypeValue = (string)($eventLogTypeOption['type'] ?? '');
 if ($eventTypeValue === '') {
 continue;
 }
 echo "<option value='" . htmlspecialchars($eventTypeValue, ENT_QUOTES) . "'>" . htmlspecialchars($eventTypeValue) . "</option>";
 }
 echo "</select>";

 if (!empty($eventLogHiddenTypes)) {
 foreach ($eventLogHiddenTypes as $hiddenEventType) {
 echo "<button type='button' onclick='removeHiddenEventType(" . json_encode($hiddenEventType) . ")' class='btn-base' style='padding: 4px 8px; font-size: 0.75em; background: #3a3a3a; color: #f8f9fa; border-color: #555;'>" . htmlspecialchars($hiddenEventType) . " </button>";
 }
 }

 echo "</div>";

 echo "<script>
 function deleteAllEventsConfirm() {
 var userInput = prompt('THIS WILL DELETE ALL EVENTS IN THE EVENT LOG!\\n\\nEvents are used for AI context. This action cannot be undone.\\n\\nTo confirm this dangerous operation, please type exactly: Delete');
 if (userInput === 'Delete') {
 postEventLogAction('reset_events', '');
 } else if (userInput !== null) {
 alert('Operation cancelled. You must type exactly \"Delete\" to confirm.');
 }
 }
 </script>";

 echo "<div id='eventlog-table-container'>";
 print_array_as_table($mappedResults);
 echo "</div>";

 // Smart AJAX auto-refresh script
 echo "<script>
 let autoRefreshIntervalEventLog = null;
 let isLiveModeEventLog = " . ($isAutoRefresh ? 'true' : 'false') . ";
 let lastRowIdEventLog = 0;
 let totalNewEventsEventLog = 0;
 const currentPageEventLog = $page;
 const currentLimitEventLog = $limit;
 const headersEventLog = " . json_encode($columnHeaders) . ";
 const eventLogApiBaseUrl = " . json_encode($webRoot . "/ui/api/eventlog.php") . ";

 function buildEventLogPageUrl(overrides = {}) {
 const params = new URLSearchParams();
 params.set('tab', 'eventlog');
 params.set('page', String(overrides.page !== undefined ? overrides.page : currentPageEventLog));
 params.set('limit', String(overrides.limit !== undefined ? overrides.limit : currentLimitEventLog));

 const autoRefreshValue = overrides.autorefresh !== undefined ? overrides.autorefresh : isLiveModeEventLog;
 if (autoRefreshValue) {
 params.set('autorefresh', 'true');
 }

 return 'events-memories.php?' + params.toString();
 }

 window.buildEventLogPageUrl = buildEventLogPageUrl;
 window.synthEventLogState = {
 currentPage: currentPageEventLog,
 currentLimit: currentLimitEventLog
 };

 function getLastRowIdEventLog() {
 const table = document.querySelector('#eventlog-table-container table');
 if (!table) return 0;

 const rows = table.querySelectorAll('tr');
 let maxRowId = 0;

 rows.forEach(row => {
 const checkbox = row.querySelector('.event-checkbox');
 if (checkbox) {
 const rowId = parseInt(checkbox.getAttribute('data-rowid'));
 if (!isNaN(rowId) && rowId > maxRowId) {
 maxRowId = rowId;
 }
 }
 });

 return maxRowId;
 }

 function updateEventTableEventLog() {
 if (!isLiveModeEventLog) return;

 const liveIndicator = document.getElementById('live-indicator-eventlog');
 if (liveIndicator) {
 liveIndicator.style.opacity = '0.5';
 }

 const sinceRowId = lastRowIdEventLog;

 const apiParams = new URLSearchParams();
 apiParams.set('since_rowid', String(sinceRowId));
 apiParams.set('use_saved_filters', '1');

 fetch(eventLogApiBaseUrl + '?' + apiParams.toString())
 .then(response => response.json())
 .then(data => {
 if (data.success && data.data.length > 0) {
 const table = document.querySelector('#eventlog-table-container table');
 if (!table) return;

 const tbody = table.querySelector('tbody') || table;
 const headerRow = tbody.querySelector('tr:first-child');

 data.data.reverse().forEach(row => {
 const newRow = document.createElement('tr');
 newRow.style.backgroundColor = '#2d5a2d';

 // Add checkbox cell
 const checkboxTd = document.createElement('td');
 checkboxTd.innerHTML = '<input type=\"checkbox\" class=\"event-checkbox\" data-rowid=\"' + (row['ROWID'] || '') + '\" style=\"cursor: pointer; width: 18px; height: 18px;\" onclick=\"updateDeleteButton()\">';
 newRow.appendChild(checkboxTd);

 // Add data cells
 const td1 = document.createElement('td');
 td1.innerHTML = row['Event'] || '';
 newRow.appendChild(td1);

 const td2 = document.createElement('td');
 td2.innerHTML = row['Events'] || '';
 newRow.appendChild(td2);

 // People Present column
 const td3 = document.createElement('td');
 td3.textContent = row['People Present'] || '';
 newRow.appendChild(td3);

 const td4 = document.createElement('td');
 td4.innerHTML = row[headersEventLog['gamets']] || '';
 newRow.appendChild(td4);

 const td5 = document.createElement('td');
 td5.innerHTML = row['Time (UTC)'] || '';
 newRow.appendChild(td5);

 const td6 = document.createElement('td');
 const rowId = row['ROWID'] || '';
 td6.innerHTML = '<a class=\"icon-link\" href=\"#\" style=\"color: red !important;\" onclick=\"deleteRowAndRefresh(\'eventlog\', ' + JSON.stringify(rowId) + '); return false;\">' + rowId + ' <i class=\"bi-trash\" style=\"color: red !important;\"></i></a>';
 newRow.appendChild(td6);

 if (headerRow && headerRow.nextSibling) {
 tbody.insertBefore(newRow, headerRow.nextSibling);
 } else {
 tbody.appendChild(newRow);
 }

 const rowIdNum = parseInt(row['ROWID']);
 if (!isNaN(rowIdNum) && rowIdNum > lastRowIdEventLog) {
 lastRowIdEventLog = rowIdNum;
 }

 setTimeout(() => {
 newRow.style.transition = 'background-color 1s';
 newRow.style.backgroundColor = '';
 }, 3000);
 });

 totalNewEventsEventLog += data.new_count;
 }

 if (liveIndicator) {
 liveIndicator.style.opacity = '1';
 }
 })
 .catch(error => {
 console.error('Error fetching eventlog:', error);
 const liveIndicator = document.getElementById('live-indicator-eventlog');
 if (liveIndicator) {
 liveIndicator.style.opacity = '1';
 }
 });
 }

 function toggleAutoRefreshEventLog() {
 isLiveModeEventLog = !isLiveModeEventLog;

 const btn = document.getElementById('live-toggle-btn-eventlog');
 const indicator = document.getElementById('live-indicator-eventlog');

 if (isLiveModeEventLog) {
 // If not on page 1, navigate to page 1 with autorefresh enabled
 if (currentPageEventLog !== 1) {
 window.location.href = buildEventLogPageUrl({ page: 1, autorefresh: true });
 return;
 }

 btn.textContent = ' Stop Live';
 btn.className = 'btn-base btn-secondary';
 btn.style.padding = '8px 12px';
 btn.style.fontSize = '0.9em';

 if (indicator) indicator.style.display = 'inline';

 lastRowIdEventLog = getLastRowIdEventLog();
 totalNewEventsEventLog = 0;

 autoRefreshIntervalEventLog = setInterval(updateEventTableEventLog, 5000);
 } else {
 btn.textContent = 'Auto Refresh';
 btn.className = 'btn-base btn-primary';
 btn.style.padding = '8px 12px';
 btn.style.fontSize = '0.9em';

 if (indicator) indicator.style.display = 'none';

 if (autoRefreshIntervalEventLog) {
 clearInterval(autoRefreshIntervalEventLog);
 autoRefreshIntervalEventLog = null;
 }
 }
 }

 if (isLiveModeEventLog) {
 lastRowIdEventLog = getLastRowIdEventLog();
 autoRefreshIntervalEventLog = setInterval(updateEventTableEventLog, 5000);
 }
 </script>";
 ?></div><!-- Response Log Tab --><div id="responselog-tab" class="tab-content"><div style="background: #2a2a2a; border-left: 4px solid var(--synth-accent); padding: 12px 15px; border-radius: 5px; margin: 15px 0; font-size: 0.9em;"><span style="color: var(--synth-accent); font-weight: bold;">AI Responses:</span><span style="color: #f8f9fa;">The AI response log now lives on the dedicated AI Responses page.</span><a class="btn-base btn-primary" style="margin-left: 10px; padding: 6px 10px; font-size: 0.85em;" href="ai-response.php">Open AI Responses</a></div></div><!-- Memory Summaries Tab --><div id="memory-tab" class="tab-content <?php echo $activeTab === 'memory' ? 'active' : ''; ?>"><?php
 // Show success/delete messages
 if (isset($_GET['updated'])) {
 echo "<div style='background: #28a745; color: white; padding: 10px; border-radius: 5px; margin: 10px 0;'>Memory summary updated successfully!</div>";
 }
 if (isset($_GET['deleted'])) {
 echo "<div style='background: #dc3545; color: white; padding: 10px; border-radius: 5px; margin: 10px 0;'>Memory summary deleted successfully!</div>";
 }
 if (isset($_GET['edit_refused'])) {
 $editRefusedText = $_GET['edit_refused'] === 'conflict'
 ? 'This memory changed since the page was loaded. Reload and edit again.'
 : 'The memory edit was refused.';
 echo "<div style='background: #2a2a2a; border-left: 4px solid #dc3545; color: #f8f9fa; padding: 10px; border-radius: 5px; margin: 10px 0;'>" . htmlspecialchars($editRefusedText) . "</div>";
 }

 // Display Memory Configuration Status
 // Get memory settings
 $memoryEnabled = \Synth\Bootstrap::config('FEATURES')['MEMORY_EMBEDDING']['ENABLED'] ?? false;
 $txtaiUrl = \Synth\Bootstrap::config('FEATURES')['MEMORY_EMBEDDING']['TXTAI_URL'] ?? 'Not set';
 $useText2Vec = \Synth\Bootstrap::config('FEATURES')['MEMORY_EMBEDDING']['USE_TEXT2VEC'] ?? false;

 $statusIcon = function ($enabled) {
 return $enabled
 ? "<span style='color: #4caf50;'>Enabled</span>"
 : "<span style='color: #f44336;'>Disabled</span>";
 };

 $results = \Synth\Core\DbManager\Dao\MemoryDao::current($db)->recentSummariesWithScope(150);
 ?><div style="background: #2a2a2a; border-left: 4px solid var(--synth-accent); padding: 12px 15px; border-radius: 5px; margin: 15px 0; font-size: 0.9em;"><span style="color: var(--synth-accent); font-weight: bold;"> Memories:</span><span style="color: #f8f9fa;">Complete log of memory summaries with scope, participants, and period coverage. Use this to verify memory continuity and long-term context quality.</span></div><div style="background: #1a1a1a; border: 1px solid #3a3a3a; border-radius: 8px; padding: 20px; margin: 15px 0;"><div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 15px; gap: 10px; flex-wrap: wrap;"><h3 style="margin: 0; color: var(--synth-accent); word-spacing: 5px;">Memory System Configuration</h3><a href="<?php echo $webRoot; ?>/ui/core/config_hub.php?tab=globals" target="_blank" class="btn-base btn-primary" style="font-size: 13px; padding: 6px 12px;">Configure Settings</a></div><div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 15px;"><div style="background: #2a2a2a; padding: 15px; border-radius: 5px; border: 1px solid #3a3a3a;"><div style="font-weight: bold; margin-bottom: 8px; color: var(--synth-accent); font-size: 14px;">Memory System</div><div style="font-size: 14px;"><?php echo $statusIcon($memoryEnabled); ?></div></div><div style="background: #2a2a2a; padding: 15px; border-radius: 5px; border: 1px solid #3a3a3a;"><div style="font-weight: bold; margin-bottom: 8px; color: var(--synth-accent); font-size: 14px;">TXT2VEC (Embeddings)</div><div style="font-size: 14px;"><?php echo $statusIcon($useText2Vec); ?></div><div style="font-size: 12px; color: #aaa; margin-top: 4px;">URL: <?php echo htmlspecialchars($txtaiUrl); ?></div></div></div><?php if (!$useText2Vec): ?><div style="background: #2a2a2a; border-left: 4px solid var(--synth-accent); padding: 12px; margin-top: 15px; border-radius: 4px;"><strong style="color: var(--synth-accent);">Warning:</strong><span style="color: #f8f9fa;">TXT2VEC is disabled. Memory embeddings and vector search features are unavailable.</span></div><?php endif; ?></div><div style="display: flex; justify-content: space-between; align-items: center; gap: 10px; margin: 15px 0; flex-wrap: wrap;"><div style="display: flex; gap: 8px; flex-wrap: wrap;"><button type="button" onclick="syncMemoriesConfirm()" class="btn-base action-button add-new" style="font-weight: bold;">Sync Memory Summaries Now</button><button type="button" onclick="memoryAdminAction({action: 'sync'}, 'Memory workers woken. New summaries, diary copies and embeddings follow within a minute.')" class="btn-base action-button" title="Wakes the memory workers; no AI tokens are spent here">Sync now</button><span class="memory-digest-control"><input type="text" id="memory-digest-npc" list="memory-digest-npcs" class="form-control" placeholder="NPC name" aria-label="NPC whose digest to rebuild"><datalist id="memory-digest-npcs"><?php
 $digestNames = [];
 foreach (($results ?? []) as $digestRow) {
 foreach (explode('|', (string) ($digestRow['companions'] ?? '')) as $digestName) {
 $digestName = trim($digestName);
 if ($digestName !== '') {
 $digestNames[$digestName] = true;
 }
 }
 }
 ksort($digestNames);
 foreach (array_keys($digestNames) as $digestName) {
 echo '<option value="' . htmlspecialchars($digestName, ENT_QUOTES) . '"></option>';
 }
 ?></datalist><button type="button" onclick="rebuildDigestConfirm()" class="btn-base action-button" title="Rebuilds this NPC's middle-term digest from its active memories">Rebuild digest</button></span></div><button type="button" onclick="deleteAllMemoriesConfirm()" class="btn-base btn-danger" style="background-color: #dc2626; font-weight: bold;">Delete All Memory Summaries</button></div><style>
 .edit-form {
 display: none;
 padding: 15px;
 border-radius: 5px;
 margin: 10px 0;
 background-color: #2a2a2a;
 }
 .edit-textarea {
 width: 100%;
 min-height: 120px;
 margin-bottom: 5px;
 background-color: #333;
 color: #fff;
 border: 1px solid #444;
 padding: 8px;
 border-radius: 4px;
 }
 .edit-input {
 width: 100%;
 margin-bottom: 5px;
 background-color: #333;
 color: #fff;
 border: 1px solid #444;
 padding: 8px;
 border-radius: 4px;
 }
 .memory-content {
 min-height: 120px;
 width: 100%;
 overflow-y: auto;
 padding: 8px;
 white-space: pre-wrap;
 word-wrap: break-word;
 border: 1px solid #444;
 background-color: #333;
 color: #fff;
 border-radius: 4px;
 }
 .summary-section {
 margin-bottom: 8px;
 padding: 5px;
 border-bottom: 1px solid #444;
 }
 .subcategory-section {
 margin-top: 6px;
 padding: 6px 8px;
 border: 1px solid #444;
 border-radius: 4px;
 font-size: 0.85em;
 background: rgba(0, 0, 0, 0.15);
 }
 .subcategory-label {
 color: #aaa;
 font-size: 0.9em;
 margin-right: 5px;
 }
 .subcategory-content {
 color: #ddd;
 font-size: 0.9em;
 }
 .summary-label {
 font-weight: bold;
 margin-right: 5px;
 color: #fff;
 }
 .summary-content {
 color: #fff;
 white-space: pre-wrap;
 }
 .memory-details {
 margin-top: 8px;
 }
 .memory-forgotten { opacity: 0.5; }
 .memory-forgotten-badge { display: inline-block; font-size: 0.8em; color: #aaa; border: 1px solid #555; border-radius: 3px; padding: 1px 6px; margin-bottom: 4px; }
 .memory-digest-control { display: inline-flex; gap: 6px; align-items: center; flex-wrap: wrap; }
 .memory-digest-control input { width: 180px; max-width: 100%; padding: 5px 8px; }
 #memory-admin-notice { display: none; margin: 10px 0; padding: 8px 12px; border-radius: 4px; background: #2a2a2a; border-left: 4px solid var(--synth-accent); color: #f8f9fa; }
 .memory-details summary {
 cursor: pointer;
 color: #aaa;
 user-select: none;
 }
 </style><div id="memory-admin-notice" role="status"></div><div class="table-container"><table><thead><tr><th style="width:6%">ID</th><th style="width:12%">Scope</th><th style="width:12%">People</th><th style="width:16%"><a href="https://fallout.fandom.com/wiki/Timeline" target="_blank" style="color: yellow;">Fallout Time</a></th><th style="width:54%">Summary</th></tr></thead><tbody><?php if (!empty($results)): ?><?php foreach ($results as $row): ?><?php
 $rowId = intval($row['rowid'] ?? 0);
 $scope = trim((string)($row['scope'] ?? ''));
 $scope = $scope !== '' ? $scope : 'global';
 $people = trim((string)($row['companions'] ?? ''));
 $people = $people !== '' ? $people : '-';
 $displayPeople = function_exists('synthRenderNarratorRoleplayText') ? synthRenderNarratorRoleplayText($people) : $people;
 $displaySummary = function_exists('synthRenderNarratorRoleplayText') ? synthRenderNarratorRoleplayText($row['summary'] ?? '') : ($row['summary'] ?? '');
 $displayPackedMessage = function_exists('synthRenderNarratorRoleplayText') ? synthRenderNarratorRoleplayText($row['packed_message'] ?? '') : ($row['packed_message'] ?? '');
 $falloutTime = !empty($row['gamets_truncated']) ? convert_gamets2fallout_long_date2($row['gamets_truncated']) : '-';
 ?><tr><td><?php echo $rowId; ?></td><td><?php echo htmlspecialchars($scope); ?></td><td><?php echo htmlspecialchars($displayPeople); ?></td><td><?php echo htmlspecialchars($falloutTime); ?></td><td><div id="display-<?php echo $rowId; ?>"><?php if (($row['status'] ?? 'active') === 'forgotten'): ?><span class="memory-forgotten-badge">Forgotten: not recalled</span><?php endif; ?><div class="summary-section<?php echo ($row['status'] ?? 'active') === 'forgotten' ? ' memory-forgotten' : ''; ?>"><span class="summary-content"><?php echo nl2br(htmlspecialchars($displaySummary)); ?></span></div><details class="memory-details"><summary>Details</summary><div class="subcategory-section"><span class="summary-label subcategory-label">Tags:</span><span class="summary-content subcategory-content"><?php echo htmlspecialchars($row['tags'] ?? ''); ?></span></div><div class="subcategory-section"><span class="summary-label subcategory-label">Embedding:</span><span class="summary-content subcategory-content"><?php echo htmlspecialchars($row['native_vec'] ?? ''); ?></span></div><div class="subcategory-section"><span class="summary-label subcategory-label">Packed Memory Content:</span><textarea readonly class="memory-content"><?php echo htmlspecialchars($displayPackedMessage); ?></textarea></div></details><div style="margin-top: 10px; display: flex; gap: 8px; flex-wrap: wrap;"><button type="button" class="btn-base action-button edit" onclick="toggleEdit(<?php echo $rowId; ?>)">Edit</button><?php if (($row['status'] ?? 'active') === 'forgotten'): ?><button type="button" class="btn-base action-button add-new" onclick="memoryAdminAction({action: 'restore', store: 'legacy', ids: [<?php echo $rowId; ?>]}, 'Restored.')">Restore</button><?php else: ?><button type="button" class="btn-base btn-danger" onclick="memoryAdminAction({action: 'forget', store: 'legacy', ids: [<?php echo $rowId; ?>]}, 'Forgotten. NPCs will no longer recall it.')">Forget</button><?php endif; ?></div></div><form id="edit-form-<?php echo $rowId; ?>" class="edit-form" method="post" action="events-memories.php?tab=memory"><input type="hidden" name="rowid" value="<?php echo $rowId; ?>"><input type="hidden" name="save_memory_edit" value="1"><input type="hidden" name="revision" value="<?php echo intval($row['revision'] ?? 0); ?>"><label>Summary:</label><textarea name="summary" class="edit-textarea form-control"><?php echo htmlspecialchars($row['summary'] ?? ''); ?></textarea><label>Tags:</label><input type="text" name="tags" class="edit-input form-control" value="<?php echo htmlspecialchars($row['tags'] ?? ''); ?>"><label>People:</label><input type="text" name="companions" class="edit-input form-control" value="<?php echo htmlspecialchars($row['companions'] ?? ''); ?>"><div style="margin-top: 10px; display: flex; gap: 8px; flex-wrap: wrap;"><button type="submit" class="btn-base action-button add-new">Save</button><button type="button" class="btn-base btn-cancel" onclick="cancelEdit(<?php echo $rowId; ?>)">Cancel</button></div></form></td></tr><?php endforeach; ?><?php else: ?><tr><td colspan="5" style="text-align: center; color: #6c757d; padding: 20px;">No memory summaries found.</td></tr><?php endif; ?></tbody></table></div><script>
 function syncMemoriesConfirm() {
 if (confirm('Will use tokens from your current AI connector. This now syncs global memories and per-NPC individual memory banks for enabled NPCs. May take a few minutes to process. DO NOT REFRESH THE WEBPAGE!')) {
 synthManagementPost(<?php echo json_encode($webRoot . '/ui/tests/vector-compact-chromadb.php', JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>, {});
 }
 }

 function deleteAllMemoriesConfirm() {
 var userInput = prompt('THIS WILL DELETE ALL SUMMARIZED MEMORIES!\n\nThis action cannot be undone and will remove all AI memory summaries.\n\nTo confirm this dangerous operation, please type exactly: Delete');
 if (userInput === 'Delete') {
 synthManagementPost(<?php echo json_encode($webRoot . '/ui/tests/vector-delete-memory_summary.php', JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>, {});
 } else if (userInput !== null) {
 alert('Operation cancelled. You must type exactly "Delete" to confirm.');
 }
 }

 function toggleEdit(rowid) {
 const displayDiv = document.getElementById('display-' + String(rowid));
 const editForm = document.getElementById('edit-form-' + String(rowid));
 if (!displayDiv || !editForm) {
 return;
 }
 displayDiv.style.display = 'none';
 editForm.style.display = 'block';
 }

 function cancelEdit(rowid) {
 const displayDiv = document.getElementById('display-' + String(rowid));
 const editForm = document.getElementById('edit-form-' + String(rowid));
 if (!displayDiv || !editForm) {
 return;
 }
 displayDiv.style.display = 'block';
 editForm.style.display = 'none';
 }

 // Memory admin through /api/v1/edit/memory-edits (MemoryEditor, MemorySync): every change is recorded and can be undone.
 const memoryAdminUrl = <?php echo json_encode($webRoot . '/api/index.php/v1/edit/memory-edits', JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
 function memoryAdminNotice(text, undoId) {
 const box = document.getElementById('memory-admin-notice');
 if (!box) {
 return;
 }
 box.textContent = text;
 if (undoId) {
 const undo = document.createElement('button');
 undo.type = 'button';
 undo.className = 'btn-base action-button';
 undo.style.marginLeft = '10px';
 undo.textContent = 'Undo';
 undo.onclick = function () { memoryAdminAction({action: 'undo', audit_id: undoId}, 'Undone.'); };
 box.appendChild(undo);
 }
 box.style.display = 'block';
 }
 async function memoryAdminAction(body, doneText) {
 let answer = null;
 try {
 const response = await fetch(memoryAdminUrl, {method: 'POST', credentials: 'same-origin', cache: 'no-store',
 headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-Synth-Request': 'memory-admin'},
 body: JSON.stringify(body)});
 answer = await response.json();
 } catch (error) {
 answer = null;
 }
 if (!answer || !answer.ok) {
 memoryAdminNotice((answer && answer.error) ? answer.error : 'The memory change failed.');
 return;
 }
 if (body.action === 'sync' || body.action === 'digest.legacy') {
 memoryAdminNotice(doneText);
 return;
 }
 sessionStorage.setItem('synthMemoryAdminNotice', JSON.stringify({text: doneText, undo: body.action === 'undo' ? null : answer.audit_id}));
 window.location.href = 'events-memories.php?tab=memory';
 }
 function rebuildDigestConfirm() {
 const input = document.getElementById('memory-digest-npc');
 const name = input ? input.value.trim() : '';
 if (name === '') {
 memoryAdminNotice('Choose an NPC first.');
 return;
 }
 if (confirm('Rebuild the middle-term digest of ' + name + '? The current digest is replaced by one written from the active memories (this uses AI tokens when the worker runs).')) {
 memoryAdminAction({action: 'digest.legacy', npc_name: name}, 'Digest rebuild queued for ' + name + '.');
 }
 }
 (function () {
 const saved = sessionStorage.getItem('synthMemoryAdminNotice');
 if (saved) {
 sessionStorage.removeItem('synthMemoryAdminNotice');
 try {
 const notice = JSON.parse(saved);
 document.addEventListener('DOMContentLoaded', function () { memoryAdminNotice(notice.text, notice.undo); });
 } catch (error) {
 }
 }
 })();
 function deleteMemoryRow(rowid) {
 if (confirm('Are you sure you want to delete this memory summary?')) {
 synthManagementPost('events-memories.php?tab=memory', {events_action: 'delete_memory', value: String(rowid)});
 }
 }
 </script></div><!-- Active Quests Tab --><div id="quests-tab" class="tab-content <?php echo $activeTab === 'quests' ? 'active' : ''; ?>"><?php
 $results = \Synth\Core\DbManager\Dao\QuestDao::current($db)->listAll();

 // Define column headers mapping
 $columnHeaders = [
 'name' => 'Name',
 'id_quest' => 'Quest ID',
 'briefing' => 'Briefing',
 'briefing2' => 'Briefing2',
 'data' => 'Data'
 ];

 $finalRow = [];
 foreach ($results as $row) {
 if (isset($finalRow[$row["id_quest"]]))
 continue;
 else
 $finalRow[$row["id_quest"]] = array_combine(
 array_values($columnHeaders),
 array_values($row)
 );
 }

 echo "<p>Active quests currently detected from the in-game quest journal.</p>";

 if (!empty($finalRow)) {
 print_array_as_table(array_values($finalRow));
 } else {
 echo "<div class='table-container'>";
 echo "<p style='text-align: center; color: #6c757d; padding: 20px;'>No active quests found. Start some quests in-game to see them here!</p>";
 echo "</div>";
 }
 ?></div>
<div id="adventure-tab" class="tab-content embed-tab <?php echo $activeTab === 'adventure' ? 'active' : ''; ?>"><iframe class="embed-frame" title="Adventure Log" <?php echo $activeTab === 'adventure' ? 'src' : 'data-src'; ?>="<?php echo $webRoot; ?>/ui/adventurelog.php?embed=1"></iframe></div>
<div id="diaries-tab" class="tab-content embed-tab <?php echo $activeTab === 'diaries' ? 'active' : ''; ?>"><iframe class="embed-frame" title="SYNTH Diaries" <?php echo $activeTab === 'diaries' ? 'src' : 'data-src'; ?>="<?php echo $webRoot; ?>/ui/diaries.php?embed=1"></iframe></div>
<div id="pipvision-tab" class="tab-content embed-tab <?php echo $activeTab === 'pipvision' ? 'active' : ''; ?>"><iframe class="embed-frame" title="PipVision Gallery" <?php echo $activeTab === 'pipvision' ? 'src' : 'data-src'; ?>="<?php echo $webRoot; ?>/ui/pipvision_gallery.php?embed=1"></iframe></div>
</div></main><?php echo synthManagementPostScript(); ?><script>
// Modal functionality
document.addEventListener("DOMContentLoaded", function() {
 var modal = document.getElementById("contentModal");
 var modalText = document.getElementById("modalText");
 var span = document.getElementsByClassName("close")[0];
 var copyBtn = document.getElementById("copyPromptBtn");

 // When the user clicks on <span> (x), close the modal
 span.onclick = function() {
 modal.style.display = "none";
 document.body.classList.remove("modal-open");
 };

 // When the user clicks anywhere outside of the modal, close it
 window.onclick = function(event) {
 if (event.target == modal) {
 modal.style.display = "none";
 document.body.classList.remove("modal-open");
 }
 };

 // Copy button functionality
 copyBtn.onclick = function() {
 // Get the text content (not HTML)
 var textToCopy = modalText.innerText || modalText.textContent;

 // Use modern clipboard API
 if (navigator.clipboard && window.isSecureContext) {
 navigator.clipboard.writeText(textToCopy).then(function() {
 // Show success feedback
 var originalText = copyBtn.innerHTML;
 copyBtn.innerHTML = ' Copied!';
 copyBtn.style.background = '#28a745';
 setTimeout(function() {
 copyBtn.innerHTML = originalText;
 copyBtn.style.background = '';
 }, 2000);
 }).catch(function(err) {
 console.error('Failed to copy: ', err);
 alert('Failed to copy to clipboard');
 });
 } else {
 // Fallback for older browsers
 var textArea = document.createElement("textarea");
 textArea.value = textToCopy;
 textArea.style.position = "fixed";
 textArea.style.left = "-999999px";
 document.body.appendChild(textArea);
 textArea.focus();
 textArea.select();
 try {
 document.execCommand('copy');
 var originalText = copyBtn.innerHTML;
 copyBtn.innerHTML = ' Copied!';
 copyBtn.style.background = '#28a745';
 setTimeout(function() {
 copyBtn.innerHTML = originalText;
 copyBtn.style.background = '';
 }, 2000);
 } catch (err) {
 console.error('Fallback copy failed: ', err);
 alert('Failed to copy to clipboard');
 }
 document.body.removeChild(textArea);
 }
 };

 // Add click handlers to all cell contents
 document.querySelectorAll(".view-contents-btn").forEach(function(element) {
 element.addEventListener("click", function() {
 var promptId = this.getAttribute("data-prompt-id");
 var promptDiv = document.getElementById(promptId);
 if (promptDiv) {
 modalText.innerHTML = promptDiv.innerHTML;
 } else {
 // Fallback to data-full-content for backwards compatibility
 modalText.innerHTML = this.getAttribute("data-full-content") || "Content not found";
 }
 modal.style.display = "block";
 document.body.classList.add("modal-open");
 });
 });
});

function switchTab(tabName) {
 if (tabName === 'responselog') {
 window.location.href = 'ai-response.php';
 return;
 }

 // Hide all tab contents
 const tabContents = document.querySelectorAll('.tab-content');
 tabContents.forEach(content => {
 content.classList.remove('active');
 });

 // Remove active class from all buttons
 const tabButtons = document.querySelectorAll('.tab-button');
 tabButtons.forEach(button => {
 button.classList.remove('active');
 });

 // Show selected tab content
 document.getElementById(tabName + '-tab').classList.add('active');

 // Add active class to clicked button
 event.target.classList.add('active');

 // Update URL without page reload
 const url = new URL(window.location);
 url.searchParams.set('tab', tabName);
 window.history.pushState({}, '', url);
}

// Checkbox selection functionality
function updateSelectedCount() {
 const checkboxes = document.querySelectorAll('.event-checkbox:checked');
 const count = checkboxes.length;
 const deleteBtn = document.getElementById('deleteSelectedBtn');
 const countSpan = document.getElementById('selectedCount');

 if (countSpan) {
 countSpan.textContent = count;
 }

 if (deleteBtn) {
 deleteBtn.style.display = count > 0 ? 'inline-block' : 'none';
 }
}

// Event log actions are confirmed POSTs to the current event log page; the server redirects back afterwards.
function postEventLogAction(action, value) {
 const url = typeof window.buildEventLogPageUrl === 'function'
 ? window.buildEventLogPageUrl({ autorefresh: window.location.search.includes('autorefresh=true') })
 : 'events-memories.php?tab=eventlog';
 synthManagementPost(url, { events_action: action, value: String(value) });
}

function applyEventLogTypeFilter(eventType) {
 if (eventType) {
 postEventLogAction('hide_event_type', eventType);
 }
}

function handleDeletePresetAction() {
 const select = document.getElementById('delete-action-select');
 const action = select ? String(select.value || '') : '';
 if (!action) {
 return;
 }

 if (action === 'all') {
 if (select) {
 select.value = '';
 }
 deleteAllEventsConfirm();
 return;
 }

 const deleteCount = parseInt(action, 10);
 if (![20, 50, 100].includes(deleteCount)) {
 if (select) {
 select.value = '';
 }
 return;
 }

 if (confirm(`Are you sure you want to delete the last ${deleteCount} events?`)) {
 postEventLogAction('delete_last', deleteCount);
 } else if (select) {
 select.value = '';
 }
}

function removeHiddenEventType(eventType) {
 if (eventType) {
 postEventLogAction('show_event_type', eventType);
 }
}

function clearHiddenEventTypes() {
 postEventLogAction('clear_hidden_event_types', '');
}

function deleteSelectedEvents() {
 const checkboxes = document.querySelectorAll('.event-checkbox:checked');
 const rowids = Array.from(checkboxes).map(cb => cb.getAttribute('data-rowid'));

 if (rowids.length === 0) {
 alert('Please select at least one event to delete.');
 return;
 }

 if (!confirm(`Are you sure you want to delete ${rowids.length} selected event(s)?`)) {
 return;
 }

 // Create a form and submit it
 const form = document.createElement('form');
 form.method = 'POST';
 if (typeof window.buildEventLogPageUrl === 'function') {
 form.action = window.buildEventLogPageUrl();
 } else {
 form.action = 'events-memories.php?tab=eventlog';
 }

 const deleteInput = document.createElement('input');
 deleteInput.type = 'hidden';
 deleteInput.name = 'delete_selected';
 deleteInput.value = '1';
 form.appendChild(deleteInput);

 rowids.forEach(rowid => {
 const input = document.createElement('input');
 input.type = 'hidden';
 input.name = 'rowids[]';
 input.value = rowid;
 form.appendChild(input);
 });

 document.body.appendChild(form);
 form.submit();
}

// Toggle all checkboxes
function toggleAllCheckboxes(selectAllCheckbox) {
 const checkboxes = document.querySelectorAll('.event-checkbox');
 checkboxes.forEach(cb => {
 cb.checked = selectAllCheckbox.checked;
 });
 updateSelectedCount();
}

// Add event listeners when page loads
document.addEventListener('DOMContentLoaded', function() {
 // Add "Select All" checkbox to the table header
 const eventlogTab = document.getElementById('eventlog-tab');
 if (eventlogTab) {
 const tables = eventlogTab.querySelectorAll('table');
 if (tables.length > 0) {
 const firstTable = tables[0];
 const headerRow = firstTable.querySelector('tr.primary');
 if (headerRow) {
 const firstTh = headerRow.querySelector('th');
 if (firstTh && firstTh.textContent.trim() === '') {
 firstTh.innerHTML = '<input type="checkbox" id="selectAllCheckbox" onchange="toggleAllCheckboxes(this)" style="cursor: pointer; width: 18px; height: 18px;" title="Select/Deselect All">';
 }
 }
 }
 }

 // Add change listeners to all checkboxes
 document.addEventListener('change', function(e) {
 if (e.target.classList.contains('event-checkbox')) {
 updateSelectedCount();

 // Update "Select All" checkbox state
 const selectAllCheckbox = document.getElementById('selectAllCheckbox');
 if (selectAllCheckbox) {
 const allCheckboxes = document.querySelectorAll('.event-checkbox');
 const checkedCheckboxes = document.querySelectorAll('.event-checkbox:checked');
 selectAllCheckbox.checked = allCheckboxes.length > 0 && allCheckboxes.length === checkedCheckboxes.length;
 }
 }
 });

 // Initial count update
 updateSelectedCount();
});
</script><?php
include(__DIR__.DIRECTORY_SEPARATOR."tmpl/footer.html");

$buffer = ob_get_contents();
ob_end_clean();
$title = $TITLE;
$buffer = preg_replace('/(<title>)(.*?)(<\/title>)/i', '$1' . $title . '$3', $buffer);
echo $buffer;
?>
