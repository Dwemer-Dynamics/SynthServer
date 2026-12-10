<?php

require_once __DIR__ . '/../../lib/autoload.php';
$enginePath = __DIR__ . DIRECTORY_SEPARATOR . "../../";

// NPC delete: confirmed same-origin POSTs with the dashboard form token; former GET links are refused before bootstrap.
require_once($enginePath . "lib" . DIRECTORY_SEPARATOR . "management_request_guard.php");
$npcAction = synthManagementActionGate(['delete']);

require_once($enginePath . "lib" . DIRECTORY_SEPARATOR . "runtime_bootstrap.php");
synthRuntimeBootstrap($enginePath, [
 'load_general_settings' => true,
 'load_player_name' => true,
 'load_narrator' => true,
]);

require_once($enginePath . "drivers/llm/Native/model_dynmodel.php");
require_once($enginePath . "lib" . DIRECTORY_SEPARATOR . "chat_helper_functions.php");
require_once($enginePath . "lib" . DIRECTORY_SEPARATOR . "data_functions.php");
require_once($enginePath . "managers/CharacterManager/Native/synth_biography.php");
require_once($enginePath . "lib/legacy_logger.php");
require_once($enginePath . "managers/ContextManager/Native/utils_game_timestamp.php");
require_once($enginePath . "managers/MessageHandler/Native/eventlog_helper.php");
require_once($enginePath . "managers/CharacterManager/Native/synth_actor_identity_labels.php");
require_once($enginePath . "managers" . DIRECTORY_SEPARATOR . "Relationships" . DIRECTORY_SEPARATOR . "Legacy" . DIRECTORY_SEPARATOR . "npc_save_handler.php");

\Synth\Bootstrap::set('ENGINE_PATH', $enginePath);


//function renderSelect($obj, $fieldName, $labelText, $selectedValue = "")
//function include from below file
include(__DIR__."/tmpl/ui_utils.php");

// Determine web root and include site chrome like worldknowledge_upload
$scriptPath = $_SERVER['SCRIPT_NAME'];
$uiPos = strpos($scriptPath, '/ui/');
if ($uiPos !== false) {
 $webRoot = substr($scriptPath, 0, $uiPos);
} else {
 $webRoot = '';
}
if ($webRoot == '/') $webRoot = '';
$webRoot = rtrim($webRoot, '/');

require_once(__DIR__.DIRECTORY_SEPARATOR."../profile_loader.php");
$TITLE = "SYNTH - NPC Master";
ob_start();
include(__DIR__.DIRECTORY_SEPARATOR."../tmpl/head.html");
echo synthManagementPostScript();
?><link rel="stylesheet" href="<?php echo $webRoot; ?>/ui/css/main.css"><link rel="stylesheet" href="<?php echo $webRoot; ?>/ui/css/npc_event_history.css"><link rel="stylesheet" href="<?php echo $webRoot; ?>/ui/css/relationship_timeline.css"><style>
/* Core styling alignment */

.page-header {
 margin: 0 0 24px 0;
 padding: 24px;
 background: linear-gradient(180deg, rgba(42, 42, 42, 0.95), rgba(28, 28, 28, 0.98));
 border-radius: 10px;
 border: 1px solid #3a3a3a;
 box-shadow: 0 2px 8px rgba(0, 0, 0, 0.2);
 text-align: center;
}
h1.api-title {
 margin: 0 0 8px 0;
 font-family: 'Gothic821', serif;
 word-spacing: 8px;
 font-size: 2em;
 color: var(--synth-accent);
 text-shadow: 2px 2px 4px rgba(0,0,0,0.5);
}
.page-subtitle {
 color: #aaa;
 font-size: 0.95em;
 line-height: 1.5;
 margin: 0;
}
.npc-save-latest { color: var(--synth-accent); }

/* Relationship Build Button - Gray/Orange theme to match UI */
.btn-rel-build {
 background: rgba(58, 58, 74, 0.8);
 color: var(--synth-accent);
 border: 1px solid rgba(var(--synth-accent-rgb), 0.5);
 padding: 8px 14px;
 border-radius: 6px;
 cursor: pointer;
 transition: all 0.2s ease;
 font-weight: 600;
}
.btn-rel-build:hover {
 background: rgba(74, 74, 90, 0.9);
 border-color: var(--synth-accent);
 transform: translateY(-1px);
 box-shadow: 0 4px 8px var(--synth-accent-line);
}

/* Relationship Build Modal - Gray/Orange theme */
.rel-build-modal-overlay {
 display: none;
 position: fixed;
 top: 0; left: 0; right: 0; bottom: 0;
 background: rgba(0,0,0,0.8);
 z-index: 9999;
 justify-content: center;
 align-items: center;
}
.rel-build-modal-overlay.show { display: flex; }
.rel-build-modal {
 background: linear-gradient(180deg, rgba(42, 42, 42, 0.98), rgba(34, 34, 34, 0.98));
 border: 1px solid #3a3a3a;
 border-radius: 12px;
 padding: 32px;
 max-width: 600px;
 width: 90%;
 box-shadow: 0 20px 60px rgba(0,0,0,0.6),
 0 0 30px rgba(var(--synth-accent-rgb), 0.1);
}
.rel-build-modal h2 {
 margin: 0 0 22px 0;
 color: var(--synth-accent);
 font-family: 'Gothic821', serif;
 font-size: 1.7em;
 text-align: center;
 text-shadow: 0 0 15px rgba(var(--synth-accent-rgb), 0.4);
}
.rel-build-modal .modal-body {
 color: #e0e0e0;
 line-height: 1.6;
 margin-bottom: 20px;
 text-align: center;
}
.rel-build-modal .modal-body p { margin: 12px 0; }
.rel-build-modal .modal-body strong { color: var(--synth-accent); }
.rel-build-modal .stats-box {
 background: linear-gradient(135deg, rgba(26, 26, 26, 0.9), rgba(20, 20, 20, 0.95));
 border: 1px solid #3a3a3a;
 border-radius: 8px;
 padding: 16px;
 margin: 16px 0;
 display: flex;
 justify-content: space-around;
 text-align: center;
 box-shadow: inset 0 1px rgba(255, 255, 255, 0.03);
}
.rel-build-modal .stat-item { }
.rel-build-modal .stat-value { font-size: 2em; color: var(--synth-accent); font-weight: bold; text-shadow: 0 0 10px rgba(var(--synth-accent-rgb), 0.3); }
.rel-build-modal .stat-label { font-size: 0.85em; color: #999; margin-top: 4px; }
.rel-build-modal .progress-section { display: none; margin: 20px 0; }
.rel-build-modal .progress-section.show { display: block; }
.rel-build-modal .progress-bar-wrap {
 background: rgba(26, 26, 26, 0.9);
 border-radius: 8px;
 height: 26px;
 overflow: hidden;
 margin: 12px 0;
 border: 1px solid #3a3a3a;
}
.rel-build-modal .progress-bar {
 background: linear-gradient(90deg, var(--synth-accent-dark), var(--synth-accent));
 height: 100%;
 width: 0%;
 transition: width 0.3s ease;
 border-radius: 7px;
 box-shadow: 0 0 10px rgba(var(--synth-accent-rgb), 0.5);
}
.rel-build-modal .progress-text {
 text-align: center;
 color: var(--synth-accent);
 font-size: 0.9em;
 margin-top: 8px;
}
.rel-build-modal .progress-log {
 background: rgba(10, 10, 10, 0.9);
 border: 1px solid #333;
 border-radius: 8px;
 padding: 12px;
 max-height: 150px;
 overflow-y: auto;
 font-family: monospace;
 font-size: 0.8em;
 color: #999;
 margin-top: 12px;
}
.rel-build-modal .progress-log .success { color: #4ade80; }
.rel-build-modal .progress-log .error { color: #f87171; }
.rel-build-modal .progress-log .skip { color: var(--synth-accent); }
.rel-build-modal .modal-actions {
 display: flex;
 gap: 14px;
 justify-content: center;
 margin-top: 22px;
}
.rel-build-modal .btn-start {
 background: rgba(58, 58, 58, 0.9);
 color: var(--synth-accent);
 border: 1px solid rgba(var(--synth-accent-rgb), 0.5);
 padding: 12px 32px;
 border-radius: 8px;
 font-size: 1em;
 cursor: pointer;
 transition: all 0.3s ease;
 font-weight: 600;
}
.rel-build-modal .btn-start:hover {
 background: rgba(74, 74, 74, 0.9);
 border-color: var(--synth-accent);
 transform: translateY(-1px);
 box-shadow: 0 4px 8px rgba(var(--synth-accent-rgb), 0.3);
}
.rel-build-modal .btn-start:disabled {
 background: #222;
 color: #555;
 border-color: #444;
 cursor: not-allowed;
 transform: none;
 box-shadow: none;
}
.rel-build-modal .btn-cancel {
 background: rgba(58, 58, 58, 0.9);
 color: var(--synth-accent);
 border: 1px solid rgba(var(--synth-accent-rgb), 0.5);
 padding: 12px 32px;
 border-radius: 8px;
 font-size: 1em;
 cursor: pointer;
 transition: all 0.3s ease;
 font-weight: 600;
}
.rel-build-modal .btn-cancel:hover {
 background: rgba(74, 74, 74, 0.9);
 border-color: var(--synth-accent);
 transform: translateY(-1px);
}
.rel-build-modal .connector-info {
 background: rgba(var(--synth-accent-rgb), 0.1);
 border: 1px solid rgba(var(--synth-accent-rgb), 0.5);
 border-radius: 8px;
 padding: 12px;
 margin: 12px 0;
 font-size: 0.9em;
 text-align: center;
 color: #34d399;
}
.rel-build-modal .connector-info .connector-model {
 color: #bbb;
 font-size: 0.9em;
}
.rel-build-modal .no-connector {
 background: rgba(239, 68, 68, 0.1);
 border-color: rgba(239, 68, 68, 0.5);
 color: #f87171;
}

.npc-metadata-collapse {
 border: 1px solid #3a3a3a;
 border-radius: 8px;
 background: rgba(20, 20, 20, 0.7);
 overflow: hidden;
}
.npc-metadata-collapse > summary {
 list-style: none;
 cursor: pointer;
 padding: 10px 12px;
 color: var(--synth-accent);
 font-weight: 700;
 user-select: none;
 border-bottom: 1px solid transparent;
}
.npc-metadata-collapse > summary::-webkit-details-marker {
 display: none;
}
.npc-metadata-collapse > summary::after {
 content: '';
 float: right;
 color: #9fb1c9;
 transition: transform 0.15s ease;
}
.npc-metadata-collapse[open] > summary::after {
 transform: rotate(90deg);
}
.npc-metadata-collapse[open] > summary {
 border-bottom-color: #3a3a3a;
}
.npc-metadata-collapse-body {
 padding: 12px;
}
</style><main><?php echo synth_page_head('SYNTH NPCs', 'The NPCs SYNTH knows: profiles, biographies and voices.'); ?><?php
\Synth\Bootstrap::set('db', \Synth\Bootstrap::db() ?? new sql());
$npc = new NpcMaster();

$lastInfoRow=\Synth\Bootstrap::db()->fetchOne("select max(gamets) as gamets from core_context_event where type='infosave'");
$LAST_INFOSAVE_EVENT=$lastInfoRow["gamets"];

// Helper: resolve race icon web path if file exists
if (!function_exists('race_icon_web_path')) {
 function race_icon_web_path($race, $webRoot, $refid, $md5 = '', $npcName = '', $portraitRel = '', $gender = '', $portraitMediaId = ''){
 // 0) Prefer the opaque managed-media portrait created by PipVision.
 $portraitMediaId = trim((string)$portraitMediaId);
 if (preg_match('#^media/[a-f0-9]{64}$#D', $portraitMediaId) === 1) {
 return rtrim($webRoot, '/') . '/media.php/' . $portraitMediaId;
 }
 // 0b) Retain explicitly selected legacy portraits under data/pictures.
 $portraitRel = trim((string)$portraitRel);
 if ($portraitRel !== '') {
 $portraitRel = ltrim(str_replace(['\\'], '/', $portraitRel), '/');
 $picturesRootFs = rtrim((\Synth\Bootstrap::enginePath() . "/data/pictures/"), '/\\') . DIRECTORY_SEPARATOR;
 $picturesRootUrl = rtrim($webRoot . '/data/pictures/', '/');
 $fs = realpath($picturesRootFs . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $portraitRel));
 $picturesRootFs=realpath($picturesRootFs);
 \Synth\Lib\Logger::log(\Synth\Lib\Logger::INFO, 'npc_master', "<$picturesRootFs><$fs>");
 if ($fs !== false && strpos($fs, $picturesRootFs) === 0 && is_file($fs)) {
 return $picturesRootUrl . '/' . str_replace('%2F','/', rawurlencode($portraitRel));
 }
 }
 // 1) Prefer per-NPC portrait from data/pictures/profile
 $refid = strtoupper($refid);
 $profileDirFs = rtrim((\Synth\Bootstrap::enginePath() . "/data/pictures/profile/"), '/\\') . DIRECTORY_SEPARATOR;
 $profileDirUrl = rtrim($webRoot . '/data/pictures/profile/', '/');
 $exts = ['png','jpg','jpeg','webp','gif'];
 $candidates = [];
 if (!empty($md5)) { $candidates[] = $md5; }
 if (!empty($refid)) { $candidates[] = $refid; }
 if (!empty($npcName)) {
 $in = strtolower((string)$npcName);
 $words = preg_split('/[^a-z0-9]+/', $in, -1, PREG_SPLIT_NO_EMPTY);
 if (!empty($words)) {
 $candidates[] = implode('', $words);
 $candidates[] = implode('-', $words);
 $candidates[] = implode('_', $words);
 }
 }
 $seen = [];
 foreach ($candidates as $base){
 $base = trim((string)$base);
 if ($base === '' || isset($seen[$base])) continue;
 $seen[$base] = true;
 foreach ($exts as $ext){
 $fs = $profileDirFs . $base . '.' . $ext;
 if (file_exists($fs)) {
 return $profileDirUrl . '/' . rawurlencode($base . '.' . $ext);
 }
 }
 }

 // 2) Default portrait fallback: original SVG silhouettes chosen by gender, generic otherwise.
 $genderKey = strtolower(trim((string)$gender));
 if (in_array($genderKey, ['female','f','woman','girl'], true)) {
 $defaultIcon = 'portrait-female.svg';
 } elseif (in_array($genderKey, ['male','m','man','boy'], true)) {
 $defaultIcon = 'portrait-male.svg';
 } else {
 $defaultIcon = 'portrait-unknown.svg';
 }
 $defaultFs = __DIR__ . '/../images/npc/' . $defaultIcon;
 if (file_exists($defaultFs)) { return $webRoot . '/ui/images/npc/' . $defaultIcon; }

 return '';
 }
}

// Helper: map gender text to an icon character
if (!function_exists('gender_icon_char')) {
 function gender_icon_char($gender){
 $g = strtolower(trim((string)$gender));
 if ($g === '') return '';
 if ($g === 'female' || $g === 'f' || $g === 'woman' || $g === 'girl') return '';
 if ($g === 'male' || $g === 'm' || $g === 'man' || $g === 'boy') return '';
 if ($g === 'nonbinary' || $g === 'non-binary' || $g === 'nb' || $g === 'enby' || $g === 'other' || $g === 'agender' || $g === 'genderfluid') return '';
 return '';
 }
}

// Helper: map gender text to a CSS class suffix for coloring
if (!function_exists('gender_icon_class')) {
 function gender_icon_class($gender){
 $g = strtolower(trim((string)$gender));
 if ($g === 'female' || $g === 'f' || $g === 'woman' || $g === 'girl') return 'gender-female';
 if ($g === 'male' || $g === 'm' || $g === 'man' || $g === 'boy') return 'gender-male';
 if ($g === 'nonbinary' || $g === 'non-binary' || $g === 'nb' || $g === 'enby' || $g === 'other' || $g === 'agender' || $g === 'genderfluid') return 'gender-nb';
 return '';
 }
}

if (!function_exists('synthUiAutoLockProfileEnabled')) {
 function synthUiAutoLockProfileEnabled(): bool
 {
 if (!array_key_exists('AUTO_LOCK_PROFILE', $GLOBALS)) {
 return true;
 }
 $raw = \Synth\Bootstrap::config('AUTO_LOCK_PROFILE');
 if (is_bool($raw)) {
 return $raw;
 }
 if (is_int($raw) || is_float($raw)) {
 return ((int)$raw) !== 0;
 }
 if (is_string($raw)) {
 $value = strtolower(trim($raw));
 return in_array($value, ['1', 'true', 'yes', 'on'], true);
 }
 return !empty($raw);
 }
}

if (!function_exists('synthDecodeRelationshipSeedValue')) {
 function synthDecodeRelationshipSeedValue($value): ?array
 {
 if (is_array($value)) {
 return $value;
 }

 if (!is_string($value)) {
 return null;
 }

 $trimmed = trim($value);
 if ($trimmed === '' || $trimmed[0] !== '{') {
 return null;
 }

 $decoded = json_decode($trimmed, true);
 return is_array($decoded) ? $decoded : null;
 }
}

if (!function_exists('synthMergeRelationshipSeedIntoExtendedData')) {
 function synthMergeRelationshipSeedIntoExtendedData(array &$data, $seedSource): void
 {
 $relationshipSeed = synthDecodeRelationshipSeedValue($seedSource);
 if (!is_array($relationshipSeed)) {
 return;
 }

 $extendedData = [];
 if (!empty($data['extended_data'])) {
 if (is_array($data['extended_data'])) {
 $extendedData = $data['extended_data'];
 } else {
 $decoded = json_decode((string)$data['extended_data'], true);
 if (is_array($decoded)) {
 $extendedData = $decoded;
 }
 }
 }

 $extendedData['relationships'] = $relationshipSeed;
 $data['extended_data'] = json_encode($extendedData, JSON_UNESCAPED_UNICODE);
 }
}

if (!function_exists('synthNpcRelationshipSaveRequested')) {
 function synthNpcRelationshipSaveRequested(): bool
 {
  if (array_key_exists('relationships_jsonb', $_POST)) {
   return true;
  }
  $extendedData = json_decode((string)($_POST['extended_data'] ?? ''), true);
  return is_array($extendedData) && array_key_exists('relationships', $extendedData);
 }
}

if (!function_exists('synthUiSaveAutoLockProfileSettingFromPost')) {
 function synthUiSaveAutoLockProfileSettingFromPost(): void
 {
  if (!array_key_exists('auto_lock_profile_present', $_POST)) {
   return;
  }

  $raw = $_POST['auto_lock_profile'] ?? '0';
  $enabled = in_array(strtolower(trim((string)$raw)), ['1', 'true', 'yes', 'on'], true);
  $description = 'When enabled, saving an NPC profile in the SYNTH NPC page automatically locks it to prevent history updates from overwriting manual edits.';
  if (!synthSetGeneralSetting('AUTO_LOCK_PROFILE', $enabled, $description)) {
   throw new RuntimeException('Failed to save Auto Lock Profiles setting.');
  }

  \Synth\Bootstrap::set('AUTO_LOCK_PROFILE', $enabled);
 }
}

if (!function_exists('synthResolveNpcIdAfterCreate')) {
 function synthResolveNpcIdAfterCreate($npcName): int
 {
  try {
   $row = \Synth\Bootstrap::db()->fetchOne(
    "SELECT id FROM core_npc WHERE md5 = '" . md5((string)$npcName) . "' AND actor_identity_id IS NULL ORDER BY id DESC LIMIT 1"
   );
   return (int)($row['id'] ?? 0);
  } catch (Throwable $e) {
   return 0;
  }
 }
}

// Handle Create
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["create"])) {
 synthMergePostedRelationshipsIntoExtendedData($_POST);
 if (synthUiAutoLockProfileEnabled()) {
  $_POST['lock_profile'] = 1;
 }
 $created = $npc->create($_POST);
 if ($created === false) {
  throw new RuntimeException($npc->getLastError());
 }
 if (synthNpcRelationshipSaveRequested()) {
  $createdNpcId = synthResolveNpcIdAfterCreate($_POST["npc_name"] ?? '');
  if ($createdNpcId > 0) {
   synthRelationshipTimelineStamp($createdNpcId, 'relationship_profile_editor');
  }
 }
 header("Location: npc_master.php");
 exit;
}

// Handle Update
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["update"])) {
 synthMergePostedRelationshipsIntoExtendedData($_POST);
 if (synthUiAutoLockProfileEnabled()) {
  $_POST['lock_profile'] = 1;
 }
 // NpcMaster preserves the existing native row token even when its display name changes.
 $_POST["md5"]=md5($_POST["npc_name"]);
 $updated = $npc->update($_POST["id"], $_POST);
 if ($updated === false) {
  throw new RuntimeException($npc->getLastError());
 }
 if (synthNpcRelationshipSaveRequested()) {
  synthRelationshipTimelineStamp((int)($_POST["id"] ?? 0), 'relationship_profile_editor');
 }
 header("Location: npc_master.php");
 exit;
}

// Inline update (AJAX) for modal save
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["inline_update_npc"])) {
 try { while (ob_get_level() > 0) { ob_end_clean(); } } catch (Throwable $e) {}
 header('Content-Type: application/json');
 try {
 $id = intval($_POST['id'] ?? 0);


 // Preserve existing extended data when the field is omitted and reject malformed
 // JSON instead of silently replacing the profile data with an empty object.
 if (array_key_exists('extended_data', $_POST)) {
  $postedExt = (string)$_POST['extended_data'];
 } elseif ($id > 0) {
  $existingNpc = $npc->getById($id);
  $postedExt = (string)($existingNpc['extended_data'] ?? '{}');
 } else {
  $postedExt = '{}';
 }
 $tmp = $npc->decodeJsonObjectForPersistence($postedExt, 'Extended metadata');

 if (!empty($_POST["middle_term_enabled"])) { // If enabled on NPC form, but not present in extended_data
 $tmp["middle_term_enabled"] = 1;
 }

 if (!empty($_POST["individual_memory_enabled"])) {
 $tmp["individual_memory_enabled"] = 1;
 }

 // The UI exposes only the latest middle-term memory entry. Persist edits back into the
 // timestamp-keyed structure used by the middle-term generator, and allow clearing it.
 if (array_key_exists('middle_term_latest', $_POST)) {
 $editedMiddleTerm = trim((string)$_POST['middle_term_latest']);
 $middleTermMemory = [];

 if (isset($tmp['middle_term_memory']) && is_array($tmp['middle_term_memory'])) {
 $middleTermMemory = $tmp['middle_term_memory'];
 }

 if (!empty($middleTermMemory)) {
 $latestKey = array_key_last($middleTermMemory);
 if ($latestKey !== null) {
 if ($editedMiddleTerm === '') {
 unset($middleTermMemory[$latestKey]);
 } else {
 $middleTermMemory[$latestKey] = $editedMiddleTerm;
 }
 }
 } elseif ($editedMiddleTerm !== '') {
 // Preserve the generator's expected timestamp-keyed object shape without blocking
 // future summaries. A synthetic 0 key behaves as "no previous summary" for regen.
 $middleTermMemory = ['0' => $editedMiddleTerm];
 }

 if (!empty($middleTermMemory)) {
 $tmp['middle_term_memory'] = $middleTermMemory;
 } else {
 unset($tmp['middle_term_memory']);
 }

 }

 $_POST['extended_data'] = $npc->encodeJsonObjectForPersistence($tmp, 'Extended metadata');
 synthMergePostedRelationshipsIntoExtendedData($_POST);

 // Handle dynamic_profile: if empty string sent, set to NULL (inherit from profile)
 if (array_key_exists('dynamic_profile', $_POST)) {
 $dynVal = $_POST['dynamic_profile'];
 if ($dynVal === '' || $dynVal === null) {
 $_POST['dynamic_profile'] = null; // NULL means inherit from profile
 } else {
 $_POST['dynamic_profile'] = ($dynVal === '1' || $dynVal === 1 || $dynVal === true) ? 1 : 0;
 }
 }
 if (synthUiAutoLockProfileEnabled()) {
  $_POST['lock_profile'] = 1;
 }
 if ($id <= 0) {
 $created = $npc->create($_POST);
 if ($created === false) { echo json_encode(["ok"=>false, "error"=>$npc->getLastError()]); exit; }
 $newId = synthResolveNpcIdAfterCreate($_POST["npc_name"] ?? '');
 if ($newId <= 0) { echo json_encode(["ok"=>false, "error"=>"Insert failed"]); exit; }
 if (synthNpcRelationshipSaveRequested()) {
  synthRelationshipTimelineStamp($newId, 'relationship_profile_editor');
 }
 echo json_encode(["ok"=>true, "id"=>$newId]);
 } else {
 $_POST["md5"]=md5($_POST["npc_name"]);
 $ok = $npc->update($id, $_POST);
 if ($ok === false) {
 echo json_encode(["ok"=>false, "error"=>$npc->getLastError()]);
 } else {
 if (synthNpcRelationshipSaveRequested()) {
  synthRelationshipTimelineStamp($id, 'relationship_profile_editor');
 }
 if ($npc->backupNpcById($id) === false) {
  Logger::warn("[NPC SAVE] Profile {$id} was updated, but its history backup failed.");
 }
 echo json_encode(["ok"=>true, "id"=>$id]);
 }
 }
 } catch (Throwable $e) {
 echo json_encode(["ok"=>false, "error"=>$e->getMessage()]);
 }
 exit;
}

// Save global auto-lock preference (AJAX)
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["set_auto_lock_profile"])) {
 try { while (ob_get_level() > 0) { ob_end_clean(); } } catch (Throwable $e) {}
 header('Content-Type: application/json');
 try {
  $_POST['auto_lock_profile_present'] = '1';
  synthUiSaveAutoLockProfileSettingFromPost();
  echo json_encode(["ok"=>true, "enabled"=>synthUiAutoLockProfileEnabled()]);
 } catch (Throwable $e) {
  echo json_encode(["ok"=>false, "error"=>$e->getMessage()]);
 }
 exit;
}

// Toggle favorite (AJAX)
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["toggle_favorite"])) {
 try { while (ob_get_level() > 0) { ob_end_clean(); } } catch (Throwable $e) {}
 header('Content-Type: application/json');
 try {
 $id = intval($_POST['id'] ?? 0);
 if ($id <= 0) { echo json_encode(["ok"=>false, "error"=>"Invalid id"]); exit; }
 $hasValue = array_key_exists('value', $_POST);
 if ($hasValue) {
 $v = ($_POST['value']==='1'||$_POST['value']===1||$_POST['value']===true)?1:0;
 $sql = "UPDATE core_npc SET npc_favorite = {$v} WHERE id = {$id} RETURNING npc_favorite";
 } else {
 $sql = "UPDATE core_npc SET npc_favorite = 1 - COALESCE(npc_favorite,0) WHERE id = {$id} RETURNING npc_favorite";
 }
 $row = \Synth\Bootstrap::db()->fetchOne($sql);
 $val = is_array($row) ? intval($row['npc_favorite'] ?? 0) : 0;
 echo json_encode(["ok"=>true, "favorite"=>$val]);
 } catch (Throwable $e) {
 echo json_encode(["ok"=>false, "error"=>$e->getMessage()]);
 }
 exit;
}

// Toggle lock (AJAX)
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["toggle_lock"])) {
 try { while (ob_get_level() > 0) { ob_end_clean(); } } catch (Throwable $e) {}
 header('Content-Type: application/json');
 try {
 $id = intval($_POST['id'] ?? 0);
 if ($id <= 0) { echo json_encode(["ok"=>false, "error"=>"Invalid id"]); exit; }
 $hasValue = array_key_exists('value', $_POST);
 if ($hasValue) {
 $v = ($_POST['value']==='1'||$_POST['value']===1||$_POST['value']===true)?1:0;
 $sql = "UPDATE core_npc SET lock_profile = {$v} WHERE id = {$id} RETURNING lock_profile";
 } else {
 $sql = "UPDATE core_npc SET lock_profile = 1 - COALESCE(lock_profile,0) WHERE id = {$id} RETURNING lock_profile";
 }
 $row = \Synth\Bootstrap::db()->fetchOne($sql);
 $val = is_array($row) ? intval($row['lock_profile'] ?? 0) : 0;
 echo json_encode(["ok"=>true, "locked"=>$val]);
 } catch (Throwable $e) {
 echo json_encode(["ok"=>false, "error"=>$e->getMessage()]);
 }
 exit;
}

// Bulk unlock all NPC profiles (AJAX). The narrator is stored separately in SYNTH.
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["bulk_unlock_npcs"])) {
 try { while (ob_get_level() > 0) { ob_end_clean(); } } catch (Throwable $e) {}
 header('Content-Type: application/json');
 try {
  $confirm = trim((string)($_POST['confirm'] ?? ''));
  if ($confirm !== 'Unlock') { echo json_encode(["ok"=>false, "error"=>"Confirmation text mismatch"]); exit; }

  $sql = "WITH upd AS (
             UPDATE core_npc
             SET lock_profile = 0
             WHERE COALESCE(lock_profile, 0) = 1
               AND trim(lower(npc_name)) <> 'the narrator'
             RETURNING 1
          )
          SELECT COUNT(*) AS c FROM upd";
  $row = \Synth\Bootstrap::db()->fetchOne($sql);
  $unlocked = intval($row['c'] ?? 0);
  echo json_encode(["ok"=>true, "unlocked"=>$unlocked]);
 } catch (Throwable $e) {
  echo json_encode(["ok"=>false, "error"=>$e->getMessage()]);
 }
 exit;
}

// Bulk delete unlocked NPCs except The Narrator (AJAX)
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["bulk_delete_npcs"])) {
 try { while (ob_get_level() > 0) { ob_end_clean(); } } catch (Throwable $e) {}
 header('Content-Type: application/json');
 try {
 $confirm = trim((string)($_POST['confirm'] ?? ''));
 if ($confirm !== 'Delete') { echo json_encode(["ok"=>false, "error"=>"Confirmation text mismatch"]); exit; }
 // The narrator is stored in core_narrator, but preserve any stale imported narrator row by name.
 $sql = "with del as (delete from core_npc where (lock_profile is null or lock_profile = 0) and trim(lower(npc_name)) <> 'the narrator' returning 1) select count(*) as c from del";
 $row = \Synth\Bootstrap::db()->fetchOne($sql);
 $deleted = intval($row['c'] ?? 0);
 echo json_encode(["ok"=>true, "deleted"=>$deleted]);
 } catch (Throwable $e) {
 echo json_encode(["ok"=>false, "error"=>$e->getMessage()]);
 }
 exit;
}

// Bulk switch NPC profile assignment by source profile (AJAX)
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["bulk_switch_profile"])) {
 try { while (ob_get_level() > 0) { ob_end_clean(); } } catch (Throwable $e) {}
 header('Content-Type: application/json');
 try {
 $confirm = trim((string)($_POST['confirm'] ?? ''));
 if ($confirm !== 'Switch') { echo json_encode(["ok"=>false, "error"=>"Confirmation text mismatch"]); exit; }

 $sourceProfileId = intval($_POST['source_profile_id'] ?? 0);
 $targetProfileId = intval($_POST['target_profile_id'] ?? 0);
 if ($sourceProfileId <= 0 || $targetProfileId <= 0) {
 echo json_encode(["ok"=>false, "error"=>"Invalid source or target profile"]);
 exit;
 }
 if ($sourceProfileId === $targetProfileId) {
 echo json_encode(["ok"=>false, "error"=>"Source and target profiles must be different"]);
 exit;
 }

 $includeLockedRaw = $_POST['include_locked'] ?? '';
 $includeLocked = (
 $includeLockedRaw === '1' ||
 $includeLockedRaw === 1 ||
 $includeLockedRaw === true ||
 $includeLockedRaw === 'true'
 );

 $sourceRow = \Synth\Core\DbManager\Dao\ProfileDao::current(\Synth\Bootstrap::db())->idAndLabel((int)$sourceProfileId);
 $targetRow = \Synth\Core\DbManager\Dao\ProfileDao::current(\Synth\Bootstrap::db())->idAndLabel((int)$targetProfileId);
 if (!is_array($sourceRow) || empty($sourceRow['id'])) {
 echo json_encode(["ok"=>false, "error"=>"Source profile not found"]);
 exit;
 }
 if (!is_array($targetRow) || empty($targetRow['id'])) {
 echo json_encode(["ok"=>false, "error"=>"Target profile not found"]);
 exit;
 }

 $baseWhere = "profile_id = {$sourceProfileId} and id <> 1 and trim(lower(npc_name)) <> 'the narrator'";
 $countRow = \Synth\Bootstrap::db()->fetchOne("SELECT COUNT(*) AS c FROM core_npc WHERE {$baseWhere}");
 $totalMatched = intval($countRow['c'] ?? 0);

 $skippedLocked = 0;
 if (!$includeLocked) {
 $skippedRow = \Synth\Bootstrap::db()->fetchOne("SELECT COUNT(*) AS c FROM core_npc WHERE {$baseWhere} AND COALESCE(lock_profile,0)=1");
 $skippedLocked = intval($skippedRow['c'] ?? 0);
 }

 $lockClause = $includeLocked ? "1=1" : "COALESCE(lock_profile,0)=0";
 $sql = "WITH upd AS (
 UPDATE core_npc
 SET profile_id = {$targetProfileId}
 WHERE {$baseWhere}
 AND {$lockClause}
 RETURNING 1
 )
 SELECT COUNT(*) AS c FROM upd";
 $row = \Synth\Bootstrap::db()->fetchOne($sql);
 $updated = intval($row['c'] ?? 0);

 echo json_encode([
 "ok" => true,
 "updated" => $updated,
 "total_matched" => $totalMatched,
 "skipped_locked" => $skippedLocked,
 "include_locked" => $includeLocked,
 "source_profile_id" => $sourceProfileId,
 "target_profile_id" => $targetProfileId,
 "source_profile_label" => (string)($sourceRow['label'] ?? ('Profile #'.$sourceProfileId)),
 "target_profile_label" => (string)($targetRow['label'] ?? ('Profile #'.$targetProfileId)),
 ]);
 } catch (Throwable $e) {
 echo json_encode(["ok"=>false, "error"=>$e->getMessage()]);
 }
 exit;
}

// Set portrait from gallery (AJAX)
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["set_portrait"])) {
 try { while (ob_get_level() > 0) { ob_end_clean(); } } catch (Throwable $e) {}
 header('Content-Type: application/json');
 try {
 $id = intval($_POST['id'] ?? 0);
 $sourceUrl = (string)($_POST['source'] ?? '');
 if ($id <= 0) { echo json_encode(["ok"=>false, "error"=>"Invalid id"]); exit; }
 if ($sourceUrl === '') { echo json_encode(["ok"=>false, "error"=>"Missing source"]); exit; }

 $row = $npc->getById($id);
 if (!$row) { echo json_encode(["ok"=>false, "error"=>"NPC not found"]); exit; }

 $name = (string)($row['npc_name'] ?? '');
 $md5 = (string)($row['md5'] ?? '');
 if ($md5 === '' && $name !== '') { $md5 = md5($name); }
 $refid = strtoupper((string)($row['refid'] ?? ''));

 // Map web URL to filesystem path under gallery root
 $path = parse_url($sourceUrl, PHP_URL_PATH);
 $webPrefix = rtrim($webRoot, '/');
 $galleryWeb = $webPrefix . '/data/pictures/gallery/';
 if (strpos($path, $galleryWeb) !== 0) { echo json_encode(["ok"=>false, "error"=>"Source not in gallery"]); exit; }
 $rel = substr($path, strlen($galleryWeb));
 $rel = str_replace(['\\'], '/', $rel);
 $rel = ltrim($rel, '/');
 $galleryRoot = realpath(\Synth\Bootstrap::enginePath() . '/data/pictures/gallery');
 if ($galleryRoot === false) { echo json_encode(["ok"=>false, "error"=>"Gallery root missing"]); exit; }
 $srcFs = realpath($galleryRoot . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $rel));
 if ($srcFs === false || strpos($srcFs, $galleryRoot) !== 0) { echo json_encode(["ok"=>false, "error"=>"Invalid source path"]); exit; }

 $ext = strtolower(pathinfo($srcFs, PATHINFO_EXTENSION));
 $allowed = ['jpg','jpeg','png','webp','gif'];
 if (!in_array($ext, $allowed, true)) { echo json_encode(["ok"=>false, "error"=>"Unsupported format"]); exit; }

 $profileRoot = rtrim(\Synth\Bootstrap::enginePath() . '/data/pictures/profile/', '/\\') . DIRECTORY_SEPARATOR;
 if (!is_dir($profileRoot)) { @mkdir($profileRoot, 0775, true); }
 $base = $md5 !== '' ? $md5 : ($refid !== '' ? $refid : preg_replace('/[^a-z0-9_-]+/i','_', (string)$name));
 if ($base === '') { echo json_encode(["ok"=>false, "error"=>"Cannot determine filename"]); exit; }
 $dstFs = $profileRoot . $base . '.' . $ext;

 if (!@copy($srcFs, $dstFs)) { echo json_encode(["ok"=>false, "error"=>"Copy failed"]); exit; }

 // Update metadata.portrait to relative path under data/pictures
 $portraitRel = 'profile/' . $base . '.' . $ext;
 $meta = [];
 if (!empty($row['metadata'])) {
 $tmp = json_decode((string)$row['metadata'], true);
 if (is_array($tmp)) { $meta = $tmp; }
 }
 $meta['portrait'] = $portraitRel;
 $npc->update($id, ['metadata' => json_encode($meta)]);

 $url = rtrim($webRoot, '/') . '/data/pictures/' . str_replace('%2F','/', rawurlencode($portraitRel));
 echo json_encode(["ok"=>true, "url"=>$url, "portrait"=>$portraitRel]);
 } catch (Throwable $e) {
 echo json_encode(["ok"=>false, "error"=>$e->getMessage()]);
 }
 exit;
}

