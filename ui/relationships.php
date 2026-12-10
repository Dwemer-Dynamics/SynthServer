<?php
/**
 * Relationships: the authored relationships of a playthrough (docs/AUTHORED-RELATIONSHIPS.md).
 *
 * Pick a playthrough and an NPC, then the NPC it sees: the form reads and replaces that one directed pair through
 * /api/v1/edit/playthrough/{playthrough_id}/relationships. Saves send the revision they were read at, so a second editor's
 * save is never overwritten (stale_revision). Private notes are for the author and never reach a prompt. The build preview
 * asks the relationship connector for proposals from recent heard lines; it stores nothing, and a proposal only fills the
 * form. Characters are core_actor_identity ids of the playthrough; the player is never a pair member here.
 */

$enginePath = __DIR__ . DIRECTORY_SEPARATOR . ".." . DIRECTORY_SEPARATOR;

require_once($enginePath . "lib" . DIRECTORY_SEPARATOR . "runtime_bootstrap.php");
require_once($enginePath . "managers" . DIRECTORY_SEPARATOR . "Relationships" . DIRECTORY_SEPARATOR . "Native" . DIRECTORY_SEPARATOR . "relationship_runtime.php");
require_once($enginePath . "managers" . DIRECTORY_SEPARATOR . "Relationships" . DIRECTORY_SEPARATOR . "Legacy" . DIRECTORY_SEPARATOR . "RelationshipManager.php");
synthRuntimeBootstrap($enginePath, [
 'load_general_settings' => true,
 'load_player_name' => true,
 'load_narrator' => true,
]);

$scriptPath = $_SERVER['SCRIPT_NAME'];
$uiPos = strpos($scriptPath, '/ui/');
if ($uiPos !== false) { $webRoot = substr($scriptPath, 0, $uiPos); } else { $webRoot = ''; }
if ($webRoot == '/') $webRoot = '';
$webRoot = rtrim($webRoot, '/');

$e = static fn($value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
$playthroughs = [];
$characters = [];
$loadedPlaythrough = null;
$readFailed = false;
try {
 \Synth\Core\DbManager\Database::boot(\Synth\Bootstrap::db());
 $dao = \Synth\Core\DbManager\Dao\RelationshipConfigDao::current();
 $playthroughs = $dao->playthroughs();
 $loadedPlaythrough = $dao->loadedPlaythroughId();
} catch (\Throwable $error) {
 $readFailed = true;
 \Synth\Lib\Logger::log(\Synth\Lib\Logger::ERROR, 'edit', 'relationships page read failed: ' . get_class($error));
}
$known = array_column($playthroughs, 'playthrough_id');
$requested = is_string($_GET['playthrough'] ?? null) ? $_GET['playthrough'] : '';
$playthrough = in_array($requested, $known, true) ? $requested : (in_array($loadedPlaythrough, $known, true) ? $loadedPlaythrough : ($known[0] ?? ''));
if ($playthrough !== '' && !$readFailed) {
 try {
  $characters = $dao->nonPlayerCharacters($playthrough);
 } catch (\Throwable $error) {
  $readFailed = true;
  \Synth\Lib\Logger::log(\Synth\Lib\Logger::ERROR, 'edit', 'relationships page read failed: ' . get_class($error));
 }
}
$ids = array_column($characters, 'id');
$source = (int) ($_GET['source'] ?? 0);
$source = in_array($source, $ids, true) ? $source : 0;
$enabled = function_exists('synthRelationshipSettingEnabled') ? synthRelationshipSettingEnabled() : null;
$connectorId = \Synth\Managers\Relationships\RelationshipSettings::connectorId();

$TITLE = "SYNTH - Relationships";
$isEmbedded = (isset($_GET['embed']) && $_GET['embed']);
$jsonFlags = JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;

ob_start();
include(__DIR__.DIRECTORY_SEPARATOR."tmpl".DIRECTORY_SEPARATOR."head.html");
?><link rel="stylesheet" href="<?php echo $webRoot; ?>/ui/css/main.css"><style>
footer { display: <?php echo $isEmbedded ? 'none' : 'block'; ?>; }
.rel-bar { display: flex; flex-wrap: wrap; gap: 10px; align-items: end; margin-bottom: 12px; }
.rel-bar label, .rel-form label { display: flex; flex-direction: column; gap: 3px; font-size: 0.85em; color: #aaa; }
.rel-bar select, .rel-form input, .rel-form select, .rel-form textarea {
 padding: 6px 8px; border-radius: 4px; border: 1px solid #666; background: #2a2a2a; color: #f8f9fa; font-size: 0.95rem;
}
.rel-bar select { min-width: 200px; max-width: 100%; }
.rel-status { color: #aaa; font-size: 0.85em; margin-bottom: 10px; }
.rel-status strong { color: var(--synth-accent); }
.rel-grid { display: grid; grid-template-columns: minmax(220px, 1fr) minmax(0, 2fr); gap: 14px; align-items: start; }
.rel-panel { background: #222; border: 1px solid #3a3a3a; border-radius: 6px; padding: 10px; min-width: 0; }
.rel-panel h2 { font-size: 1em; margin: 0 0 8px; color: var(--synth-accent); }
.rel-list { list-style: none; margin: 0; padding: 0; max-height: 420px; overflow-x: hidden; overflow-y: auto; }
.rel-panel .rel-list button { display: block; box-sizing: border-box; width: 100%; margin: 0; text-align: left; background: none; border: 0; border-bottom: 1px solid #333; border-radius: 0; color: #ddd; padding: 6px 4px; cursor: pointer; }
.rel-panel .rel-list button:hover, .rel-panel .rel-list button[aria-current="true"] { background: #2d2d2d; color: #fff; }
.rel-list small { color: #999; }
.rel-form { display: grid; gap: 8px; }
.rel-form textarea { width: 100%; min-height: 60px; resize: vertical; }
.rel-row { display: flex; flex-wrap: wrap; gap: 10px; }
.rel-row > label { flex: 1 1 160px; }
.rel-count { color: #888; font-size: 0.8em; align-self: flex-end; }
.rel-private { color: #f59e0b; }
.rel-check { flex-direction: row !important; align-items: center; gap: 6px !important; }
.rel-actions { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; }
.btn-base { cursor: pointer; padding: 6px 10px; border-radius: 4px; border: 1px solid #666; background: #2a2a2a; color: #f8f9fa; }
.btn-primary { background: #204e7a; color: #fff; }
.btn-primary:hover { background: #2a5e8a; }
.btn-base:disabled { opacity: 0.5; cursor: default; }
.rel-notice { padding: 6px 10px; border-radius: 4px; border: 1px solid #555; background: #262626; font-size: 0.9em; display: none; }
.rel-notice.error { border-color: #b45353; color: #f3b0b0; }
.rel-notice.ok { border-color: #3f7a4f; color: #b6e3c1; }
.rel-signals { border: 1px solid #333; border-radius: 4px; padding: 8px; }
.rel-signals legend { font-size: 0.85em; color: #aaa; float: none; width: auto; padding: 0 4px; margin: 0; }
.rel-proposal { border-top: 1px solid #333; padding: 6px 0; font-size: 0.9em; }
.rel-empty { color: #888; font-size: 0.9em; }
@media (max-width: 760px) {
 .rel-grid { grid-template-columns: 1fr; }
 .rel-list { max-height: 220px; }
 .rel-bar select { min-width: 0; width: 100%; }
 .rel-bar label { flex: 1 1 100%; }
}
</style><main><?php echo synth_page_head('Relationships', 'How each NPC sees another: authored background, a baseline the evaluator starts from, and an optional lock.'); ?><?php if ($readFailed): ?><div class="rel-notice error" style="display:block">The relationships could not be read. Check Server Logs.</div><?php elseif ($playthroughs === []): ?><p class="rel-empty">No playthrough has characters yet. Characters appear here once the game has sent them.</p><?php else: ?><form class="rel-bar" method="get" action=""><?php if ($isEmbedded): ?><input type="hidden" name="embed" value="1"><?php endif; ?><label>Playthrough<select name="playthrough" onchange="this.form.source.value='';this.form.submit()"><?php foreach ($playthroughs as $row): ?><option value="<?php echo $e($row['playthrough_id']); ?>"<?php echo $row['playthrough_id'] === $playthrough ? ' selected' : ''; ?>><?php echo $e($row['playthrough_id']); ?> (<?php echo (int) $row['characters']; ?>)<?php echo $row['playthrough_id'] === $loadedPlaythrough ? ' · loaded' : ''; ?></option><?php endforeach; ?></select></label><label>NPC<select name="source" onchange="this.form.submit()"><option value="">Choose an NPC…</option><?php foreach ($characters as $row): ?><option value="<?php echo (int) $row['id']; ?>"<?php echo $row['id'] === $source ? ' selected' : ''; ?>><?php echo $e($row['name'] !== '' ? $row['name'] : '#' . $row['id']); ?></option><?php endforeach; ?></select></label><noscript><button class="btn-base" type="submit">Show</button></noscript></form><div class="rel-status">Relationship system <strong><?php echo $enabled === null ? 'unknown' : ($enabled ? 'on' : 'off'); ?></strong> · evaluation connector <strong><?php echo $connectorId === null ? 'not set' : '#' . (int) $connectorId; ?></strong><span id="rel-attitude"></span></div><?php if ($source === 0): ?><p class="rel-empty">Choose an NPC to see and edit how it sees others.</p><?php else: ?><div class="rel-grid"><section class="rel-panel" aria-labelledby="rel-list-title"><h2 id="rel-list-title">Sees</h2><label style="font-size:.85em;color:#aaa;display:flex;flex-direction:column;gap:3px;margin-bottom:8px">Another NPC<select id="rel-target"><option value="">Choose…</option><?php foreach ($characters as $row): if ($row['id'] === $source) continue; ?><option value="<?php echo (int) $row['id']; ?>"><?php echo $e($row['name'] !== '' ? $row['name'] : '#' . $row['id']); ?></option><?php endforeach; ?></select></label><ul class="rel-list" id="rel-list"><li class="rel-empty">Loading…</li></ul></section><section class="rel-panel" aria-labelledby="rel-form-title"><h2 id="rel-form-title">Choose another NPC</h2><div class="rel-notice" id="rel-notice" role="status"></div><form class="rel-form" id="rel-form" hidden><label>Relation detail <span class="rel-count" data-for="relation_detail"></span><textarea name="relation_detail" maxlength="512" rows="2"></textarea></label><label>Custom info <span class="rel-count" data-for="custom_info"></span><textarea name="custom_info" maxlength="4096" rows="3"></textarea></label><label><span>Private notes <span class="rel-private">— for you only, never sent to the model</span></span><span class="rel-count" data-for="private_notes"></span><textarea name="private_notes" maxlength="4096" rows="2"></textarea></label><div class="rel-row"><label>Baseline type<input name="baseline_type" maxlength="50" list="rel-types" autocomplete="off"></label><label>Baseline affinity (−100 to 100)<input name="baseline_affinity" type="number" min="-100" max="100" step="1"></label><label class="rel-check"><input name="automatic_updates_locked" type="checkbox"> Lock: the evaluator never changes this pair</label></div><datalist id="rel-types"><?php foreach (\RelationshipManager::TYPES as $type): ?><option value="<?php echo $type; ?>"><?php endforeach; ?></datalist><fieldset class="rel-signals"><legend>Signals (optional)</legend><div class="rel-row"><label>Last<input name="signal_last" maxlength="240"></label><label>Best<input name="signal_best" maxlength="240"></label><label>Worst<input name="signal_worst" maxlength="240"></label></div><div class="rel-row"><label>Best change<input name="signal_best_delta" type="number" min="-100" max="100" step="1"></label><label>Worst change<input name="signal_worst_delta" type="number" min="-100" max="100" step="1"></label></div></fieldset><div class="rel-actions"><button class="btn-base btn-primary" type="submit" id="rel-save">Save</button><button class="btn-base" type="button" id="rel-defaults">Reset to defaults</button><button class="btn-base" type="button" id="rel-reload">Reload</button><span class="rel-count" id="rel-revision"></span></div></form><div id="rel-preview-wrap" style="margin-top:12px"><div class="rel-actions"><button class="btn-base" type="button" id="rel-preview"<?php echo $connectorId === null ? ' disabled title="Set the relationship evaluation connector first"' : ''; ?>>Build preview from recent lines</button><span class="rel-count">Asks the relationship connector. Nothing is stored; a proposal only fills the form.</span></div><div id="rel-proposals"></div></div></section></div><?php endif; ?><?php endif; ?></main><script>
(function () {
 const base = <?php echo json_encode($webRoot . '/api/index.php/v1/edit/playthrough/' . rawurlencode($playthrough) . '/relationships/' . $source, $jsonFlags); ?>;
 const source = <?php echo (int) $source; ?>;
 if (!source) return;
 const form = document.getElementById('rel-form');
 const notice = document.getElementById('rel-notice');
 const title = document.getElementById('rel-form-title');
 const picker = document.getElementById('rel-target');
 const list = document.getElementById('rel-list');
 const defaults = {relation_detail: '', custom_info: '', private_notes: '', automatic_updates_locked: false, baseline_affinity: 0, baseline_type: 'neutral',
  signals: {last: '', best: '', worst: '', best_delta: null, worst_delta: null}};
 let target = 0;
 let revision = 0;

 function say(text, kind) {
  notice.textContent = text || '';
  notice.className = 'rel-notice' + (kind ? ' ' + kind : '');
  notice.style.display = text ? 'block' : 'none';
 }
 async function call(path, options) {
  const init = Object.assign({credentials: 'same-origin', cache: 'no-store', headers: {'Accept': 'application/json'}}, options || {});
  if (init.body !== undefined) init.headers = {'Accept': 'application/json', 'Content-Type': 'application/json', 'X-Synth-Request': 'edit-api'};
  let response;
  try {
   response = await fetch(base + path, init);
  } catch (error) {
   return {status: 0, body: {ok: false, error: 'The server could not be reached.'}};
  }
  let body = null;
  try { body = await response.json(); } catch (error) { body = {ok: false, error: 'The server answered with an unreadable reply.'}; }
  return {status: response.status, body: body || {}};
 }
 function counts() {
  form.querySelectorAll('.rel-count[data-for]').forEach(function (span) {
   const field = form.elements[span.dataset.for];
   span.textContent = Array.from(field.value).length + ' / ' + field.maxLength;
  });
 }
 function fill(item) {
  form.elements.relation_detail.value = item.relation_detail;
  form.elements.custom_info.value = item.custom_info;
  form.elements.private_notes.value = item.private_notes;
  form.elements.baseline_type.value = item.baseline_type;
  form.elements.baseline_affinity.value = item.baseline_affinity;
  form.elements.automatic_updates_locked.checked = !!item.automatic_updates_locked;
  const s = item.signals || defaults.signals;
  form.elements.signal_last.value = s.last;
  form.elements.signal_best.value = s.best;
  form.elements.signal_worst.value = s.worst;
  form.elements.signal_best_delta.value = s.best_delta === null ? '' : s.best_delta;
  form.elements.signal_worst_delta.value = s.worst_delta === null ? '' : s.worst_delta;
  counts();
 }
 function show(body) {
  revision = body.item.revision;
  title.textContent = (body.source_name || ('#' + source)) + ' sees ' + (body.target_name || ('#' + target));
  document.getElementById('rel-revision').textContent = body.item.stored ? 'Revision ' + revision : 'Not stored yet (defaults)';
  const lock = body.automatic_lock && body.automatic_lock.locked ? ' The NPC\'s automatic relationship updates are paused.' : '';
  fill(body.item);
  form.hidden = false;
  return lock;
 }
 async function openPair(id) {
  target = id;
  picker.value = String(id);
  list.querySelectorAll('button').forEach(function (b) { b.setAttribute('aria-current', b.dataset.id === String(id) ? 'true' : 'false'); });
  say('Loading…');
  const answer = await call('/' + id);
  if (!answer.body.ok) { form.hidden = true; say(answer.body.error || 'The relationship could not be read.', 'error'); return; }
  const lock = show(answer.body);
  say(lock, lock ? 'error' : '');
 }
 function delta(value) {
  if (value.trim() === '') return null;
  return Number(value);
 }
 function payload() {
  return {relation_detail: form.elements.relation_detail.value, custom_info: form.elements.custom_info.value,
   private_notes: form.elements.private_notes.value, automatic_updates_locked: form.elements.automatic_updates_locked.checked,
   baseline_affinity: Number(form.elements.baseline_affinity.value || 0), baseline_type: form.elements.baseline_type.value.trim(),
   signals: {last: form.elements.signal_last.value, best: form.elements.signal_best.value, worst: form.elements.signal_worst.value,
    best_delta: delta(form.elements.signal_best_delta.value), worst_delta: delta(form.elements.signal_worst_delta.value)},
   expected_revision: revision};
 }
 async function loadList() {
  const answer = await call('?limit=200');
  list.textContent = '';
  if (!answer.body.ok) { list.innerHTML = '<li class="rel-empty"></li>'; list.firstChild.textContent = answer.body.error || 'The list could not be read.'; return; }
  if (!answer.body.items.length) { list.innerHTML = '<li class="rel-empty">Nothing authored yet. Choose another NPC above.</li>'; return; }
  answer.body.items.forEach(function (item) {
   const li = document.createElement('li');
   const button = document.createElement('button');
   button.type = 'button';
   button.dataset.id = String(item.target_character_id);
   button.setAttribute('aria-current', item.target_character_id === target ? 'true' : 'false');
   button.textContent = item.target_name || ('#' + item.target_character_id);
   const small = document.createElement('small');
   small.textContent = ' ' + item.baseline_type + ' ' + (item.baseline_affinity > 0 ? '+' : '') + item.baseline_affinity + (item.automatic_updates_locked ? ' · locked' : '');
   button.appendChild(small);
   button.onclick = function () { openPair(item.target_character_id); };
   li.appendChild(button);
   list.appendChild(li);
  });
 }
 async function loadAttitude() {
  const answer = await call('/player-attitude');
  const span = document.getElementById('rel-attitude');
  if (!answer.body.ok) { span.textContent = ''; return; }
  const a = answer.body.attitude || {};
  if (a.status === 'not_loaded') { span.textContent = ' · attitude to the player: playthrough not loaded'; return; }
  span.textContent = ' · attitude to the player: ' + a.type + ' ' + (a.affinity > 0 ? '+' : '') + a.affinity + (a.status === 'neutral' ? ' (neutral, never evaluated)' : '');
 }

 picker.onchange = function () { if (picker.value) openPair(Number(picker.value)); };
 form.addEventListener('input', counts);
 document.getElementById('rel-reload').onclick = function () { if (target) openPair(target); };
 document.getElementById('rel-defaults').onclick = function () { fill(defaults); say('Defaults filled in. Save to store them.'); };
 form.onsubmit = async function (event) {
  event.preventDefault();
  if (!target) return;
  const save = document.getElementById('rel-save');
  save.disabled = true;
  const answer = await call('/' + target, {method: 'PUT', body: JSON.stringify(payload())});
  save.disabled = false;
  if (answer.body.ok) {
   show(answer.body);
   say(answer.body.changed ? 'Saved.' : 'Nothing changed.', 'ok');
   loadList();
   return;
  }
  if (answer.body.code === 'stale_revision') {
   say('Another edit was saved first. Your draft is still in the form; Reload shows the stored values (revision ' + answer.body.item.revision + ').', 'error');
   return;
  }
  say(answer.body.error || 'The relationship was not saved.', 'error');
 };
 document.getElementById('rel-preview').onclick = async function () {
  const button = this;
  const box = document.getElementById('rel-proposals');
  button.disabled = true;
  box.textContent = 'Asking the relationship connector…';
  const answer = await call('/build-preview', {method: 'POST', body: '{}'});
  button.disabled = false;
  box.textContent = '';
  if (!answer.body.ok) { box.textContent = answer.body.error || 'The preview failed.'; return; }
  if (!answer.body.proposals.length) { box.textContent = 'No proposals from ' + answer.body.event_count + ' lines.'; return; }
  answer.body.proposals.forEach(function (p) {
   const row = document.createElement('div');
   row.className = 'rel-proposal';
   const text = document.createElement('span');
   text.textContent = (p.target_name || ('#' + p.target_character_id)) + ': ' + p.relation_type + ' ' + (p.affinity > 0 ? '+' : '') + p.affinity + (p.reason ? ' — ' + p.reason : '') + ' ';
   const use = document.createElement('button');
   use.type = 'button';
   use.className = 'btn-base';
   use.textContent = 'Use in form';
   use.onclick = async function () {
    if (target !== p.target_character_id) await openPair(p.target_character_id);
    if (form.hidden) return;
    form.elements.baseline_type.value = p.relation_type;
    form.elements.baseline_affinity.value = p.affinity;
    counts();
    say('Proposal filled in. Review and Save to store it.');
   };
   row.append(text, use);
   box.appendChild(row);
  });
 };
 loadList();
 loadAttitude();
})();
</script><?php
include(__DIR__.DIRECTORY_SEPARATOR."tmpl".DIRECTORY_SEPARATOR."footer.html");
$buffer = ob_get_contents();
ob_end_clean();
$buffer = preg_replace('/(<title>)(.*?)(<\/title>)/i', '$1' . $TITLE . '$3', $buffer);
echo $buffer;
?>