// Handle Delete
if ($npcAction && isset($_POST["delete"])) {
 $toDel = intval($_POST["delete"]);
 $rowCheck = $npc->getById($toDel);

 if ($rowCheck && !empty($rowCheck['lock_profile'])) {
 header("Location: npc_master.php");
 exit;
 }

 $npc->delete($toDel);
 header("Location: npc_master.php");
 exit;
}

// Handle Export NPC (download JSON)
if (isset($_GET["export"]) && is_numeric($_GET["export"])) {
 try { while (ob_get_level() > 0) { ob_end_clean(); } } catch (Throwable $e) {}

 $exportId = intval($_GET["export"]);
 $exportRow = $npc->getById($exportId);

 if (!$exportRow) {
 header("HTTP/1.1 404 Not Found");
 echo "NPC not found";
 exit;
 }

 // Build export data
 $exportData = [
 'export_version' => '1.0',
 'export_date' => date('c'),
 'npc_name' => $exportRow['npc_name'] ?? '',
 'npc_favorite' => !empty($exportRow['npc_favorite']) ? 1 : 0,
 'lock_profile' => !empty($exportRow['lock_profile']) ? 1 : 0,
 'prompt_head' => $exportRow['prompt_head'] ?? '',
 'npc_static_bio' => $exportRow['npc_static_bio'] ?? '',
 'worldknowledge_tags' => $exportRow['worldknowledge_tags'] ?? '',
 'emote_moods' => $exportRow['emote_moods'] ?? '',
 'personality' => $exportRow['personality'] ?? '',
 'occupation' => $exportRow['occupation'] ?? '',
 'appearance' => $exportRow['appearance'] ?? '',
 'skills' => $exportRow['skills'] ?? '',
 'speechstyle' => $exportRow['speechstyle'] ?? '',
 'goals' => $exportRow['goals'] ?? '',
 'voiceid' => $exportRow['voiceid'] ?? '',
 'gender' => $exportRow['gender'] ?? '',
 'race' => $exportRow['race'] ?? '',
 'dynamic_profile' => $exportRow['dynamic_profile'] ?? null,
 'base' => $exportRow['base'] ?? '',
 'core' => $exportRow['core'] ?? '',
 'tags' => $exportRow['tags'] ?? '',
 'metadata' => null,
 'extended_data' => null,
 ];

 // Parse JSON fields
 if (!empty($exportRow['metadata'])) {
 $tmp = json_decode((string)$exportRow['metadata'], true);
 if (is_array($tmp)) { $exportData['metadata'] = $tmp; }
 }
 if (!empty($exportRow['extended_data'])) {
 $tmp = json_decode((string)$exportRow['extended_data'], true);
 if (is_array($tmp)) { $exportData['extended_data'] = synthStripHistorySourceMarker($tmp); }
 }

 $filename = preg_replace('/[^a-z0-9_-]+/i', '_', strtolower($exportRow['npc_name'] ?? 'npc')) . '_export.json';

 header('Content-Type: application/json');
 header('Content-Disposition: attachment; filename="' . $filename . '"');
 echo json_encode($exportData, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
 exit;
}

// Handle Import NPC (AJAX)
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["import_npc"])) {
 try { while (ob_get_level() > 0) { ob_end_clean(); } } catch (Throwable $e) {}
 header('Content-Type: application/json');

 try {
 $importJson = $_POST['import_data'] ?? '';
 $targetId = isset($_POST['target_id']) ? intval($_POST['target_id']) : 0;
 $newName = trim($_POST['new_name'] ?? '');

 $importData = json_decode($importJson, true);
 if (!is_array($importData)) {
 echo json_encode(['ok' => false, 'error' => 'Invalid JSON data']);
 exit;
 }

 // Build NPC data from import
 $npcData = [];
 $allowedFields = ['npc_favorite', 'lock_profile', 'prompt_head', 'npc_static_bio',
 'worldknowledge_tags', 'emote_moods', 'personality',
 'occupation', 'appearance', 'skills', 'speechstyle', 'goals', 'voiceid',
 'gender', 'race', 'dynamic_profile', 'base', 'core', 'tags'];

 foreach ($allowedFields as $field) {
 if (array_key_exists($field, $importData)) {
 $npcData[$field] = $importData[$field];
 }
 }

 // Handle JSON fields
 if (isset($importData['metadata']) && is_array($importData['metadata'])) {
 $npcData['metadata'] = json_encode($importData['metadata']);
 }
 if (isset($importData['extended_data']) && is_array($importData['extended_data'])) {
 $npcData['extended_data'] = json_encode($importData['extended_data']);
 }
 synthMergeRelationshipSeedIntoExtendedData($npcData, $importData['relationships'] ?? null);

 if ($targetId > 0) {
 // Import to existing NPC
 $existingNpc = $npc->getById($targetId);
 if (!$existingNpc) {
 echo json_encode(['ok' => false, 'error' => 'Target NPC not found']);
 exit;
 }

 // Don't overwrite the name when importing to existing NPC
 unset($npcData['npc_name']);

 // Imported legacy expertise joins the background once (the imported one, else the target's); skills stay clear.
 if (array_key_exists('skills', $npcData)) {
 if (is_string($npcData['skills']) && trim($npcData['skills']) !== '') {
 $importedBackground = array_key_exists('npc_static_bio', $npcData) ? $npcData['npc_static_bio'] : ($existingNpc['npc_static_bio'] ?? '');
 if (!is_string($importedBackground ?? '')) throw new InvalidArgumentException('Imported background must be text');
 $npcData['npc_static_bio'] = synth_biography_background($importedBackground ?? '', $npcData['skills']);
 }
 $npcData['skills'] = '';
 }

 $npc->update($targetId, $npcData);
 echo json_encode(['ok' => true, 'message' => 'Biography imported to existing NPC', 'id' => $targetId]);
 } else {
 // Create new NPC
 if ($newName !== '') {
 $npcData['npc_name'] = $newName;
 } elseif (!empty($importData['npc_name'])) {
 $npcData['npc_name'] = $importData['npc_name'];
 } else {
 echo json_encode(['ok' => false, 'error' => 'NPC name is required']);
 exit;
 }

 // Check if name already exists
 $existingByName = $npc->getByName($npcData['npc_name']);
 if ($existingByName) {
 echo json_encode(['ok' => false, 'error' => 'An NPC with this name already exists. Use "Import to Existing" option instead.']);
 exit;
 }

 $npcData['md5'] = md5($npcData['npc_name']);
 $newId = $npc->create($npcData);
 echo json_encode(['ok' => true, 'message' => 'New NPC created from import', 'id' => $newId]);
 }
 } catch (Throwable $e) {
 echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
 }
 exit;
}

// Fetch Data
$perPage = 12;
$page = isset($_GET["page"]) ? intval($_GET["page"]) : 1;
if ($page < 1) $page = 1;

// Filters and sorting
$q = trim($_GET['q'] ?? '');
$alpha = strtolower($_GET['alpha'] ?? 'asc');
if (!in_array($alpha, ['asc','desc'], true)) { $alpha = 'asc'; }
$nameLetterFilter = strtoupper(trim((string)($_GET['letter'] ?? '')));
if (!preg_match('/^[A-Z]$/', $nameLetterFilter)) { $nameLetterFilter = ''; }
$profileIdFilter = isset($_GET['profile_id']) ? trim((string)$_GET['profile_id']) : '';
// New: checkbox filters
$favOnly = (isset($_GET['fav']) && $_GET['fav'] === '1');
$dynOnly = (isset($_GET['dyn']) && $_GET['dyn'] === '1');
$mtmOnly = (isset($_GET['mtm']) && $_GET['mtm'] === '1');
$lockOnly = (isset($_GET['lock']) && $_GET['lock'] === '1');
$salOnly = (isset($_GET['sal']) && $_GET['sal'] === '1');

// Preload profiles for filter dropdown
$profileRows = \Synth\Core\DbManager\Dao\ProfileDao::current(\Synth\Bootstrap::db())->filterRows();
// Default new NPCs to the configured default NPC profile.
$firstProfileId = '';
$defaultProfileRow = ['id' => \Synth\Core\DbManager\Dao\ProfileDao::current(\Synth\Bootstrap::db())->defaultNpcId()];
if (is_array($defaultProfileRow) && !empty($defaultProfileRow['id'])) {
 $firstProfileId = (string)$defaultProfileRow['id'];
}
if (is_array($profileRows) && count($profileRows) > 0) {
 if ($firstProfileId === '') {
 $firstProfileId = (string)($profileRows[0]['id'] ?? '');
 }
}
// Preload profile connector mappings and LLM connector labels for modal summary
$profileConnRows = \Synth\Core\DbManager\Dao\ProfileDao::current(\Synth\Bootstrap::db())->connectorMappings();
$llmRows = \Synth\Core\DbManager\Dao\LlmConnectorDao::current(\Synth\Bootstrap::db())->displayOptions();
$profilesById = [];
foreach (($profileRows ?? []) as $pr) {
 $pid = (string)($pr['id'] ?? '');
 if ($pid !== '') $profilesById[$pid] = $pr['label'] ?? ('Profile #'.$pid);
}
$profileOptions = [];
foreach (($profileRows ?? []) as $pr) {
 $pid = (string)($pr['id'] ?? '');
 if ($pid === '') continue;
 $profileOptions[] = [
 'id' => $pid,
 'label' => (string)($pr['label'] ?? ('Profile #'.$pid)),
 ];
}
// Build profile metadata lookup for inherited settings
$profileMetaById = [];
$profilePromptHeadsById = [];
$globalPromptHead = (string)(\Synth\Bootstrap::config('PROMPT_HEAD') ?? '');
foreach (($profileConnRows ?? []) as $prow) {
 $pid = (string)($prow['id'] ?? '');
 if ($pid === '') continue;
 $pmeta = [];
 try {
 if (!empty($prow['metadata'])) {
 $tmp = json_decode((string)$prow['metadata'], true);
 if (is_array($tmp)) $pmeta = $tmp;
 }
 } catch (Throwable $e) {}
 // Check for both string "1" and boolean true
 $dynVal = isset($pmeta['DYNAMIC_PROFILE_ENABLED']) ? $pmeta['DYNAMIC_PROFILE_ENABLED'] : null;
 $mtmVal = isset($pmeta['MIDDLE_TERM_MEMORY_ENABLED']) ? $pmeta['MIDDLE_TERM_MEMORY_ENABLED'] : null;
 $adVal = isset($pmeta['AUTO_DIARY_ENABLED']) ? $pmeta['AUTO_DIARY_ENABLED'] : null;
 $adWaitVal = isset($pmeta['AUTO_DIARY_WAIT_ENABLED']) ? $pmeta['AUTO_DIARY_WAIT_ENABLED'] : null;
 $salVal = isset($pmeta['SALUTATION_AFTER_A_WHILE']) ? $pmeta['SALUTATION_AFTER_A_WHILE'] : null;
 $profilePromptHead = isset($pmeta['PROMPT_HEAD']) && is_scalar($pmeta['PROMPT_HEAD'])
  ? (string)$pmeta['PROMPT_HEAD']
  : '';
 $profilePromptHeadsById[$pid] = $profilePromptHead !== '' ? $profilePromptHead : $globalPromptHead;

 $profileMetaById[$pid] = [
 'dyn' => ($dynVal === '1' || $dynVal === 1 || $dynVal === true),
 'mtm' => ($mtmVal === '1' || $mtmVal === 1 || $mtmVal === true),
 'ad' => ($adVal === '1' || $adVal === 1 || $adVal === true),
 'adWait' => ($adWaitVal === '1' || $adWaitVal === 1 || $adWaitVal === true),
 'sal' => ($salVal === '1' || $salVal === 1 || $salVal === true),
 ];
}
$profilesConnById = [];
foreach (($profileConnRows ?? []) as $prc) {
 $pid = (string)($prc['id'] ?? '');
 if ($pid !== '') $profilesConnById[$pid] = $prc;
}
$llmById = [];
foreach (($llmRows ?? []) as $lr) {
 $lid = (string)($lr['id'] ?? '');
 if ($lid !== '') $llmById[$lid] = $lr['label'] ?? ('Connector #'.$lid);
}

$where = "trim(lower(npc_name)) <> 'the narrator'";
if ($q !== ''){
 $qEsc = "%".\Synth\Bootstrap::db()->escape($q)."%";
 // Match by name primarily; include a few related fields
 $where .= " and (npc_name ilike '".$qEsc."' or coalesce(race,'') ilike '".$qEsc."' or coalesce(voiceid,'') ilike '".$qEsc."' or coalesce(refid,'') ilike '".$qEsc."' or coalesce(tags,'') ilike '".$qEsc."')";
}
if ($nameLetterFilter !== '') {
 $letterEsc = \Synth\Bootstrap::db()->escape(strtolower($nameLetterFilter));
 $where .= " and lower(npc_name) like '".$letterEsc."%'";
}
if ($profileIdFilter !== ''){
 $where .= " and profile_id = ".intval($profileIdFilter);
}
// Apply favorites/dynamic/middle-term filters when checked
if ($favOnly) {
 $where .= " and coalesce(npc_favorite,0)=1";
}
if ($dynOnly) {
 $where .= " and coalesce(dynamic_profile,0)=1";
}
if ($mtmOnly) {
 // Robust match on JSON/text; tolerates whitespace and works for json/jsonb
 $where .= " and coalesce(extended_data::text,'') ~ '\"middle_term_enabled\"\\s*:\\s*(true|1)'";
}
if ($lockOnly) {
 $where .= " and coalesce(lock_profile,0)=1";
}
if ($salOnly) {
 $where .= " and coalesce(extended_data::text,'') ~ '\"salutation_after_a_while\"\\s*:\\s*(true|1)'";
}

// Default: favorites, recently seen, then alphabetical by name.
$order = "order by coalesce(npc_favorite,0) desc, coalesce(gamets_last_updated,0) desc, lower(npc_name) ".$alpha.", id asc";

// Count with filters
$rowCountRow = \Synth\Bootstrap::db()->fetchOne("SELECT COUNT(*) AS c FROM core_npc where {$where}");
$totalRows = intval($rowCountRow['c'] ?? 0);
$totalPages = max(1, (int)ceil($totalRows / max(1, $perPage)));
if ($page > $totalPages) $page = $totalPages;
$offset = ($page - 1) * $perPage;
\Synth\Lib\Logger::log(\Synth\Lib\Logger::INFO, 'npc_master', "{$where} {$order} limit {$perPage} offset {$offset}");
$data = $npc->getAll("{$where} {$order} limit {$perPage} offset {$offset}");

// Fetch identity labels once for this page; profile actions continue to submit exact row IDs.
$nativeIdentityLabels=[];
$nativeActorIds=array_values(array_unique(array_filter(array_map(
    static fn($row):int=>intval($row['actor_identity_id'] ?? 0),$data))));
if ($nativeActorIds) {
 foreach (\Synth\Bootstrap::db()->fetchAll('SELECT id,full_form_id,origin_plugin,playthrough_id FROM public.core_actor_identity WHERE id IN ('.implode(',',$nativeActorIds).')') as $identity) {
  $nativeIdentityLabels[intval($identity['id'])]=$identity['full_form_id'].' · '.$identity['origin_plugin'].' · '.$identity['playthrough_id'];
 }
}
$nativeSaveLabels=synthNpcActorSaveLabels(\Synth\Bootstrap::db(),$nativeActorIds);
$editItem = null;

if (!function_exists('renderNpcLetterFilter')) {
 function renderNpcLetterFilter($selectedLetter = '')
 {
 $selectedLetter = strtoupper(trim((string)$selectedLetter));
 if (!preg_match('/^[A-Z]$/', $selectedLetter)) {
 $selectedLetter = '';
 }
 echo '<div class="npc-letter-filter">';
 echo '<input type="hidden" id="npc_letter_filter" value="'.htmlspecialchars($selectedLetter, ENT_QUOTES).'" />';
 echo '<button type="button" class="npc-letter-btn'.($selectedLetter === '' ? ' active' : '').'" data-letter="">All</button>';
 foreach (range('A', 'Z') as $char) {
 $active = ($selectedLetter === $char) ? ' active' : '';
 echo '<button type="button" class="npc-letter-btn'.$active.'" data-letter="'.htmlspecialchars($char, ENT_QUOTES).'">'.htmlspecialchars($char).'</button>';
 }
 echo '</div>';
 }
}

if (!function_exists('renderNpcToolbar')) {
 function renderNpcToolbar($args = [])
 {
 $top = !empty($args['top']);
 $suffix = $top ? '_top' : '';
 $q = (string)($args['q'] ?? '');
 $profileRows = is_array($args['profileRows'] ?? null) ? $args['profileRows'] : [];
 $profileIdFilter = (string)($args['profileIdFilter'] ?? '');
 $page = max(1, (int)($args['page'] ?? 1));
 $totalPages = max(1, (int)($args['totalPages'] ?? 1));
 $totalRows = max(0, (int)($args['totalRows'] ?? 0));
 $nameLetterFilter = (string)($args['nameLetterFilter'] ?? '');
 $favOnly = !empty($args['favOnly']);
 $dynOnly = !empty($args['dynOnly']);
 $mtmOnly = !empty($args['mtmOnly']);
 $lockOnly = !empty($args['lockOnly']);
 $salOnly = !empty($args['salOnly']);
 $pageWindow = min(10, $totalPages);
 $pageStart = max(1, min($page - 4, $totalPages - $pageWindow + 1));
 $pageEnd = min($totalPages, $pageStart + $pageWindow - 1);

?><div class="pagination npc-toolbar"><div class="npc-toolbar-main"><div class="npc-toolbar-actions"><button id="npc_create_btn" type="button" class="npc-toolbar-btn npc-toolbar-btn-uniform npc-toolbar-btn-action">+ Create NPC</button><button id="npc_import_btn" type="button" class="npc-toolbar-btn npc-toolbar-btn-uniform npc-toolbar-btn-action" title="Import NPC from JSON file">&#x1F4E5; Import NPC</button><button id="npc_bulk_switch_profile_btn" type="button" class="npc-toolbar-btn npc-toolbar-btn-uniform npc-toolbar-btn-action npc-toolbar-btn-switch" title="Switch all NPCs from one profile to another">&#x1F500; Mass Switch Profile</button><button id="npc_bulk_unlock_btn" type="button" class="npc-toolbar-btn npc-toolbar-btn-uniform npc-toolbar-btn-action" title="Unlock every NPC profile">&#x1F513; Unlock All Profiles</button><button id="npc_bulk_delete_btn" type="button" class="npc-toolbar-btn npc-toolbar-btn-uniform npc-toolbar-btn-danger" title="Delete all unlocked NPCs (excludes The Narrator and locked)">❌ Delete All Profiles</button></div><div class="npc-toolbar-tools"><input id="npc_search" type="text" placeholder="Search..." value="<?= htmlspecialchars($q) ?>" /><select id="npc_profile_filter" title="Filter by profile"><option value="">All Profiles</option><?php foreach ($profileRows as $pr): ?><?php $pid = (string)($pr['id'] ?? ''); $lbl = $pr['label'] ?? ('Profile #' . $pid); ?><option value="<?= htmlspecialchars($pid) ?>" <?= ($profileIdFilter !== '' && $profileIdFilter === $pid) ? 'selected' : '' ?>><?= htmlspecialchars($lbl) ?></option><?php endforeach; ?></select></div></div><div class="npc-toolbar-subrow"><div class="npc-toolbar-pager"><button type="button" class="npc-letter-btn npc-page-link<?= $page <= 1 ? ' disabled' : '' ?>" data-page="1" <?= $page <= 1 ? 'disabled aria-disabled="true"' : '' ?>>First</button><button type="button" class="npc-letter-btn npc-page-link<?= $page <= 1 ? ' disabled' : '' ?>" data-page="<?= max(1, $page - 1) ?>" <?= $page <= 1 ? 'disabled aria-disabled="true"' : '' ?>>Prev</button><?php for ($p = $pageStart; $p <= $pageEnd; $p++): ?><button type="button" class="npc-letter-btn npc-page-link<?= $p === $page ? ' active' : '' ?>" data-page="<?= $p ?>" <?= $p === $page ? 'disabled aria-current="page"' : '' ?>><?= $p ?></button><?php endfor; ?><button type="button" class="npc-letter-btn npc-page-link<?= $page >= $totalPages ? ' disabled' : '' ?>" data-page="<?= min($totalPages, $page + 1) ?>" <?= $page >= $totalPages ? 'disabled aria-disabled="true"' : '' ?>>Next</button><button type="button" class="npc-letter-btn npc-page-link<?= $page >= $totalPages ? ' disabled' : '' ?>" data-page="<?= $totalPages ?>" <?= $page >= $totalPages ? 'disabled aria-disabled="true"' : '' ?>>Last</button><div class="npc-page-indicator" title="Current page"><?= $page ?>/<?= $totalPages ?></div></div></div><div class="npc-toolbar-letter-row"><?php renderNpcLetterFilter($nameLetterFilter); ?><label class="npc-auto-lock-profile" title="When enabled, saving an NPC profile automatically locks it to prevent history updates from overwriting manual edits."><input id="npc_auto_lock_profile" type="checkbox" <?= synthUiAutoLockProfileEnabled() ? 'checked' : '' ?>> Auto Lock Profiles on Edit</label><div class="npc-toolbar-summary"><div class="npc-filter-dropdown"><button type="button" id="npc_filter_btn<?= $suffix ?>" class="npc-toolbar-btn npc-toolbar-btn-uniform npc-toolbar-btn-action npc-toolbar-filter-btn" title="Filters" aria-label="Filters">&#x2699;&#xFE0F; Filters</button><div id="npc_filter_menu<?= $suffix ?>" class="npc-filter-menu" style="display:none;"><label><input type="checkbox" id="npc_filter_fav<?= $suffix ?>" <?= $favOnly ? 'checked' : '' ?>> Favorites</label><label><input type="checkbox" id="npc_filter_dyn<?= $suffix ?>" <?= $dynOnly ? 'checked' : '' ?>> Dynamic profile</label><label><input type="checkbox" id="npc_filter_mtm<?= $suffix ?>" <?= $mtmOnly ? 'checked' : '' ?>> Middle-term memory</label><label><input type="checkbox" id="npc_filter_lock<?= $suffix ?>" <?= $lockOnly ? 'checked' : '' ?>> Locked</label><label><input type="checkbox" id="npc_filter_sal<?= $suffix ?>" <?= $salOnly ? 'checked' : '' ?>> Auto Greeting</label></div></div><div class="npc-total-pill" title="Total NPC profiles"><div class="npc-total-pill-icon"></div><div class="npc-total-pill-value"><?= $totalRows ?></div></div></div></div></div><?php
 }
}

if (isset($_GET["edit"])) {
 // The history-source marker is internal bookkeeping and must never reach the editor JSON.
 $editItem = synthStripHistorySourceMarkerFromRow($npc->getById($_GET["edit"]));

 if (!$editItem && isset($_GET['partial']) && $_GET['partial'] === '1') {
 try { while (ob_get_level() > 0) { ob_end_clean(); } } catch (Throwable $e) {}
 http_response_code(404);
 header('Content-Type: text/html; charset=utf-8');
 ?>
 <main class="synth-embedded" data-npc-load-error="1"><div class="synth-callout synth-callout-warning"><h2>NPC profile no longer exists</h2><p>The NPC list changed after this page loaded. Refresh the list and try again.</p></div></main>
 <?php
 exit;
 }
}

// Partial list renderer for AJAX refresh of grid and pagination
if (isset($_GET['list']) && $_GET['list'] === '1') {
 try { while (ob_get_level() > 0) { ob_end_clean(); } } catch (Throwable $e) {}
 header('Content-Type: text/html; charset=utf-8');
 renderNpcToolbar([
 'top' => false,
 'q' => $q,
 'profileRows' => $profileRows ?? [],
 'profileIdFilter' => $profileIdFilter,
 'page' => $page,
 'totalPages' => $totalPages,
 'totalRows' => $totalRows,
 'nameLetterFilter' => $nameLetterFilter,
 'favOnly' => $favOnly,
 'dynOnly' => $dynOnly,
 'mtmOnly' => $mtmOnly,
 'lockOnly' => $lockOnly,
 'salOnly' => $salOnly,
 ]);
 ?><div class="npc-grid"><?php foreach ($data as $row): ?><?php
 $pid = (string)($row['profile_id'] ?? '');
 $profLabel = $profilesById[$pid] ?? '';
 $metaTmp = [];
 if (!empty($row['metadata'])) {
 $tmp = json_decode((string)$row['metadata'], true);
 if (is_array($tmp)) { $metaTmp = $tmp; }
 }
 $portraitRel = (string)($metaTmp['portrait'] ?? '');
 $portraitMediaId = (string)($metaTmp['portrait_media_id'] ?? '');
 $extTmp = [];
 if (!empty($row['extended_data'])) {
 $tmp2 = json_decode((string)$row['extended_data'], true);
 if (is_array($tmp2)) { $extTmp = $tmp2; }
 }

 // Check for inherited profile settings
 $profileMeta = isset($profileMetaById[$pid]) ? $profileMetaById[$pid] : ['dyn'=>false,'mtm'=>false,'ad'=>false];

 // Dynamic Profile: check NPC override, otherwise inherit from profile
 $dynEnabled = $profileMeta['dyn']; // default to profile
 if (isset($row['dynamic_profile']) && $row['dynamic_profile'] !== null && $row['dynamic_profile'] !== '') {
 $dynEnabled = !empty($row['dynamic_profile']);
 }

 // MTM: check extended_data override, otherwise inherit from profile
 $mtmEnabled = $profileMeta['mtm']; // default to profile
 if (array_key_exists('middle_term_enabled', $extTmp) && $extTmp['middle_term_enabled'] !== null && $extTmp['middle_term_enabled'] !== '') {
 $mtmEnabled = !empty($extTmp['middle_term_enabled']);
 }

 // Individual memory bank is NPC-only (no profile inheritance)
 $imbEnabled = false;
 if (array_key_exists('individual_memory_enabled', $extTmp) && $extTmp['individual_memory_enabled'] !== null && $extTmp['individual_memory_enabled'] !== '') {
 $imbEnabled = !empty($extTmp['individual_memory_enabled']);
 }

 // Auto Diary: check extended_data override, otherwise inherit from profile
 $adEnabled = $profileMeta['ad']; // default to profile
 if (array_key_exists('auto_diary_enabled', $extTmp) && $extTmp['auto_diary_enabled'] !== null && $extTmp['auto_diary_enabled'] !== '') {
 $adEnabled = !empty($extTmp['auto_diary_enabled']);
 }

 // Auto Greeting: check extended_data override, otherwise inherit from profile
 $salEnabled = $profileMeta['sal']; // default to profile
 if (array_key_exists('salutation_after_a_while', $extTmp) && $extTmp['salutation_after_a_while'] !== null && $extTmp['salutation_after_a_while'] !== '') {
 $salEnabled = !empty($extTmp['salutation_after_a_while']);
 }

  $raceIcon = race_icon_web_path($row['race'] ?? '', $webRoot,$row["refid"] ?? '', $row['md5'] ?? '', $row['npc_name'] ?? '', $portraitRel, $row['gender'] ?? '', $portraitMediaId);
 $tagsVal = trim((string)($row['tags'] ?? ''));
 $tagsDisp = ($tagsVal === '') ? '' : $tagsVal;
 ?><div class="npc-card" id="npc_card_<?= htmlspecialchars($row["id"]) ?>" data-id="<?= htmlspecialchars($row["id"]) ?>"><div class="npc-title"><div class="npc-title-left"><?php
 // Use already-parsed $metaTmp to avoid re-decoding
 $levelDisp = '';
 if (isset($metaTmp['stats']) && is_array($metaTmp['stats']) && isset($metaTmp['stats']['level'])) {
 $levelDisp = ' ('.intval($metaTmp['stats']['level']).')';
 }
?><span class="npc-name"><?= htmlspecialchars(($row["npc_name"] ?? '').$levelDisp) ?></span><?php if (!empty($row['actor_identity_id'])): ?><small class="npc-muted" tabindex="0" title="<?= htmlspecialchars($nativeIdentityLabels[intval($row['actor_identity_id'])] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-label="<?= htmlspecialchars('Actor identity: '.($nativeIdentityLabels[intval($row['actor_identity_id'])] ?? ''), ENT_QUOTES, 'UTF-8') ?>"> · Actor #<?= intval($row['actor_identity_id']) ?></small><?php endif; ?><?php $gch = gender_icon_char($row['gender'] ?? ''); $gcl = gender_icon_class($row['gender'] ?? ''); if ($gch!==''): ?><span class="npc-gender-icon <?= htmlspecialchars($gcl) ?>" title="<?= htmlspecialchars($row['gender'] ?? '') ?>"><?= $gch ?></span><?php endif; ?><?php if (!empty($dynEnabled)): ?><span class="npc-dyn-icon" title="Dynamic profile enabled">&#x267B;&#xFE0F;</span><?php endif; ?><?php if (!empty($mtmEnabled)): ?><span class="npc-mtm-icon" title="Middle-term memory enabled">&#x1F4C3;</span><?php endif; ?><?php if (!empty($imbEnabled)): ?><span class="npc-imb-icon" title="Individual memory bank enabled">&#x1F9E0;</span><?php endif; ?><?php if (!empty($adEnabled)): ?><span class="npc-ad-icon" title="Auto diary enabled">&#x1F4D9;</span><?php endif; ?><?php if (!empty($salEnabled)): ?><span class="npc-sal-icon" title="Auto Greeting enabled">&#x1F44B;</span><?php endif; ?></div><div class="npc-title-actions"><?php if ($tagsDisp !== ''): ?><span class="npc-tags-top" title="<?= htmlspecialchars($tagsDisp) ?>"><?= htmlspecialchars($tagsDisp) ?></span><?php endif; ?><a class="btn btn-toggle <?= !empty($row["npc_favorite"]) ? "active" : "" ?>" href="#" data-favorite-id="<?= $row["id"] ?>" title="Toggle favorite"><?php echo !empty($row["npc_favorite"]) ? "&#x2605;" : "&#x2606;"; ?></a><a class="btn btn-toggle" href="#" data-pick-picture-id="<?= $row["id"] ?>" title="Set picture">&#x1F5BC;&#xFE0F;</a><a class="btn btn-toggle <?= !empty($row["lock_profile"]) ? "active" : "" ?>" href="#" data-lock-id="<?= $row["id"] ?>" title="Toggle lock - Locked profiles are protected from history pullback when loading saves"><?php echo !empty($row["lock_profile"]) ? "&#x1F512;" : "&#x1F513;"; ?></a><a class="btn btn-trash<?= !empty($row['lock_profile']) ? ' disabled' : '' ?>" href="#" onclick="<?= !empty($row['lock_profile']) ? 'alert(\'This NPC is locked and cannot be deleted.\'); return false;' : "if (confirm('Delete this NPC?')) synthManagementPost('npc_master.php', {delete: " . intval($row['id']) . "}); return false;" ?>" title="<?= !empty($row['lock_profile']) ? 'Locked - cannot delete' : 'Delete' ?>">&#x274C;</a></div></div><div class="npc-divider"></div><div class="npc-row"><div class="npc-fields"><?php $saveLabel=$nativeSaveLabels[intval($row['actor_identity_id'] ?? 0)] ?? null; if ($saveLabel): ?><div class="npc-line"><span class="npc-muted">Save:</span><span class="npc-save<?= $saveLabel['scope']==='latest' ? ' npc-save-latest' : '' ?>" title="<?= htmlspecialchars($saveLabel['detail'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($saveLabel['label'], ENT_QUOTES, 'UTF-8') ?></span></div><?php endif; ?><div class="npc-line"><span class="npc-muted">Gender:</span><span class="npc-gender"><?= htmlspecialchars($row["gender"] ?? "") ?></span></div><div class="npc-line"><span class="npc-muted">Race:</span><span class="npc-race"><?= htmlspecialchars($row["race"] ?? "") ?></span></div><div class="npc-line"><span class="npc-muted">Voice:</span><span class="npc-voiceid"><?= htmlspecialchars($row["voiceid"] ?? "") ?></span></div><div class="npc-line"><span class="npc-muted">RefID:</span><span class="npc-refid"><?= htmlspecialchars($row["refid"] ?? "") ?></span></div><?php $worldknowledgeVal = trim((string)($row["worldknowledge_tags"] ?? "")); $worldknowledgeDisp = ($worldknowledgeVal === "") ? "none" : $worldknowledgeVal; ?><div class="npc-line"><span class="npc-muted">Knowledge Tags:</span><span class="npc-worldknowledge"><?= htmlspecialchars($worldknowledgeDisp) ?></span></div><div class="npc-line"><span class="npc-muted">Profile:</span><span class="npc-profile"><?= htmlspecialchars($profLabel) ?></span></div><?php $tagsVal = trim((string)($row["tags"] ?? "")); $tagsDisp = ($tagsVal === "") ? "none" : $tagsVal; ?></div><div class="npc-right"><?php if ($raceIcon !== ''): ?><img class="npc-race-art" src="<?= htmlspecialchars($raceIcon) ?>" alt="Race icon" /><?php endif; ?></div><div class="npc-right-warn"><?php
 if ($row["gamets_last_updated"] != $LAST_INFOSAVE_EVENT) {
 echo "<span title='This NPC is out of sync, this means current NPC sheet has been modified after last save. If you edit this NPC, changes will be lost if you reload a previous savegame. '></span>";
 }

 ?></div></div></div><?php endforeach; ?></div><?php
 exit;
}

// Lightweight endpoint: resolve race icon URL for a given race label
if (isset($_GET['race_icon'])) {
 try { while (ob_get_level() > 0) { ob_end_clean(); } } catch (Throwable $e) {}
 header('Content-Type: application/json');
  $race = (string)($_GET['race'] ?? '');
  $refid = (string)($_GET['refid'] ?? '');
  $name = (string)($_GET['name'] ?? '');
  $gender = (string)($_GET['gender'] ?? '');

 $md5 = $name !== '' ? md5($name) : (string)($_GET['md5'] ?? '');
 $portraitRel = '';
 $portraitMediaId = '';
 $id = intval($_GET['id'] ?? 0);
  if ($id) {
  $npcData=$npc->getById($id);
  $refid=$npcData["refid"];
  $gender=(string)($npcData["gender"] ?? $gender);
  }
  if ($id > 0) {
  try { $row = $npc->getById($id); if ($row && !empty($row['metadata'])) { $tmp = json_decode((string)$row['metadata'], true); if (is_array($tmp)) { $portraitRel = (string)($tmp['portrait'] ?? ''); $portraitMediaId = (string)($tmp['portrait_media_id'] ?? ''); } } } catch (Throwable $e) {}
  }

  \Synth\Lib\Logger::log(\Synth\Lib\Logger::INFO, 'npc_master', "$race, $webRoot, $refid, $md5, $name, $portraitRel, $gender");

  $url = race_icon_web_path($race, $webRoot, $refid, $md5, $name, $portraitRel, $gender, $portraitMediaId);
 echo json_encode(['url' => $url]);
 exit;
}

    // NPC history: return timeline of snapshots for a given NPC (Fallout time)
if (isset($_GET['history'])) {
 try { while (ob_get_level() > 0) { ob_end_clean(); } } catch (Throwable $e) {}
 header('Content-Type: application/json');
 try {
 $id = intval($_GET['id'] ?? 0);
 if ($id <= 0) { echo json_encode(['ok'=>false, 'error'=>'Invalid id']); exit; }
 // Skip the most recent snapshot (current state); show only historical entries
 $sel = "select history_id,npc_id,npc_name,npc_favorite,lock_profile,prompt_head,npc_static_bio,worldknowledge_tags,emote_moods,personality,relationships,occupation,appearance,skills,speechstyle,goals,voiceid,gender,race,refid,profile_id,dynamic_profile,md5,gamets_last_updated,created,core,base,tags from core_npc_history where npc_id = {$id} order by coalesce(gamets_last_updated,0) desc, created desc, history_id desc offset 1";
 $rows = \Synth\Bootstrap::db()->fetchAll($sel) ?: [];
 $entries = [];
 foreach ($rows as $r){
 $g = isset($r['gamets_last_updated']) ? floatval($r['gamets_last_updated']) : 0.0;
 $falloutTime = $g > 0 ? convert_gamets2fallout_long_date2($g) : '';
 $greg = $g > 0 ? gamets2str_format_gregorian_date($g, 'Y-m-d H:i') : '';
 $created = (string)($r['created'] ?? '');
 $entries[] = [
 'history_id' => (int)($r['history_id'] ?? 0),
 'gamets' => $g,
 'when_fallout' => $falloutTime,
 'when_gregorian' => $greg,
 'created' => $created,
 'fields' => [
 'npc_name' => $r['npc_name'] ?? '',
 'profile_id' => isset($r['profile_id']) ? (string)$r['profile_id'] : '',
 'gender' => $r['gender'] ?? '',
 'race' => $r['race'] ?? '',
 'voiceid' => $r['voiceid'] ?? '',
 'refid' => $r['refid'] ?? '',
 'core' => $r['core'] ?? '',
 'npc_static_bio' => $r['npc_static_bio'] ?? '',
 'personality' => $r['personality'] ?? '',
 'relationships' => $r['relationships'] ?? '',
 'occupation' => $r['occupation'] ?? '',
 'skills' => $r['skills'] ?? '',
 'speechstyle' => $r['speechstyle'] ?? '',
 'goals' => $r['goals'] ?? '',
 'worldknowledge_tags' => $r['worldknowledge_tags'] ?? '',
 'emote_moods' => $r['emote_moods'] ?? '',
 'prompt_head' => $r['prompt_head'] ?? '',
 'dynamic_profile' => !empty($r['dynamic_profile']),
 'npc_favorite' => !empty($r['npc_favorite']),
 'lock_profile' => !empty($r['lock_profile']),
 'tags' => $r['tags'] ?? '',
 'base' => $r['base'] ?? ''
 ]
 ];
 }
 echo json_encode(['ok'=>true,'count'=>count($entries),'entries'=>$entries]);
 } catch (Throwable $e) {
 echo json_encode(['ok'=>false,'error'=>$e->getMessage()]);
 }
 exit;
}

// Restore NPC from history (AJAX)
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["restore_from_history"])) {
 try { while (ob_get_level() > 0) { ob_end_clean(); } } catch (Throwable $e) {}
 header('Content-Type: application/json');
 try {
 $historyId = intval($_POST['history_id'] ?? 0);
 if ($historyId <= 0) { echo json_encode(["ok"=>false, "error"=>"Invalid history_id"]); exit; }

 // Fetch the historical record
 $histRow = \Synth\Bootstrap::db()->fetchOne("select * from core_npc_history where history_id = {$historyId}");
 if (!$histRow) { echo json_encode(["ok"=>false, "error"=>"Historical record not found"]); exit; }

 $npcId = intval($histRow['npc_id'] ?? 0);
 if ($npcId <= 0) { echo json_encode(["ok"=>false, "error"=>"Invalid NPC id in history"]); exit; }

 // Check if NPC is locked
 $current = $npc->getById($npcId);
 if ($current && !empty($current['lock_profile'])) {
 echo json_encode(["ok"=>false, "error"=>"Cannot restore: NPC is locked"]);
 exit;
 }

 // Prepare data for update (copy relevant fields from history)
 $updateData = [
 'npc_name' => $histRow['npc_name'] ?? '',
 'profile_id' => $histRow['profile_id'] ?? null,
 'gender' => $histRow['gender'] ?? '',
 'race' => $histRow['race'] ?? '',
 'voiceid' => $histRow['voiceid'] ?? '',
 'refid' => $histRow['refid'] ?? '',
 'core' => $histRow['core'] ?? '',
 'base' => $histRow['base'] ?? '',
 'npc_static_bio' => $histRow['npc_static_bio'] ?? '',
 'personality' => $histRow['personality'] ?? '',
 'relationships' => $histRow['relationships'] ?? '',
 'occupation' => $histRow['occupation'] ?? '',
 'appearance' => $histRow['appearance'] ?? '',
 'skills' => $histRow['skills'] ?? '',
 'speechstyle' => $histRow['speechstyle'] ?? '',
 'goals' => $histRow['goals'] ?? '',
 'worldknowledge_tags' => $histRow['worldknowledge_tags'] ?? '',
 'emote_moods' => $histRow['emote_moods'] ?? '',
 'prompt_head' => $histRow['prompt_head'] ?? '',
 'dynamic_profile' => !empty($histRow['dynamic_profile']) ? 1 : 0,
 'tags' => $histRow['tags'] ?? '',
 'metadata' => $histRow['metadata'] ?? '',
 'extended_data' => synthStripHistorySourceMarker($histRow['extended_data'] ?? ''),
 'md5' => $histRow['md5'] ?? md5($histRow['npc_name'] ?? '')
 ];

 // Update the NPC
 $ok = $npc->update($npcId, $updateData);
 if ($ok === false) {
 echo json_encode(["ok"=>false, "error"=>($npc->getLastError() ?? 'Restore failed')]);
 } else {
 // Create a backup of the restored state
 $npc->backupNpcById($npcId);
 echo json_encode(["ok"=>true, "npc_id"=>$npcId]);
 }
 } catch (Throwable $e) {
 echo json_encode(["ok"=>false, "error"=>$e->getMessage()]);
 }
 exit;
}

// Bio database: search existing templates (combined_bio_templates)
if (isset($_GET['bio_search'])) {
 try { while (ob_get_level() > 0) { ob_end_clean(); } } catch (Throwable $e) {}
 header('Content-Type: application/json');
 $search = trim((string)($_GET['search'] ?? ''));
 $letter = trim((string)($_GET['letter'] ?? ''));
 $page = max(1, intval($_GET['page'] ?? 1));
 $pageSize = min(50, max(1, intval($_GET['pageSize'] ?? 20)));
 $where = [];
 if ($search !== '') {
 $q = '%'.\Synth\Bootstrap::db()->escape($search).'%';
 $where[] = "(lower(npc_name) like lower('{$q}') or lower(core) like lower('{$q}'))";
 }
 if ($letter !== '' && preg_match('/^[A-Za-z]$/', $letter)) {
 $l = \Synth\Bootstrap::db()->escape(strtolower($letter));
 $where[] = "lower(npc_name) like '{$l}%'";
 }
 $whereSql = count($where) ? ('where '.implode(' and ', $where)) : '';
 $cntRow = \Synth\Bootstrap::db()->fetchOne("select count(*) as c from combined_bio_templates {$whereSql}");
 $total = intval($cntRow['c'] ?? 0);
 $offset = ($page - 1) * $pageSize;
 $rows = \Synth\Bootstrap::db()->fetchAll("select npc_name, core, voiceid, gender, race, refid, npc_static_bio, personality, appearance, relationships, occupation, skills, speechstyle, goals, worldknowledge_tags from combined_bio_templates {$whereSql} order by lower(npc_name) asc limit {$pageSize} offset {$offset}");
 $items = [];
 foreach (($rows ?? []) as $r) {
 $extFields = ['npc_static_bio','personality','appearance','relationships','occupation','skills','speechstyle','goals'];
 $filled = 0; foreach ($extFields as $f) { $v = trim((string)($r[$f] ?? '')); if ($v !== '') $filled++; }
 $coreFull = (string)($r['core'] ?? '');
 if (function_exists('mb_strimwidth')) {
 $corePreview = mb_strimwidth($coreFull, 0, 160, '', 'UTF-8');
 } else {
 $corePreview = (strlen($coreFull) > 160) ? (substr($coreFull, 0, 157).'') : $coreFull;
 }
 $items[] = [
 'npc_name' => $r['npc_name'] ?? '',
 'core_preview' => $corePreview,
 'voiceid' => $r['voiceid'] ?? '',
 'gender' => $r['gender'] ?? '',
 'race' => $r['race'] ?? '',
 'refid' => $r['refid'] ?? '',
 'extended_filled' => $filled
 ];
 }
 echo json_encode(['ok'=>true,'total'=>$total,'page'=>$page,'pageSize'=>$pageSize,'items'=>$items]);
 exit;
}

// Bio database: detail of a specific template by npc_name
if (isset($_GET['bio_detail'])) {
 try { while (ob_get_level() > 0) { ob_end_clean(); } } catch (Throwable $e) {}
 header('Content-Type: application/json');
 $name = trim((string)($_GET['name'] ?? ''));
 if ($name === '') { echo json_encode(['ok'=>false,'error'=>'Missing name']); exit; }
 $esc = \Synth\Bootstrap::db()->escape($name);
 // Case-insensitive exact match on npc_name to tolerate capitalization differences
 $r = \Synth\Bootstrap::db()->fetchOne("select npc_name, core, voiceid, gender, race, refid, npc_static_bio, personality, appearance, relationships, occupation, skills, speechstyle, goals, worldknowledge_tags from combined_bio_templates where lower(npc_name) = lower('{$esc}') limit 1");
 if (!$r) { echo json_encode(['ok'=>false,'error'=>'Not found']); exit; }
 $r['npc_static_bio']=synth_biography_background(strval($r['npc_static_bio'] ?? ''),strval($r['skills'] ?? ''));
 $r['skills']='';
 echo json_encode(['ok'=>true,'data'=>$r]);
 exit;
}

// Import from bio: server builds row and creates/updates NPC
if ($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['import_from_bio'])) {
 try { while (ob_get_level() > 0) { ob_end_clean(); } } catch (Throwable $e) {}
 header('Content-Type: application/json');
 try {
 $name = trim((string)($_POST['name'] ?? ''));
 if ($name === '') { echo json_encode(['ok'=>false,'error'=>'Missing name']); exit; }
 $includeCore = ($_POST['include_core'] ?? '1') ? true : false;
 $includeExt = ($_POST['include_extended'] ?? '1') ? true : false;
 $includeOgh = ($_POST['include_worldknowledge'] ?? '1') ? true : false;
 $includeVM = ($_POST['include_voice_meta'] ?? '1') ? true : false;
 $profileId = isset($_POST['profile_id']) && $_POST['profile_id']!=='' ? intval($_POST['profile_id']) : null;

 $esc = \Synth\Bootstrap::db()->escape($name);
 $r = \Synth\Bootstrap::db()->fetchOne("select npc_name, core, voiceid, gender, race, refid, npc_static_bio, personality, appearance, relationships, occupation, skills, speechstyle, goals, worldknowledge_tags from combined_bio_templates where npc_name = '{$esc}' limit 1");
 if (!$r) { echo json_encode(['ok'=>false,'error'=>'Template not found']); exit; }

 $r['npc_static_bio']=synth_biography_background(strval($r['npc_static_bio'] ?? ''),strval($r['skills'] ?? ''));
 $r['skills']='';
 $data = [ 'npc_name' => $r['npc_name'] ?? $name ];
 if ($profileId !== null) $data['profile_id'] = $profileId;
 if ($includeCore) { $data['core'] = $r['core'] ?? null; }
 if ($includeExt) {
 foreach (['npc_static_bio','personality','appearance','occupation','skills','speechstyle','goals'] as $f) {
 $data[$f] = $r[$f] ?? null;
 }
 synthMergeRelationshipSeedIntoExtendedData($data, $r['relationships'] ?? null);
 }
 if ($includeOgh) { $data['worldknowledge_tags'] = $r['worldknowledge_tags'] ?? null; }
 if ($includeVM) {
 foreach (['voiceid','gender','race','refid'] as $f) { $data[$f] = $r[$f] ?? null; }
 }

 // Upsert by name
 $existing = $npc->getByName($data['npc_name']);
 if ($existing) {
 $data['md5'] = md5((string)$data['npc_name']);
 $ok = $npc->update((int)$existing['id'], $data);
 if ($ok === false) { echo json_encode(['ok'=>false,'error'=>'Update failed']); exit; }
 $newId = (int)$existing['id'];
 } else {
 $npc->create($data);
 // Fetch newly created row
 $row = $npc->getByName($data['npc_name']);
 $newId = (int)($row['id'] ?? 0);
 }
 if (!$newId) { echo json_encode(['ok'=>false,'error'=>'Insert failed']); exit; }
 $payload = $npc->getById($newId) ?: $data;
 echo json_encode(['ok'=>true,'id'=>$newId,'data'=>$payload]);
 } catch (Throwable $e) {
 echo json_encode(['ok'=>false,'error'=>$e->getMessage()]);
 }
 exit;
}
?><?php if ($editItem): ?><h2>Edit NPC (ID: <?= htmlspecialchars($editItem["id"]) ?>)</h2><?php endif; ?><?php if (isset($_GET['partial']) && $_GET['partial']=='1') { ob_end_clean(); ?><link rel="stylesheet" href="<?php echo $webRoot; ?>/ui/css/main.css"><link rel="stylesheet" href="<?php echo $webRoot; ?>/ui/css/npc_event_history.css"><link rel="stylesheet" href="<?php echo $webRoot; ?>/ui/css/relationship_timeline.css"><style>html,body{background:#2a2a2a;margin-bottom:50px;margin-right:5px;} main { background: #2a2a2a; } .form-container{background:#2a2a2a; border:1px solid #4a4a4a; border-radius:8px;}
.modal-inline-actions{display:flex; gap:6px; align-items:center; justify-content:flex-end; margin-bottom:8px;}
.modal-inline-actions .btn-toggle{background:transparent; border:none; padding:6px; color:#e9efff; font-size:22px; line-height:1; text-decoration:none; cursor:pointer;}
.modal-inline-actions .btn-toggle:hover{color: var(--synth-accent); text-decoration:none;}
.modal-inline-actions .btn-toggle.active{color:#ffd700; font-weight:700;}
.modal-inline-actions .btn-toggle[data-lock]{color:#e9efff;}
.modal-inline-actions .btn-toggle.active[data-lock]{color: var(--synth-accent);}
</style><div data-npc-profile-loaded="1" data-npc-id="<?= htmlspecialchars((string)($editItem['id'] ?? '')) ?>" hidden></div><form method="post" onsubmit='return false' style='display:block'><?php } else { ?><form method="post" onsubmit='return consolidation()' style='<?= $editItem!=null?"":"display:none"?>'><?php } ?><script src="<?php echo $webRoot; ?>/ui/js/npc_event_history.js"></script><style>
 .form-grid { display:grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap:12px 16px; }
 @media (max-width: 900px){ .form-grid { grid-template-columns: 1fr; } }
 .form-item { display:flex; flex-direction:column; gap:6px; margin-bottom:12px; }
 .form-item label { font-weight:700; color:var(--synth-accent); }
 .form-item .hint { color:#e9efff; font-size:12px; line-height:1.35; }
 .form-item textarea { min-height:96px; }
 #prompt_head, #core, #npc_static_bio, #appearance,
 #personality, #relationships, #occupation, #skills {
 min-height: 134px; /* 96px * 1.4 134 */
 }
 .form-item input[type="text"], .form-item textarea, .form-item select { background:#2a2a2a; color:#e9efff; border:1px solid #4a4a4a; border-radius:6px; padding:8px 10px; }
 .prompt-head-label-row { display:flex; align-items:center; justify-content:space-between; gap:10px; }
 .prompt-head-copy-btn { padding:4px 9px; border:1px solid #4a4a4a; border-radius:5px; background:#242424; color:#cfd9ea; cursor:pointer; font-size:11px; font-weight:600; }
 .prompt-head-copy-btn:hover { border-color:var(--synth-accent); color:var(--synth-accent); }
 /* Header-style checkbox next to label title */
 .label-with-toggle { display:flex; align-items:center; gap:10px; }
 .label-with-toggle input[type="checkbox"] { accent-color:#176529; transform: scale(1.8); transform-origin:center; cursor:pointer; }
 .span-2 { grid-column: 1 / -1; margin-bottom:12px; }
 .checkbox-inline { display:flex; align-items:center; gap:8px; }
</style><?php if ($editItem): ?><input type="hidden" name="id" id="npc_profile_row" value="<?= htmlspecialchars($editItem["id"]) ?>"
 data-diary-actor="<?= intval($editItem['actor_identity_id'] ?? 0) ?>"
 data-diary-person="<?= htmlspecialchars($editItem['npc_name'] ?? '', ENT_QUOTES, 'UTF-8') ?>"><?php endif; ?><?php $isPartial = (isset($_GET['partial']) && $_GET['partial']=='1'); $isFav = !empty($editItem['npc_favorite']); $isLock = !empty($editItem['lock_profile']); ?><?php if ($isPartial): ?><div class="modal-inline-actions"><input type="hidden" id="modal_favorite_value" name="npc_favorite" value="<?= $isFav ? '1' : '0' ?>" /><p style="margin:0; color:var(--synth-accent) ;">Tags:</p><input type="text" id="modal_tags_input" name="tags" value="<?= htmlspecialchars($editItem['tags'] ?? '') ?>" placeholder="tags" style="max-width:240px; font-size:12px; padding:4px 6px; border-radius:6px; border:1px solid #4a4a4a; background:#2a2a2a; color:#e9efff;" title="Tags help with searching and grouping" /><a id="modal_fav_btn" class="btn btn-toggle<?= $isFav? ' active':'' ?>" href="#" title="Toggle favorite" data-favorite><?= $isFav? '&#x2605;' : '&#x2606;' ?></a></div><?php
 // Render LLM summary container (will live-update via JS)
 $curPid = (string)($editItem['profile_id'] ?? '');
 $pc = ($curPid !== '' && isset($profilesConnById[$curPid])) ? $profilesConnById[$curPid] : null;
 $m = function($id) use ($llmById){ $k = (string)($id ?? ''); return $k !== '' && isset($llmById[$k]) ? $llmById[$k] : ''; };
 ?><div id="profile_llm_summary" style="display:grid; grid-template-columns: 210px 1fr; gap:6px; color:#cfd9ea; border:1px solid #4a4a4a; border-radius:8px; padding:8px; margin-bottom:8px;"><div style="color:var(--synth-accent); font-weight:700; white-space:nowrap;">Profile LLMs</div><div>&#x1F579;&#xFE0F; <?= htmlspecialchars($pc ? $m($pc['llm_primary_id'] ?? '') : '') ?>
 | &#x1F3C3; <?= htmlspecialchars($pc ? $m($pc['llm_secondary_id'] ?? '') : '') ?>
 | &#x1F4AA; <?= htmlspecialchars($pc ? $m($pc['llm_tertiary_id'] ?? '') : '') ?>
 | &#x1F9EA; <?= htmlspecialchars($pc ? $m($pc['llm_quaternary_id'] ?? '') : '') ?>
 | &#x1F4D3; <?= htmlspecialchars($pc ? $m($pc['diary_connector_id'] ?? '') : '') ?>
 | &#x1F9FE; <?= htmlspecialchars($pc ? $m($pc['llm_formatter_id'] ?? '') : '') ?></div></div><script>
 (function(){
 const PROFILE_CONN = <?= json_encode($profilesConnById ?? [], JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE) ?>;
 const LLM_LABELS = <?= json_encode($llmById ?? [], JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE) ?>;
 function labelOf(id){ const k=String(id||''); return (k && LLM_LABELS[k]) ? String(LLM_LABELS[k]) : ''; }
 function renderProfileSummary(pid){
 const box = document.getElementById('profile_llm_summary'); if (!box) return;
 const pc = PROFILE_CONN[String(pid||'')] || null;
 const combined = (function(){
 const std = pc ? labelOf(pc.llm_primary_id) : '';
 const fast = pc ? labelOf(pc.llm_secondary_id) : '';
 const pow = pc ? labelOf(pc.llm_tertiary_id) : '';
 return '&#x1F579;&#xFE0F; ' + std + ' | &#x1F3C3; ' + fast + ' | &#x1F4AA; ' + pow;
 })();
 const exp = pc ? labelOf(pc.llm_quaternary_id) : '';
 const dia = pc ? labelOf(pc.diary_connector_id) : '';
 const fmt = pc ? labelOf(pc.llm_formatter_id) : '';
 const all = combined + ' | &#x1F9EA; ' + exp + ' | &#x1F4D3; ' + dia + ' | &#x1F9FE; ' + fmt;
 const rows = [
 ['Profile LLMs', all]
 ];
 let html = '';
 rows.forEach(([k,v])=>{
 html += '<div style="color:var(--synth-accent); font-weight:700; white-space:nowrap;">'+k+'</div><div>'+String(v||'')+'</div>';
 });
 box.innerHTML = html;
 }
 document.addEventListener('DOMContentLoaded', function(){
 const sel = document.getElementById('profile_id');
 if (sel){
 sel.addEventListener('change', function(){
 renderProfileSummary(this.value||'');
 updateInheritedSettings(this.value||'');
 });
 renderProfileSummary(sel.value||'');
 }
 });

 // Profile metadata for inherited settings
 const PROFILE_META = <?= json_encode(array_map(function($pr){
 $meta = [];
 try {
 if (!empty($pr['metadata'])) {
 $tmp = json_decode((string)$pr['metadata'], true);
 if (is_array($tmp)) $meta = $tmp;
 }
 } catch (Throwable $e) {}
 $dynVal = isset($meta['DYNAMIC_PROFILE_ENABLED']) ? $meta['DYNAMIC_PROFILE_ENABLED'] : null;
 $mtmVal = isset($meta['MIDDLE_TERM_MEMORY_ENABLED']) ? $meta['MIDDLE_TERM_MEMORY_ENABLED'] : null;
 $adVal = isset($meta['AUTO_DIARY_ENABLED']) ? $meta['AUTO_DIARY_ENABLED'] : null;
 $adWaitVal = isset($meta['AUTO_DIARY_WAIT_ENABLED']) ? $meta['AUTO_DIARY_WAIT_ENABLED'] : null;
 $salVal = isset($meta['SALUTATION_AFTER_A_WHILE']) ? $meta['SALUTATION_AFTER_A_WHILE'] : null;
 return [
 'id' => (string)($pr['id'] ?? ''),
 'dyn' => ($dynVal === '1' || $dynVal === 1 || $dynVal === true),
 'mtm' => ($mtmVal === '1' || $mtmVal === 1 || $mtmVal === true),
 'ad' => ($adVal === '1' || $adVal === 1 || $adVal === true),
 'adWait' => ($adWaitVal === '1' || $adWaitVal === 1 || $adWaitVal === true),
 'sal' => ($salVal === '1' || $salVal === 1 || $salVal === true),
 ];
 }, $profileConnRows ?? []), JSON_UNESCAPED_SLASHES) ?>;

 function updateInheritedSettings(profileId) {
 const profile = PROFILE_META.find(p => p.id === profileId);
 if (!profile) return;

 // Update dynamic_profile
 const dynCb = document.getElementById('dynamic_profile');
 if (dynCb) {
 dynCb.checked = profile.dyn;
 dynCb.setAttribute('data-profile-default', profile.dyn ? '1' : '0');
 const hint = dynCb.closest('.form-item').querySelector('.hint');
 if (hint) {
 const base = 'Allow systems to evolve the profile based on gameplay events.';
 hint.innerHTML = base + (profile.dyn ? ' <strong style="color:var(--synth-accent);">(Inherited from profile)</strong>' : '');
 }
 }

 // Update middle_term_enabled
 const mtmCb = document.getElementById('middle_term_enabled');
 if (mtmCb) {
 mtmCb.checked = profile.mtm;
 mtmCb.setAttribute('data-profile-default', profile.mtm ? '1' : '0');
 const hint = mtmCb.closest('.form-item').querySelector('.hint');
 if (hint) {
 const base = 'Saves a list of recent events after every 10 memory summaries. Will be used for NPC context.';
 hint.innerHTML = base + (profile.mtm ? ' <strong style="color:var(--synth-accent);">(Inherited from profile)</strong>' : '');
 }
 }

 // Update auto_diary_enabled
 const adCb = document.getElementById('auto_diary_enabled');
 if (adCb) {
 adCb.checked = profile.ad;
 adCb.setAttribute('data-profile-default', profile.ad ? '1' : '0');
 const hint = adCb.closest('.form-item').querySelector('.hint');
 if (hint) {
 const base = 'Automatically generate diary entries for this NPC when they are nearby during sleep/wait events.';
 hint.innerHTML = base + (profile.ad ? ' <strong style="color:var(--synth-accent);">(Inherited from profile)</strong>' : '');
 }
 }

 // Update auto_diary_wait_enabled
 const adWaitCb = document.getElementById('auto_diary_wait_enabled');
 if (adWaitCb) {
 adWaitCb.checked = profile.adWait;
 adWaitCb.setAttribute('data-profile-default', profile.adWait ? '1' : '0');
 const hint = adWaitCb.closest('.form-item').querySelector('.hint');
 if (hint) {
 const base = 'When Auto Diary is enabled, this controls whether diary entries are created during wait events. If disabled, auto diary will only trigger on sleep events.';
 hint.innerHTML = base + (profile.adWait ? ' <strong style="color:var(--synth-accent);">(Inherited from profile)</strong>' : '');
 }
 }

 // Update salutation_after_a_while
 const salCb = document.getElementById('salutation_after_a_while');
 if (salCb) {
 salCb.checked = profile.sal;
 salCb.setAttribute('data-profile-default', profile.sal ? '1' : '0');
 const hint = salCb.closest('.form-item').querySelector('.hint');
 if (hint) {
 const base = 'NPC will greet you after you have been away for a while.';
 }
 }
 }
 })();
</script><?php endif; ?><div class="npc-editor-tabs" role="tablist" aria-label="NPC editor categories" data-npc-editor-tabs data-storage-key="synth-npc-editor-tab">
    <button type="button" class="npc-editor-tab is-active" role="tab" aria-selected="true" data-npc-editor-tab="general">🧭 General</button>
    <button type="button" class="npc-editor-tab" role="tab" aria-selected="false" data-npc-editor-tab="bios">📖 Roleplay</button>
    <button type="button" class="npc-editor-tab" role="tab" aria-selected="false" data-npc-editor-tab="relationships">🤝 Relationships</button>
    <button type="button" class="npc-editor-tab" role="tab" aria-selected="false" data-npc-editor-tab="actions">&#x1F9ED; Actions</button>
    <button type="button" class="npc-editor-tab" role="tab" aria-selected="false" data-npc-editor-tab="info">🛠️ Info</button>
</div>
<style>
.npc-editor-tabs {
    display:grid;
    grid-template-columns:repeat(6, minmax(0, 1fr));
    gap:8px;
    margin-bottom:14px;
    padding:8px;
    border:1px solid #3a3a3a;
    border-radius:10px;
    background:rgba(30, 30, 30, 0.92);
}
.npc-editor-tab {
    position:relative;
    min-height:40px;
    padding:8px 12px;
    border:1px solid #444;
    border-radius:7px;
    background:#303030;
    color:#ddd;
    font-weight:700;
    cursor:pointer;
    transition:border-color 0.15s ease, background 0.15s ease, color 0.15s ease, box-shadow 0.15s ease, transform 0.15s ease;
}
.npc-editor-tab:hover { border-color:rgba(var(--synth-accent-rgb), 0.55); background:#383838; }
.npc-editor-tabs .npc-editor-tab.is-active {
    border-color:var(--synth-accent) !important;
    color:#fff !important;
    background:rgba(54, 56, 27,0.95) !important;
    box-shadow:inset 0 0 0 1px rgba(var(--synth-accent-rgb), 0.28), 0 0 12px rgba(var(--synth-accent-rgb), 0.24) !important;
    transform:translateY(-1px) !important;
}
.npc-editor-tab:focus-visible { outline:2px solid var(--synth-accent); outline-offset:2px; }
.npc-editor-panels { display:block; }
.npc-editor-panel[hidden] { display:none !important; }
.npc-editor-panel[data-npc-editor-panel="bios"] { grid-template-columns:minmax(0, 1fr); }
.npc-editor-panel[data-npc-editor-panel="actions"] { grid-template-columns:minmax(0, 1fr); }
.npc-editor-action-note { margin:0; color:#aaa; font-size:0.86rem; }
.npc-editor-action-list { display:grid; gap:10px; }
.npc-editor-action-card {
    display:grid;
    grid-template-columns:minmax(0, 1fr) auto;
    align-items:center;
    gap:14px;
    padding:12px;
    border:1px solid #444;
    border-radius:7px;
    background:#282828;
}
.npc-editor-action-card h3 { margin:0 0 4px; color:var(--synth-accent); font-size:1rem; }
.npc-editor-action-card p { margin:0; color:#aaa; font-size:0.82rem; }
.npc-editor-action-status { min-height:1.2rem; margin:0; color:#aaa; font-size:0.82rem; }
.npc-editor-action-status.is-error { color:#ef8f96; }
@media (max-width:700px) { .npc-editor-tabs { grid-template-columns:repeat(2, minmax(0, 1fr)); } }
@media (max-width:850px) { .npc-editor-action-card { grid-template-columns:minmax(0, 1fr); } }
</style>
<script>
document.addEventListener('DOMContentLoaded', () => {
  const knowledgeInput = document.getElementById('worldknowledge_tags');
  const knowledgeLabel = document.querySelector('label[for="worldknowledge_tags"]');
  if (!knowledgeInput) return;
  knowledgeInput.placeholder = 'commonwealth, wastelander, scientist';
  if (knowledgeLabel) knowledgeLabel.textContent = 'World Knowledge Classes';
  const hint = knowledgeInput.nextElementSibling;
  if (hint && hint.classList.contains('hint')) {
    hint.textContent = 'Comma-separated article access classes, not retrieval tags. Typical choices: commonwealth, far_harbor, nuka_world, wastelander, historian, scientist, doctor, engineer, merchant, traveler, vault_dweller, ghoul, super_mutant, robot, soldier, minutemen, railroad, institute, brotherhood_of_steel, enclave, gunner, raider, sole_survivor, or knowall.';
  }
});

(function(){
    const fieldSections = {
        general: new Set(['npc_name','profile_id','lock_profile','npc_favorite','gender','race','base','refid','oghma_knowledge_tags','worldknowledge_tags','world_knowledge_tags','voiceid','faction','dynamic_profile','middle_term_enabled','individual_memory_enabled','auto_diary_enabled','auto_diary_wait_enabled','salutation_after_a_while','prompt_head']),
        bios: new Set(['core','npc_static_bio','appearance','personality','occupation','skills','speechstyle','goals']),
        relationships: new Set(['relationships','relationships_jsonb','middle_term_latest']),
        actions: new Set([]),
        history: new Set([]),
        info: new Set(['emote_moods','metadata','extended_data'])
    };

    function initNpcEditorTabs(){
        document.querySelectorAll('[data-npc-editor-tabs]').forEach(function(tablist, index){
            if (tablist.dataset.initialized === '1') return;
            const form = tablist.closest('form');
            const grid = form ? form.querySelector('.form-grid') : null;
            if (!form || !grid) return;
            if (!tablist.querySelector('[data-npc-editor-tab="history"]')) {
                const historyButton = document.createElement('button');
                historyButton.type = 'button';
                historyButton.className = 'npc-editor-tab';
                historyButton.setAttribute('role', 'tab');
                historyButton.setAttribute('aria-selected', 'false');
                historyButton.dataset.npcEditorTab = 'history';
                historyButton.textContent = '📜 History';
                tablist.appendChild(historyButton);
            }
            tablist.dataset.initialized = '1';

            const panels = {};
            ['general','bios','relationships','actions','info','history'].forEach(function(section){
                const panel = document.createElement('div');
                panel.className = 'npc-editor-panel form-grid';
                if (section === 'history') panel.classList.add('npc-editor-panel-history');
                panel.dataset.npcEditorPanel = section;
                panel.id = 'npc-editor-panel-' + section + '-' + index;
                panel.setAttribute('role', 'tabpanel');
                panels[section] = panel;
                const button = tablist.querySelector('[data-npc-editor-tab="' + section + '"]');
                if (button) button.setAttribute('aria-controls', panel.id);
            });

            function tokensFor(unit){
                const nodes = [];
                if (unit.matches('[id],[name]')) nodes.push(unit);
                unit.querySelectorAll('[id],[name]').forEach(function(node){ nodes.push(node); });
                const tokens = [];
                nodes.forEach(function(node){
                    if (node.id) tokens.push(node.id);
                    if (node.getAttribute('name')) tokens.push(node.getAttribute('name'));
                });
                return tokens;
            }

            function sectionFor(unit){
                if (unit.id === 'relationship-editor-section' || unit.querySelector('#relationship-editor-section')) return 'relationships';
                const label = unit.querySelector('label:not([for])');
                if (label && label.textContent.replace(/\s+/g, ' ').trim() === 'Relationships') return 'relationships';
                const tokens = tokensFor(unit);
                for (const section of ['relationships','general','bios','info']) {
                    if (tokens.some(function(token){ return fieldSections[section].has(token); })) return section;
                }
                return 'info';
            }

            function isFieldUnit(unit){
                if (!(unit instanceof Element)) return false;
                if (unit.matches('.form-item,#relationship-editor-section,input,textarea,select,details')) return true;
                return Boolean(unit.querySelector('input,textarea,select,details,#relationship-editor-section'));
            }

            function moveUnit(unit){
                if (!isFieldUnit(unit)) return;
                panels[sectionFor(unit)].appendChild(unit);
            }

            Array.from(grid.children).forEach(function(unit){
                if (unit.classList.contains('dynamic-profile-section')) {
                    Array.from(unit.children).forEach(moveUnit);
                    unit.hidden = true;
                    return;
                }
                moveUnit(unit);
            });

            grid.classList.remove('form-grid');
            grid.classList.add('npc-editor-panels');
            Object.values(panels).forEach(function(panel){ grid.appendChild(panel); });

            <?php
            $editorMetadata = json_decode((string)($editItem['metadata'] ?? '{}'), true);
            $editorReturnLocation = is_array($editorMetadata) && is_array($editorMetadata['npc_manager_return_location'] ?? null)
                ? $editorMetadata['npc_manager_return_location']
                : null;
            ?>
            const targetId = <?= (int)($editItem['id'] ?? 0) ?>;
            const targetName = <?= json_encode((string)($editItem['npc_name'] ?? ''), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
            const savedReturnLocation = <?= json_encode($editorReturnLocation, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
            const initialTeleportAction = savedReturnLocation ? 'return' : 'teleport';
            const initialReturnName = savedReturnLocation && savedReturnLocation.name ? String(savedReturnLocation.name) : '';
            const historyController = window.synthNpcEventHistory
                ? window.synthNpcEventHistory.mount(panels.history, {
                    npcId: targetId,
                    npcName: targetName,
                    apiUrl: '../api/synth_npc_manager.php'
                })
                : null;
            panels.actions.innerHTML = `
                <p class="npc-editor-action-note">The game must be running and unpaused for Visit, Teleport, and Return NPC.</p>
                <div class="npc-editor-action-list">
                    <article class="npc-editor-action-card">
                        <div><h3>Visit</h3><p>Move the player to this NPC's current position.</p></div>
                        <button type="button" class="btn-cancel" data-npc-action="visit">Visit</button>
                    </article>
                    <article class="npc-editor-action-card">
                        <div><h3 data-npc-teleport-title>${initialTeleportAction === 'return' ? 'Return NPC' : 'Teleport'}</h3><p data-npc-teleport-description>${initialTeleportAction === 'return' ? 'Send this NPC back to ' + (initialReturnName || 'their previous location') + '.' : "Move this NPC to the player's current position and save their previous location."}</p></div>
                        <button type="button" class="btn-cancel" data-npc-action="${initialTeleportAction}" data-npc-teleport-button>${initialTeleportAction === 'return' ? 'Return NPC' : 'Teleport'}</button>
                    </article>
                </div>
                <p class="npc-editor-action-status" data-npc-action-status role="status" aria-live="polite"></p>`;

            const actionStatus = panels.actions.querySelector('[data-npc-action-status]');
            const teleportButton = panels.actions.querySelector('[data-npc-teleport-button]');
            const teleportTitle = panels.actions.querySelector('[data-npc-teleport-title]');
            const teleportDescription = panels.actions.querySelector('[data-npc-teleport-description]');
            panels.actions.querySelectorAll('[data-npc-action]').forEach(function(button){
                button.disabled = targetId <= 0;
                button.addEventListener('click', async function(){
                    const action = button.dataset.npcAction;
                    button.disabled = true;
                    actionStatus.textContent = 'Sending action...';
                    actionStatus.classList.remove('is-error');
                    try {
                        const response = await fetch('../api/synth_npc_manager.php', {
                            method: 'POST',
                            headers: {'Content-Type': 'application/json'},
                            body: JSON.stringify({operation:'action', action:action, id:targetId})
                        });
                        const payload = await response.json();
                        if (!response.ok || !payload || !payload.success) {
                            throw new Error((payload && payload.error) || ('HTTP ' + response.status));
                        }
                        actionStatus.textContent = (payload.data && payload.data.message) || 'Action sent.';
                        if (button === teleportButton && payload.data && payload.data.next_action) {
                            const nextAction = payload.data.next_action;
                            const returnName = payload.data.return_location ? String(payload.data.return_location) : '';
                            button.dataset.npcAction = nextAction;
                            button.textContent = nextAction === 'return' ? 'Return NPC' : 'Teleport';
                            teleportTitle.textContent = nextAction === 'return' ? 'Return NPC' : 'Teleport';
                            teleportDescription.textContent = nextAction === 'return'
                                ? 'Send this NPC back to ' + (returnName || 'their previous location') + '.'
                                : "Move this NPC to the player's current position and save their previous location.";
                        }
                    } catch (error) {
                        actionStatus.textContent = 'Action failed: ' + (error.message || error);
                        actionStatus.classList.add('is-error');
                    } finally {
                        button.disabled = targetId <= 0;
                    }
                });
            });
            if (targetId <= 0) actionStatus.textContent = 'Save this NPC before using actions.';

            const storageKey = tablist.dataset.storageKey || 'npc-editor-tab';
            function activate(section){
                if (!panels[section]) section = 'general';
                tablist.querySelectorAll('[data-npc-editor-tab]').forEach(function(button){
                    const active = button.dataset.npcEditorTab === section;
                    button.classList.toggle('is-active', active);
                    button.setAttribute('aria-selected', active ? 'true' : 'false');
                    button.tabIndex = active ? 0 : -1;
                });
                Object.entries(panels).forEach(function(entry){ entry[1].hidden = entry[0] !== section; });
                if (section === 'history' && historyController) historyController.load();
                try { window.localStorage.setItem(storageKey, section); } catch (_e) {}
            }

            tablist.addEventListener('click', function(event){
                const button = event.target.closest('[data-npc-editor-tab]');
                if (button) activate(button.dataset.npcEditorTab);
            });
            tablist.addEventListener('keydown', function(event){
                if (!['ArrowLeft','ArrowRight','Home','End'].includes(event.key)) return;
                const buttons = Array.from(tablist.querySelectorAll('[data-npc-editor-tab]'));
                let next = buttons.indexOf(document.activeElement);
                if (event.key === 'Home') next = 0;
                else if (event.key === 'End') next = buttons.length - 1;
                else next = (next + (event.key === 'ArrowRight' ? 1 : -1) + buttons.length) % buttons.length;
                event.preventDefault();
                buttons[next].focus();
                activate(buttons[next].dataset.npcEditorTab);
            });

            let initial = 'general';
            const resetForModal = <?= isset($_GET['partial']) && $_GET['partial'] === '1' ? 'true' : 'false' ?>;
            if (!resetForModal) {
                try { initial = window.localStorage.getItem(storageKey) || initial; } catch (_e) {}
            }
            activate(initial);
        });
    }

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initNpcEditorTabs);
    window.setTimeout(initNpcEditorTabs, 0);
})();
</script>
<div class="form-grid"><div class="form-item span-2"><label for="npc_name">NPC Name</label><input type="text" id="npc_name" name="npc_name" placeholder="e.g. Diamond City Guard" value="<?= htmlspecialchars($editItem["npc_name"] ?? "") ?>"><small class="hint">The character's name. Must match their Fallout in-game name!</small></div><div class="form-item"><label for="profile_id">Profile</label><select id="profile_id" name="profile_id"><option value="">Use Default NPC Profile</option><?php foreach (($profileRows ?? []) as $pr): $pid=(string)($pr['id']??''); $lbl=$pr['label']??('Profile #'.$pid); $sel = ((string)($editItem['profile_id'] ?? '') === $pid) ? ' selected' : ((empty($editItem) && $firstProfileId === $pid) ? ' selected' : ''); ?><option value="<?= htmlspecialchars($pid) ?>"<?= $sel ?>><?= htmlspecialchars($lbl) ?></option><?php endforeach; ?></select><small class="hint">Select which profile the NPC uses.</small></div><div class="form-item"><label for="lock_profile" class="label-with-toggle">Lock This NPC
 <input type="hidden" name="lock_profile" value="0"><input type="checkbox" id="lock_profile" name="lock_profile" value="1" <?= !empty($editItem["lock_profile"]) ? "checked" : "" ?>></label><small class="hint">Prevents dynamic systems from modifying this NPC's profile.</small></div><div class="form-item" style='<?= (isset($_GET['partial']) && $_GET['partial']=='1')?"display:none":"" ?>'><label for="npc_favorite" class="label-with-toggle">Favorite
 <input type="checkbox" id="npc_favorite" name="npc_favorite" value="1" <?= !empty($editItem["npc_favorite"]) ? "checked" : "" ?>></label><small class="hint">Pin this NPC for quick access.</small></div><div class="form-item"><label for="gender">Gender</label><input type="text" id="gender" name="gender" placeholder="female, male" value="<?= htmlspecialchars($editItem["gender"] ?? "") ?>"><small class="hint">Used for prompts.</small></div><div class="form-item"><label for="race">Race</label><input type="text" id="race" name="race" placeholder="human, ghoul, super mutant" value="<?= htmlspecialchars($editItem["race"] ?? "") ?>"><small class="hint">Lore-accurate race label used in prompts.</small></div><div class="form-item"><label for="base">Base</label><input type="text" id="base" name="base" placeholder="Bandit Reaver" value="<?= htmlspecialchars($editItem["base"] ?? "") ?>"><small class="hint">Optional: base form identifier or template this NPC derives from.</small></div><div class="form-item"><label for="refid">Ref ID</label><input type="text" id="refid" name="refid" placeholder="Game reference ID (000A2C94)" value="<?= htmlspecialchars($editItem["refid"] ?? "") ?>"><small class="hint">Fallout reference ID for in-game linkage.</small></div><div class="form-item"><label for="worldknowledge_tags">Knowledge Tags</label><input type="text" id="worldknowledge_tags" name="worldknowledge_tags" placeholder="Comma-separated knowledge tags" value="<?= htmlspecialchars($editItem["worldknowledge_tags"] ?? "") ?>"><small class="hint">Used by knowledge systems for lookup restrictions.</small></div><div class="form-item"><label for="voiceid">Voice ID</label><input type="text" id="voiceid" name="voiceid" placeholder="Optional TTS voice id" value="<?= htmlspecialchars($editItem["voiceid"] ?? "") ?>"><small class="hint">Voice ID for TTS.</small></div><?php
 // Check profile-level settings for these features
 $profileDynEnabled = false;
 $profileMtmEnabled = false;
 $profileAutoDiaryEnabled = false;
 $profileAutoDiaryWaitEnabled = false;
 $currentProfileId = (string)(is_array($editItem) ? ($editItem['profile_id'] ?? '') : '');
 if ($currentProfileId !== '') {
 foreach (($profileConnRows ?? []) as $prow) {
 if ((string)($prow['id'] ?? '') === $currentProfileId) {
 $pmeta = [];
 try {
 if (!empty($prow['metadata'])) {
 $tmp = json_decode((string)$prow['metadata'], true);
 if (is_array($tmp)) $pmeta = $tmp;
 }
 } catch (Throwable $e) {}
 $dynVal = isset($pmeta['DYNAMIC_PROFILE_ENABLED']) ? $pmeta['DYNAMIC_PROFILE_ENABLED'] : null;
 $mtmVal = isset($pmeta['MIDDLE_TERM_MEMORY_ENABLED']) ? $pmeta['MIDDLE_TERM_MEMORY_ENABLED'] : null;
 $adVal = isset($pmeta['AUTO_DIARY_ENABLED']) ? $pmeta['AUTO_DIARY_ENABLED'] : null;
 $adWaitVal = isset($pmeta['AUTO_DIARY_WAIT_ENABLED']) ? $pmeta['AUTO_DIARY_WAIT_ENABLED'] : null;
 $profileDynEnabled = ($dynVal === '1' || $dynVal === 1 || $dynVal === true);
 $profileMtmEnabled = ($mtmVal === '1' || $mtmVal === 1 || $mtmVal === true);
 $profileAutoDiaryEnabled = ($adVal === '1' || $adVal === 1 || $adVal === true);
 $profileAutoDiaryWaitEnabled = ($adWaitVal === '1' || $adWaitVal === 1 || $adWaitVal === true);
 break;
 }
 }
 }

 // Dynamic Profile: check NPC override or fall back to profile default
 $dynChecked = $profileDynEnabled;
 $dynFromProfile = false;
 if (is_array($editItem) && isset($editItem['dynamic_profile']) && $editItem['dynamic_profile'] !== null && $editItem['dynamic_profile'] !== '') {
 // NPC has explicit value (override)
 $dynChecked = !empty($editItem['dynamic_profile']);
 } else {
 // No NPC override, inherit from profile
 $dynFromProfile = true;
 }

 // Middle Term Memory: check extended_data override or fall back to profile default
 $mtmChecked = $profileMtmEnabled;
 $mtmFromProfile = false;
 try {
 $hasNpcOverride = false;
 if (is_array($editItem) && !empty($editItem['extended_data'])) {
 $tmpEd = json_decode((string)$editItem['extended_data'], true);
 if (is_array($tmpEd) && array_key_exists('middle_term_enabled', $tmpEd) && $tmpEd['middle_term_enabled'] !== null && $tmpEd['middle_term_enabled'] !== '') {
 $mtmChecked = !empty($tmpEd['middle_term_enabled']);
 $hasNpcOverride = true;
 }
 }
 if (!$hasNpcOverride) {
 $mtmFromProfile = true;
 }
 } catch (Throwable $e) { }

 // Individual Memory Bank: NPC-only (no profile inheritance)
 $imbChecked = false;
 try {
 if (is_array($editItem) && !empty($editItem['extended_data'])) {
 $tmpEd = json_decode((string)$editItem['extended_data'], true);
 if (is_array($tmpEd) && array_key_exists('individual_memory_enabled', $tmpEd) && $tmpEd['individual_memory_enabled'] !== null && $tmpEd['individual_memory_enabled'] !== '') {
 $imbChecked = !empty($tmpEd['individual_memory_enabled']);
 }
 }
 } catch (Throwable $e) { }

 // Auto Diary: check extended_data override or fall back to profile default
 $adChecked = $profileAutoDiaryEnabled;
 $adFromProfile = false;
 try {
 $hasNpcOverride = false;
 if (is_array($editItem) && !empty($editItem['extended_data'])) {
 $tmpEd = json_decode((string)$editItem['extended_data'], true);
 if (is_array($tmpEd) && array_key_exists('auto_diary_enabled', $tmpEd) && $tmpEd['auto_diary_enabled'] !== null && $tmpEd['auto_diary_enabled'] !== '') {
 $adChecked = !empty($tmpEd['auto_diary_enabled']);
 $hasNpcOverride = true;
 }
 }
 if (!$hasNpcOverride) {
 $adFromProfile = true;
 }
 } catch (Throwable $e) { }

 // Auto Diary Wait: check extended_data override or fall back to profile default
 $adWaitChecked = $profileAutoDiaryWaitEnabled;
 $adWaitFromProfile = false;
 try {
 $hasNpcOverride = false;
 if (is_array($editItem) && !empty($editItem['extended_data'])) {
 $tmpEd = json_decode((string)$editItem['extended_data'], true);
 if (is_array($tmpEd) && array_key_exists('auto_diary_wait_enabled', $tmpEd) && $tmpEd['auto_diary_wait_enabled'] !== null && $tmpEd['auto_diary_wait_enabled'] !== '') {
 $adWaitChecked = !empty($tmpEd['auto_diary_wait_enabled']);
 $hasNpcOverride = true;
 }
 }
 if (!$hasNpcOverride) {
 $adWaitFromProfile = true;
 }
 } catch (Throwable $e) { }

 // Read profile-level settings for the toggles
 $profileSalEnabled = false;
 if ($currentProfileId !== '') {
 foreach (($profileConnRows ?? []) as $prow) {
 if ((string)($prow['id'] ?? '') === $currentProfileId) {
 $pmeta = [];
 try {
 if (!empty($prow['metadata'])) {
 $tmp = json_decode((string)$prow['metadata'], true);
 if (is_array($tmp)) $pmeta = $tmp;
 }
 } catch (Throwable $e) {}
 $salVal = isset($pmeta['SALUTATION_AFTER_A_WHILE']) ? $pmeta['SALUTATION_AFTER_A_WHILE'] : null;
 $profileSalEnabled = ($salVal === '1' || $salVal === 1 || $salVal === true);
 break;
 }
 }
 }

 // Auto Greeting: check extended_data override or fall back to profile default
 $salChecked = $profileSalEnabled;
 $salFromProfile = false;
 try {
 $hasNpcOverride = false;
 if (is_array($editItem) && !empty($editItem['extended_data'])) {
 $tmpEd = json_decode((string)$editItem['extended_data'], true);
 if (is_array($tmpEd) && array_key_exists('salutation_after_a_while', $tmpEd) && $tmpEd['salutation_after_a_while'] !== null && $tmpEd['salutation_after_a_while'] !== '') {
 $salChecked = !empty($tmpEd['salutation_after_a_while']);
 $hasNpcOverride = true;
 }
 }
 if (!$hasNpcOverride) {
 $salFromProfile = true;
 }
 } catch (Throwable $e) { }
 ?><div class="form-item"><label for="dynamic_profile" class="label-with-toggle">Dynamic Profile
 <input type="hidden" name="dynamic_profile" value="0"><input type="checkbox" id="dynamic_profile" name="dynamic_profile" value="1" <?= $dynChecked ? "checked" : "" ?> data-profile-default="<?= $profileDynEnabled ? '1' : '0' ?>"></label><small class="hint">Allow systems to evolve the profile based on gameplay events.<?= $dynFromProfile ? ' <strong style="color:var(--synth-accent);">(Inherited from profile)</strong>' : '' ?></small></div><div class="form-item"><label for="middle_term_enabled" class="label-with-toggle">Middle Term Memory
 <input type="checkbox" id="middle_term_enabled" name="middle_term_enabled" value="1" <?= $mtmChecked ? "checked" : "" ?> data-profile-default="<?= $profileMtmEnabled ? '1' : '0' ?>"></label><small class="hint">Saves a list of recent events after every 10 memory summaries. Will be used for NPC context.<?= $mtmFromProfile ? ' <strong style="color:var(--synth-accent);">(Inherited from profile)</strong>' : '' ?></small></div><div class="form-item"><label for="individual_memory_enabled" class="label-with-toggle">Individual Memory Bank
 <input type="checkbox" id="individual_memory_enabled" name="individual_memory_enabled" value="1" <?= $imbChecked ? "checked" : "" ?> data-profile-default="0"></label><small class="hint">When enabled, this NPC will build and recall memories from their own scoped memory bank instead of global memory summaries.</small></div><div class="form-item"><label for="auto_diary_enabled" class="label-with-toggle">Auto Diary
 <input type="checkbox" id="auto_diary_enabled" name="auto_diary_enabled" value="1" <?= $adChecked ? "checked" : "" ?> data-profile-default="<?= $profileAutoDiaryEnabled ? '1' : '0' ?>"></label><small class="hint">Automatically generate diary entries for this NPC when they are nearby during sleep/wait events.<?= $adFromProfile ? ' <strong style="color:var(--synth-accent);">(Inherited from profile)</strong>' : '' ?></small></div><div class="form-item"><label for="auto_diary_wait_enabled" class="label-with-toggle">Auto Diary Wait
 <input type="checkbox" id="auto_diary_wait_enabled" name="auto_diary_wait_enabled" value="1" <?= $adWaitChecked ? "checked" : "" ?> data-profile-default="<?= $profileAutoDiaryWaitEnabled ? '1' : '0' ?>"></label><small class="hint">When Auto Diary is enabled, this controls whether diary entries are created during wait events. If disabled, auto diary will only trigger on sleep events.<?= $adWaitFromProfile ? ' <strong style="color:var(--synth-accent);">(Inherited from profile)</strong>' : '' ?></small></div><?php if (!empty($editItem['id'])): ?><div class="form-item span-2" id="wait-diary-consent" data-npc-id="<?= intval($editItem['id']) ?>"><label>Diary consent</label><div class="wait-consent-row" data-scope="party_wait"><label class="label-with-toggle">After waiting <input type="checkbox" class="wait-consent-toggle" aria-label="Consent to automatic diaries after waiting" disabled></label><small class="hint wait-consent-preview">Loading...</small></div><div class="wait-consent-row" data-scope="nearby_sleep"><label class="label-with-toggle">After sleeping <input type="checkbox" class="wait-consent-toggle" aria-label="Consent to automatic diaries after sleeping" disabled></label><small class="hint wait-consent-preview">Loading...</small></div><small class="hint">Automatic diaries are written only with your consent for the connector shown, and only while the switches above allow them. Changing this NPC's name or profile, the profile's diary connector or that connector withdraws it. Saved at once; not part of Save.</small></div><script>
(function () {
 const box = document.getElementById('wait-diary-consent');
 if (!box) {
 return;
 }
 const url = <?= json_encode($webRoot . '/api/index.php/v1/diary/wait-consent', JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
 const npcId = Number(box.dataset.npcId);
 async function call(path, body) {
 try {
 const response = await fetch(url + path, {method: 'POST', credentials: 'same-origin', cache: 'no-store',
 headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-Synth-Request': 'wait-consent'},
 body: JSON.stringify(body)});
 return await response.json();
 } catch (error) {
 return null;
 }
 }
 function show(row, answer) {
 const toggle = row.querySelector('.wait-consent-toggle');
 const preview = row.querySelector('.wait-consent-preview');
 if (!answer || !answer.ok) {
 preview.textContent = (answer && answer.error) ? answer.error : 'Consent status unavailable.';
 toggle.disabled = true;
 return;
 }
 row.dataset.fingerprint = answer.consent_fingerprint || '';
 toggle.checked = answer.granted === true;
 toggle.disabled = !answer.connector;
 if (!answer.connector) {
 preview.textContent = 'No diary connector on this NPC\'s profile.';
 return;
 }
 const c = answer.connector;
 preview.textContent = 'Sends to ' + (c.label || ('connector ' + c.id)) + ' (' + [c.driver, c.model, c.host].filter(Boolean).join(', ')
 + '). Fingerprint ' + String(answer.consent_fingerprint).slice(0, 12) + '...' + (answer.granted ? (answer.granted_via === 'upgrade' ? ' Kept on by the upgrade.' : ' Granted.') : ' Not granted.');
 }
 box.querySelectorAll('.wait-consent-row').forEach(function (row) {
 const scope = row.dataset.scope;
 call('', {npc_id: npcId, scope: scope}).then(function (answer) { show(row, answer); });
 row.querySelector('.wait-consent-toggle').addEventListener('change', function (event) {
 const body = {npc_id: npcId, scope: scope};
 if (event.target.checked) {
 body.consent = true;
 body.consent_fingerprint = row.dataset.fingerprint;
 }
 event.target.disabled = true;
 call(event.target.checked ? '/grant' : '/revoke', body).then(function (answer) {
 if (answer && answer.ok) {
 show(row, answer);
 return;
 }
 call('', {npc_id: npcId, scope: scope}).then(function (fresh) {
 show(row, fresh);
 row.querySelector('.wait-consent-preview').textContent = ((answer && answer.error) ? answer.error + ' ' : '') + row.querySelector('.wait-consent-preview').textContent;
 });
 });
 });
 });
})();
</script><?php endif; ?><div class="form-item"><label for="salutation_after_a_while" class="label-with-toggle">Auto Greeting
<input type="checkbox" id="salutation_after_a_while" name="salutation_after_a_while" value="1" <?= $salChecked ? "checked" : "" ?> data-profile-default="<?= $profileSalEnabled ? '1' : '0' ?>"></label><small class="hint">NPC will automatically greet you after you have been away for a while.</small></div><div class="form-item span-2"><label for="prompt_head">Prompt Head Override</label><textarea id="prompt_head" name="prompt_head" placeholder="High-level system instructions injected before the core."><?= htmlspecialchars($editItem["prompt_head"] ?? "") ?></textarea><small class="hint">System preamble inserted before other sections. Do not worry if it is empty, as will pull from global settings prompt head.</small></div><div class="form-item span-2"><label for="core">Short description</label><textarea id="core" name="core" placeholder="Unchanging rules, boundaries, and core identity."><?= htmlspecialchars($editItem["core"] ?? "") ?></textarea><small class="hint">Core NPC description. 1-2 sentences describing the character.</small></div><div class="form-item span-2"><label for="npc_static_bio">Background</label><textarea id="npc_static_bio" name="npc_static_bio" placeholder="Fixed background, history, and facts."><?= htmlspecialchars($editItem["npc_static_bio"] ?? "") ?></textarea><small class="hint">Historical facts and background information.</small></div><div class="form-item span-2"><label for="appearance">Appearance</label><textarea id="appearance" name="appearance" placeholder="Physical appearance."><?= htmlspecialchars($editItem["appearance"] ?? "") ?></textarea><small class="hint">Physical appearance. Keep it limited to character cosmetics, not equipment.</small></div><div class="dynamic-profile-section span-2"><div class="form-item"><label for="personality">Personality</label><textarea id="personality" name="personality" placeholder="Personality traits and speaking characteristics."><?= htmlspecialchars($editItem["personality"] ?? "") ?></textarea><small class="hint">Traits and quirks that guide tone and behavior.</small></div><div class="form-item"><label for="occupation">Occupation</label><textarea id="occupation" name="occupation" placeholder="Role, job, affiliations."><?= htmlspecialchars($editItem["occupation"] ?? "") ?></textarea><small class="hint">Primary role or job. Include relevant guilds or factions.</small></div><div class="form-item"><label for="skills">Expertise</label><textarea id="skills" name="skills" placeholder="Strengths, abilities, and specialties."><?= htmlspecialchars($editItem["skills"] ?? "") ?></textarea><small class="hint">Included in Background. Live SPECIAL values come from the current game snapshot.</small></div><div class="form-item"><label for="speechstyle">Speech Style</label><textarea id="speechstyle" name="speechstyle" placeholder="Dialect, cadence, verbal tics."><?= htmlspecialchars($editItem["speechstyle"] ?? "") ?></textarea><small class="hint">How the NPC speaks their dialogue.</small></div><div class="form-item"><label for="goals">Goals</label><textarea id="goals" name="goals" placeholder="Short and long-term objectives."><?= htmlspecialchars($editItem["goals"] ?? "") ?></textarea><small class="hint">Motivations and goals for the NPC.</small></div><div class="form-item span-2"><label for="emote_moods">Emote Moods Override</label><textarea id="emote_moods" name="emote_moods" placeholder="Allowed mood/emote set (comma-separated)."><?= htmlspecialchars($editItem["emote_moods"] ?? "") ?></textarea><small class="hint">Whitelist of mood/emote cues the NPC may use (e.g., calm, angry, playful). <strong>Overrides</strong> the global EMOTEMOODS setting. Leave empty to use global default.</small></div><?php
 include($enginePath . "managers" . DIRECTORY_SEPARATOR . "Relationships" . DIRECTORY_SEPARATOR . "Legacy" . DIRECTORY_SEPARATOR . "relationship_editor.php");
 $mtmLatest = '';
 try {
 if (!empty($editItem['extended_data'])){
 $ed = json_decode((string)$editItem['extended_data'], true);
 if (is_array($ed) && !empty($ed['middle_term_memory']) && is_array($ed['middle_term_memory'])){
 $arr = array_values($ed['middle_term_memory']);
 if (!empty($arr)) { $mtmLatest = (string)end($arr); }
 }
 }
 } catch (Throwable $e) { $mtmLatest = ''; }
 ?><div class="form-item span-2"><label for="middle_term_latest">Recent Middle Term Memory</label><textarea id="middle_term_latest" name="middle_term_latest" placeholder="No middle term memory yet."><?= htmlspecialchars($mtmLatest) ?></textarea><small class="hint">Manual edits save to the latest middle-term memory entry. Future auto-generated summaries continue appending after your edit.</small></div><?php
 // REINSERT Skills, Equipment, Stats, Inventory sections here (below Middle Term Memory)
 // Read metadata once
 $metaRaw = '';
 $metaObj = [];
 try {
 if (is_array($editItem ?? null) && !empty($editItem['metadata'])) {
 $metaRaw = (string)$editItem['metadata'];
 if ($metaRaw !== '') { $metaObj = json_decode($metaRaw, true) ?: []; }
 }
 } catch (Throwable $e) { $metaObj = []; }
 $formatMetadataDisplay = function ($value) {
 if ($value === null || is_array($value) || is_object($value)) {
 return '&mdash;';
 }

 $trimmed = trim((string)$value);
 if ($trimmed === '') {
 return '&mdash;';
 }

 if (is_numeric($trimmed)) {
 $number = (float)$trimmed;
 if (abs($number - round($number)) < 0.001) {
 return (string)intval(round($number));
 }
 return htmlspecialchars(rtrim(rtrim(number_format($number, 2, '.', ''), '0'), '.'), ENT_QUOTES, 'UTF-8');
 }

 return htmlspecialchars($trimmed, ENT_QUOTES, 'UTF-8');
 };
 $metadataFirstValue = function (array $source, array $keys) {
 foreach ($keys as $key) {
 if (!array_key_exists($key, $source)) {
 continue;
 }
 $value = $source[$key];
 if (!is_array($value) && !is_object($value) && trim((string)$value) !== '') {
 return $value;
 }
 }
 return null;
 };
 // Fallout 4 skills
 $metadataSkills = (isset($metaObj['skills']) && is_array($metaObj['skills'])) ? $metaObj['skills'] : [];
 $falloutSkillFields = [
 ['label' => 'Barter', 'keys' => ['barter']],
 ['label' => 'Energy Weapons', 'keys' => ['energy_weapons', 'energyWeapons']],
 ['label' => 'Explosives', 'keys' => ['explosives']],
 ['label' => 'Guns', 'keys' => ['guns']],
 ['label' => 'Lockpick', 'keys' => ['lockpick', 'lockpicking']],
 ['label' => 'Medicine', 'keys' => ['medicine']],
 ['label' => 'Melee Weapons', 'keys' => ['melee_weapons', 'meleeWeapons']],
 ['label' => 'Repair', 'keys' => ['repair']],
 ['label' => 'Science', 'keys' => ['science']],
 ['label' => 'Sneak', 'keys' => ['sneak']],
 ['label' => 'Speech', 'keys' => ['speech']],
 ['label' => 'Survival', 'keys' => ['survival']],
 ['label' => 'Unarmed', 'keys' => ['unarmed']],
 ];
 $metadataEquipment = (isset($metaObj['equipment']) && is_array($metaObj['equipment'])) ? $metaObj['equipment'] : [];
 $falloutEquipmentSlots = [
 ['label' => 'Face', 'keys' => ['face', 'head', 'helmet']],
 ['label' => 'Head', 'keys' => ['hair', 'head']],
 ['label' => 'Body', 'keys' => ['body', 'upper_body', 'armor']],
 ['label' => 'Left Hand', 'keys' => ['left_hand']],
 ['label' => 'Right Hand', 'keys' => ['right_hand']],
 ['label' => 'Weapon', 'keys' => ['weapon']],
 ['label' => 'Upper Body Add-on', 'keys' => ['upper_body_addon']],
 ['label' => 'Lower Body Add-on', 'keys' => ['lower_body_addon']],
 ];
 $metadataStats = (isset($metaObj['stats']) && is_array($metaObj['stats'])) ? $metaObj['stats'] : [];
 $levelValue = $metadataFirstValue($metadataStats, ['level']);
 $healthValue = $metadataFirstValue($metadataStats, ['health']);
 $healthMaxValue = $metadataFirstValue($metadataStats, ['health_max']);
 $actionPointsValue = $metadataFirstValue($metadataStats, ['action_points']);
 $actionPointsMaxValue = $metadataFirstValue($metadataStats, ['action_points_max']);
 $scaleValue = $metadataFirstValue($metadataStats, ['scale']);
 $xpValue = $metadataFirstValue($metadataStats, ['xp']);
 $karmaValue = $metadataFirstValue($metadataStats, ['karma']);
 $formatMetadataMeter = function ($current, $max) use ($formatMetadataDisplay) {
 if ($current === null && $max === null) {
 return '&mdash;';
 }

 $currentFloat = is_numeric($current) ? (float)$current : 0.0;
 $maxFloat = is_numeric($max) ? (float)$max : 0.0;
 $value = $formatMetadataDisplay($currentFloat) . ' / ' . $formatMetadataDisplay($maxFloat);
 if ($maxFloat > 0) {
 $value .= ' <span style="color:#999;">(' . intval(round(($currentFloat / $maxFloat) * 100)) . '%)</span>';
 }
 return $value;
 };
 ?><div class="form-item span-2"><details class="metadata-skills-view" style="border:1px solid #4a4a4a; border-radius:8px; padding:8px; background:#262626;"><summary style="cursor:pointer; font-weight:700; color:var(--synth-accent);">Legacy skill metadata</summary><small class="hint">Archived metadata. Dialogue uses the current actor snapshot.</small><div style="margin-top:8px; color:#cfd9ea;"><?php if (!empty($metadataSkills)): ?><div style="display:grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap:6px 12px;"><?php foreach ($falloutSkillFields as $skillField): $sVal = $metadataFirstValue($metadataSkills, $skillField['keys']); ?><div style="display:flex; gap:8px; align-items:center;"><div style="color:var(--synth-accent); min-width:140px;"><?= htmlspecialchars($skillField['label'], ENT_QUOTES, 'UTF-8') ?></div><div style="border:1px solid #4a4a4a; border-radius:6px; padding:4px 8px; min-width:40px;"><?= $formatMetadataDisplay($sVal) ?></div></div><?php endforeach; ?></div><?php else: ?><div style="color:#9fb1c9;">No in-game skills found in metadata.</div><?php endif; ?></div></details></div><div class="form-item span-2"><details class="metadata-equipment-view" style="border:1px solid #4a4a4a; border-radius:8px; padding:8px; background:#262626;"><summary style="cursor:pointer; font-weight:700; color:var(--synth-accent);">Current Equipment</summary><small class="hint">Equipment NPC had when first added to AI system.</small><div style="margin-top:8px; color:#cfd9ea;"><?php if (!empty($metadataEquipment)): ?><div style="display:grid; grid-template-columns: 160px 1fr; gap:8px;"><?php foreach ($falloutEquipmentSlots as $slotInfo):
 $itemValue = $metadataFirstValue($metadataEquipment, $slotInfo['keys']);
 $baseIdKeys = [];
 foreach ($slotInfo['keys'] as $equipmentKey) {
 $baseIdKeys[] = $equipmentKey . '_baseid';
 }
 $baseIdValue = $metadataFirstValue($metadataEquipment, $baseIdKeys);
 $display = ($itemValue !== null) ? $formatMetadataDisplay($itemValue) : '<span style="color:#666">None</span>';
 if ($itemValue !== null && $baseIdValue !== null) {
 $display .= ' <span style="color:#777; font-family:monospace; font-size:11px;">' . $formatMetadataDisplay($baseIdValue) . '</span>';
 }
 ?><div style="color:var(--synth-accent); font-weight:600;"><?= htmlspecialchars($slotInfo['label'], ENT_QUOTES, 'UTF-8') ?></div><div style="border:1px solid #4a4a4a; border-radius:6px; padding:4px 8px;"><?= $display ?></div><?php endforeach; ?></div><?php else: ?><div style="color:#9fb1c9;">No equipment data found in metadata.</div><?php endif; ?></div></details></div><div class="form-item span-2"><details class="metadata-stats-view" style="border:1px solid #4a4a4a; border-radius:8px; padding:8px; background:#262626;"><summary style="cursor:pointer; font-weight:700; color:var(--synth-accent);">Character Stats</summary><small class="hint">NPC stats when first added to AI system.</small><div style="margin-top:8px; color:#cfd9ea;"><?php if (!empty($metadataStats)): ?><div style="display:grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap:12px 24px;"><div style="display:flex; gap:8px; align-items:center;"><div style="color:var(--synth-accent); min-width:100px; font-weight:700;">Level</div><div style="border:1px solid #4a4a4a; border-radius:6px; padding:6px 12px; font-weight:700; background:#1a1a1a; font-size:16px;"><?= $formatMetadataDisplay($levelValue) ?></div></div><div style="display:flex; gap:8px; align-items:center;"><div style="color:var(--synth-accent); min-width:100px; font-weight:700;">Scale</div><div style="border:1px solid #4a4a4a; border-radius:6px; padding:6px 12px; font-weight:700; background:#1a1a1a; font-size:16px;"><?php
 $scale = is_numeric($scaleValue) ? floatval($scaleValue) : null;
 if ($scale !== null) {
 echo number_format($scale, 2);
 require_once(__DIR__ . "/../../lib/data_functions.php");
 $heightDesc = getHeightDescription($scale);
 if (!empty($heightDesc)) {
 echo ' <span style="color:#999; font-size:12px; font-weight:400;">(' . htmlspecialchars($heightDesc, ENT_QUOTES, 'UTF-8') . ')</span>';
 }
 } else {
 echo '&mdash;';
 }
 ?></div></div><div style="display:flex; gap:8px; align-items:center;"><div style="color:#e74c3c; min-width:100px;">Health</div><div style="border:1px solid #4a4a4a; border-radius:6px; padding:6px 12px; background:#1a1a1a; flex:1;"><?= $formatMetadataMeter($healthValue, $healthMaxValue) ?></div></div><div style="display:flex; gap:8px; align-items:center;"><div style="color:#3498db; min-width:100px;">Action Points</div><div style="border:1px solid #4a4a4a; border-radius:6px; padding:6px 12px; background:#1a1a1a; flex:1;"><?= $formatMetadataMeter($actionPointsValue, $actionPointsMaxValue) ?></div></div><div style="display:flex; gap:8px; align-items:center;"><div style="color:#2ecc71; min-width:100px;">XP</div><div style="border:1px solid #4a4a4a; border-radius:6px; padding:6px 12px; background:#1a1a1a; flex:1;"><?= $formatMetadataDisplay($xpValue) ?></div></div><div style="display:flex; gap:8px; align-items:center;"><div style="color:#f1c40f; min-width:100px;">Karma</div><div style="border:1px solid #4a4a4a; border-radius:6px; padding:6px 12px; background:#1a1a1a; flex:1;"><?= $formatMetadataDisplay($karmaValue) ?></div></div></div><?php else: ?><div style="color:#9fb1c9;">No stats data found in metadata.</div><?php endif; ?></div></details></div><?php
 // Inventory
 $metadataInventory = (isset($metaObj['inventory']) && is_array($metaObj['inventory'])) ? $metaObj['inventory'] : [];
 $inventoryUpdated = isset($metaObj['inventory_updated']) ? $metaObj['inventory_updated'] : null;
 ?><div class="form-item span-2"><details class="metadata-inventory-view" style="border:1px solid #4a4a4a; border-radius:8px; padding:8px; background:#262626;"><summary style="cursor:pointer; font-weight:700; color:var(--synth-accent);">
 Inventory
 <?php if ($inventoryUpdated): ?><span style="color:#999; font-weight:400; font-size:12px;">
 Last updated: <?= date('Y-m-d H:i:s', $inventoryUpdated) ?></span><?php endif; ?></summary><small class="hint">NPC inventory updated in real-time as items are added/removed.</small><div style="margin-top:8px; color:#cfd9ea;"><?php if (!empty($metadataInventory)): ?><div style="max-height:400px; overflow-y:auto;"><table style="width:100%; border-collapse:collapse;"><thead><tr style="border-bottom:2px solid #4a4a4a; color:var(--synth-accent);"><th style="text-align:left; padding:8px;">Item</th><th style="text-align:center; padding:8px; width:80px;">Type</th><th style="text-align:center; padding:8px; width:90px;">Equipped</th><th style="text-align:right; padding:8px; width:100px;">Condition</th><th style="text-align:right; padding:8px; width:120px;">Base ID</th><th style="text-align:right; padding:8px; width:100px;">Count</th></tr></thead><tbody><?php
 usort($metadataInventory, function($a, $b){ return strcmp($a['name']??'', $b['name']??''); });
 foreach ($metadataInventory as $item):
 $itemName = isset($item['name']) ? htmlspecialchars($item['name']) : 'Unknown';
 $itemCount = isset($item['count']) ? intval($item['count']) : 0;
 $itemType = isset($item['type']) ? intval($item['type']) : null;
 $itemEquipped = !empty($item['equipped']);
 $itemCondition = isset($item['condition']) ? floatval($item['condition']) : null;
 $itemBaseId = isset($item['baseid']) ? htmlspecialchars((string)$item['baseid'], ENT_QUOTES, 'UTF-8') : '&mdash;';
 ?><tr style="border-bottom:1px solid #3a3a3a;"><td style="padding:6px 8px; color:#cfd9ea;"><?= $itemName ?></td><td style="padding:6px 8px; text-align:center; color:#9fb1c9;"><?= $itemType !== null ? $itemType : '&mdash;' ?></td><td style="padding:6px 8px; text-align:center; color:<?= $itemEquipped ? 'var(--synth-accent)' : '#777' ?>;"><?= $itemEquipped ? 'Yes' : 'No' ?></td><td style="padding:6px 8px; text-align:right; color:#9fb1c9;"><?= $itemCondition !== null ? number_format($itemCondition, 1) : '&mdash;' ?></td><td style="padding:6px 8px; text-align:right; color:#9fb1c9; font-family:monospace; font-size:11px;"><?= $itemBaseId ?></td><td style="padding:6px 8px; text-align:right; color:#9fb1c9; font-weight:600;"><?= $itemCount ?></td></tr><?php endforeach; ?></tbody></table><div style="margin-top:12px; padding:8px; background:#1a1a1a; border-radius:6px; border:1px solid #4a4a4a;"><strong style="color:var(--synth-accent);">Total Items:</strong><span style="color:#cfd9ea;"><?= count($metadataInventory) ?> unique items</span></div></div><?php else: ?><div style="color:#9fb1c9;">No inventory data found in metadata.</div><?php endif; ?></div></details></div><div class="form-item span-2"><details class="npc-metadata-collapse" id="npc_metadata_collapse"><summary>Metadata (JSON)</summary><div class="npc-metadata-collapse-body"><textarea name="metadata" style="display:none"><?= htmlspecialchars($editItem["metadata"] ?? "") ?></textarea><small class="hint">General NPC metadata used by systems.</small><div id="metadata"></div></div></details></div><div class="form-item span-2"><label for="extended_data">Setting Overrides</label><small class="hint">Global &rarr; Profile &rarr; NPC. Overrides here apply to this NPC only; Clear inherits again. Main dialogue pipeline only; native <code>/talk</code> ignores them. Inherited values reflect the saved profile, NPC metadata and the Emote Moods and Prompt Head fields.</small><?php
 // Configure override editor for NPC mode
 $reservedKeys = [
  'middle_term_enabled', 'individual_memory_enabled', 'auto_diary_enabled',
  'auto_diary_wait_enabled', 'synth_core_migrated', 'salutation_after_a_while',
  'relationships', 'relationships_locked', 'relationships_analyzed',
  'relationships_model', 'relationships_last_eval', 'relationships_inferred'
 ];
 $extendedDataRaw = isset($editItem["extended_data"]) ? $editItem["extended_data"] : '{}';
 $extendedDataObj = json_decode($extendedDataRaw, true) ?: [];
 $npcOverrideCatalog = synthGetOverrideableGeneralSettingsCatalog();
 $currentOverrides = [];
 $systemFields = [];
 foreach ($extendedDataObj as $key => $value) {
 if (in_array($key, $reservedKeys, true)) {
 $systemFields[$key] = $value;
 } else {
 $currentOverrides[$key] = $value;
 }
 }
 // The runtime assigns the default NPC profile to an NPC saved without one; an unsaved NPC or a missing
 // profile has no known profile layer, so the preview does not claim a source below the NPC's own data.
 $npcSavedProfile = null;
 $npcSavedProfileId = intval(is_array($editItem) ? ($editItem['profile_id'] ?? 0) : 0);
 if (is_array($editItem) && $npcSavedProfileId <= 0) {
 $npcSavedProfileId = intval(is_array($defaultProfileRow ?? null) ? ($defaultProfileRow['id'] ?? 0) : 0);
 }
 foreach ((array)($profileRows ?? []) as $profileRow) {
 if ($npcSavedProfileId > 0 && intval($profileRow['id'] ?? 0) === $npcSavedProfileId) {
 $npcSavedProfile = $profileRow;
 break;
 }
 }
 $npcInherited = synthDescribeInheritedSettings($npcOverrideCatalog, $npcSavedProfile, is_array($editItem) ? $editItem : null);
 if ($npcSavedProfile === null) {
 foreach ($npcInherited as $inheritedKey => $inheritedInfo) {
 if (in_array($inheritedInfo['scope'], ['profile', 'global', 'config'], true)) {
 $npcInherited[$inheritedKey] = ['scope' => 'unknown', 'source' => is_array($editItem) ? 'Profile not found' : 'Profile not saved yet', 'value' => null];
 }
 }
 }
 $overrideEditorConfig = [
 'mode' => 'npc',
 'fieldName' => 'extended_data',
 'settingsCatalog' => $npcOverrideCatalog,
 'inherited' => $npcInherited,
 'reservedKeys' => $reservedKeys,
 'currentData' => $currentOverrides,
 'systemFields' => $systemFields,
 ];
 include(__DIR__."/tmpl/override_editor.php");
 ?><textarea name="extended_data" style="display:none"><?= htmlspecialchars($editItem["extended_data"] ?? "") ?></textarea></div></div><?php if (isset($_GET['partial']) && $_GET['partial']=='1') { ?><button type="button" id="npc_modal_save" class="btn-save" style="display:none"><?= $editItem ? "Update" : "Create" ?></button><script>
 (function(){
 const save = document.getElementById('npc_modal_save');
 if (!save) return;
 save.addEventListener('click', async function(){
 let form = save.closest('form');

 // Sync extended data overrides from visual UI
 try {
 if (typeof window.syncExtendedDataOverrides === 'function') {
 window.syncExtendedDataOverrides();
 }
 } catch(_e) { console.error('Failed to sync extended data overrides:', _e); }

 // Sync feature checkboxes into extended_data (only save if differs from profile default)
 try {
 const mtm = form.querySelector('#middle_term_enabled');
 const imb = form.querySelector('#individual_memory_enabled');
 const ad = form.querySelector('#auto_diary_enabled');
 const adWait = form.querySelector('#auto_diary_wait_enabled');
 const sal = form.querySelector('#salutation_after_a_while');
 const dyn = form.querySelector('#dynamic_profile');
 if (form.extended_data){
 let obj = {};
 try { obj = JSON.parse(String(form.extended_data.value||'')||'{}')||{}; } catch(_e){ obj = {}; }

 // MTM: only save if differs from profile default
 if (mtm) {
 const profileDefault = mtm.getAttribute('data-profile-default') === '1';
 if (mtm.checked !== profileDefault) {
 obj.middle_term_enabled = mtm.checked ? 1 : 0;
 } else {
 delete obj.middle_term_enabled; // Remove to inherit from profile
 }
 }

 // Individual memory bank is NPC-only (no profile inheritance)
 if (imb) {
 if (imb.checked) {
 obj.individual_memory_enabled = 1;
 } else {
 delete obj.individual_memory_enabled;
 }
 }

 // Auto Diary: only save if differs from profile default
 if (ad) {
 const profileDefault = ad.getAttribute('data-profile-default') === '1';
 if (ad.checked !== profileDefault) {
 obj.auto_diary_enabled = ad.checked ? 1 : 0;
 } else {
 delete obj.auto_diary_enabled; // Remove to inherit from profile
 }
 }

 // Auto Diary Wait: only save if differs from profile default
 if (adWait) {
 const profileDefault = adWait.getAttribute('data-profile-default') === '1';
 if (adWait.checked !== profileDefault) {
 obj.auto_diary_wait_enabled = adWait.checked ? 1 : 0;
 } else {
 delete obj.auto_diary_wait_enabled; // Remove to inherit from profile
 }
 }

 // Auto Greeting: only save if differs from profile default
 if (sal) {
 const profileDefault = sal.getAttribute('data-profile-default') === '1';
 if (sal.checked !== profileDefault) {
 obj.salutation_after_a_while = sal.checked ? true : false;
 } else {
 delete obj.salutation_after_a_while; // Remove to inherit from profile
 }
 }

 form.extended_data.value = JSON.stringify(obj);
 }

 // Dynamic Profile: handled separately in form POST
 if (dyn) {
 const profileDefault = dyn.getAttribute('data-profile-default') === '1';
 const dynHidden = form.querySelector('input[type="hidden"][name="dynamic_profile"]');
 if (dyn.checked !== profileDefault) {
 // Override: set explicit value
 if (dynHidden) dynHidden.value = dyn.checked ? '1' : '0';
 dyn.value = dyn.checked ? '1' : '0';
 } else {
 // Inherit: send empty/null to clear override
 if (dynHidden) dynHidden.value = '';
 dyn.value = '';
 }
 }
 } catch(_e){ console.error('Failed to sync feature toggles:', _e); }

 // Sync edited middle_term_latest back into extended_data JSON
 /*
 try {
 const mtmLatest = form.querySelector('#middle_term_latest');
 if (mtmLatest && form.extended_data){
 let obj = {};
 try { obj = JSON.parse(String(form.extended_data.value||'')||'{}')||{}; } catch(_e){ obj = {}; }
 const editedVal = String(mtmLatest.value||'').trim();
 if (editedVal !== '') {
 if (!Array.isArray(obj.middle_term_memory)) {
 obj.middle_term_memory = [];
 }
 if (obj.middle_term_memory.length > 0) {
 obj.middle_term_memory[obj.middle_term_memory.length - 1] = editedVal;
 } else {
 obj.middle_term_memory.push(editedVal);
 }
 }
 form.extended_data.value = JSON.stringify(obj);

 }
 } catch(_e){ console.error('Failed to sync middle term memory:', _e); }
 */
 if (form.metadata!=undefined && typeof jsonEditor !== 'undefined' && jsonEditor && typeof jsonEditor.get === 'function') {
 const content = jsonEditor.get()

 try {
 form.metadata.value=JSON.stringify(content.json, null, 0)
 console.log("JSON editor values copied to form:",content.json)
 } catch (idontcare) {}

 // allow empty metadata without confirmation
 }

 const fd = new FormData(form);
 const individualMemoryInput = form.querySelector('#individual_memory_enabled');
 if (individualMemoryInput) {
 fd.set('individual_memory_enabled', individualMemoryInput.checked ? '1' : '0');
 }
 fd.append('inline_update_npc','1');
 if (!fd.has('id') && <?= json_encode(!empty($editItem['id'])) ?>){ fd.append('id', <?= json_encode($editItem['id'] ?? '') ?>); }
 const res = await fetch('npc_master.php', { method:'POST', body: fd });
 let json={}; try{ json=await res.json(); } catch(_e){}
 if (json && json.ok){
 const payload = {};
 form.querySelectorAll('input,textarea,select').forEach(el=>{ const n=el.name; if (!n) return; if (el.type==='checkbox'){ payload[n]=el.checked?1:0; } else { payload[n]=el.value; } });
 // Ensure header tags input is captured
 try { const ti = document.getElementById('modal_tags_input'); if (ti) payload['tags'] = ti.value; } catch(_){ }
 const newId = json.id || payload.id || <?= json_encode($editItem['id'] ?? '') ?>;
 payload.id = newId;
 window.parent.postMessage({ type:'npc_saved', id: newId, data: payload }, '*');
 } else {
 alert('Save failed: '+((json && json.error) ? json.error : res.status));
 }
 });
 })();
 </script><script>
 (function(){
 const favBtn = document.getElementById('modal_fav_btn');
 const favValue = document.getElementById('modal_favorite_value');
 const idVal = <?= json_encode($editItem['id'] ?? '') ?>;
 function setToggle(btn, input, active){
 if (btn) {
 btn.classList.toggle('active', active);
 btn.textContent = active ? '\u2605' : '\u2606';
 }
 if (input) {
 input.value = active ? '1' : '0';
 }
 }
 if (favBtn){
 favBtn.addEventListener('click', async function(e){
 e.preventDefault();
 if (!idVal) {
 setToggle(favBtn, favValue, !(favValue && favValue.value === '1'));
 return;
 }
 try{
 const fd = new FormData(); fd.append('toggle_favorite','1'); fd.append('id', idVal);
 const res = await fetch('npc_master.php', { method:'POST', body: fd });
 let json={}; try{ json=await res.json(); }catch(_e){}
 if (json && json.ok){ const active = Number(json.favorite||0)===1; setToggle(favBtn, favValue, active); }
 }catch(_e){}
 });
 }
 })();
 </script><?php } else { ?><button type="submit" name="<?= $editItem ? "update" : "create" ?>" class="btn-save"><?= $editItem ? "Update" : "Create" ?></button><?php } ?><script>
 (function(){
 const promptHeadsByProfile = <?= json_encode($profilePromptHeadsById, JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) ?>;
 const globalPromptHead = <?= json_encode($globalPromptHead, JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) ?>;
 const textarea = document.getElementById('prompt_head');
 const profileSelect = document.getElementById('profile_id');
 const label = document.querySelector('label[for="prompt_head"]');
 if (!textarea || !label) return;

 const row = document.createElement('div');
 row.className = 'prompt-head-label-row';
 label.parentNode.insertBefore(row, label);
 row.appendChild(label);

 const button = document.createElement('button');
 button.type = 'button';
 button.id = 'copy_current_prompt_head';
 button.className = 'prompt-head-copy-btn';
 button.title = 'Copy the Prompt Head inherited from the selected profile or Global Settings into this override';
 button.textContent = 'Copy Current';
 row.appendChild(button);

 const hint = textarea.parentNode.querySelector('.hint');
 if (hint) hint.textContent = 'System preamble inserted before other sections. Leave empty to inherit it from the selected profile or Global Settings.';

 button.addEventListener('click', function(){
 const profileId = profileSelect ? String(profileSelect.value || '') : '';
 const inheritedPromptHead = Object.prototype.hasOwnProperty.call(promptHeadsByProfile, profileId)
  ? String(promptHeadsByProfile[profileId] || '')
  : String(globalPromptHead || '');
 textarea.value = inheritedPromptHead;
 textarea.dispatchEvent(new Event('input', { bubbles: true }));
 button.textContent = 'Copied';
 window.setTimeout(function(){ button.textContent = 'Copy Current'; }, 1200);
 });
 })();
 </script></form><?php if (isset($_GET['partial']) && $_GET['partial']=='1') { ?><?php include(__DIR__."/tmpl/metadata_json_editor.php"); ?></div><?php exit; } ?></div><style>
.npc-grid { display:grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap:14px; }
@media (max-width: 1400px){ .npc-grid { grid-template-columns: repeat(3, minmax(0, 1fr)); } }
@media (max-width: 1100px){ .npc-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
@media (max-width: 720px){ .npc-grid { grid-template-columns: 1fr; } }
.npc-card {
 background: linear-gradient(180deg, rgba(42, 42, 42, 0.95), rgba(34, 34, 34, 0.98));
 border: 1px solid #3a3a3a;
 border-radius: 10px;
 padding: 16px;
 min-width: 0;
 display: flex;
 flex-direction: column;
 gap: 10px;
 box-shadow: 0 2px 8px rgba(0, 0, 0, 0.15),
 inset 0 1px rgba(255, 255, 255, 0.03);
 transition: all 0.2s ease;
 cursor: pointer;
}
.npc-card:hover {
 transform: translateY(-2px);
 background: linear-gradient(180deg, rgba(48, 48, 48, 0.95), rgba(40, 40, 40, 0.98));
 border-color: #4a4a4a;
 box-shadow: 0 4px 12px rgba(0, 0, 0, 0.25),
 inset 0 1px rgba(255, 255, 255, 0.05);
}
.npc-title { font-weight:800; color:#e9efff; font-size:18px; text-align:center; letter-spacing:0.3px; display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:8px; }
.npc-title-left { flex:1 1 auto; min-width:0; overflow-wrap:anywhere; text-align:left; }
.npc-title-actions { display:flex; flex-wrap:wrap; align-items:center; justify-content:flex-end; gap:6px; flex:0 1 auto; min-width:0; max-width:100%; }
.npc-gender-icon { margin-left:6px; opacity:0.9; }
.npc-gender-icon.gender-female { color:#ff72d2; }
.npc-gender-icon.gender-male { color:#72a0ff; }
.npc-gender-icon.gender-nb { color:#ffd166; }
.npc-dyn-icon { margin-left:6px; color:#65d46e; opacity:0.95; }
.npc-mtm-icon { margin-left:6px; color:#9fb1ff; opacity:0.95; }
.npc-imb-icon { margin-left:6px; color:#7ec8ff; opacity:0.95; }
.npc-ad-icon { margin-left:6px; color:#f4d03f; opacity:0.95; }
.npc-sal-icon { margin-left:6px; color:var(--synth-accent); opacity:0.95; }
.npc-divider { height:1px; background: linear-gradient(90deg, transparent, rgba(var(--synth-accent-rgb), 0.3) 50%, transparent); margin:6px 0 10px; }
.npc-fields { display:flex; flex-direction:column; gap:8px; flex:1 1 auto; min-width:0; }
.npc-line { color:#e0e0e0; font-size:13px; line-height:1.35; overflow-wrap:anywhere; }
.npc-muted { color:var(--synth-accent); }
.npc-actions { display:flex; gap:8px; margin-top:6px; justify-content:center; }
.npc-actions .btn { padding:6px 10px; border-radius:6px; border:1px solid #4a4a4a; background:#2a2a2a; color:#e9efff; text-decoration:none; cursor:pointer; }
.npc-actions .btn:hover { background:#3a3a3a; }
.npc-actions .btn-danger { background:#5a2a2a; border-color:#7a3a3a; }
.npc-actions .btn-danger:hover { background:#6a2a2a; }
.npc-title-actions a { text-decoration:none; border:none; }
.npc-title-actions a:hover { text-decoration:none; }
.btn-toggle { background:transparent; border:none; padding:6px; color:#e9efff; font-size:22px; line-height:1; text-decoration:none; transition: color .15s ease, text-shadow .15s ease; }
/* Navbar-like glow for lock on cards */
.btn-toggle[data-lock-id]:hover,
.btn-toggle[data-lock-id]:focus-visible,
.btn-toggle[data-pick-picture-id]:hover,
.btn-toggle[data-pick-picture-id]:focus-visible { color: var(--synth-accent); background:transparent; text-decoration:none; text-shadow: 0 0 6px rgba(var(--synth-accent-rgb), 0.6), 0 0 12px rgba(var(--synth-accent-rgb), 0.35); }
.btn-toggle[data-favorite-id]:hover,
.btn-toggle[data-favorite-id]:focus-visible { color:#ffd700; text-shadow: 0 0 8px rgba(255, 215, 0, 0.7), 0 0 14px rgba(255, 215, 0, 0.45); }
.btn-toggle.active { color: var(--synth-accent); font-weight:700; text-decoration:none; }
.btn-toggle.active[data-favorite-id] { color:#ffd700; }
.btn-trash { background:transparent; border:none; padding:6px; color:#e9efff; font-size:20px; line-height:1; text-decoration:none; transition: color .15s ease, text-shadow .15s ease; }
.btn-trash:hover, .btn-trash:focus-visible { color:#ff6b6b; text-shadow: 0 0 6px rgba(255, 107, 107, 0.7), 0 0 12px rgba(255, 107, 107, 0.45); }
.btn-toggle[data-lock-id] {
 display:inline-flex;
 align-items:center;
 justify-content:center;
 min-width:28px;
 min-height:28px;
}
.npc-tags-label { font-size:11px; color:#9fb1c9; margin-right:4px; }
.npc-tags-top { font-size:11px; color:#9fb1c9; border:1px solid #4a4a4a; border-radius:999px; padding:2px 6px; min-width:0; max-width:min(220px, 100%); white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
.npc-row { display:flex; flex-wrap:wrap; gap:10px; align-items:flex-start; min-width:0; }
.npc-right { margin-left:auto; flex:0 0 auto; }
.npc-race-art { width:200px; height:200px; max-width:200px; max-height:200px; object-fit:cover; display:block; }
@media (max-width: 1100px){ .npc-race-art { width:160px; height:160px; } }
@media (max-width: 900px){ .npc-race-art { width:140px; height:140px; } }
@media (max-width: 720px){ .npc-right { display:none; } }
/* Dynamic profile grouping */
.dynamic-profile-section {
 border:1px solid #3a3a3a;
 border-radius:8px;
 padding:12px;
 margin:10px 0;
 background: linear-gradient(135deg, rgba(26, 26, 26, 0.8), rgba(32, 32, 32, 0.6));
 box-shadow: 0 2px 4px rgba(0, 0, 0, 0.15);
}
.dynamic-profile-section .section-title {
 font-weight:700;
 color:var(--synth-accent);
 margin-bottom:8px;
 font-size: 1.05em;
 text-shadow: 1px 1px 2px rgba(0, 0, 0, 0.5);
}
.dynamic-profile-section > .form-item { margin-bottom:10px; }
</style><style>
/* Modal styling aligned with WorldKnowledge edit modal */
.modal-backdrop { display:none; position:fixed; inset:0; background:rgba(0,0,0,0.75); z-index:10000; align-items:center; justify-content:center; overflow-y:auto; padding:20px 0; }
.modal-container {
 position:relative;
 top:auto;
 left:auto;
 transform:none;
 max-width:1200px;
 width:95%;
 background: linear-gradient(180deg, rgba(42, 42, 42, 0.98), rgba(34, 34, 34, 0.98));
 border: 1px solid #3a3a3a;
 border-radius: 12px;
 box-shadow: 0 8px 32px rgba(0, 0, 0, 0.4);
}
.modal-header {
 display:flex;
 justify-content:space-between;
 align-items:center;
 padding:16px 18px;
 border-bottom: 1px solid var(--synth-accent-line);
 background: rgba(42, 42, 42, 0.95);
 position:sticky;
 top:0;
 z-index:2;
 border-radius: 12px 12px 0 0;
}
.modal-title {
 margin:0;
 font-weight:700;
 color: var(--synth-accent);
 font-family: 'Gothic821', serif;
 word-spacing: 6px;
 font-size: 1.4em;
 text-shadow: 1px 1px 2px rgba(0, 0, 0, 0.5);
}
.modal-body {
 max-height:calc(85vh - 100px);
 background: rgba(34, 34, 34, 0.95);
}
.npc-modal-frame-wrap{position:relative;min-height:260px}
.npc-modal-load-status{position:absolute;inset:0;z-index:3;display:none;align-items:center;justify-content:center;padding:24px;background:#222;color:#e9efff;text-align:center}
.npc-modal-load-status.is-visible{display:flex}
.npc-modal-load-status strong{display:block;margin-bottom:8px;color:var(--synth-accent);font-size:18px}
.npc-modal-load-status p{margin:0;color:#cfd9ea;line-height:1.45}
.npc-modal-load-status button{margin-top:14px}
.modal-close {
 background:#3a3a3a;
 color:#fff;
 border:1px solid #4a4a4a;
 border-radius:6px;
 padding:6px 12px;
 cursor:pointer;
 transition: all 0.2s ease;
}
.modal-close:hover {
 background:#4a4a4a;
 border-color:#5a5a5a;
}
.modal-actions { display:flex; gap:10px; align-items:center; flex-wrap:wrap; }
.modal-actions .btn-save {
 background: linear-gradient(135deg, #176529, #125121);
 color:#fff;
 border:1px solid rgba(72,187,120,0.3);
 border-radius:6px;
 padding:10px 16px;
 cursor:pointer;
 font-weight:700;
 font-size:13px;
 transition:all 0.2s ease;
 box-shadow: 0 2px 4px rgba(0, 0, 0, 0.2);
}
.modal-actions .btn-save:hover {
 background: linear-gradient(135deg, #125121, #0d3d19);
 border-color:rgba(72,187,120,0.5);
 transform: translateY(-1px);
 box-shadow: 0 4px 8px rgba(0, 0, 0, 0.3);
}
.modal-actions .btn-cancel {
 background:#3a3a3a;
 color:#e9efff;
 border:1px solid #4a4a4a;
 border-radius:6px;
 padding:10px 16px;
 cursor:pointer;
 font-weight:600;
 font-size:13px;
 transition:all 0.2s ease;
}
.modal-actions .btn-cancel:hover {
 background:#4a4a4a;
 border-color:#5a5a5a;
 color:var(--synth-accent);
 transform: translateY(-1px);
}
.modal-actions #npc_modal_regen {
 background:rgba(var(--synth-accent-rgb), 0.15);
 border-color:var(--synth-accent);
 color:var(--synth-accent);
}
.modal-actions #npc_modal_regen:hover {
 background:rgba(var(--synth-accent-rgb), 0.3);
 border-color:var(--synth-accent);
 transform: translateY(-1px);
}
.modal-actions #npc_modal_close {
 background: linear-gradient(135deg, #5a2a2a, #4a1a1a);
 border-color:#7a3a3a;
 color:#fff;
}
.modal-actions #npc_modal_close:hover {
 background: linear-gradient(135deg, #6a3a3a, #5a2a2a);
 transform: translateY(-1px);
}
.modal-save {
 background: var(--synth-accent);
 color:#111;
 border:1px solid var(--synth-accent);
 border-radius:6px;
 padding:8px 14px;
 cursor:pointer;
 font-weight:700;
 transition: all 0.2s ease;
}
.modal-save:hover {
 background: var(--synth-accent-dark);
 transform: translateY(-1px);
 box-shadow: 0 4px 8px rgba(var(--synth-accent-rgb), 0.3);
}
/* Styled tabs to match button aesthetics */
#npc_modal_tabs .pf-tab {
 padding:8px 14px;
 border-radius:6px;
 border:1px solid #3a3a3a;
 background: rgba(42, 42, 42, 0.8);
 color:#e9efff;
 cursor:pointer;
 font-weight:700;
 transition: all 0.2s ease;
}
#npc_modal_tabs .pf-tab:hover {
 background: rgba(58, 58, 58, 0.9);
 border-color: #4a4a4a;
}
#npc_modal_tabs .pf-tab.active {
 background: linear-gradient(135deg, var(--synth-accent-line), rgba(var(--synth-accent-rgb), 0.1));
 color: var(--synth-accent);
 border-color: rgba(var(--synth-accent-rgb), 0.5);
 box-shadow: inset 0 -2px 0 var(--synth-accent);
}
</style><?php if ($totalPages >= 1): ?><style>
.pagination { display:flex; gap:8px; align-items:center; justify-content:center; margin:16px 0 0 0; flex-wrap:wrap; }
.pagination:not(.npc-toolbar) a, .pagination:not(.npc-toolbar) span {
 padding:8px 12px;
 border-radius:6px;
 border:1px solid #3a3a3a;
 background: rgba(42, 42, 42, 0.8);
 color:#e9efff;
 text-decoration:none;
 transition: all 0.2s ease;
}
.pagination:not(.npc-toolbar) a:hover {
 background: rgba(58, 58, 58, 0.9);
 border-color: #4a4a4a;
 transform: translateY(-1px);
}
.pagination:not(.npc-toolbar) .active {
 background: linear-gradient(135deg, var(--synth-accent-line), rgba(var(--synth-accent-rgb), 0.1));
 color: var(--synth-accent);
 border-color: rgba(var(--synth-accent-rgb), 0.5);
 font-weight:700;
 box-shadow: inset 0 -2px 0 var(--synth-accent);
}
.pagination:not(.npc-toolbar) .disabled { opacity:0.4; pointer-events:none; }
.pagination button {
 padding:8px 14px;
 border-radius:6px;
 border:1px solid #3a3a3a;
 background: rgba(42, 42, 42, 0.8);
 color:#e9efff;
 cursor:pointer;
 transition: all 0.2s ease;
 font-weight: 600;
}
.pagination button:hover {
 background: rgba(58, 58, 58, 0.9);
 border-color: #4a4a4a;
 transform: translateY(-1px);
}
.filter-inline { display:flex; gap:8px; align-items:center; flex-wrap:wrap; }
.filter-inline input[type="text"] {
 padding:6px 10px;
 border-radius:6px;
 border:1px solid #3a3a3a;
 background: rgba(26, 26, 26, 0.8);
 color:#e9efff;
 height:32px;
 transition: all 0.2s ease;
}
.filter-inline input[type="text"]:focus {
 border-color: rgba(var(--synth-accent-rgb), 0.5);
 outline: none;
 box-shadow: 0 0 0 3px rgba(var(--synth-accent-rgb), 0.1);
}
.filter-inline select {
 padding:6px 10px;
 border-radius:6px;
 border:1px solid #3a3a3a;
 background: rgba(26, 26, 26, 0.8);
 color:#e9efff;
 height:32px;
 transition: all 0.2s ease;
}
.filter-inline select:focus {
 border-color: rgba(var(--synth-accent-rgb), 0.5);
 outline: none;
 box-shadow: 0 0 0 3px rgba(var(--synth-accent-rgb), 0.1);
}
.npc-letter-filter {
 display:flex;
 gap:6px;
 align-items:center;
 justify-content:flex-start;
 flex-wrap:wrap;
 width:100%;
 margin-top:10px;
}
.npc-letter-btn {
 background:#2a2a2a;
 border:1px solid #4a4a4a;
 color:#cfd9ea;
 border-radius:6px;
 padding:6px 10px;
 min-width:34px;
 font-size:12px;
 font-weight:600;
 cursor:pointer;
 transition: background 0.18s ease, border-color 0.18s ease, color 0.18s ease, transform 0.18s ease;
}
.npc-letter-btn:hover {
 background:#333333;
 border-color:#5a5a5a;
 transform: translateY(-1px);
}
.npc-letter-btn.active {
 background:rgba(var(--synth-accent-rgb), 0.16);
 border-color:rgba(var(--synth-accent-rgb), 0.7);
 color:var(--synth-accent);
 box-shadow: inset 0 0 0 1px rgba(var(--synth-accent-rgb), 0.18);
}
.filter-inline .btn {
 padding:8px 14px;
 border-radius:6px;
 border:1px solid #3a3a3a;
 background: rgba(42, 42, 42, 0.8);
 color:#e9efff;
 cursor:pointer;
 transition: all 0.2s ease;
 font-weight: 600;
}
.filter-inline .btn:hover {
 background: rgba(58, 58, 58, 0.9);
 border-color: #4a4a4a;
 transform: translateY(-1px);
}
.pagination.npc-toolbar {
 display:flex;
 flex-direction:column;
 align-items:stretch;
 justify-content:flex-start;
 gap:12px;
 padding:14px;
 margin:16px 0 0 0;
 background: linear-gradient(180deg, rgba(42, 42, 42, 0.95), rgba(34, 34, 34, 0.98));
 border-radius: 10px;
 border: 1px solid #3a3a3a;
 box-shadow: 0 2px 8px rgba(0, 0, 0, 0.15);
}
.pagination.npc-toolbar .npc-toolbar-main,
.pagination.npc-toolbar .npc-toolbar-subrow,
.pagination.npc-toolbar .npc-toolbar-letter-row {
 display:flex;
 align-items:center;
 justify-content:space-between;
 gap:12px;
 flex-wrap:wrap;
}
.pagination.npc-toolbar .npc-toolbar-actions,
.pagination.npc-toolbar .npc-toolbar-tools,
.pagination.npc-toolbar .npc-toolbar-pager {
 display:flex;
 align-items:center;
 gap:8px;
 flex-wrap:wrap;
}
.pagination.npc-toolbar .npc-toolbar-main {
 align-items:flex-start;
 flex-wrap:nowrap;
}
.pagination.npc-toolbar .npc-toolbar-actions {
 flex:1 1 0;
 min-width:0;
 flex-wrap:wrap;
}
.pagination.npc-toolbar .npc-toolbar-tools {
 flex:0 0 auto;
 width:auto;
 min-width:0;
 margin-left:auto;
 flex-direction:row;
 align-items:center;
 justify-content:flex-end;
 flex-wrap:nowrap;
}
.pagination.npc-toolbar .npc-auto-lock-profile {
 display:flex;
 align-items:center;
 gap:8px;
 color:#e9efff;
 font-size:13px;
 font-weight:600;
 cursor:pointer;
}
.pagination.npc-toolbar .npc-auto-lock-profile input {
 accent-color:var(--synth-accent);
 cursor:pointer;
}
.pagination.npc-toolbar .npc-toolbar-pager {
 flex:1 1 auto;
}
.pagination.npc-toolbar .npc-toolbar-letter-row {
 align-items:flex-end;
}
.pagination.npc-toolbar .npc-toolbar-summary {
 margin-left:auto;
 display:flex;
 align-items:flex-end;
 gap:8px;
 flex-wrap:wrap;
}
.pagination.npc-toolbar .npc-toolbar-btn {
 display:inline-flex;
 align-items:center;
 justify-content:center;
 box-sizing:border-box;
 margin:0;
 padding:8px 14px;
 border-radius:8px;
 border:1px solid rgba(var(--synth-accent-rgb), 0.32);
 font-size:14px;
 font-weight:600;
 line-height:1.2;
 font-family:inherit;
 cursor:pointer;
 transition:background 0.18s ease, border-color 0.18s ease, color 0.18s ease, transform 0.18s ease, box-shadow 0.18s ease;
 white-space:nowrap;
}
.pagination.npc-toolbar .npc-toolbar-btn:hover {
 transform:translateY(-1px);
}
.pagination.npc-toolbar .npc-toolbar-btn-uniform {
 display:inline-flex;
 align-items:center;
 justify-content:center;
 flex:0 0 228px;
 width:228px;
 min-width:228px;
 max-width:228px;
 box-sizing:border-box;
 margin:0;
 padding:8px 14px;
 text-align:center;
}
.pagination.npc-toolbar .npc-toolbar-btn-action {
 background:rgba(42, 42, 42, 0.8);
 border-color:rgba(var(--synth-accent-rgb), 0.48);
 color:#ffffff;
 box-shadow:0 4px 10px rgba(0, 0, 0, 0.18);
}
.pagination.npc-toolbar .npc-toolbar-btn-action:hover {
 background:rgba(54, 54, 54, 0.92);
 border-color:rgba(var(--synth-accent-rgb), 0.72);
 color:#ffffff;
}
.pagination.npc-toolbar .npc-toolbar-btn-danger {
 background: linear-gradient(135deg, rgba(150, 36, 36, 0.96), rgba(110, 22, 22, 0.96));
 border-color: rgba(255, 115, 115, 0.45);
 color: #fff1f1;
 box-shadow: 0 4px 10px rgba(126, 24, 24, 0.22);
}
.pagination.npc-toolbar .npc-toolbar-btn-danger:hover {
 background: linear-gradient(135deg, rgba(168, 42, 42, 1), rgba(126, 26, 26, 1));
 border-color: rgba(255, 145, 145, 0.6);
}
.pagination.npc-toolbar .npc-filter-dropdown {
 position:relative;
 flex:0 0 228px;
 width:228px;
}
.pagination.npc-toolbar .npc-toolbar-filter-btn {
 width:100%;
}
.pagination.npc-toolbar .npc-filter-menu {
 position:absolute;
 left:0;
 top:calc(100% + 6px);
 min-width:220px;
 display:none;
 background:#2a2a2a;
 border:1px solid #4a4a4a;
 border-radius:8px;
 padding:8px;
 box-shadow:0 6px 18px rgba(0,0,0,0.35);
 z-index:15;
}
.pagination.npc-toolbar .npc-filter-menu label {
 display:flex;
 align-items:center;
 gap:8px;
 margin:4px 0;
 color:#e9efff;
 font-size:13px;
}
.pagination.npc-toolbar .npc-toolbar-tools input[type="text"] {
 flex:0 0 220px;
 width:220px;
 min-width:0;
 max-width:220px;
}
.pagination.npc-toolbar .npc-toolbar-tools select {
 flex:0 0 180px;
 width:180px;
 min-width:0;
 max-width:180px;
}
.pagination.npc-toolbar .npc-page-link {
 display:inline-flex;
 align-items:center;
 justify-content:center;
 box-sizing:border-box;
 margin:0;
 font-family:inherit;
 appearance:none;
 cursor:pointer;
}
.pagination.npc-toolbar .npc-page-link.disabled,
.pagination.npc-toolbar .npc-page-link:disabled {
 opacity:0.4;
 pointer-events:none;
 transform:none;
}
.pagination.npc-toolbar .npc-page-indicator {
 color:var(--synth-accent);
 font-weight:700;
 padding:0 4px;
}
.pagination.npc-toolbar .npc-total-pill {
 display:flex;
 align-items:center;
 gap:10px;
 padding:8px 12px;
 border-radius:8px;
 border:1px solid #3a3a3a;
 background:rgba(26, 26, 26, 0.78);
 box-shadow: inset 0 0 0 1px rgba(255,255,255,0.02);
}
.pagination.npc-toolbar .npc-toolbar-letter-row .npc-letter-filter {
 flex:1 1 auto;
 width:auto;
 margin:0;
}
.pagination.npc-toolbar .npc-total-pill-icon {
 font-size:15px;
 opacity:0.9;
}
.pagination.npc-toolbar .npc-total-pill-value {
 color:#e9efff;
 font-weight:700;
 font-size:22px;
 line-height:1;
}
@media (max-width: 1200px) {
 .pagination.npc-toolbar .npc-toolbar-actions {
 min-width:0;
 flex-wrap:wrap;
 }
 .pagination.npc-toolbar .npc-toolbar-tools {
 justify-content:flex-start;
 }
 .pagination.npc-toolbar .npc-total-pill {
 margin-left:0;
 }
}
@media (max-width: 780px) {
 .pagination.npc-toolbar .npc-toolbar-main {
 flex-wrap:wrap;
 }
 .pagination.npc-toolbar .npc-toolbar-tools,
 .pagination.npc-toolbar .npc-toolbar-actions,
 .pagination.npc-toolbar .npc-toolbar-pager,
 .pagination.npc-toolbar .npc-toolbar-summary,
 .pagination.npc-toolbar .npc-toolbar-letter-row {
 width:100%;
 }
 .pagination.npc-toolbar .npc-toolbar-tools input[type="text"],
 .pagination.npc-toolbar .npc-toolbar-tools select {
 flex:1 1 100%;
 min-width:0;
 }
 .pagination.npc-toolbar .npc-toolbar-subrow {
 align-items:flex-start;
 }
 .pagination.npc-toolbar .npc-toolbar-tools {
 flex:1 1 100%;
 width:100%;
 min-width:0;
 margin-left:0;
 flex-wrap:wrap;
 justify-content:flex-start;
 }
 .pagination.npc-toolbar .npc-toolbar-letter-row {
 align-items:flex-start;
 }
 .pagination.npc-toolbar .npc-toolbar-letter-row .npc-letter-filter {
 width:100%;
 }
 .pagination.npc-toolbar .npc-toolbar-summary {
 margin-left:0;
 align-items:flex-start;
 }
}
</style><?php renderNpcToolbar([
 'top' => true,
 'q' => $q,
 'profileRows' => $profileRows ?? [],
 'profileIdFilter' => $profileIdFilter,
 'page' => $page,
 'totalPages' => $totalPages,
 'totalRows' => $totalRows,
 'nameLetterFilter' => $nameLetterFilter,
 'favOnly' => $favOnly,
 'dynOnly' => $dynOnly,
 'mtmOnly' => $mtmOnly,
 'lockOnly' => $lockOnly,
 'salOnly' => $salOnly,
]); ?><div style="margin:10px 0; padding:10px 14px; background:rgba(var(--synth-accent-rgb), 0.08); border:1px solid rgba(var(--synth-accent-rgb), 0.25); border-radius:8px; font-size:12.5px; color:#cfd9ea; line-height:1.5;"><strong style="color:var(--synth-accent);">History Pullback:</strong>
 Native actor profiles keep their identity and manual configuration across save loads. Generated profile changes are read from the selected save's history.
 Legacy, unbound profiles still use timestamp-based restoration; unlocked legacy profiles created after that timestamp may disappear.
 <br><span style="color:var(--synth-accent);">Lock a legacy profile to protect it from timestamp-based restoration.</span>
 You can view and restore previous profile versions via the <strong>Profile Versions</strong> button in the edit modal.
</div><div class="npc-grid"><?php foreach ($data as $row): ?><?php
 $pid = (string)($row['profile_id'] ?? '');
 $profLabel = $profilesById[$pid] ?? '';
 $worldknowledgeVal = trim((string)($row['worldknowledge_tags'] ?? ''));
 $worldknowledgeDisp = ($worldknowledgeVal === '') ? 'none' : $worldknowledgeVal;
 $tagsVal = trim((string)($row['tags'] ?? ''));
 $tagsDisp = ($tagsVal === '') ? 'none' : $tagsVal;
 $metaTmp = [];
 if (!empty($row['metadata'])) {
 $tmp = json_decode((string)$row['metadata'], true);
 if (is_array($tmp)) { $metaTmp = $tmp; }
 }
 $portraitRel = (string)($metaTmp['portrait'] ?? '');
 $portraitMediaId = (string)($metaTmp['portrait_media_id'] ?? '');
 $extTmp = [];
 if (!empty($row['extended_data'])) {
 $tmp2 = json_decode((string)$row['extended_data'], true);
 if (is_array($tmp2)) { $extTmp = $tmp2; }
 }

 // Check for inherited profile settings
 $profileMeta = isset($profileMetaById[$pid]) ? $profileMetaById[$pid] : ['dyn'=>false,'mtm'=>false,'ad'=>false,'sal'=>false];

 // MTM: check extended_data override, otherwise inherit from profile
 $mtmEnabled = $profileMeta['mtm']; // default to profile
 if (array_key_exists('middle_term_enabled', $extTmp) && $extTmp['middle_term_enabled'] !== null && $extTmp['middle_term_enabled'] !== '') {
 $mtmEnabled = !empty($extTmp['middle_term_enabled']);
 }

 // Individual memory bank is NPC-only (no profile inheritance)
 $imbEnabled = false;
 if (array_key_exists('individual_memory_enabled', $extTmp) && $extTmp['individual_memory_enabled'] !== null && $extTmp['individual_memory_enabled'] !== '') {
 $imbEnabled = !empty($extTmp['individual_memory_enabled']);
 }

 // Auto Diary: check extended_data override, otherwise inherit from profile
 $adEnabled = $profileMeta['ad']; // default to profile
 if (array_key_exists('auto_diary_enabled', $extTmp) && $extTmp['auto_diary_enabled'] !== null && $extTmp['auto_diary_enabled'] !== '') {
 $adEnabled = !empty($extTmp['auto_diary_enabled']);
 }

 // Auto Greeting: check extended_data override, otherwise inherit from profile
 $salEnabled = $profileMeta['sal']; // default to profile
 if (array_key_exists('salutation_after_a_while', $extTmp) && $extTmp['salutation_after_a_while'] !== null && $extTmp['salutation_after_a_while'] !== '') {
 $salEnabled = !empty($extTmp['salutation_after_a_while']);
 }

  $raceIcon = race_icon_web_path($row['race'] ?? '', $webRoot,$row['refid'] ?? '', $row['md5'] ?? '', $row['npc_name'] ?? '', $portraitRel, $row['gender'] ?? '', $portraitMediaId);
 ?><div class="npc-card" id="npc_card_<?= htmlspecialchars($row["id"]) ?>" data-id="<?= htmlspecialchars($row["id"]) ?>"><div class="npc-title"><div class="npc-title-left"><?php
 $levelDisp2 = '';
 if (isset($metaTmp['stats']) && is_array($metaTmp['stats']) && isset($metaTmp['stats']['level'])) {
 $levelDisp2 = ' ('.intval($metaTmp['stats']['level']).')';
 }
 ?><span class="npc-name"><?= htmlspecialchars(($row["npc_name"] ?? '').$levelDisp2) ?></span><?php if (!empty($row['actor_identity_id'])): ?><small class="npc-muted" tabindex="0" title="<?= htmlspecialchars($nativeIdentityLabels[intval($row['actor_identity_id'])] ?? '', ENT_QUOTES, 'UTF-8') ?>" aria-label="<?= htmlspecialchars('Actor identity: '.($nativeIdentityLabels[intval($row['actor_identity_id'])] ?? ''), ENT_QUOTES, 'UTF-8') ?>"> · Actor #<?= intval($row['actor_identity_id']) ?></small><?php endif; ?><?php $gch = gender_icon_char($row['gender'] ?? ''); $gcl = gender_icon_class($row['gender'] ?? ''); if ($gch!==''): ?><span class="npc-gender-icon <?= htmlspecialchars($gcl) ?>" title="<?= htmlspecialchars($row['gender'] ?? '') ?>"><?= $gch ?></span><?php endif; ?><?php if (!empty($row['dynamic_profile'])): ?><span class="npc-dyn-icon" title="Dynamic profile enabled">&#x267B;&#xFE0F;</span><?php endif; ?><?php if (!empty($mtmEnabled)): ?><span class="npc-mtm-icon" title="Middle-term memory enabled">&#x1F4C3;</span><?php endif; ?><?php if (!empty($imbEnabled)): ?><span class="npc-imb-icon" title="Individual memory bank enabled">&#x1F9E0;</span><?php endif; ?><?php if (!empty($adEnabled)): ?><span class="npc-ad-icon" title="Auto diary enabled">&#x1F4D9;</span><?php endif; ?><?php if (!empty($salEnabled)): ?><span class="npc-sal-icon" title="Auto Greeting enabled">&#x1F44B;</span><?php endif; ?></div><div class="npc-title-actions"><?php if ($tagsDisp !== ''): ?><span class="npc-tags-label">Tags:</span><span class="npc-tags-top" title="Use Search to filter by these tags: <?= htmlspecialchars($tagsDisp) ?>"><?= htmlspecialchars($tagsDisp) ?></span><?php endif; ?><a class="btn btn-toggle <?= !empty($row["npc_favorite"]) ? "active" : "" ?>" href="#" data-favorite-id="<?= $row["id"] ?>" title="Toggle favorite"><?php echo !empty($row["npc_favorite"]) ? "&#x2605;" : "&#x2606;"; ?></a><a class="btn btn-toggle" href="#" data-pick-picture-id="<?= $row["id"] ?>" title="Set picture">&#x1F5BC;&#xFE0F;</a><a class="btn btn-toggle <?= !empty($row["lock_profile"]) ? "active" : "" ?>" href="#" data-lock-id="<?= $row["id"] ?>" title="Toggle lock - Locked profiles are protected from history pullback when loading saves"><?php echo !empty($row["lock_profile"]) ? "&#x1F512;" : "&#x1F513;"; ?></a><a class="btn btn-trash<?= !empty($row['lock_profile']) ? ' disabled' : '' ?>" href="#" onclick="<?= !empty($row['lock_profile']) ? 'alert(\'This NPC is locked and cannot be deleted.\'); return false;' : "if (confirm('Delete this NPC?')) synthManagementPost('npc_master.php', {delete: " . intval($row['id']) . "}); return false;" ?>" title="<?= !empty($row['lock_profile']) ? 'Locked - cannot delete' : 'Delete' ?>">&#x274C;</a></div></div><div class="npc-divider"></div><div class="npc-row"><div class="npc-fields"><?php $saveLabel=$nativeSaveLabels[intval($row['actor_identity_id'] ?? 0)] ?? null; if ($saveLabel): ?><div class="npc-line"><span class="npc-muted">Save:</span><span class="npc-save<?= $saveLabel['scope']==='latest' ? ' npc-save-latest' : '' ?>" title="<?= htmlspecialchars($saveLabel['detail'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($saveLabel['label'], ENT_QUOTES, 'UTF-8') ?></span></div><?php endif; ?><div class="npc-line"><span class="npc-muted">Gender:</span><span class="npc-gender"><?= htmlspecialchars($row["gender"] ?? "") ?></span></div><div class="npc-line"><span class="npc-muted">Race:</span><span class="npc-race"><?= htmlspecialchars($row["race"] ?? "") ?></span></div><div class="npc-line"><span class="npc-muted">Voice:</span><span class="npc-voiceid"><?= htmlspecialchars($row["voiceid"] ?? "") ?></span></div><div class="npc-line"><span class="npc-muted">RefID:</span><span class="npc-refid"><?= htmlspecialchars($row["refid"] ?? "") ?></span></div><div class="npc-line"><span class="npc-muted">Knowledge Tags:</span><span class="npc-worldknowledge"><?= htmlspecialchars($worldknowledgeDisp) ?></span></div><div class="npc-line"><span class="npc-muted">Profile:</span><span class="npc-profile"><?= htmlspecialchars($profLabel) ?></span></div></div><div class="npc-right"><?php if ($raceIcon !== ''): ?><img class="npc-race-art" src="<?= htmlspecialchars($raceIcon) ?>" alt="Race icon" /><?php endif; ?></div><div class="npc-right-warn"><?php
 if ($row["gamets_last_updated"] != $LAST_INFOSAVE_EVENT) {
 echo "<span title='This NPC is out of sync, this means current NPC sheet has been modified after last save. If you edit this NPC, changes will be lost if you reload a previous savegame. '></span>";
 }
 ?></div></div></div><?php endforeach; ?></div><?php endif; ?><div id="npc_modal" class="modal-backdrop"><div class="modal-container"><div class="modal-header"><h2 class="modal-title">Edit NPC</h2><div class="modal-actions"><button id="npc_modal_save_header" class="btn-save">Save</button><button id="npc_modal_export" class="btn-cancel" title="Export NPC biography to JSON file">Export Bio</button><button id="npc_modal_import_to" class="btn-cancel" title="Import biography from another NPC's export file">Import Bio</button><button id="npc_modal_reset" class="btn-cancel" title="Reimport bio template fields">Reset NPC</button><button id="npc_modal_diary" class="btn-cancel">View Diary</button><button id="npc_modal_history" class="btn-cancel">View History</button><button id="npc_modal_regen" class="btn-cancel" title="Will use AI to regenerate this profile. Intended for custom NPCs without biography descriptions.">AI Generate Profile</button><button id="npc_modal_close" class="btn-cancel">Close</button></div></div><div class="modal-body"><div id="npc_modal_tabs" style="display:flex; gap:8px; padding:8px; border-bottom:1px solid #4a4a4a; background:#2a2a2a; position:sticky; top:0; z-index:2;"><button type="button" class="pf-tab active" data-pane="pane_manual"> Manual</button><button type="button" class="pf-tab" data-pane="pane_bio"> NPC Biographies</button></div><div id="pane_manual" class="pf-pane active" style="padding:0;"><iframe id="npc_modal_iframe" src="about:blank" style="width:100%; height:70vh; border:0; background:transparent;"></iframe></div><div id="pane_bio" class="pf-pane" style="display:none; padding:10px;"><div style="display:flex; gap:12px; align-items:flex-start;"><div style="flex: 0 0 340px; max-width:340px; border:1px solid #4a4a4a; border-radius:8px; padding:8px; background:#2a2a2a;"><div style="display:flex; flex-direction:column; gap:6px; align-items:stretch; margin-bottom:8px;"><select id="bio_letter" style="padding:6px 8px; border:1px solid #4a4a4a; border-radius:6px; background:#2a2a2a; color:#e9efff;"><option value="">All</option><option>A</option><option>B</option><option>C</option><option>D</option><option>E</option><option>F</option><option>G</option><option>H</option><option>I</option><option>J</option><option>K</option><option>L</option><option>M</option><option>N</option><option>O</option><option>P</option><option>Q</option><option>R</option><option>S</option><option>T</option><option>U</option><option>V</option><option>W</option><option>X</option><option>Y</option><option>Z</option></select><input id="bio_search_input" type="text" placeholder="Search bio database..." style="padding:6px 8px; border:1px solid #4a4a4a; border-radius:6px; background:#2a2a2a; color:#e9efff;"></div><div id="bio_list" style="height:58vh; overflow:auto; display:flex; flex-direction:column; gap:6px;"></div><div id="bio_pager" style="display:flex; gap:6px; align-items:center; justify-content:center; margin-top:6px;"></div></div><div style="flex: 1 1 auto; min-width:0; border:1px solid #4a4a4a; border-radius:8px; padding:8px; background:#2a2a2a;"><div style="margin-bottom:8px; display:flex; gap:10px; flex-wrap:wrap; align-items:center;"><label class="label-with-toggle"><input id="bio_inc_core" type="checkbox" checked> Core</label><label class="label-with-toggle"><input id="bio_inc_ext" type="checkbox" checked> Extended Profile</label><label class="label-with-toggle"><input id="bio_inc_worldknowledge" type="checkbox" checked> Knowledge Tags</label><label class="label-with-toggle"><input id="bio_inc_vm" type="checkbox" checked> Voice & Meta</label><select id="bio_profile_id" title="Assign Profile" style="margin-left:auto; padding:6px 8px; border:1px solid #4a4a4a; border-radius:6px; background:#2a2a2a; color:#e9efff;"><option value=""> Profile </option><?php foreach (($profileRows ?? []) as $pr): $pid=(string)($pr['id']??''); $lbl=$pr['label']??('Profile #'.$pid); $sel = ($firstProfileId === $pid) ? ' selected' : ''; ?><option value="<?= htmlspecialchars($pid) ?>"<?= $sel ?>><?= htmlspecialchars($lbl) ?></option><?php endforeach; ?></select><button id="bio_use_template" type="button" class="btn-base btn-primary">Use Template</button></div><div id="bio_detail" style="height:58vh; overflow:auto;"><div style="color:#9fb1c9">Select a template on the left</div></div></div></div></div></div></div></div><!-- Gallery picker overlay --><div id="gallery_picker" class="modal-backdrop" style="z-index:10001;"><div class="modal-container" style="max-width:1200px; width:95%;"><div class="modal-header"><h2 class="modal-title">Choose Picture</h2><div class="modal-actions"><button id="gallery_picker_close" class="btn-cancel">Close</button></div></div><div class="modal-body" style="height:80vh;"><iframe id="gallery_picker_iframe" src="about:blank" style="width:100%; height:100%; border:0; background:transparent;"></iframe></div></div></div><!-- NPC History viewer overlay --><div id="history_viewer" class="modal-backdrop" style="z-index:10002;"><div class="modal-container" style="max-width:1100px; width:95%;"><div class="modal-header"><h2 class="modal-title">NPC History</h2><div class="modal-actions"><button id="history_close" class="btn-cancel">Close</button><button id="history_generation" class="btn-cancel" title="Note: Will do a LLM request.">Evolution report (AI request)</button></div></div><div class="modal-body" style="height:75vh; display:flex; gap:10px;"><div id="history_list" style="flex: 0 0 320px; max-width:320px; border-right:1px solid #4a4a4a; overflow:auto; padding:8px;"></div><div id="history_detail" style="flex: 1 1 auto; min-width:0; overflow:auto; padding:8px;"><div style="color:#9fb1c9">Select a snapshot to view details</div></div></div></div></div><script>
(function(){
 const PROFILES_BY_ID = <?= json_encode($profilesById ?? [], JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE) ?>;
 const PROFILE_OPTIONS = <?= json_encode($profileOptions ?? [], JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE) ?>;
 const modal = document.getElementById('npc_modal');
 const iframe = document.getElementById('npc_modal_iframe');
 const manualPane = document.getElementById('pane_manual');
 const loadStatus = document.createElement('div');
 loadStatus.id = 'npc_modal_load_status';
 loadStatus.className = 'npc-modal-load-status';
 loadStatus.setAttribute('role', 'status');
 loadStatus.setAttribute('aria-live', 'polite');
 loadStatus.innerHTML = '<div><strong id="npc_modal_load_title">Loading profile...</strong><p id="npc_modal_load_message">Retrieving the latest NPC data.</p><button id="npc_modal_retry" type="button" class="btn-cancel" style="display:none;">Retry</button></div>';
 if (manualPane) {
 manualPane.classList.add('npc-modal-frame-wrap');
 manualPane.insertBefore(loadStatus, iframe);
 }
 const loadTitle = document.getElementById('npc_modal_load_title');
 const loadMessage = document.getElementById('npc_modal_load_message');
 const retryBtn = document.getElementById('npc_modal_retry');
 let modalUrl = '';
 let expectedNpcId = '';
 let modalRequestId = 0;

 function setModalLoadState(state, message){
 const ready = state === 'ready';
 if (iframe) iframe.style.visibility = ready ? 'visible' : 'hidden';
 loadStatus.classList.toggle('is-visible', !ready);
 if (loadTitle) loadTitle.textContent = state === 'error' ? 'Unable to load NPC profile' : 'Loading profile...';
 if (loadMessage) loadMessage.textContent = message || (state === 'error' ? 'Refresh the NPC list and try again.' : 'Retrieving the latest NPC data.');
 if (retryBtn) retryBtn.style.display = state === 'error' ? '' : 'none';
 document.querySelectorAll('#npc_modal .modal-actions button').forEach(function(button){
 if (button.id !== 'npc_modal_close') button.disabled = !ready;
 });
 }

 function loadModalUrl(){
 if (!modalUrl) return;
 const requestId = ++modalRequestId;
 setModalLoadState('loading');
 const separator = modalUrl.includes('?') ? '&' : '?';
 iframe.src = modalUrl + separator + '_modal_request=' + encodeURIComponent(String(requestId));
 }

 function openModal(url){
 modalUrl = url;
 const match = url.match(/[?&]edit=([^&]+)/);
 expectedNpcId = match ? String(decodeURIComponent(match[1])) : '';
 loadModalUrl();
 modal.style.display = 'flex';
 document.body.style.overflow = 'hidden';
 try {
 // Track current editing id for portrait updates
 (function(){
 try { const m = url.match(/[?&]edit=([^&]+)/); window.CURRENT_NPC_ID = m ? String(decodeURIComponent(m[1])) : ''; } catch(_e){ window.CURRENT_NPC_ID=''; }
 })();
 const tabs = document.getElementById('npc_modal_tabs');
 const bioPane = document.getElementById('pane_bio');
 const manualPane = document.getElementById('pane_manual');
 const exportBtn = document.getElementById('npc_modal_export');
 const importBioBtn = document.getElementById('npc_modal_import_to');

 const isEdit = /[?&]edit=/.test(url);
 if (isEdit){
 if (tabs) tabs.style.display = 'none';
 if (bioPane) { bioPane.style.display = 'none'; bioPane.classList.remove('active'); }
 if (manualPane) { manualPane.style.display = 'block'; manualPane.classList.add('active'); }
 // Show export/import buttons only for existing NPCs
 if (exportBtn) exportBtn.style.display = '';
 if (importBioBtn) importBioBtn.style.display = '';

 } else {
 if (tabs) tabs.style.display = 'flex';
 // Hide export/import buttons for new NPCs
 if (exportBtn) exportBtn.style.display = 'none';
 if (importBioBtn) importBioBtn.style.display = 'none';

 }
 } catch(_e){}


 }
 function closeModal(){
 modalRequestId++;
 modalUrl = '';
 expectedNpcId = '';
 modal.style.display = 'none';
 document.body.style.overflow = 'auto';
 setModalLoadState('ready');
 try { iframe.src='about:blank'; } catch(_){}
 }
 if (retryBtn) retryBtn.addEventListener('click', loadModalUrl);
 const headerSave = document.getElementById('npc_modal_save_header');
 if (headerSave){
 window.NPC_UPDATE_SAVE_STATE = function(){
 try {
 const doc = iframe && iframe.contentDocument;
 const nameEl = doc ? doc.getElementById('npc_name') : null;
 const val = nameEl ? String(nameEl.value||'').trim() : '';
 const disable = (val === '');
 headerSave.disabled = disable;
 if (disable) headerSave.title = 'Enter NPC Name to save'; else headerSave.removeAttribute('title');
 } catch(_e){}
 };
 // Watch for iframe content load and bind input listener
 try {
 iframe.addEventListener('load', function(){
 try {
 if (!modalUrl || iframe.src === 'about:blank') return;
 const doc = iframe && iframe.contentDocument;
 const nameEl = doc ? doc.getElementById('npc_name') : null;
 const loadedMarker = doc ? doc.querySelector('[data-npc-profile-loaded="1"]') : null;
 const loadError = doc ? doc.querySelector('[data-npc-load-error="1"]') : null;
 const loadedNpcId = loadedMarker ? String(loadedMarker.getAttribute('data-npc-id') || '') : '';
 if (loadError || !nameEl || (expectedNpcId && loadedNpcId !== expectedNpcId)) {
 setModalLoadState('error', loadError ? 'This NPC profile no longer exists. Refresh the NPC list and try again.' : 'The server returned incomplete or stale NPC data.');
 return;
 }
 if (nameEl){
 ['input','change','keyup'].forEach(evt=> nameEl.addEventListener(evt, window.NPC_UPDATE_SAVE_STATE));
 }
 setModalLoadState('ready');
 } catch(_e){
 setModalLoadState('error', 'The NPC profile response could not be read.');
 return;
 }
 window.NPC_UPDATE_SAVE_STATE();
 });
 } catch(_e){}
 headerSave.addEventListener('click', function(){
 try {
 // Guard: require NPC name
 window.NPC_UPDATE_SAVE_STATE(); if (headerSave.disabled) { return; }
 const btn = iframe && iframe.contentDocument ? iframe.contentDocument.getElementById('npc_modal_save') : null;
 if (btn){ btn.click(); }
 // else: nothing (no bio import submit anymore)
 } catch(_e){}
 });
 }
 // Reset NPC button wiring (reimport non-empty template fields by current name)
 (function(){
 const resetBtn = document.getElementById('npc_modal_reset');
 if (!resetBtn) return;
 resetBtn.addEventListener('click', async function(e){
 e.preventDefault();
 try {
 const doc = iframe && iframe.contentDocument;
 const nameEl = doc ? doc.getElementById('npc_name') : null;
 const npcName = nameEl ? String(nameEl.value||'').trim() : '';
 if (!npcName){ alert('Enter NPC Name to reset from template.'); return; }
 // Confirm overwrite of fields present in template
 const ok = window.confirm('Reset NPC "'+npcName+'" from bio template?\n\nThis will overwrite only fields present in the template. Other fields will remain unchanged.');
 if (!ok) return;
 const res = await fetch('npc_master.php?bio_detail=1&name='+encodeURIComponent(npcName));
 let j={}; try { j = await res.json(); } catch(_e) { j={ok:false}; }
 if (!j || !j.ok){ alert('No bio template found for "'+npcName+'"'); return; }
 const d = j.data || {};
 function setVal(id, val){ const el = doc ? doc.getElementById(id) : null; if (el) el.value = String(val); }
 function applyIfFilled(id, val){ if (val==null) return; const s=String(val).trim(); if (!s) return; setVal(id, s); }
 function applyRelationshipSeed(val){
 if (val == null || !doc) return;
 const raw = String(val).trim();
 if (!raw || raw.charAt(0) !== '{') return;
 let parsed = null;
 try { parsed = JSON.parse(raw); } catch(_e) { parsed = null; }
 if (!parsed || typeof parsed !== 'object' || Array.isArray(parsed)) return;
 const ext = doc.getElementById('extended_data');
 if (!ext) return;
 let obj = {};
 try { obj = JSON.parse(String(ext.value||'')||'{}')||{}; } catch(_e) { obj = {}; }
 obj.relationships = parsed;
 ext.value = JSON.stringify(obj);
 }
 applyIfFilled('core', d.core);
 applyIfFilled('npc_static_bio', d.npc_static_bio);
 applyIfFilled('personality', d.personality);
 applyIfFilled('appearance', d.appearance);
 applyIfFilled('occupation', d.occupation);
 applyIfFilled('skills', d.skills);
 applyIfFilled('speechstyle', d.speechstyle);
 applyIfFilled('goals', d.goals);
 applyRelationshipSeed(d.relationships);
 applyIfFilled('worldknowledge_tags', d.worldknowledge_tags);
 applyIfFilled('voiceid', d.voiceid);
 applyIfFilled('gender', d.gender);
 applyIfFilled('race', d.race);
 applyIfFilled('refid', d.refid);
 // Try to reflect middle_term_enabled if provided in template (rare)
 try { const mtm = (d && typeof d.middle_term_enabled!=='undefined') ? Number(d.middle_term_enabled) : null; if (mtm!==null){ const cb = doc.getElementById('middle_term_enabled'); if (cb) cb.checked = (Number(mtm)===1); } } catch(_e){}
 try { if (typeof window.NPC_UPDATE_SAVE_STATE === 'function') window.NPC_UPDATE_SAVE_STATE(); } catch(_e){}
 try { const toast=document.getElementById('toast'); if (toast){ toast.querySelector('.message').textContent='Template values applied'; toast.classList.add('show'); setTimeout(()=>toast.classList.remove('show'), 1500); } } catch(_e){}
 } catch(_e){}
 });
 })();
 // View Diary button wiring
 (function(){
 const btn = document.getElementById('npc_modal_diary');
 if (btn) {
 btn.addEventListener('click', function(e){
 e.preventDefault();
 try {
 const id = String(window.CURRENT_NPC_ID||'').trim();
 if (!id) { alert('No NPC selected'); return; }
 const doc = iframe && iframe.contentDocument;
 const profile = doc ? doc.getElementById('npc_profile_row') : null;
 if (!profile || profile.value !== id) { alert('NPC profile is not ready'); return; }
 const actorId = profile.dataset.diaryActor;
 if (/^[1-9][0-9]{0,17}$/.test(actorId)) {
 window.open('<?php echo $webRoot; ?>/ui/diaries.php?author=' + encodeURIComponent('npc:' + actorId), '_blank', 'noopener');
 return;
 }
 const npcName = String(profile.dataset.diaryPerson || '').trim();
 if (!npcName) { alert('Cannot determine NPC name'); return; }
 window.open('<?php echo $webRoot; ?>/ui/?section=roleplay&tab=diaries&npc=' + encodeURIComponent(npcName), '_blank', 'noopener');
 } catch(_e){
 console.error('Failed to open diary:', _e);
 }
 });
 }
 })();

 // Regenerate profile using AI
 // Global LLM connector data for AI generate dropdown
 const AI_GEN_LLM_CONNECTORS = <?= json_encode($llmRows ?? [], JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE) ?>;
 const AI_GEN_PROFILE_CONN = <?= json_encode($profilesConnById ?? [], JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE) ?>;
 const AI_GEN_DEFAULT_CONNECTOR = <?= json_encode(\Synth\Bootstrap::config("CORE_CONNECTOR_PROFILES") ?? '', JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE) ?>;

 (function(){
 const regenBtn = document.getElementById('npc_modal_regen');
 if (!regenBtn) return;

 const escapeHtml = function(value) {
 return String(value || '').replace(/[&<>"']/g, function(c){
 return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c];
 });
 };

 const buildConnectorOptions = function(defaultConnectorId) {
 let llmOptions = '<option value="">-- Use Global Connector --</option>';
 AI_GEN_LLM_CONNECTORS.forEach(function(c){
 const cid = String(c.id || '');
 const lbl = c.label || ('Connector #' + cid);
 const sel = (cid === String(defaultConnectorId || '')) ? ' selected' : '';
 llmOptions += '<option value="' + cid + '"' + sel + '>' + escapeHtml(lbl) + '</option>';
 });
 return llmOptions;
 };

 const showAIGenerateResult = function(success, message, npcName) {
 const resultBox = document.createElement('div');
 resultBox.style.position = 'fixed';
 resultBox.style.inset = '0';
 resultBox.style.zIndex = '10050';
 resultBox.style.display = 'flex';
 resultBox.style.alignItems = 'center';
 resultBox.style.justifyContent = 'center';
 resultBox.style.background = 'rgba(0,0,0,0.65)';

 const iconColor = success ? '#4ade80' : '#f87171';
 const iconSymbol = success ? '' : '';
 const title = success ? 'Profile Generated Successfully' : 'Profile Generation Failed';

 resultBox.innerHTML = '<div style="background:#2a2a2a; border:1px solid #4a4a4a; border-radius:10px; padding:20px; max-width:500px; width:92%; color:#e9efff;">\
 <div style="display:flex; align-items:center; gap:12px; margin-bottom:12px;">\
 <div style="width:32px; height:32px; border-radius:50%; background:' + iconColor + '; display:flex; align-items:center; justify-content:center; font-size:18px; font-weight:bold; color:#111;">' + iconSymbol + '</div>\
 <div style="font-weight:700; color:' + iconColor + '; font-size:18px;">' + title + '</div>\
 </div>\
 <div style="font-size:14px; color:#cfd9ea; margin-bottom:16px; line-height:1.5;">' + escapeHtml(message) + '</div>\
 <div style="display:flex; gap:8px; justify-content:flex-end;">\
 ' + (success ? '' : '<button id="ai_result_retry" style="padding:10px 20px; color:#fff; background:rgba(85,95,109,0.9); border:1px solid rgba(156,163,175,0.3); border-radius:8px; cursor:pointer; font-size:14px; font-weight:600; transition:all 0.2s ease;">Try Again</button>') + '\
 <button id="ai_result_ok" style="padding:10px 20px; color:#111; background:' + (success ? 'var(--synth-accent)' : 'rgba(85,95,109,0.9)') + '; border:1px solid ' + (success ? 'var(--synth-accent)' : 'rgba(156,163,175,0.3)') + '; border-radius:8px; cursor:pointer; font-size:14px; font-weight:700; ' + (success ? 'color:#111;' : 'color:#fff;') + ' transition:all 0.2s ease;">' + (success ? 'Reload to View' : 'Close') + '</button>\
 </div></div>';
 document.body.appendChild(resultBox);

 const okBtn = resultBox.querySelector('#ai_result_ok');
 const retryBtn = resultBox.querySelector('#ai_result_retry');

 okBtn.addEventListener('click', function(){
 document.body.removeChild(resultBox);
 if (success) {
 document.location.reload();
 }
 });

 if (retryBtn) {
 retryBtn.addEventListener('click', function(){
 document.body.removeChild(resultBox);
 const retryTarget = document.getElementById('npc_modal_regen');
 if (retryTarget) retryTarget.click();
 });
 }

 resultBox.addEventListener('click', function(e){
 if (e.target === resultBox) {
 document.body.removeChild(resultBox);
 }
 });
 };

 regenBtn.addEventListener('click', async function(e){
 e.preventDefault();
 try {
 const doc = iframe && iframe.contentDocument;
 const nameEl = doc ? doc.getElementById('npc_name') : null;
 const npcName = nameEl ? String(nameEl.value||'').trim() : '';

 if (!npcName) { alert('Enter NPC Name to generate profile.'); return; }

 const profileIdEl = doc ? doc.getElementById('profile_id') : null;
 const profileId = profileIdEl ? String(profileIdEl.value||'').trim() : '';

 let defaultConnectorId = AI_GEN_DEFAULT_CONNECTOR;
 if (profileId && AI_GEN_PROFILE_CONN[profileId]) {
 const pc = AI_GEN_PROFILE_CONN[profileId];
 if (pc.llm_primary_id) defaultConnectorId = String(pc.llm_primary_id);
 }

 const llmOptions = buildConnectorOptions(defaultConnectorId);
 const promptBox = document.createElement('div');
 promptBox.style.position='fixed';
 promptBox.style.inset='0';
 promptBox.style.zIndex='10050';
 promptBox.style.display='flex';
 promptBox.style.alignItems='center';
 promptBox.style.justifyContent='center';
 promptBox.style.background='rgba(0,0,0,0.65)';
 promptBox.innerHTML = '<div style="background:#2a2a2a; border:1px solid #4a4a4a; border-radius:10px; padding:16px; max-width:900px; width:94%; color:#e9efff; max-height:92vh; overflow:auto;">\
 <div style="font-weight:700; color:var(--synth-accent); margin-bottom:8px; font-size:18px;">AI Generate Profile for "' + escapeHtml(npcName) + '"</div>\
 <div style="font-size:13px; color:#cfd9ea; margin-bottom:12px;">Add any specific information or instructions for the AI to consider when generating this profile, then review the events that will be used before generating.</div>\
 <label style="display:block; font-size:13px; margin:6px 0 4px; color:#cfd9ea; font-weight:600;">LLM Connector:</label>\
 <select id="ai_llm_connector" style="width:100%; padding:8px; border-radius:6px; border:1px solid #4a4a4a; background:#333; color:#e9efff; font-family:inherit; margin-bottom:8px;">'+llmOptions+'</select>\
 <label style="display:block; font-size:13px; margin:6px 0 4px; color:#cfd9ea; font-weight:600;">Custom Instructions (optional):</label>\
 <textarea id="ai_user_prompt" placeholder="Example: This NPC should be a merchant specializing in modified energy weapons, with a mysterious past..." style="width:100%; min-height:96px; padding:8px; border-radius:6px; border:1px solid #4a4a4a; background:#2a2a2a; color:#e9efff; resize:vertical; font-family:inherit;"></textarea>\
 <div style="display:flex; align-items:center; justify-content:space-between; gap:12px; margin-top:14px; flex-wrap:wrap;">\
 <div style="flex:1 1 260px;">\
 <label for="ai_event_limit" style="display:block; font-size:13px; margin:0 0 4px; color:#cfd9ea; font-weight:600;">Events To Use: <span id="ai_event_limit_value">100</span></label>\
 <input id="ai_event_limit" type="range" min="10" max="200" step="10" value="100" style="width:100%;">\
 </div>\
 <div id="ai_event_meta" style="font-size:12px; color:#9fb2cc; text-align:right; min-width:220px;">Loading event preview...</div>\
 </div>\
 <div id="ai_event_memory_note" style="display:none; font-size:12px; color:#9fb2cc; margin-top:6px;">Middle-term memory will also be included automatically if it exists for this NPC.</div>\
 <div style="margin-top:14px;">\
 <div style="display:flex; align-items:center; justify-content:space-between; gap:12px; margin-bottom:6px; flex-wrap:wrap;">\
 <label style="display:block; font-size:13px; color:#cfd9ea; font-weight:600;">Events That Will Be Used</label>\
 <button id="ai_event_reset" type="button" style="padding:6px 10px; color:#fff; background:rgba(85,95,109,0.9); border:1px solid rgba(156,163,175,0.3); border-radius:8px; cursor:pointer; font-size:12px; font-weight:600;">Reset To Slider Selection</button>\
 </div>\
 <div id="ai_event_list" style="max-height:330px; overflow:auto; border:1px solid #454545; border-radius:8px; background:#232323; padding:10px;">\
 <div style="font-size:13px; color:#9fb2cc;">Loading event preview...</div>\
 </div>\
 </div>\
 <div style="display:flex; gap:8px; justify-content:flex-end; margin-top:12px;">\
 <button id="ai_prompt_cancel" style="padding:10px 20px; color:#fff; background:rgba(85,95,109,0.9); border:1px solid rgba(156,163,175,0.3); border-radius:8px; cursor:pointer; font-size:14px; font-weight:600; transition:all 0.2s ease;">Cancel</button>\
 <button id="ai_prompt_ok" style="padding:10px 20px; color:#111; background:var(--synth-accent); border:1px solid var(--synth-accent); border-radius:8px; cursor:pointer; font-size:14px; font-weight:700; transition:all 0.2s ease;">Generate Profile</button>\
 </div></div>';
 document.body.appendChild(promptBox);

 const promptInput = promptBox.querySelector('#ai_user_prompt');
 const slider = promptBox.querySelector('#ai_event_limit');
 const sliderValue = promptBox.querySelector('#ai_event_limit_value');
 const eventMeta = promptBox.querySelector('#ai_event_meta');
 const eventList = promptBox.querySelector('#ai_event_list');
 const eventReset = promptBox.querySelector('#ai_event_reset');
 const memoryNote = promptBox.querySelector('#ai_event_memory_note');
 const okBtn = promptBox.querySelector('#ai_prompt_ok');
 const cancelBtn = promptBox.querySelector('#ai_prompt_cancel');
 let previewEvents = [];
 let selectedEvents = [];
 let previewTotalAvailable = 0;
 let previewMiddleTermIncluded = false;
 let previewRequestToken = 0;

 promptInput.focus();

 const closePromptBox = function() {
 if (promptBox.parentNode) {
 document.body.removeChild(promptBox);
 }
 };

 const updateEventMeta = function(totalAvailable, middleTermIncluded) {
 const currentCount = selectedEvents.length;
 eventMeta.textContent = currentCount + ' selected';
 if (typeof totalAvailable === 'number') {
 eventMeta.textContent += ' of ' + totalAvailable + ' available events';
 }
 memoryNote.style.display = middleTermIncluded ? 'block' : 'none';
 };

 const renderSelectedEvents = function() {
 updateEventMeta(previewTotalAvailable, previewMiddleTermIncluded);
 if (!selectedEvents.length) {
 eventList.innerHTML = '<div style="font-size:13px; color:#ced667;">No events selected. You can still generate a profile using the current character sheet, saved memory, and any custom instructions.</div>';
 okBtn.disabled = false;
 okBtn.style.opacity = '';
 okBtn.style.cursor = 'pointer';
 return;
 }

 okBtn.disabled = false;
 okBtn.style.opacity = '';
 okBtn.style.cursor = 'pointer';

 eventList.innerHTML = selectedEvents.map(function(evt, idx){
 const label = escapeHtml(evt.label || 'Event');
 const content = escapeHtml(evt.content || '');
 return '<div style="display:flex; gap:10px; align-items:flex-start; padding:10px 0; border-bottom:' + (idx === selectedEvents.length - 1 ? 'none' : '1px solid #383838') + ';">\
 <div style="flex:1 1 auto; min-width:0;">\
 <div style="font-size:11px; letter-spacing:0.06em; text-transform:uppercase; color:#abb42c; font-weight:700; margin-bottom:4px;">' + label + '</div>\
 <div style="font-size:13px; line-height:1.45; color:#e9efff; white-space:pre-wrap;">' + content + '</div>\
 </div>\
 <button type="button" class="ai-event-remove" data-event-id="' + escapeHtml(evt.id || String(idx)) + '" title="Remove event" style="flex:0 0 auto; width:30px; height:30px; border-radius:8px; border:1px solid rgba(248,113,113,0.35); background:rgba(127,29,29,0.25); color:#fca5a5; cursor:pointer; font-size:16px; line-height:1;"></button>\
 </div>';
 }).join('');

 Array.from(eventList.querySelectorAll('.ai-event-remove')).forEach(function(btn){
 btn.addEventListener('click', function(){
 const eventId = String(btn.getAttribute('data-event-id') || '');
 selectedEvents = selectedEvents.filter(function(evt){ return String(evt.id || '') !== eventId; });
 renderSelectedEvents();
 });
 });
 };

 const loadPreview = async function() {
 const requestToken = ++previewRequestToken;
 const eventLimit = Number(slider.value || 100);
 sliderValue.textContent = String(eventLimit);
 eventMeta.textContent = 'Loading event preview...';
 eventList.innerHTML = '<div style="font-size:13px; color:#9fb2cc;">Loading event preview...</div>';
 okBtn.disabled = true;
 okBtn.style.opacity = '0.6';
 okBtn.style.cursor = 'wait';

 const params = new URLSearchParams();
 params.append('name', npcName);
 params.append('event_limit', String(eventLimit));

 let responseJson = null;
 try {
 const res = await fetch('../cmd/action_ai_profile_context_preview.php', {
 method: 'POST',
 headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
 body: params.toString()
 });
 responseJson = await res.json();
 } catch (err) {
 if (requestToken !== previewRequestToken) return;
 eventMeta.textContent = 'Failed to load event preview';
 eventList.innerHTML = '<div style="font-size:13px; color:#f5b1b1;">' + escapeHtml(String((err && err.message) || err || 'Failed to load preview.')) + '</div>';
 okBtn.disabled = true;
 okBtn.style.cursor = 'not-allowed';
 return;
 }

 if (requestToken !== previewRequestToken) return;

 if (!responseJson || !responseJson.done) {
 eventMeta.textContent = 'Failed to load event preview';
 eventList.innerHTML = '<div style="font-size:13px; color:#f5b1b1;">' + escapeHtml((responseJson && responseJson.error) ? responseJson.error : 'Failed to load preview.') + '</div>';
 okBtn.disabled = true;
 okBtn.style.cursor = 'not-allowed';
 return;
 }

 previewEvents = Array.isArray(responseJson.events) ? responseJson.events.slice() : [];
 selectedEvents = previewEvents.slice();
 previewTotalAvailable = Number(responseJson.total_available || previewEvents.length);
 previewMiddleTermIncluded = !!responseJson.middle_term_memory_included;
 renderSelectedEvents();
 };

 cancelBtn.addEventListener('click', closePromptBox);

 promptBox.addEventListener('click', function(ev){
 if (ev.target === promptBox) {
 closePromptBox();
 }
 });

 slider.addEventListener('input', function() {
 sliderValue.textContent = String(slider.value || '100');
 });

 slider.addEventListener('change', function() {
 loadPreview();
 });

 eventReset.addEventListener('click', function() {
 selectedEvents = previewEvents.slice();
 renderSelectedEvents();
 });

 okBtn.addEventListener('click', async function(){
 const userPrompt = String(promptInput.value||'').trim();
 const connectorSelect = promptBox.querySelector('#ai_llm_connector');
 const selectedConnector = connectorSelect ? String(connectorSelect.value||'').trim() : '';
 const eventLimit = Number(slider.value || 100);
 closePromptBox();

 document.getElementById("npc_modal").style.cursor="wait";

 const processingMessage = document.createElement('div');
 processingMessage.innerHTML = '<div style="display:flex;align-items:center;gap:10px;"><div class="spinner" style="width:20px;height:20px;border:3px solid rgba(255,255,255,0.3);border-top-color:#fff;border-radius:50%;animation:spin 1s linear infinite;"></div><span>Generating profile with AI...</span></div><style>@keyframes spin{to{transform:rotate(360deg)}}</style>';
 processingMessage.style.position = 'fixed';
 processingMessage.style.top = '50%';
 processingMessage.style.left = '50%';
 processingMessage.style.transform = 'translate(-50%, -50%)';
 processingMessage.style.backgroundColor = 'rgba(0,0,0,0.9)';
 processingMessage.style.color = '#fff';
 processingMessage.style.padding = '16px 24px';
 processingMessage.style.borderRadius = '10px';
 processingMessage.style.zIndex = '10001';
 processingMessage.style.border = '1px solid #4a4a4a';
 processingMessage.id="processing_wheel";
 document.body.appendChild(processingMessage);

 const params = new URLSearchParams();
 params.append('name', npcName);
 params.append('event_limit', String(eventLimit));
 params.append('selected_events', JSON.stringify(selectedEvents));
 if (userPrompt) params.append('user_prompt', userPrompt);
 if (selectedConnector) params.append('connector_id', selectedConnector);

 let j = {};
 let fetchError = null;
 try {
 const res = await fetch('../cmd/action_ai_regen_profile.php', {
 method: 'POST',
 headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
 body: params.toString()
 });
 if (!res.ok) {
 fetchError = 'Server returned status ' + res.status;
 } else {
 try { j = await res.json(); } catch(_e) { j = {done:false, error:'Invalid JSON response from server'}; }
 }
 } catch(e) {
 fetchError = 'Network error: ' + String(e.message || e);
 }

 // Remove processing message
 const procEl = document.getElementById('processing_wheel');
 if (procEl) procEl.remove();
 document.getElementById("npc_modal").style.cursor = "";

 if (fetchError) {
 showAIGenerateResult(false, fetchError, npcName);
 return;
 }

 if (j && j.done) {
 const eventsUsed = Number(j.events_used || selectedEvents.length || 0);
 showAIGenerateResult(true, 'Profile successfully generated with ' + (j.fields_updated || 'multiple') + ' fields updated using ' + eventsUsed + ' selected events.', npcName);
 } else {
 const errMsg = (j && j.error) ? j.error : 'Unknown error occurred. Check the server logs for details.';
 showAIGenerateResult(false, errMsg, npcName);
 }
 });

 loadPreview();

 } catch(_e){console.log(_e)}
 });
 })();


  // Profile Versions button wiring
  (function(){
    const btn = document.getElementById('npc_modal_history');
    const overlay = document.getElementById('history_viewer');
    if (btn) btn.textContent = 'Profile Versions';
    const profileVersionsTitle = overlay ? overlay.querySelector('.modal-title') : null;
    if (profileVersionsTitle) profileVersionsTitle.textContent = 'NPC Profile Versions';
 const listBox = document.getElementById('history_list');
 const detailBox = document.getElementById('history_detail');
 const closeBtn = document.getElementById('history_close');
 const reportBtn = document.getElementById('history_generation');

 const LABELS = {

 npc_name: 'NPC Name',
 profile_id: 'Profile',
 gender: 'Gender',
 race: 'Race',
 voiceid: 'Voice ID',
 refid: 'Ref ID',
 core: 'Core',
 npc_static_bio: 'Backstory',
 appearance: 'Appearance',
 personality: 'Personality',
 relationships: 'Relationships',
 occupation: 'Occupation',
 skills: 'Expertise',
 speechstyle: 'Speech Style',
 goals: 'Goals',
 worldknowledge_tags: 'Knowledge Tags',
 emote_moods: 'Emote Moods',
 prompt_head: 'Prompt Head',
 dynamic_profile: 'Dynamic Profile',
 npc_favorite: 'Favorite',
 lock_profile: 'Lock Profile',
 tags: 'Tags',
 base: 'Base'
 };
 function close(){ if (overlay) overlay.style.display='none'; }
 if (closeBtn) closeBtn.addEventListener('click', function(e){ e.preventDefault(); close(); });
 if (reportBtn) reportBtn.addEventListener('click', function(e){ window.open("npc_report.php?npcid="+ String(window.CURRENT_NPC_ID||'').trim()) });
 if (overlay) overlay.addEventListener('click', function(e){ if (e.target===overlay) close(); });
 function renderDetail(entry, prev){
 if (!entry){ detailBox.innerHTML = '<div style="color:#9fb1c9">No data</div>'; return; }
 const f = entry.fields||{}; const prevF = (prev && prev.fields) ? prev.fields : {};
 const order = ['npc_name','profile_id','gender','race','voiceid','refid','core','npc_static_bio','appearance','personality','relationships','occupation','skills','speechstyle','goals','worldknowledge_tags','emote_moods','prompt_head','dynamic_profile','npc_favorite','lock_profile','tags','base'];
 let html = '';
 html += '<div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:8px;">';
 html += '<div style="color:#cfd9ea;">'+(entry.when_fallout || (entry.created?('Created '+entry.created):'Unknown time'))+(entry.created?(' <span style="color:#9fb1c9">('+entry.created+')</span>'):'')+'</div>';
 html += '<button class="btn-restore-history" data-history-id="'+String(entry.history_id||'')+'" style="background:var(--synth-accent); color:#111; border:1px solid var(--synth-accent); border-radius:6px; padding:6px 12px; cursor:pointer; font-weight:700;">Restore this version</button>';
 html += '</div>';
 html += '<div style="display:grid; grid-template-columns: 220px 1fr; gap:6px;">';
 order.forEach(k=>{
 let v = f[k]; const has = (v!==null && v!==undefined && String(v).trim()!=='');
 if (!has) return;
 const changed = (prevF && String(prevF[k]??'') !== String(v));
 const label = LABELS[k] || k.replace(/_/g,' ');
 if (k==='profile_id') { v = (PROFILES_BY_ID && PROFILES_BY_ID[String(v||'')]) ? PROFILES_BY_ID[String(v)] : v; }
 html += '<div style="color:var(--synth-accent); font-weight:700;">'+label+'</div>';
 html += '<div style="border:1px solid #4a4a4a; border-radius:6px; padding:6px;'+(changed?' background:#333333;':'')+'">'+String(v).replace(/[&<>]/g, c=>({'&':'&amp;','<':'&lt;','>':'&gt;'}[c]))+'</div>';
 });
 html += '</div>';
 detailBox.innerHTML = html;
 // Wire up restore button
 const restoreBtn = detailBox.querySelector('.btn-restore-history');
 if (restoreBtn) {
 restoreBtn.addEventListener('click', async function(){
 const histId = this.getAttribute('data-history-id');
 if (!histId) return;
 const ok = confirm('Restore this historical version?\n\nThis will replace the current NPC profile with the selected snapshot. This action creates a new backup before restoring.');
 if (!ok) return;
 try {
 this.disabled = true;
 this.textContent = 'Restoring...';
 const fd = new FormData();
 fd.append('restore_from_history', '1');
 fd.append('history_id', histId);
 const res = await fetch('npc_master.php', { method:'POST', body: fd });
 let j = {}; try { j = await res.json(); } catch(_e) { j = {ok:false}; }
 if (j && j.ok) {
 close();
 try { const toast=document.getElementById('toast'); if (toast){ toast.querySelector('.message').textContent='NPC restored from history'; toast.classList.add('show'); setTimeout(()=>toast.classList.remove('show'), 2000); } } catch(_e){}
 // Refresh the page to show updated NPC
 window.location.reload();
 } else {
 alert('Restore failed: ' + (j && j.error ? j.error : 'Unknown error'));
 this.disabled = false;
 this.textContent = 'Restore this version';
 }
 } catch(_e) {
 alert('Restore failed: ' + String(_e));
 this.disabled = false;
 this.textContent = 'Restore this version';
 }
 });
 }




 }
 function openHistory(){
 try {
 const id = String(window.CURRENT_NPC_ID||'').trim();
 if (!id){ return; }
 if (overlay) { overlay.style.display='flex'; }
 if (listBox) { listBox.innerHTML = '<div style="color:#9fb1c9">Loading</div>'; }
 if (detailBox) { detailBox.innerHTML = '<div style="color:#9fb1c9">Fetching history</div>'; }
 fetch('npc_master.php?history=1&id='+encodeURIComponent(id))
 .then(r=>r.json()).then(j=>{
 if (!j || !j.ok){ listBox.innerHTML = '<div style="color:#ff6b6b">Failed to load history</div>'; detailBox.innerHTML=''; return; }
 const entries = j.entries||[];
 if (entries.length===0){ listBox.innerHTML = '<div style="color:#9fb1c9">No history yet</div>'; detailBox.innerHTML=''; return; }
 listBox.innerHTML = '';
 entries.forEach((e, idx)=>{
 const div = document.createElement('div');
 div.style.border='1px solid #4a4a4a'; div.style.borderRadius='8px'; div.style.padding='8px'; div.style.cursor='pointer'; div.style.marginBottom='6px';
 const label = e.when_fallout || (e.created?('Created '+e.created):('Snapshot #'+String(e.history_id||idx+1)));
 const second = e.created?('<div style="color:#9fb1c9; font-size:11px;">'+e.created+'</div>') : '';
 div.innerHTML = '<div style="font-weight:700; color:#e9efff;">'+label+'</div>'+second;
 div.addEventListener('click', function(){
 listBox.querySelectorAll('.active').forEach(n=>{ n.classList.remove('active'); n.style.background=''; });
 this.classList.add('active'); this.style.background='#333333';
 renderDetail(e, idx>0?entries[idx-1]:null);
 });
 listBox.appendChild(div);
 });
 })
 .catch(()=>{ listBox.innerHTML = '<div style="color:#ff6b6b">Failed to load history</div>'; detailBox.innerHTML=''; });
 } catch(_){}
 }
 if (btn){ btn.addEventListener('click', function(e){ e.preventDefault(); openHistory(); }); }
 })();
 document.addEventListener('click', function(e){ if (e.target && e.target.id==='npc_modal_close') closeModal(); });
 modal.addEventListener('click', function(e){ if (e.target===modal) closeModal(); });
 document.addEventListener('keydown', function(e){ if (e.key==='Escape') closeModal(); });
 // Tabs in modal
 (function(){
 const tabs = document.querySelectorAll('#npc_modal_tabs .pf-tab');
 function activate(id){
 tabs.forEach(t=>t.classList.toggle('active', t.getAttribute('data-pane')===id));
 document.querySelectorAll('.pf-pane').forEach(p=>{ p.style.display = (p.id===id) ? 'block' : 'none'; p.classList.toggle('active', p.id===id); });
 }
 tabs.forEach(tb=> tb.addEventListener('click', ()=> activate(tb.getAttribute('data-pane'))));
 activate('pane_manual');
 })();
 // Bio DB wiring
 (function(){
 const list = document.getElementById('bio_list');
 const pager = document.getElementById('bio_pager');
 const inp = document.getElementById('bio_search_input');
 const letter = document.getElementById('bio_letter');
 const detail = document.getElementById('bio_detail');
 const useBtn = document.getElementById('bio_use_template');
 const createBtn = document.getElementById('bio_use_create');
 const incCore = document.getElementById('bio_inc_core');
 const incExt = document.getElementById('bio_inc_ext');
 const incOgh = document.getElementById('bio_inc_worldknowledge');
 const incVM = document.getElementById('bio_inc_vm');
 const selProfile = document.getElementById('bio_profile_id');
 let currentName = '';
 let page = 1; let total = 0; let pageSize = 20;
 async function fetchList(){
 const params = new URLSearchParams({ bio_search:'1', search:(inp.value||''), letter:(letter.value||''), page:String(page), pageSize:String(pageSize) });
 const res = await fetch('npc_master.php?'+params.toString()); let j={}; try{ j=await res.json(); }catch(_){ j={ok:false}; }
 if (!j.ok) { list.innerHTML = '<div style="color:#ff6b6b">Failed to load</div>'; return; }
 total = Number(j.total||0); page = Number(j.page||1); pageSize = Number(j.pageSize||20);
 list.innerHTML = '';
 (j.items||[]).forEach(it=>{
 const div = document.createElement('div');
 div.style.border = '1px solid #4a4a4a'; div.style.borderRadius='8px'; div.style.padding='8px'; div.style.cursor='pointer';
 div.innerHTML = `<div style="font-weight:700; color:#e9efff">${escapeHtml(it.npc_name)}</div><div style="color:#9fb1c9; font-size:12px; margin:4px 0">${it.core_preview||''}</div><div style="display:flex; gap:8px; flex-wrap:wrap; font-size:12px; color:#cfd9ea;">
 ${it.voiceid?('<span>Voice: '+it.voiceid+'</span>'):''}
 ${it.gender?('<span>Gender: '+it.gender+'</span>'):''}
 ${it.race?('<span>Race: '+it.race+'</span>'):''}
 ${it.refid?('<span>RefID: '+it.refid+'</span>'):''}
 <span>Extended: ${String(it.extended_filled||0)}</span></div>`;
 div.addEventListener('click', ()=> loadDetail(it.npc_name));
 list.appendChild(div);
 });
 // pager
 const pages = Math.max(1, Math.ceil(total / Math.max(1,pageSize)));
 pager.innerHTML='';
 const mk = (lab, p, dis)=>{ const b=document.createElement('button'); b.textContent=lab; b.disabled=!!dis; b.addEventListener('click', ()=>{ page=p; fetchList(); }); return b; };
 pager.appendChild(mk('', 1, page<=1));
 pager.appendChild(mk('', Math.max(1,page-1), page<=1));
 const start = Math.max(1, page-2), end = Math.min(pages, page+2);
 for(let i=start;i<=end;i++){ const b=mk(String(i), i, i===page); pager.appendChild(b); }
 pager.appendChild(mk('', Math.min(pages,page+1), page>=pages));
 pager.appendChild(mk('', pages, page>=pages));
 }
 async function loadDetail(name){
 currentName = name;
 const params = new URLSearchParams({ bio_detail:'1', name:name });
 const res = await fetch('npc_master.php?'+params.toString()); let j={}; try{ j=await res.json(); }catch(_){ j={ok:false}; }
 if (!j.ok){ detail.innerHTML = '<div style="color:#ff6b6b">Failed to load detail</div>'; return; }
 const d = j.data||{};
 detail.innerHTML = `
 <div style="font-size:18px; font-weight:700; color:#e9efff;">${escapeHtml(d.npc_name||'')}</div><div style="margin-top:8px; color:#cfd9ea;"><b style="color:var(--synth-accent)">Core:</b><br>${escapeHtml(d.core||'')}</div><div style="display:grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap:10px; margin-top:8px;">
 ${kv('Backstory', d.npc_static_bio)}
 ${kv('Personality', d.personality)}
 ${kv('Appearance', d.appearance)}
 ${kv('Relationships', d.relationships)}
 ${kv('Occupation', d.occupation)}
 ${kv('Expertise', d.skills)}
 ${kv('Speech Style', d.speechstyle)}
 ${kv('Goals', d.goals)}
 </div><div style="margin-top:8px; color:#cfd9ea; display:flex; gap:10px; flex-wrap:wrap;">
 ${badge('VoiceID', d.voiceid)}
 ${badge('Gender', d.gender)}
 ${badge('Race', d.race)}
 ${badge('RefID', d.refid)}
 </div><div style="margin-top:8px; color:#cfd9ea;"><b style="color:var(--synth-accent)">Knowledge Tags:</b> ${escapeHtml(d.worldknowledge_tags||'')}</div>
 `;
 }
 function kv(title, val){ const v=(val||'').trim(); return `<div><div style="color:var(--synth-accent); font-weight:700;">${title}</div><div style="white-space:pre-wrap;">${escapeHtml(v||'')}</div></div>`; }
 function badge(k, v){ v=(v||'').trim(); if (!v) return ''; return `<span style="background:#3a3a3a; border:1px solid #4a4a4a; border-radius:999px; padding:3px 8px;">${k}: ${escapeHtml(v)}</span>`; }
 function escapeHtml(s){ return String(s).replace(/[&<>"']/g, c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c])); }
 let deb = null; function refetch(){ if (deb) clearTimeout(deb); deb=setTimeout(()=>{ page=1; fetchList(); }, 250); }
 if (inp) inp.addEventListener('input', refetch);
 if (letter) letter.addEventListener('change', refetch);
 if (useBtn) useBtn.addEventListener('click', async ()=>{
 if (!currentName) return;
 // Load detail and fill manual form in iframe
 const params = new URLSearchParams({ bio_detail:'1', name:currentName });
 const res = await fetch('npc_master.php?'+params.toString()); let j={}; try{ j=await res.json(); }catch(_){ j={ok:false}; }
 if (!j.ok) return;
 const d = j.data||{};
 const doc = iframe && iframe.contentDocument; if (!doc) return;
 function setVal(id, val){ const el = doc.getElementById(id); if (el) el.value = val==null?'':String(val); }
 function setChk(id, on){ const el = doc.getElementById(id); if (el && el.type==='checkbox') el.checked = !!on; }
 function applyRelationshipSeed(val){
 if (val == null) return;
 const raw = String(val).trim();
 if (!raw || raw.charAt(0) !== '{') return;
 let parsed = null;
 try { parsed = JSON.parse(raw); } catch(_e) { parsed = null; }
 if (!parsed || typeof parsed !== 'object' || Array.isArray(parsed)) return;
 const ext = doc.getElementById('extended_data');
 if (!ext) return;
 let obj = {};
 try { obj = JSON.parse(String(ext.value||'')||'{}')||{}; } catch(_e) { obj = {}; }
 obj.relationships = parsed;
 ext.value = JSON.stringify(obj);
 }
 setVal('npc_name', d.npc_name||'');
 if (incCore && incCore.checked) setVal('core', d.core||'');
 if (incExt && incExt.checked) {
 setVal('npc_static_bio', d.npc_static_bio||''); setVal('personality', d.personality||''); setVal('appearance', d.appearance||''); setVal('occupation', d.occupation||''); setVal('skills', d.skills||''); setVal('speechstyle', d.speechstyle||''); setVal('goals', d.goals||'');
 applyRelationshipSeed(d.relationships||'');
 }
 if (incOgh && incOgh.checked) setVal('worldknowledge_tags', d.worldknowledge_tags||'');
 if (incVM && incVM.checked) { setVal('voiceid', d.voiceid||''); setVal('gender', d.gender||''); setVal('race', d.race||''); setVal('refid', d.refid||''); }
 if (selProfile && selProfile.value) { const el = doc.getElementById('profile_id'); if (el) el.value = selProfile.value; }
 // Switch to manual tab
 document.querySelectorAll('#npc_modal_tabs .pf-tab').forEach(t=> t.classList.toggle('active', t.getAttribute('data-pane')==='pane_manual'));
 document.getElementById('pane_manual').style.display='block'; document.getElementById('pane_manual').classList.add('active');
 document.getElementById('pane_bio').style.display='none'; document.getElementById('pane_bio').classList.remove('active');
 // Update save button state after auto-filling name
 try { if (typeof window.NPC_UPDATE_SAVE_STATE === 'function') window.NPC_UPDATE_SAVE_STATE(); } catch(_e){}
 });
 if (createBtn) createBtn.addEventListener('click', async ()=>{
 if (!currentName) return;
 const fd = new FormData();
 fd.append('import_from_bio','1');
 fd.append('name', currentName);
 fd.append('include_core', (incCore && incCore.checked) ? '1':'');
 fd.append('include_extended', (incExt && incExt.checked) ? '1':'');
 fd.append('include_worldknowledge', (incOgh && incOgh.checked) ? '1':'');
 fd.append('include_voice_meta', (incVM && incVM.checked) ? '1':'');
 if (selProfile && selProfile.value) fd.append('profile_id', selProfile.value);
 const res = await fetch('npc_master.php', { method:'POST', body: fd });
 let j={}; try{ j=await res.json(); }catch(_){ j={ok:false}; }
 if (j && j.ok){
 window.postMessage({ type:'npc_saved', id: j.id, data: j.data }, '*');
 } else {
 alert('Import failed: '+(j && j.error ? j.error : 'Unknown'));
 }
 });
 // initial fetch
 try { fetchList(); } catch(_){}
 })();
 // Prevent browser history back/forward inside modal (mouse buttons/backspace)
 (function(){
 function blockNav(ev){ ev.preventDefault(); ev.stopPropagation(); return false; }
 window.addEventListener('popstate', blockNav, true);
 window.addEventListener('hashchange', blockNav, true);
 window.addEventListener('mousedown', function(e){ if (e.button===3 || e.button===4) { blockNav(e); } }, true);
 window.addEventListener('mouseup', function(e){ if (e.button===3 || e.button===4) { blockNav(e); } }, true);
 window.addEventListener('contextmenu', function(e){ /* noop */ }, true);
 // push a dummy state so back goes to same place
 try { history.pushState({modal:true}, document.title, location.href); } catch(_e){}
 })();
 document.querySelectorAll('.npc-card').forEach(card=>{
 card.addEventListener('click', function(ev){
 if (ev.target.closest('.npc-title-actions')) return;
 const id=this.getAttribute('data-id'); if (!id) return;
 ev.preventDefault();
 openModal('npc_master.php?edit='+encodeURIComponent(id)+'&partial=1');
 });
 });
 const createBtn = document.getElementById('npc_create_btn');
 if (createBtn){
 createBtn.addEventListener('click', function(){
 openModal('npc_master.php?partial=1');
 });
 }
 // Gallery picker wiring
 (function(){
 const picker = document.getElementById('gallery_picker');
 const pickerIframe = document.getElementById('gallery_picker_iframe');
 const pickerClose = document.getElementById('gallery_picker_close');
 function openPickerFor(id){
 window.CURRENT_NPC_ID = String(id||'');
 if (!window.CURRENT_NPC_ID) return;
        pickerIframe.src = '<?php echo $webRoot; ?>/ui/image_gallery.php?embed=1&picker=1';
 picker.style.display = 'flex';
 }
 function closePicker(){ picker.style.display = 'none'; try { pickerIframe.src='about:blank'; } catch(_){} }
 if (pickerClose) pickerClose.addEventListener('click', function(e){ e.preventDefault(); closePicker(); });
 picker.addEventListener('click', function(e){ if (e.target===picker) closePicker(); });
 window.addEventListener('keydown', function(e){ if (picker.style.display==='flex' && e.key==='Escape') closePicker(); });
 // Receive selection from gallery
 window.addEventListener('message', async function(e){
 const d = e.data || {};
 if (d.type === 'gallery_selected'){
 const url = String(d.url||'');
 if (!url || !window.CURRENT_NPC_ID) { closePicker(); return; }
 try {
 const fd = new FormData(); fd.append('set_portrait','1'); fd.append('id', String(window.CURRENT_NPC_ID)); fd.append('source', url);
 const res = await fetch('npc_master.php', { method:'POST', body: fd });
 let j={}; try { j = await res.json(); } catch(_e){}
 if (j && j.ok) {
 closePicker();
 try { const toast=document.getElementById('toast'); if (toast){ toast.querySelector('.message').textContent='Portrait updated'; toast.classList.add('show'); } } catch(_e){}
 window.location.reload();
 return;
 }
 // Fallback: refresh only the card image
 try {
 const u = 'npc_master.php?race_icon=1&id=' + encodeURIComponent(String(window.CURRENT_NPC_ID));
 const rr = await fetch(u); let rj={}; try { rj = await rr.json(); } catch(_e){}
 const card = document.getElementById('npc_card_'+String(window.CURRENT_NPC_ID));
 if (card){ const right = card.querySelector('.npc-right'); if (right){ right.innerHTML=''; if (rj && rj.url){ right.innerHTML = '<img class=\"npc-race-art\" alt=\"Race icon\" src=\"'+rj.url+'\" />'; } } }
 } catch(_e){}
 } catch(_e){}
 closePicker();
 try { const toast=document.getElementById('toast'); if (toast){ toast.querySelector('.message').textContent='Portrait updated'; toast.classList.add('show'); setTimeout(()=>toast.classList.remove('show'), 1500); } } catch(_e){}
 }
 });
 // Bind card-level pick buttons (initial render)
 document.querySelectorAll('[data-pick-picture-id]').forEach(btn=>{
 btn.addEventListener('click', function(e){ e.preventDefault(); const id = this.getAttribute('data-pick-picture-id'); if (!id) return; openPickerFor(id); });
 });
 // Expose for rebind after list refresh
 window.OPEN_GALLERY_PICKER_FOR = openPickerFor;
 })();
 // Live search and alpha sort
 const searchInput = document.getElementById('npc_search');
 // Bulk delete wiring
 (function(){
 function bindBulk(btn){
 if (!btn) return;
 btn.addEventListener('click', function(){
 const box = document.createElement('div');
 box.style.position='fixed'; box.style.inset='0'; box.style.zIndex='10050'; box.style.display='flex'; box.style.alignItems='center'; box.style.justifyContent='center'; box.style.background='rgba(0,0,0,0.65)';
 box.innerHTML = '<div style="background:#2a2a2a; border:1px solid #4a4a4a; border-radius:10px; padding:16px; max-width:520px; width:92%; color:#e9efff;">\
 <div style="font-weight:700; color:#ff6b6b; margin-bottom:8px;">Danger: Delete ALL unlocked NPCs</div>\
 <div style="font-size:13px; color:#cfd9ea; margin-bottom:8px;">This will permanently delete every NPC that is not locked. Locked NPC profiles will be preserved.</div>\
 <label style="display:block; font-size:13px; margin:6px 0; color:#cfd9ea;">Type <b style="color:#ffd166">Delete</b> to confirm:</label>\
 <input id="bulk_del_confirm" type="text" style="width:100%; padding:8px; border-radius:6px; border:1px solid #4a4a4a; background:#2a2a2a; color:#e9efff;"/>\
 <div style="display:flex; gap:8px; justify-content:flex-end; margin-top:12px;">\
 <button id="bulk_del_cancel" class="btn-cancel">Cancel</button>\
 <button id="bulk_del_ok" class="btn-danger" disabled>Delete</button>\
 </div></div>';
 document.body.appendChild(box);
 const inp = box.querySelector('#bulk_del_confirm');
 const ok = box.querySelector('#bulk_del_ok');
 const cancel = box.querySelector('#bulk_del_cancel');
 function upd(){ ok.disabled = (String(inp.value||'').trim() !== 'Delete'); }
 inp.addEventListener('input', upd); upd(); inp.focus();
 cancel.addEventListener('click', function(){ document.body.removeChild(box); });
 ok.addEventListener('click', async function(){
 ok.disabled = true; try {
 const fd = new FormData(); fd.append('bulk_delete_npcs','1'); fd.append('confirm', String(inp.value||''));
 const res = await fetch('npc_master.php', { method:'POST', body: fd });
 let j={}; try{ j=await res.json(); }catch(_){ j={ok:false}; }
 document.body.removeChild(box);
 if (j && j.ok){
 try { const toast=document.getElementById('toast'); if (toast){ toast.querySelector('.message').textContent='Deleted '+String(j.deleted||0)+' NPCs'; toast.classList.add('show'); setTimeout(()=>toast.classList.remove('show'), 2000); } } catch(_){}
 refreshList(1);
 } else {
 alert('Bulk delete failed: '+(j && j.error ? j.error : 'Unknown'));
 }
 } catch(_e){ ok.disabled=false; }
 });
 });
 }
 // expose for rebind after AJAX refresh
 window.bindNpcBulkDelete = bindBulk;
 bindBulk(document.getElementById('npc_bulk_delete_btn'));
 })();
 // Bulk unlock wiring
 (function(){
 function bindBulkUnlock(btn){
 if (!btn || btn.dataset.bound === '1') return;
 btn.dataset.bound = '1';
 btn.addEventListener('click', function(){
 const box = document.createElement('div');
 box.style.position='fixed'; box.style.inset='0'; box.style.zIndex='10050'; box.style.display='flex'; box.style.alignItems='center'; box.style.justifyContent='center'; box.style.background='rgba(0,0,0,0.65)';
 box.innerHTML = '<div style="background:#2a2a2a; border:1px solid #4a4a4a; border-radius:8px; padding:16px; max-width:520px; width:92%; color:#e9efff;">\
 <div style="font-weight:700; color:var(--synth-accent); margin-bottom:8px;">Unlock All NPC Profiles</div>\
 <div style="font-size:13px; color:#cfd9ea; margin-bottom:8px;">This unlocks every NPC profile.</div>\
 <div style="font-size:12px; color:#ffd166; margin-bottom:12px;">If Auto Lock Profiles on Edit is enabled, a profile will lock again after it is edited and saved.</div>\
 <label style="display:block; font-size:13px; margin:6px 0; color:#cfd9ea;">Type <b style="color:#ffd166">Unlock</b> to confirm:</label>\
 <input id="bulk_unlock_confirm" type="text" style="width:100%; padding:8px; border-radius:6px; border:1px solid #4a4a4a; background:#2a2a2a; color:#e9efff;"/>\
 <div style="display:flex; gap:8px; justify-content:flex-end; margin-top:12px;">\
 <button id="bulk_unlock_cancel" class="btn-cancel">Cancel</button>\
 <button id="bulk_unlock_ok" class="btn-rel-build" disabled>Unlock All Profiles</button>\
 </div></div>';
 document.body.appendChild(box);
 const confirmEl = box.querySelector('#bulk_unlock_confirm');
 const okEl = box.querySelector('#bulk_unlock_ok');
 const cancelEl = box.querySelector('#bulk_unlock_cancel');
 function updateState(){ okEl.disabled = String(confirmEl.value || '').trim() !== 'Unlock'; }
 confirmEl.addEventListener('input', updateState); updateState(); confirmEl.focus();
 cancelEl.addEventListener('click', function(){ document.body.removeChild(box); });
 okEl.addEventListener('click', async function(){
 okEl.disabled = true;
 try {
 const fd = new FormData(); fd.append('bulk_unlock_npcs', '1'); fd.append('confirm', String(confirmEl.value || ''));
 const res = await fetch('npc_master.php', { method:'POST', body: fd });
 let j = {}; try { j = await res.json(); } catch(_){ j = { ok:false, error:'Invalid JSON response' }; }
 document.body.removeChild(box);
 if (j && j.ok) {
 try { const toast=document.getElementById('toast'); if (toast){ toast.querySelector('.message').textContent='Unlocked '+String(j.unlocked||0)+' NPC profiles'; toast.classList.add('show'); setTimeout(()=>toast.classList.remove('show'), 2400); } } catch(_){}
 refreshList(1);
 } else {
 alert('Bulk unlock failed: ' + (j && j.error ? j.error : 'Unknown'));
 }
 } catch(_e) { okEl.disabled = false; }
 });
 });
 }
 window.bindNpcBulkUnlock = bindBulkUnlock;
 bindBulkUnlock(document.getElementById('npc_bulk_unlock_btn'));
 })();
 // Bulk profile switch wiring
 (function(){
 const profileOptions = Array.isArray(PROFILE_OPTIONS) ? PROFILE_OPTIONS : [];
 function escHtml(v){
 return String(v ?? '').replace(/[&<>"]/g, c => ({ '&':'&amp;', '<':'&lt;', '>':'&gt;', '"':'&quot;' }[c]));
 }
 function buildOptions(selectedValue){
 const selected = String(selectedValue || '');
 let html = '';
 profileOptions.forEach(function(pr){
 const id = String(pr && pr.id ? pr.id : '');
 if (!id) return;
 const label = String(pr && pr.label ? pr.label : ('Profile #' + id));
 const sel = (id === selected) ? ' selected' : '';
 html += '<option value="' + escHtml(id) + '"' + sel + '>' + escHtml(label) + '</option>';
 });
 return html;
 }
 function bindBulkSwitch(btn){
 if (!btn) return;
 btn.addEventListener('click', function(){
 if (!profileOptions.length) { alert('No profiles found.'); return; }
 const filterSel = document.getElementById('npc_profile_filter');
 const sourcePref = (filterSel && filterSel.value) ? String(filterSel.value) : String((profileOptions[0] && profileOptions[0].id) || '');
 let targetPref = '';
 for (let i = 0; i < profileOptions.length; i++) {
 const pid = String(profileOptions[i] && profileOptions[i].id ? profileOptions[i].id : '');
 if (pid !== '' && pid !== sourcePref) { targetPref = pid; break; }
 }
 if (!targetPref) targetPref = sourcePref;

 const box = document.createElement('div');
 box.style.position='fixed'; box.style.inset='0'; box.style.zIndex='10050'; box.style.display='flex'; box.style.alignItems='center'; box.style.justifyContent='center'; box.style.background='rgba(0,0,0,0.65)';
 box.innerHTML = '<div style="background:#2a2a2a; border:1px solid #4a4a4a; border-radius:10px; padding:16px; max-width:560px; width:92%; color:#e9efff;">\
 <div style="font-weight:700; color:var(--synth-accent); margin-bottom:8px;">Mass Switch NPC Profiles</div>\
 <div style="font-size:13px; color:#cfd9ea; margin-bottom:12px;">Move every NPC currently on one profile to another profile in one pass.</div>\
 <div style="display:grid; grid-template-columns: 1fr 1fr; gap:10px; margin-bottom:8px;">\
 <label style="display:flex; flex-direction:column; gap:6px; font-size:12px; color:#cfd9ea;">From profile\
 <select id="bulk_switch_source" style="padding:8px; border-radius:6px; border:1px solid #4a4a4a; background:#2a2a2a; color:#e9efff;">' + buildOptions(sourcePref) + '</select>\
 </label>\
 <label style="display:flex; flex-direction:column; gap:6px; font-size:12px; color:#cfd9ea;">To profile\
 <select id="bulk_switch_target" style="padding:8px; border-radius:6px; border:1px solid #4a4a4a; background:#2a2a2a; color:#e9efff;">' + buildOptions(targetPref) + '</select>\
 </label>\
 </div>\
 <label style="display:flex; align-items:center; gap:8px; margin:8px 0 12px 0; color:#cfd9ea; font-size:13px;"><input id="bulk_switch_include_locked" type="checkbox" /> Include locked NPCs</label>\
 <label style="display:block; font-size:13px; margin:6px 0; color:#cfd9ea;">Type <b style="color:#ffd166">Switch</b> to confirm:</label>\
 <input id="bulk_switch_confirm" type="text" style="width:100%; padding:8px; border-radius:6px; border:1px solid #4a4a4a; background:#2a2a2a; color:#e9efff;"/>\
 <div style="display:flex; gap:8px; justify-content:flex-end; margin-top:12px;">\
 <button id="bulk_switch_cancel" class="btn-cancel">Cancel</button>\
 <button id="bulk_switch_ok" class="btn-rel-build" disabled>Switch Profiles</button>\
 </div></div>';
 document.body.appendChild(box);

 const sourceEl = box.querySelector('#bulk_switch_source');
 const targetEl = box.querySelector('#bulk_switch_target');
 const includeLockedEl = box.querySelector('#bulk_switch_include_locked');
 const confirmEl = box.querySelector('#bulk_switch_confirm');
 const okEl = box.querySelector('#bulk_switch_ok');
 const cancelEl = box.querySelector('#bulk_switch_cancel');

 function updateState(){
 const confirmOk = String(confirmEl.value || '').trim() === 'Switch';
 const hasSource = !!(sourceEl && sourceEl.value);
 const hasTarget = !!(targetEl && targetEl.value);
 const different = hasSource && hasTarget && String(sourceEl.value) !== String(targetEl.value);
 okEl.disabled = !(confirmOk && hasSource && hasTarget && different);
 }
 confirmEl.addEventListener('input', updateState);
 sourceEl.addEventListener('change', updateState);
 targetEl.addEventListener('change', updateState);
 updateState();
 confirmEl.focus();

 cancelEl.addEventListener('click', function(){ document.body.removeChild(box); });
 okEl.addEventListener('click', async function(){
 okEl.disabled = true;
 try {
 const fd = new FormData();
 fd.append('bulk_switch_profile', '1');
 fd.append('source_profile_id', String(sourceEl.value || ''));
 fd.append('target_profile_id', String(targetEl.value || ''));
 fd.append('include_locked', includeLockedEl && includeLockedEl.checked ? '1' : '0');
 fd.append('confirm', String(confirmEl.value || ''));
 const res = await fetch('npc_master.php', { method:'POST', body: fd });
 let j = {};
 try { j = await res.json(); } catch(_){ j = { ok:false, error:'Invalid JSON response' }; }
 document.body.removeChild(box);
 if (j && j.ok){
 let msg = 'Switched ' + String(j.updated || 0) + ' NPCs';
 if (j.source_profile_label && j.target_profile_label) {
 msg += ' (' + String(j.source_profile_label) + ' ' + String(j.target_profile_label) + ')';
 }
 if (!j.include_locked && Number(j.skipped_locked || 0) > 0) {
 msg += '; skipped ' + String(j.skipped_locked) + ' locked';
 }
 try {
 const toast = document.getElementById('toast');
 if (toast) {
 toast.querySelector('.message').textContent = msg;
 toast.classList.add('show');
 setTimeout(() => toast.classList.remove('show'), 2400);
 }
 } catch(_){}
 refreshList(1);
 } else {
 alert('Mass switch failed: ' + (j && j.error ? j.error : 'Unknown'));
 }
 } catch(_e){
 okEl.disabled = false;
 }
 });
 });
 }
 window.bindNpcBulkSwitchProfile = bindBulkSwitch;
 bindBulkSwitch(document.getElementById('npc_bulk_switch_profile_btn'));
 })();
 let listAbort = null;
 let listRequestId = 0;
 function bindNpcLetterButtons(root){
 const scope = root || document;
 scope.querySelectorAll('.npc-letter-btn[data-letter]').forEach(btn=>{
 btn.addEventListener('click', function(e){
 e.preventDefault();
 const nextLetter = String(this.getAttribute('data-letter') || '').toUpperCase();
 const hidden = document.getElementById('npc_letter_filter');
 if (hidden) hidden.value = nextLetter;
 document.querySelectorAll('.npc-letter-btn[data-letter]').forEach(other=>{
 other.classList.toggle('active', other === this);
 });
 refreshList(1);
 });
 });
 }
 function bindNpcPageButtons(root){
 const scope = root || document;
 scope.querySelectorAll('.npc-page-link[data-page]').forEach(btn=>{
 if (btn.disabled) return;
 btn.addEventListener('click', function(e){
 e.preventDefault();
 const nextPage = parseInt(this.getAttribute('data-page') || '1', 10);
 refreshList(Number.isFinite(nextPage) ? nextPage : 1);
 });
 });
 }
 function bindAutoLockProfile(control){
 if (!control || control.dataset.bound === '1') return;
 control.dataset.bound = '1';
 control.addEventListener('change', async function(){
 const requested = !!control.checked;
 control.disabled = true;
 try {
 const fd = new FormData();
 fd.append('set_auto_lock_profile', '1');
 fd.append('auto_lock_profile', requested ? '1' : '0');
 const res = await fetch('npc_master.php', { method:'POST', body:fd });
 let json = {};
 try { json = await res.json(); } catch(_e) { json = { ok:false, error:'Invalid response' }; }
 if (!json || !json.ok) {
 control.checked = !requested;
 alert('Failed to save Auto Lock Profiles: ' + (json && json.error ? json.error : 'Unknown error'));
 }
 } catch(_e) {
 control.checked = !requested;
 alert('Failed to save Auto Lock Profiles.');
 } finally {
 control.disabled = false;
 }
 });
 }
 bindAutoLockProfile(document.getElementById('npc_auto_lock_profile'));
 async function refreshList(page){
 const params = new URLSearchParams(window.location.search);
 const si = document.getElementById('npc_search');
 const wasFocused = document.activeElement && document.activeElement.id === 'npc_search';
 const caretStart = wasFocused && si && typeof si.selectionStart === 'number' ? si.selectionStart : null;
 const caretEnd = wasFocused && si && typeof si.selectionEnd === 'number' ? si.selectionEnd : null;
 if (si) params.set('q', si.value || '');
 const lf = document.getElementById('npc_letter_filter');
 params.set('letter', lf ? (lf.value || '') : '');
 const pf = document.getElementById('npc_profile_filter');
 if (pf) params.set('profile_id', pf.value || '');
 // Collect checkbox filters (prefer top bar if present else bottom)
 try {
 const fav = (document.getElementById('npc_filter_fav_top')||document.getElementById('npc_filter_fav'));
 const dyn = (document.getElementById('npc_filter_dyn_top')||document.getElementById('npc_filter_dyn'));
 const mtm = (document.getElementById('npc_filter_mtm_top')||document.getElementById('npc_filter_mtm'));
 const locked = (document.getElementById('npc_filter_lock_top')||document.getElementById('npc_filter_lock'));
 const sal = (document.getElementById('npc_filter_sal_top')||document.getElementById('npc_filter_sal'));
 params.set('fav', fav && fav.checked ? '1' : '');
 params.set('dyn', dyn && dyn.checked ? '1' : '');
 params.set('mtm', mtm && mtm.checked ? '1' : '');
 params.set('lock', locked && locked.checked ? '1' : '');
 params.set('sal', sal && sal.checked ? '1' : '');
 } catch(_e){}
 params.set('alpha', 'asc');
 if (page) params.set('page', String(page));
 params.set('list','1');
 if (listAbort) { try { listAbort.abort(); } catch(_){} }
 const requestId = ++listRequestId;
 listAbort = new AbortController();
 try {
 const res = await fetch('npc_master.php?'+params.toString(), { signal: listAbort.signal });
 if (!res.ok) throw new Error('HTTP ' + String(res.status));
 const html = await res.text();
 if (requestId !== listRequestId) return;
 const temp = document.createElement('div'); temp.innerHTML = html;
 const newPag = temp.querySelector('.pagination');
 const newGrid = temp.querySelector('.npc-grid');
 if (!newPag || !newGrid) throw new Error('Incomplete NPC list response');
 const oldPag = document.querySelector('.pagination');
 const oldGrid = document.querySelector('.npc-grid');
 if (oldPag && oldPag.parentElement) oldPag.parentElement.replaceChild(newPag, oldPag);
 if (oldGrid && oldGrid.parentElement) oldGrid.parentElement.replaceChild(newGrid, oldGrid);
 // rebind events on new elements
 document.querySelectorAll('.npc-card').forEach(card=>{
 card.addEventListener('click', function(ev){
 if (ev.target.closest('.npc-title-actions')) return;
 const id=this.getAttribute('data-id'); if (!id) return;
 ev.preventDefault();
 openModal('npc_master.php?edit='+encodeURIComponent(id)+'&partial=1');
 });
 });
 // Rebind filter dropdowns in refreshed DOM
 (function(){
 function bindDropdown(btnId, menuId){
 const btn = document.getElementById(btnId);
 const menu = document.getElementById(menuId);
 if (!btn || !menu) return;
 btn.addEventListener('click', function(e){ e.preventDefault(); e.stopPropagation(); menu.style.display = (menu.style.display==='none'||menu.style.display==='') ? 'block' : 'none'; });
 document.addEventListener('click', function(){ if (menu.style.display==='block') menu.style.display='none'; });
 menu.addEventListener('click', function(e){ e.stopPropagation(); });
 menu.querySelectorAll('input[type="checkbox"]').forEach(cb=> cb.addEventListener('change', function(){ refreshList(1); }));
 }
 bindDropdown('npc_filter_btn_top','npc_filter_menu_top');
 bindDropdown('npc_filter_btn','npc_filter_menu');
 })();
 document.querySelectorAll('[data-favorite-id]').forEach(btn=>{
 btn.addEventListener('click', async function(e){
 e.preventDefault(); const id = this.getAttribute('data-favorite-id');
 const fd = new FormData(); fd.append('toggle_favorite','1'); fd.append('id', id);
 const res = await fetch('npc_master.php', { method:'POST', body: fd }); let json={}; try{ json=await res.json(); }catch(_e){}
 if (json && json.ok){ const active = Number(json.favorite||0)===1; this.classList.toggle('active', active); this.textContent = active ? '\u2605' : '\u2606'; }
 });
 });
 document.querySelectorAll('[data-lock-id]').forEach(btn=>{
 btn.addEventListener('click', async function(e){
 e.preventDefault(); const id = this.getAttribute('data-lock-id');
 const fd = new FormData(); fd.append('toggle_lock','1'); fd.append('id', id);
 const res = await fetch('npc_master.php', { method:'POST', body: fd }); let json={}; try{ json=await res.json(); }catch(_e){}
 if (json && json.ok){ const active = Number(json.locked||0)===1; this.classList.toggle('active', active); this.textContent = active ? '\uD83D\uDD12' : '\uD83D\uDD13'; }
 });
 });
 const newCreate = document.getElementById('npc_create_btn');
 if (newCreate){ newCreate.addEventListener('click', function(){ openModal('npc_master.php?partial=1'); }); }
 try { if (window.bindNpcImportButton) window.bindNpcImportButton(document.getElementById('npc_import_btn')); } catch(_){}
 // rebind bulk delete in refreshed DOM
 try { if (window.bindNpcBulkDelete) window.bindNpcBulkDelete(document.getElementById('npc_bulk_delete_btn')); } catch(_){}
 // rebind bulk unlock in refreshed DOM
 try { if (window.bindNpcBulkUnlock) window.bindNpcBulkUnlock(document.getElementById('npc_bulk_unlock_btn')); } catch(_){}
 // rebind mass switch in refreshed DOM
 try { if (window.bindNpcBulkSwitchProfile) window.bindNpcBulkSwitchProfile(document.getElementById('npc_bulk_switch_profile_btn')); } catch(_){}
 // Hook pagination links to AJAX
 // Bind pick-picture buttons after refresh
 document.querySelectorAll('[data-pick-picture-id]').forEach(btn=>{
 btn.addEventListener('click', function(e){ e.preventDefault(); const id = this.getAttribute('data-pick-picture-id'); if (!id) return; if (typeof window.OPEN_GALLERY_PICKER_FOR === 'function') window.OPEN_GALLERY_PICKER_FOR(id); });
 });
 bindNpcLetterButtons(newPag);
 bindNpcPageButtons(newPag);
 const newSearch = document.getElementById('npc_search');
 if (newSearch){
 // Rebind with debounce and restore focus/caret
 newSearch.addEventListener('input', function(){ refreshListDebounced(1); });
 if (wasFocused){
 try {
 newSearch.focus();
 if (caretStart!=null && caretEnd!=null) newSearch.setSelectionRange(caretStart, caretEnd);
 } catch(_e){}
 }
 }
 const newProfileSel = document.getElementById('npc_profile_filter');
 if (newProfileSel){ newProfileSel.addEventListener('change', function(){ refreshList(1); }); }
 bindAutoLockProfile(document.getElementById('npc_auto_lock_profile'));
 } catch(error) {
 if (error && error.name === 'AbortError') return;
 console.error('NPC profile list refresh failed:', error);
 try {
 const toast = document.getElementById('toast');
 if (toast) {
 toast.querySelector('.message').textContent = 'Unable to refresh NPC profiles. The current list was kept.';
 toast.classList.add('show');
 setTimeout(()=>toast.classList.remove('show'), 3000);
 }
 } catch(_e){}
 }
 }
 // Simple debounce for input
 let debTimer = null;
 function refreshListDebounced(page){
 if (debTimer) clearTimeout(debTimer);
 debTimer = setTimeout(()=>refreshList(page), 500)
 }
 if (searchInput){ searchInput.addEventListener('input', function(){ refreshListDebounced(1); }); }
 const profileSel = document.getElementById('npc_profile_filter');
 if (profileSel){ profileSel.addEventListener('change', function(){ refreshList(1); }); }
 bindNpcLetterButtons(document);
 bindNpcPageButtons(document);
 // Removed alpha toggle; default remains ascending (favorites first)
 // Toggle buttons
 // Filter dropdown toggles
 (function(){
 function bindDropdown(btnId, menuId){
 const btn = document.getElementById(btnId);
 const menu = document.getElementById(menuId);
 if (!btn || !menu) return;
 btn.addEventListener('click', function(e){ e.preventDefault(); e.stopPropagation(); menu.style.display = (menu.style.display==='none'||menu.style.display==='') ? 'block' : 'none'; });
 document.addEventListener('click', function(){ if (menu.style.display==='block') menu.style.display='none'; });
 menu.addEventListener('click', function(e){ e.stopPropagation(); });
 // When any checkbox changes, refetch
 menu.querySelectorAll('input[type="checkbox"]').forEach(cb=> cb.addEventListener('change', function(){ refreshList(1); }));
 }
 bindDropdown('npc_filter_btn_top','npc_filter_menu_top');
 bindDropdown('npc_filter_btn','npc_filter_menu');
 })();
 document.querySelectorAll('[data-favorite-id]').forEach(btn=>{
 btn.addEventListener('click', async function(e){
 e.preventDefault();
 const id = this.getAttribute('data-favorite-id');
 const fd = new FormData(); fd.append('toggle_favorite','1'); fd.append('id', id);
 const res = await fetch('npc_master.php', { method:'POST', body: fd });
 let json={}; try{ json=await res.json(); }catch(_e){}
 if (json && json.ok){
 const active = Number(json.favorite||0)===1;
 this.classList.toggle('active', active);
 this.textContent = active ? '\u2605' : '\u2606';
 try { const toast=document.getElementById('toast'); if (toast){ toast.querySelector('.message').textContent= active?'Marked favorite':'Unfavorited'; toast.classList.add('show'); setTimeout(()=>toast.classList.remove('show'), 1500); } } catch(_e){}
 }
 });
 });
 document.querySelectorAll('[data-lock-id]').forEach(btn=>{
 btn.addEventListener('click', async function(e){
 e.preventDefault();
 const id = this.getAttribute('data-lock-id');
 const fd = new FormData(); fd.append('toggle_lock','1'); fd.append('id', id);
 const res = await fetch('npc_master.php', { method:'POST', body: fd });
 let json={}; try{ json=await res.json(); }catch(_e){}
 if (json && json.ok){
 const active = Number(json.locked||0)===1;
 this.classList.toggle('active', active);
 this.textContent = active ? '\uD83D\uDD12' : '\uD83D\uDD13';
 try { const toast=document.getElementById('toast'); if (toast){ toast.querySelector('.message').textContent= active?'Locked profile':'Unlocked profile'; toast.classList.add('show'); setTimeout(()=>toast.classList.remove('show'), 1500); } } catch(_e){}
 }
 });
 });
 // Receive save events from iframe and update the card inline
 window.addEventListener('message', async function(e){
 const d = e.data || {};
 if (d.type === 'npc_saved'){
 const id = String(d.id||'');
 const data = d.data || {};
 let card = document.getElementById('npc_card_'+id);
 if (!card){
 // Create a new card at the start of the grid
 const grid = document.querySelector('.npc-grid');
 if (grid){
 const div = document.createElement('div');
 div.className = 'npc-card';
 div.id = 'npc_card_'+id;
 div.setAttribute('data-id', id);
 div.innerHTML = `
 <div class="npc-title"><div class="npc-title-left"><span class="npc-name"></span></div><div class="npc-title-actions"><span class="npc-tags-top" style="display:none"></span><a class="btn btn-toggle" href="#" data-favorite-id="${id}" title="Toggle favorite">&#x2606;</a><a class="btn btn-toggle" href="#" data-pick-picture-id="${id}" title="Set picture">&#x1F5BC;&#xFE0F;</a><a class="btn btn-toggle" href="#" data-lock-id="${id}" title="Toggle lock - Locked profiles are protected from history pullback when loading saves">&#x1F513;</a><a class="btn btn-trash" href="#" onclick="if (confirm('Delete this NPC?')) synthManagementPost('npc_master.php', {delete: ${Number(id)}}); return false;" title="Delete">&#x274C;</a></div></div><div class="npc-divider"></div><div class="npc-row"><div class="npc-fields"><div class="npc-line"><span class="npc-muted">Gender:</span><span class="npc-gender"></span></div><div class="npc-line"><span class="npc-muted">Race:</span><span class="npc-race"></span></div><div class="npc-line"><span class="npc-muted">Voice:</span><span class="npc-voiceid"></span></div><div class="npc-line"><span class="npc-muted">RefID:</span><span class="npc-refid"></span></div><div class="npc-line"><span class="npc-muted">Knowledge Tags:</span><span class="npc-worldknowledge"></span></div><div class="npc-line"><span class="npc-muted">Profile:</span><span class="npc-profile"></span></div></div><div class="npc-right"></div></div>
 `;
 grid.prepend(div);
 // Wire edit button
 div.addEventListener('click', function(ev){ if (ev.target.closest('.npc-title-actions')) return; ev.preventDefault(); openModal('npc_master.php?edit='+encodeURIComponent(id)+'&partial=1'); });
 card = div;
 }
 }
 if (card){
 const setText = (sel, val)=>{ const el = card.querySelector(sel); if (el) el.textContent = val==null?'':String(val); };
 setText('.npc-name', data.npc_name);
 setText('.npc-gender', data.gender);
 setText('.npc-race', data.race);
 setText('.npc-voiceid', data.voiceid);
 setText('.npc-refid', data.refid);
 setText('.npc-worldknowledge', (data.worldknowledge_tags==null || String(data.worldknowledge_tags).trim()==='') ? 'none' : data.worldknowledge_tags);
 // Update title tags pill
 try {
 const top = card.querySelector('.npc-title-actions .npc-tags-top');
 const tval = (data.tags||'').trim();
 if (top){
 if (tval){ top.style.display='inline-block'; top.textContent = tval; top.title = 'Use Search to filter by these tags: ' + tval; }
 else { top.style.display='none'; top.textContent=''; top.removeAttribute('title'); }
 }
 } catch(_){}
 const profId = String(data.profile_id||'');
 setText('.npc-profile', PROFILES_BY_ID[profId] || '');
 // Toggle Middle-term memory icon () based on extended_data.middle_term_enabled
 try {
 const mtm = (function(){
 const raw = String(data.extended_data||'').trim(); if (!raw) return 0;
 try { const o = JSON.parse(raw); return (o && Number(o.middle_term_enabled||0)===1) ? 1 : 0; } catch(_e){ return 0; }
 })();
 const left = card.querySelector('.npc-title-left');
 if (left){
 let icon = left.querySelector('.npc-mtm-icon');
 if (mtm){ if (!icon){ icon = document.createElement('span'); icon.className='npc-mtm-icon'; icon.title='Middle-term memory enabled'; icon.textContent='\uD83D\uDCC3'; left.appendChild(icon); } }
 else { if (icon){ icon.remove(); } }
 }
 } catch(_e){}
 // Toggle Individual Memory Bank icon () based on extended_data.individual_memory_enabled
 try {
 const imb = (function(){
 const raw = String(data.extended_data||'').trim(); if (!raw) return 0;
 try { const o = JSON.parse(raw); return (o && Number(o.individual_memory_enabled||0)===1) ? 1 : 0; } catch(_e){ return 0; }
 })();
 const left = card.querySelector('.npc-title-left');
 if (left){
 let icon = left.querySelector('.npc-imb-icon');
 if (imb){ if (!icon){ icon = document.createElement('span'); icon.className='npc-imb-icon'; icon.title='Individual memory bank enabled'; icon.textContent='\uD83E\uDDE0'; left.appendChild(icon); } }
 else { if (icon){ icon.remove(); } }
 }
 } catch(_e){}
 // Toggle Auto Diary icon () based on extended_data.auto_diary_enabled
 try {
 const ad = (function(){
 const raw = String(data.extended_data||'').trim(); if (!raw) return 0;
 try { const o = JSON.parse(raw); return (o && Number(o.auto_diary_enabled||0)===1) ? 1 : 0; } catch(_e){ return 0; }
 })();
 const left = card.querySelector('.npc-title-left');
 if (left){
 let icon = left.querySelector('.npc-ad-icon');
 if (ad){ if (!icon){ icon = document.createElement('span'); icon.className='npc-ad-icon'; icon.title='Auto diary enabled'; icon.textContent='\uD83D\uDCD9'; left.appendChild(icon); } }
 else { if (icon){ icon.remove(); } }
 }
 } catch(_e){}
 // Toggle Auto Greeting icon () based on extended_data.salutation_after_a_while
 try {
 const sal = (function(){
 const raw = String(data.extended_data||'').trim(); if (!raw) return 0;
 try { const o = JSON.parse(raw); return (o && Number(o.salutation_after_a_while||0)===1) ? 1 : 0; } catch(_e){ return 0; }
 })();
 const left = card.querySelector('.npc-title-left');
 if (left){
 let icon = left.querySelector('.npc-sal-icon');
 if (sal){ if (!icon){ icon = document.createElement('span'); icon.className='npc-sal-icon'; icon.title='Auto Greeting enabled'; icon.textContent='\uD83D\uDC4B'; left.appendChild(icon); } }
 else { if (icon){ icon.remove(); } }
 }
 } catch(_e){}
 // Fetch and render race icon into the right container
 try {
 const race = (data.race||'');
 const res = await fetch('npc_master.php?race_icon=1&race='+encodeURIComponent(race)+"&id="+id);
 const j = await res.json();
 const right = card.querySelector('.npc-right');
 if (right){
 right.innerHTML = '';
 if (j && j.url){ right.innerHTML = '<img class="npc-race-art" alt="Race icon" src="'+j.url+'" />'; }
 }
 } catch(_e){}
 }
 closeModal();
 try { const toast=document.getElementById('toast'); if (toast){ toast.querySelector('.message').textContent='NPC saved'; toast.classList.add('show'); setTimeout(()=>toast.classList.remove('show'), 2000); } } catch(_e){}
 }
 });
})();

// NPC Export/Import functionality
(function(){
 // Export button in modal header
 const exportBtn = document.getElementById('npc_modal_export');
 if (exportBtn) {
 exportBtn.addEventListener('click', function(){
 const id = window.CURRENT_NPC_ID;
 if (!id) { alert('No NPC selected. Save the NPC first before exporting.'); return; }
 // Trigger download by navigating to export URL
 window.location.href = 'npc_master.php?export=' + id;
 });
 }

 // Import Bio to current NPC button in modal header (only for existing NPCs)
 const importToBtn = document.getElementById('npc_modal_import_to');
 if (importToBtn) {
 importToBtn.addEventListener('click', function(){
 const id = window.CURRENT_NPC_ID;
 if (!id) { alert('No NPC selected. Save the NPC first before importing.'); return; }

 // Create file input
 const input = document.createElement('input');
 input.type = 'file';
 input.accept = '.json';
 input.style.display = 'none';
 document.body.appendChild(input);

 input.addEventListener('change', async function(){
 if (!input.files || !input.files[0]) return;

 const file = input.files[0];
 const text = await file.text();

 try {
 const data = JSON.parse(text);
 if (!confirm('Import biography from "' + (data.npc_name || 'Unknown') + '" to this NPC?\n\nThis will overwrite the current NPC\'s biography fields (personality, appearance, skills, etc.) but keep the name.')) {
 return;
 }

 const formData = new FormData();
 formData.append('import_npc', '1');
 formData.append('import_data', text);
 formData.append('target_id', id);

 const res = await fetch('npc_master.php', { method: 'POST', body: formData });
 const result = await res.json();

 if (result.ok) {
 alert(result.message || 'Biography imported successfully');
 location.reload();
 } else {
 alert('Error: ' + (result.error || 'Import failed'));
 }
 } catch(e) {
 alert('Error parsing JSON file: ' + e.message);
 } finally {
 document.body.removeChild(input);
 }
 });

 input.click();
 });
 }

 // Import NPC button in toolbar (create new NPC from JSON)
 function bindNpcImportButton(btn){
 if (!btn) return;
 btn.addEventListener('click', function(){
 // Create file input
 const input = document.createElement('input');
 input.type = 'file';
 input.accept = '.json';
 input.style.display = 'none';
 document.body.appendChild(input);

 input.addEventListener('change', async function(){
 if (!input.files || !input.files[0]) return;

 const file = input.files[0];
 const text = await file.text();

 try {
 const data = JSON.parse(text);
 const originalName = data.npc_name || '';

 // Show dialog to confirm or change name
 const newName = prompt(
 'Import NPC from file.\n\n' +
 'Original name: ' + (originalName || '(none)') + '\n\n' +
 'Enter NPC name (leave as-is or change for renamed NPCs):',
 originalName
 );

 if (newName === null) {
 // User cancelled
 return;
 }

 if (!newName.trim()) {
 alert('NPC name is required');
 return;
 }

 const formData = new FormData();
 formData.append('import_npc', '1');
 formData.append('import_data', text);
 formData.append('new_name', newName.trim());

 const res = await fetch('npc_master.php', { method: 'POST', body: formData });
 const result = await res.json();

 if (result.ok) {
 alert(result.message || 'NPC imported successfully');
 location.reload();
 } else {
 alert('Error: ' + (result.error || 'Import failed'));
 }
 } catch(e) {
 alert('Error parsing JSON file: ' + e.message);
 } finally {
 document.body.removeChild(input);
 }
 });

 input.click();
 });
 }
 window.bindNpcImportButton = bindNpcImportButton;
 bindNpcImportButton(document.getElementById('npc_import_btn'));
})();

</script><?php
 // Provides a JSON editor for metadata field and form consolidation function (only needed if metadata field is present)
 // Hide metadata editor in modal partial view
 if (!(isset($_GET['partial']) && $_GET['partial']=='1')) {
 include(__DIR__."/tmpl/metadata_json_editor.php");
 }
// Provides Datatables
 include(__DIR__."/tmpl/data_tables.php");
?><div id="toast" class="toast-notification"><span class="message"></span></div></main><?php
include(__DIR__.DIRECTORY_SEPARATOR."../tmpl/footer.html");
$buffer = ob_get_contents();
ob_end_clean();
$title = $TITLE;
$buffer = preg_replace('/(<title>)(.*?)(<\/title>)/i', '$1' . $title . '$3', $buffer);
echo $buffer;
?>
