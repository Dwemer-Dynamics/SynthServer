<?php

/* Definitions and main includes */
error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');

@define("STOPALL_MAGIC_WORD", "/wake up/i");

@define("MAXIMUM_SENTENCE_SIZE", 125);
@define("MINIMUM_SENTENCE_SIZE", 75);

date_default_timezone_set('America/Los_Angeles');

if (!function_exists('mb_scrub')) {
    function mb_scrub($string, $encoding = null)
    {
        return is_string($string) ? $string : '';
    }
}

\Synth\Bootstrap::set('AVOID_TTS_CACHE', true);
\Synth\Bootstrap::set('SYNTH_NO_EXAMPLES', true); // Keep prompt examples disabled for the SYNTH runtime.
\Synth\Bootstrap::set('MEMORY_THRESHOLD_MODIFIER', 0);    // POST MEMORY
\Synth\Bootstrap::set('fallout_start_date', '2287-10-23 00:00:00'); // Fallout 4 start period used for in-game date conversion.
\Synth\Bootstrap::set('SYNTH_GAME_ID', "fo4");
\Synth\Bootstrap::set('SYNTH_WORLD_NAME', "Commonwealth");
\Synth\Bootstrap::set('WORLDKNOWLEDGE_HINT', "");
\Synth\Bootstrap::set('WORLDKNOWLEDGE_INJECTED_TOPICS', []);
\Synth\Bootstrap::forget('_JSON_BUFFER');
\Synth\Bootstrap::set('SEMAPHORES_TIMEOUT', 300);
\Synth\Bootstrap::set('TTS_INJECT_NONVERBAL_VOCALIZATION', true); // Spice the TTS with non-verbal vocalization when expressing strong emotion.
\Synth\Bootstrap::set('use_emotions_expression', true);


// Cooldown for some actions
$COOLDOWNMAP=[];

$path = dirname((__FILE__)) . DIRECTORY_SEPARATOR;
\Synth\Bootstrap::set('ENGINE_PATH', $path);

require_once($path . "lib/runtime_bootstrap.php");
require_once($path . "managers/ListenerManager/Native/request.php");
require_once($path . "managers/MessageHandler/Native/response.php");
require_once($path . "managers/MessageHandler/Native/synth_protocol_state.php");
require_once($path . "managers/PromptManager/Native/synth_equipment_prompt.php");
require_once($path . "managers/CharacterManager/Native/synth_npc_identity.php");
require_once($path . "managers/TtsStudio/Native/player_tts_helpers.php");
synthRuntimeBootstrap($path, [
    'load_general_settings' => true,
    'load_stt_connector' => true,
    'load_player_name' => true,
    'load_narrator' => true,
    'run_db_updates' => false,
]);
require_once($path . "workers/Player2/Native/player2_health.php");
require_once($path . "managers/ServerStatus/Native/auditing.php");
require_once($path . "drivers/llm/Native/model_dynmodel.php");
require_once($path . "drivers/llm/Native/minimet5_service.php");
require_once($path . "lib/data_functions.php");
require_once($path . "lib/chat_helper_functions.php");
require_once($path . "drivers/llm/Native/lazy_xml.php");
require_once($path . "managers/MemoryManager/Native/memory_helper_vectordb.php");
require_once($path . "drivers/llm/Native/llm_randomizer.php");
require_once($path . "managers/ContextManager/Native/utils_game_timestamp.php");
require_once($path . "lib/legacy_logger.php");
require_once($path . "managers/SaveState/Native/save_rollback.php");
require_once($path . "processor/captured_dialogue.php");

// New profile system
require_once($path . "managers/ServerStatus/Native/semaphore_manager.class.php");

// Normalize the structured JSON request into the internal $gameRequest tuple.
$cooldownPeriod = 600;


if (php_sapi_name()=="cli" && !getenv('PHPUNIT_TEST')) {
    // You can run this script directly with php: main.php "Player text"
    \Synth\Bootstrap::set('db', new sql());
    $db = \Synth\Bootstrap::db();

    $newestTimes=\Synth\Core\DbManager\Dao\ContextEventDao::current($db)->newestTimes();
    $res=[["ts"=>$newestTimes["ts"]+2,"gamets"=>$newestTimes["gamets"]+2]];



    $synthRequestEvent = synth_normalize_json_event([
        "schema" => "synth.input.v1",
        "type" => "inputtext",
        "ts" => $res[0]["ts"],
        "gamets" => $res[0]["gamets"],
        "player" => [
            "name" => \Synth\Bootstrap::config("PLAYER_NAME") ?? "Player",
        ],
        "target" => [
            "name" => \Synth\Bootstrap::config("SYNTH_NAME") ?? "The Narrator",
        ],
        "text" => $argv[1] ?? "",
        "game" => "fo4",
        "response_format" => "json",
    ]);
    $receivedData = synth_event_to_received_data($synthRequestEvent);
    \Synth\Bootstrap::set('SYNTH_REQUEST_EVENT', $synthRequestEvent);
    \Synth\Bootstrap::set('SYNTH_RESPONSE_FORMAT', "json");
    synthRuntimeSetActiveProfile($argv[2] ?? '');
    \Synth\Bootstrap::set('FUNCTIONS_ARE_ENABLED', true);

    \Synth\Bootstrap::forget('db');
} else {
    $synthRequestEvent = synth_decode_event_from_request($synthIngressEvent ?? null);
    if (!empty($synthRequestEvent["request_id"])) {
        Logger::setRequestId((string)$synthRequestEvent["request_id"]);
    } elseif (!empty($synthRequestEvent["payload"]["request_id"])) {
        Logger::setRequestId((string)$synthRequestEvent["payload"]["request_id"]);
    } else {
        Logger::bootstrapRequestId("main");
    }
    $receivedData = mb_scrub(synth_event_to_received_data($synthRequestEvent));
    \Synth\Bootstrap::set('SYNTH_REQUEST_EVENT', $synthRequestEvent);
    \Synth\Bootstrap::set('SYNTH_RESPONSE_FORMAT', "json");
    $acceptHeader = strtolower((string)($_SERVER["HTTP_ACCEPT"] ?? ""));
    $streamHeader = strtolower((string)($_SERVER["HTTP_X_SYNTH_STREAM"] ?? ""));
    \Synth\Bootstrap::set('SYNTH_RESPONSE_STREAMING', synth_should_stream_json_response(
        $synthRequestEvent,
        $acceptHeader,
        $streamHeader
    ));

    // Runtime profile is resolved from JSON payload data later in the pipeline.

}


if (!isset($FUNCTIONS_ARE_ENABLED)) {
    $FUNCTIONS_ARE_ENABLED=false;
}

if (!function_exists('synthSummarizePlayerConsumedPayload')) {
function synthSummarizePlayerConsumedPayload(string $rawPayload): string
{
    $payload = json_decode($rawPayload, true);
    if (!is_array($payload)) {
        return $rawPayload;
    }

    $text = trim((string)($payload["text"] ?? ""));
    if ($text !== "") {
        return $text;
    }

    $playerName = trim((string)($payload["player"] ?? (\Synth\Bootstrap::config("PLAYER_NAME") ?? "The Sole Survivor")));
    $itemNames = [];
    foreach (($payload["items"] ?? []) as $item) {
        if (!is_array($item)) {
            continue;
        }
        $name = trim((string)($item["name"] ?? ""));
        if ($name !== "") {
            $itemNames[] = $name;
        }
    }
    if (empty($itemNames) && isset($payload["item"]) && is_array($payload["item"])) {
        $name = trim((string)($payload["item"]["name"] ?? ""));
        if ($name !== "") {
            $itemNames[] = $name;
        }
    }
    if (empty($itemNames)) {
        return $rawPayload;
    }

    if (count($itemNames) === 1) {
        $itemText = $itemNames[0];
    } elseif (count($itemNames) === 2) {
        $itemText = $itemNames[0] . " and " . $itemNames[1];
    } else {
        $last = array_pop($itemNames);
        $itemText = implode(", ", $itemNames) . ", and " . $last;
    }

    return $playerName . " consumed " . $itemText;
}
}


while (!getenv('PHPUNIT_TEST') && ob_get_length() && ob_end_clean())	;
if (!getenv('PHPUNIT_TEST')) {
    synth_start_json_response_buffer();
}
ignore_user_abort(true);
set_time_limit(1200);

$momentum=time();
\Synth\Bootstrap::set('runid', uniqid("run_",false));
// Array with sentences talked so far
$talkedSoFar = array();

// Array with sentences sent so far
$alreadysent = array();

// Array with parameters to override
$overrideParameters=array();

$ERROR_TRIGGERED=false;

$LAST_ROLE="user";

// SCRIPT LINE QUEUE
\Synth\Bootstrap::set('SCRIPTLINE_EXPRESSION', "");
\Synth\Bootstrap::set('SCRIPTLINE_LISTENER', "");
\Synth\Bootstrap::set('SCRIPTLINE_ANIMATION', "");

\Synth\Bootstrap::set('TTS_FFMPEG_FILTERS', []);

/**********************
MAIN FLOW
***********************/

if (\Synth\Bootstrap::has('SYNTH_REQUEST_EVENT') && is_array(\Synth\Bootstrap::requestEvent())) {
    $gameRequest = synth_event_to_game_request(\Synth\Bootstrap::requestEvent());
} else {
    $gameRequest = ["", "", "", ""];
}
\Synth\Bootstrap::bind('gameRequest', $gameRequest);
\Synth\Bootstrap::forget('SYNTH_TURN_PEOPLE_SNAPSHOT');


$startTime = microtime(true);
\Synth\Bootstrap::set('SYNTH_TURN_START_TIME', $startTime);
//error_log("Audit run ID: " . \Synth\Bootstrap::config("AUDIT_RUNID"). " ({$gameRequest[0]}) started: ".$startTime);
\Synth\Bootstrap::set('AUDIT_RUNID_REQUEST', $gameRequest[0]);

$gameRequest[0] = strtolower($gameRequest[0]); // Who put 'diary' uppercase?
if (PHP_SAPI !== 'cli' && !getenv('PHPUNIT_TEST') && $gameRequest[0] !== 'request') {
    synthPlayer2HealthMarkGameActivity();
}
Logger::phaseStart("turn", [
    "type" => $gameRequest[0],
    "gamets" => $gameRequest[2] ?? "",
    "payload_preview" => isset($gameRequest[3]) ? Logger::summarizePayload((string)$gameRequest[3], 180) : "",
]);
Logger::info("[main] Request start" . Logger::formatContext([
    "type" => $gameRequest[0],
    "ts" => $gameRequest[1] ?? "",
    "gamets" => $gameRequest[2] ?? "",
    "streaming" => !empty(\Synth\Bootstrap::config('SYNTH_RESPONSE_STREAMING')),
]));

// Native timestamps do not authorize pruning shared legacy history. Save/timeline
// reconciliation must use a validated, explicitly scoped load transition.

if (in_array($gameRequest[0], ["conversation_start", "conversation_end"], true)) {
    $conversationSpeaker = function_exists('synth_extract_conversation_target')
        ? synth_extract_conversation_target((string)($gameRequest[3] ?? ""))
        : "The Narrator";

    if ($gameRequest[0] === "conversation_start") {
        // Conversation start is state-only. Speaking a greeting here blocks the
        // first real player response when chat opens and inputtext is sent.
    } else {
        synth_buffer_response_close();
    }

    if (synth_json_response_enabled()) {
        synth_emit_buffered_json_response();
    }
    @flush();
    exit;
}

// Database Connection
$db = \Synth\Bootstrap::db() ?? new sql();
\Synth\Bootstrap::set('db', $db);
\Synth\Bootstrap::forget('SYNTH_AMBIENT_NPC_EXCHANGE');
\Synth\Bootstrap::forget('SYNTH_AUTOCHAT');
$inventoryPromptText = '';
$synthAutoChat = false;

if (PHP_SAPI !== 'cli' && !getenv('PHPUNIT_TEST')) {
    $wireEvent = is_array(\Synth\Bootstrap::requestEvent()['json'] ?? null)
        ? \Synth\Bootstrap::requestEvent()['json']
        : [];
    // The v2 wire router (api/v2 PipelineRouter) claims the request and sends the event to its family's manager. Only
    // an admitted turn returns here, with its transcript, inventory prompt text and Auto Chat selection.
    [$transcript, $inventoryPromptText, $synthAutoChat] = \Synth\Api\V2\PipelineRouter::admit($db, $wireEvent, $gameRequest);
}
// The admitted turn's explicit state for the turn classes moved into managers/ (R07a).
$turnContext = new \Synth\Managers\DialogueManager\TurnContext($db, $gameRequest, $wireEvent ?? [], $transcript ?? null,
    $synthAutoChat, $inventoryPromptText, $startTime);

if (isset($gameRequest[3]) && is_string($gameRequest[3]) && in_array($gameRequest[0], [
    'infoplayer',
    'playerinfo',
    'newgame',
    'conversation_start',
    'inputtext',
    'inputtext_s',
        'narrator_inputtext',
    'cheatmode',
], true)) {
    synthMaybeSyncPlayerNameFromGamePayload($gameRequest[3]);
}

if ($gameRequest[0] === "captured_dialogue") {
    synthHandleCapturedDialogueEvent($gameRequest);
    if (synth_json_response_enabled()) {
        synth_emit_buffered_json_response();
    }
    @flush();
    exit;
}

require_once($path . "processor" .DIRECTORY_SEPARATOR."synth_modes.php");

// The player's input: dialogue policy, Auto Chat, input adapters, echo, mode tags, user_input mark (managers/ListenerManager).
\Synth\Managers\ListenerManager\TurnInput::prepare($turnContext);

$fast_commands = ["updateprofile","updateprofile_narrator","diary","diary_narrator","diary_player","setconf","request","_speech","captured_dialogue",
    "infoaction","status_msg","delete_event","itemfound","chat","goodnight","waitstart","waitstop",
    "updateprofiles_batch_async","core_profile_assign","switchrace","combatbark",
    "region"];

\Synth\Bootstrap::set('all_fast_commands', $fast_commands);

$semaphore_timeout = \Synth\Bootstrap::config("SEMAPHORES_TIMEOUT") ?? 300;


// Use logical id "MAIN" so other code can still find \Synth\Bootstrap::config("SEMAPHORES")["MAIN"]
if (!in_array($gameRequest[0],$fast_commands)) {
    if (!SemaphoreWait("MAIN", $semaphore_timeout, 1003, null)) {
        Logger::warn("[main] main semaphore wait failed for {$gameRequest[0]}");
        terminate();
    }
    Logger::info("Audit:Lock acquired by {$gameRequest[0]}");
}

if (($gameRequest[0]=="playerinfo")||(($gameRequest[0]=="newgame"))) {
    sleep(1);   // Give time to populate data
}

// Misc events, some of them can terminate the request
// delete_event and other fast event-only handlers
require(__DIR__."/processor/misc.php");


// Player rewrite (PLAYER_RESPEECH): a "**" player line is rewritten into $gameRequest[3] (managers/ListenerManager).
$player_rewrite_speech = \Synth\Managers\ListenerManager\TurnInput::rewritePlayerSpeech($turnContext);

// Narrator inititalization
// Note: We should check if we need to load Narrator profile in all type of requests.
if (!empty(\Synth\Bootstrap::config('SYNTH_AMBIENT_NPC_EXCHANGE')['profile_token'])) {
    synthRuntimeSetActiveProfile(\Synth\Bootstrap::config('SYNTH_AMBIENT_NPC_EXCHANGE')['profile_token']);
}
require(__DIR__."/processor/narrator_init.php");

// maybeQueueNpcVoiceRefresh function moved to misc.php.
// If function is called only in one place,and seems has no other uses elsewhere, then there is no point of having a function, write the code in place.
// Also, we must not declare functions on this file (main.php).

// Profile binding: the event or addressed NPC becomes the active runtime profile (managers/CharacterManager).
\Synth\Managers\CharacterManager\TurnProfileBinding::bind($turnContext);

// Profile loading: the speaker's NPC, profile and connector, their legacy globals, the model-slot refusal and the
// active profile (managers/CharacterManager). The values below are the ones the rest of the pipeline still reads.
$turnProfile = \Synth\Managers\CharacterManager\TurnProfileLoader::load($turnContext, $narrator ?? null);
$currentNpcData = $turnProfile->currentNpcData;
$currentProfileData = $turnProfile->currentProfileData;
$currentConnectorData = $turnProfile->currentConnectorData;
$npcMaster = $turnProfile->npcMaster;
$profile = $turnProfile->profile;
$connector = $turnProfile->connector;
$narrator = $turnProfile->narrator;
$narratorData = $turnProfile->narratorData;
$connectorSlot = $turnProfile->connectorSlot;
$connectorId = $turnProfile->connectorId;
$activeProfile = $turnProfile->activeProfile;
$result = $turnProfile->result;
$isNarratorScopedRequest = $turnProfile->isNarratorScopedRequest;


// End of profile selection

// Request field clean-up, diary cooldown, event-only log rows, bored redirect and combat bark cooldown
// (managers/ListenerManager).
\Synth\Managers\ListenerManager\TurnEventGates::apply($turnContext);


// Which requests may offer actions (managers/ActionsManager), then the party cache and IS_NPC (managers/ContextManager).
\Synth\Managers\ActionsManager\TurnActionScope::enable($turnContext);
\Synth\Managers\ContextManager\TurnPartyContext::prepare($turnContext);

// RECHAT PRE MANAGMENT



// Non-LLM request handling.
// We need to include this file asap. Most events are handled there.
// Log events are handled there to, which are the most called requests, and we want to exit as fast as possible for them.
// Most called event-only requests use gamedata.php; main.php keeps request and speech delivery handling fast.

Logger::phaseStart("processor_comm", [
    "type" => $gameRequest[0] ?? "",
]);
// The game events that need no model call, formerly processor/comm.php (managers/ListenerManager).
$MUST_END = \Synth\Managers\ListenerManager\TurnEvents::handle($turnContext);
Logger::phaseEnd("processor_comm", [
    "type" => $gameRequest[0] ?? "",
    "must_end" => !empty($MUST_END) ? 1 : 0,
], "info");


// Rechat pre-management: owned round, responder, round budget, random narration; returns the history filter
// (managers/Conversation).
$sqlfilter = \Synth\Managers\Conversation\TurnRechatPreparation::prepare($turnContext);

// The turn's runtime profile after rechat: default NPC profile, funcret actor, Narrator welcome and quest comment,
// then the early end of a turn that needs no model (managers/CharacterManager).
\Synth\Managers\CharacterManager\TurnRuntimePreparation::prepare($turnContext, $MUST_END);

error_log("TRACE:\t".__LINE__. "\t".__FILE__.":\t".(microtime(true) - $startTime));

/**********************
 CONTEXT DATA BUILDING
***********************/

// Direct Narrator dialogue and the Narrator profile re-sync for a Narrator-scoped turn (managers/CharacterManager).
\Synth\Managers\CharacterManager\TurnNarratorScope::resync($turnContext);

error_log("*TRACE: ".__LINE__. " at ".__FILE__.": ".(microtime(true) - $startTime)."");

// Include prompts, command prompts and functions.
Logger::phaseStart("prompt_includes", [
    "type" => $gameRequest[0] ?? "",
    "npc" => \Synth\Bootstrap::config("SYNTH_NAME") ?? "",
]);
require(__DIR__.DIRECTORY_SEPARATOR."prompt.includes.php");
$gameRequest[0] = strtolower($gameRequest[0]); // one more time in case it was changed by an extension
Logger::phaseEnd("prompt_includes", [
    "type" => $gameRequest[0] ?? "",
    "npc" => \Synth\Bootstrap::config("SYNTH_NAME") ?? "",
    "functions" => is_array(\Synth\Bootstrap::config("FUNCTIONS") ?? null) ? count(\Synth\Bootstrap::config("FUNCTIONS")) : 0,
], "info");

error_log("*TRACE: ".__LINE__. " at ".__FILE__.": ".(microtime(true) - $startTime)."");

// A trainer NPC offers its training as an action (managers/ActionsManager).
\Synth\Managers\ActionsManager\TurnTrainingAction::offer($currentNpcData);

// Native facts override legacy/custom victory cues only after all prompt sources have loaded.
if (($wireEvent['type'] ?? '')==='trigger'
    && in_array($wireEvent['payload']['kind'] ?? '',['player_reaction','companion_combat_comment'],true)
    && isset(\Synth\Bootstrap::config('SYNTH_EXTERNAL_REQUEST')['player_change'])) {
    require_once __DIR__.'/managers/ContextManager/Native/player_reaction.php';
    synthApplyPlayerReactionPrompt($PROMPTS,\Synth\Bootstrap::config('SYNTH_EXTERNAL_REQUEST')['player_change'],
        strval(\Synth\Bootstrap::config('TEMPLATE_DIALOG') ?? ''));
}

// Inject random narration prompt if this is a narration event
// This must happen AFTER prompts.php is loaded to avoid being overwritten
// Inject as the "cue" so it appears as the penultimate user message (like section 81 for normal NPCs)
if (\Synth\Bootstrap::has('RANDOM_NARRATION_PROMPT') && $gameRequest[0] == "narration") {
    $PROMPTS["narration"]["cue"] = [\Synth\Bootstrap::config("RANDOM_NARRATION_PROMPT")];
    Logger::info("[RANDOM_NARRATION] Injected narration prompt as cue");
}

if (!empty(\Synth\Bootstrap::config('SYNTH_AMBIENT_NPC_EXCHANGE')) && $gameRequest[0]==='bored') {
    $ambient=synth_ambient_npc_projection(\Synth\Bootstrap::requestEvent()['json'] ?? []);
    if ($ambient===null) throw new LogicException('ambient_prompt_owner_changed');
    $PROMPTS['bored']['cue']=[synth_ambient_npc_cue($ambient).' '.(\Synth\Bootstrap::config('TEMPLATE_DIALOG') ?? '')];
    $PROMPTS['bored']['player_request']=[];
} elseif (!empty(\Synth\Bootstrap::config('NARRATOR_BORED_EVENT_ACTIVE')) && $gameRequest[0] == "bored") {
    $boredPrompt = null;
    try {
        $promptData = \Synth\Core\DbManager\Dao\PromptDao::current($db)->texts('narrator_bored_prompt');
        if ($promptData) {
            $boredPrompt = !empty($promptData['custom_prompt']) ? $promptData['custom_prompt'] : ($promptData['default_prompt'] ?? null);
        }
    } catch (Exception $e) {
        Logger::warn("[NARRATOR_BORED] Failed to load narrator_bored_prompt from database: " . $e->getMessage());
    }

    if (!$boredPrompt) {
        $boredPrompt = '({SYNTH_NAME} makes one short comment directly to {PLAYER_NAME} about something happening right now in the current scene. Keep it grounded in the present moment, do not ask follow-up questions, and do not continue the conversation.) {TEMPLATE_DIALOG}';
    }

    $PROMPTS["bored"]["cue"] = [strtr($boredPrompt, [
        '{SYNTH_NAME}' => function_exists('synthGetPromptCharacterName') ? synthGetPromptCharacterName() : (\Synth\Bootstrap::config("SYNTH_NAME") ?? 'The Narrator'),
        '{NARRATOR_NAME}' => function_exists('synthGetNarratorRoleplayName') ? synthGetNarratorRoleplayName() : 'The Narrator',
        '{PLAYER_NAME}' => \Synth\Bootstrap::config("PLAYER_NAME") ?? 'Player',
        '{TEMPLATE_DIALOG}' => \Synth\Bootstrap::config("TEMPLATE_DIALOG") ?? '',
    ])];
    Logger::info("[NARRATOR_BORED] Injected narrator bored prompt");
}

// Inject narrator welcome prompt if this is a narrator_welcome event
if ($gameRequest[0] == "narrator_welcome") {
    $welcomePrompt = \Synth\Bootstrap::has('NARRATOR_WELCOME_PROMPT') && !empty(\Synth\Bootstrap::config('NARRATOR_WELCOME_PROMPT'))
        ? \Synth\Bootstrap::config("NARRATOR_WELCOME_PROMPT")
        : "Give a brief (2-3 sentence) recap of recent events and adventures. Welcome the player back to their journey.";

    $PROMPTS["narrator_welcome"]["cue"] = [$welcomePrompt];
}

// The model request (formerly processor/request.php), the combat bark limits and the safe stop (managers/PromptManager).
$request = \Synth\Managers\PromptManager\TurnRequestBuilder::build($turnContext, $momentum, $overrideParameters, $MUST_END);

// People, location and party caches, the audience scope and the event log row (managers/ContextManager).
\Synth\Managers\ContextManager\TurnPeopleScope::apply($turnContext);

// Check if this event has been disabled before either direct or model responses.
if (!empty(\Synth\Bootstrap::config('PROMPTS')[$gameRequest[0]]['extra']['dontuse'])) terminate();

if (!$synthAutoChat && synth_gift_menu_try_handoff($db, \Synth\Bootstrap::requestEvent()['json'] ?? [])) exit;

// Classify once after claimed input/history logging and the negotiated action
// catalog are ready, while the immutable capture can still pass its freshness
// checks. A clear follower command completes an action-only response before
// history, quest, memory or dialogue work; the verified result drives speech.
require_once __DIR__.'/managers/ActionsManager/Native/synth_jev_actions.php';
synth_jev_prepare_actions($db, \Synth\Bootstrap::requestEvent()['json'] ?? [], $transcript ?? null);
Synth\Managers\ActionsManager\TwoStepActions::prepare(\Synth\Bootstrap::requestEvent()['json'] ?? [], $transcript ?? null);
if (synth_wait_try_jev_handoff($db, \Synth\Bootstrap::requestEvent()['json'] ?? [], $transcript ?? null)) exit;

// Exact identification questions run after ordinary owned input/history logging.
// Normal NPC emission retains speech policy, history, TTS and cancellation; no model/action/rechat path follows.
$combatIdentification=synth_combat_identification_reply($db,\Synth\Bootstrap::requestEvent()['json'] ?? [],$transcript ?? null);
if ($combatIdentification!==null) {
    synth_protocol_assert_request_active();
    require $path.'processor/player_tts.php';
    \Synth\Bootstrap::set('SCRIPTLINE_LISTENER', $combatIdentification['listener']['display_name'] ?? \Synth\Bootstrap::config('PLAYER_NAME'));
    returnLines([$combatIdentification['text']],true,false);
    synth_protocol_assert_request_active();
    synth_protocol_ensure_response_started();
    synth_protocol_write_response_line('status',['code'=>'combat_identification_complete'],synth_protocol_next_line_suffix('status'));
    synth_emit_buffered_json_response();
    terminate();
}

// Companion reading aloud (managers/BookManager): a "read me <title>", "keep reading" or "stop reading" line to the addressed
// NPC. A passage is that NPC's ordinary speech (history, subtitles, voice) with no model call; it counts as read once emitted.
// "Stop reading" ends the reading and the turn goes on as usual, like every other line.
$companionReading=null;
if (!$synthAutoChat && !empty(\Synth\Bootstrap::claimedRequest())) {
    $readingEvent=\Synth\Bootstrap::requestEvent()['json'] ?? [];
    $companionReading=\Synth\Managers\BookManager\CompanionReading::reply($db,$readingEvent,
        static fn()=>synth_protocol_current_context($db,$readingEvent),$transcript ?? null,strval(\Synth\Bootstrap::config('SYNTH_NAME') ?? ''));
}
if ($companionReading!==null) {
    synth_protocol_assert_request_active();
    require $path.'processor/player_tts.php';
    \Synth\Bootstrap::set('SCRIPTLINE_LISTENER', $companionReading['listener']['display_name'] ?? \Synth\Bootstrap::config('PLAYER_NAME'));
    returnLines($companionReading['lines'],true,false);
    synth_protocol_assert_request_active();
    ($companionReading['commit'])();
    synth_protocol_ensure_response_started();
    synth_protocol_write_response_line('status',['code'=>'companion_reading_passage'],synth_protocol_next_line_suffix('status'));
    synth_emit_buffered_json_response();
    terminate();
}

// One 60-second RPG window per native save/player owner (legacy requests remain global).
$rpgCommentEventMap = [
    'combatend'     => 'combat_end',
    'combatendmighty' => 'combat_end',
    'rpg_lvlup'     => 'levelup',
    'lockpicked'    => 'lockpick',
    'goodmorning'   => 'sleep',
    'location_changed' => 'location_changed',
    'quest_updated' => 'quest_updated',
];
$rpgCommentEventType = $rpgCommentEventMap[$gameRequest[0]] ?? null;

if (!empty($rpgCommentEventType)) {
    require_once $path.'managers/ActionsManager/Native/rpg_comment.php';
    try {
        $rpgAllowed = synthClaimRpgCommentCooldown(\Synth\Bootstrap::db(), \Synth\Bootstrap::requestEvent()['json'] ?? [], $rpgCommentEventType);
    } catch (Throwable $error) {
        Logger::warn('RPG comment skipped: cooldown ownership or claim unavailable.');
        terminate();
    }
    if (!$rpgAllowed) {
        $rpgWindow=synthRpgCommentCompanion(\Synth\Bootstrap::requestEvent()['json'] ?? [])?30:60;
        Logger::info("RPG comment {$rpgCommentEventType} skipped ({$rpgWindow}-second cooldown active)");
        terminate();
    }
}


// The turn's context: narrator stop, history window, world context, task, offered memory, mode and audience notes
// (managers/ContextManager). The values below are the ones the rest of the pipeline still reads.
$turnHistory = \Synth\Managers\ContextManager\TurnHistoryLoader::load($turnContext, $sqlfilter, $request);
$contextDataHistoric = $turnHistory->contextDataHistoric;
$contextDataWorld = $turnHistory->contextDataWorld;
$memoryInjectionCtx = $turnHistory->memoryInjectionCtx;


// Rechat action catalog, action enforcement and Rolemaster state (managers/ActionsManager).
\Synth\Managers\ActionsManager\TurnActionCatalogFilter::apply($turnContext, $currentNpcData);


// audit_log(__FILE__." [MINIME]  ".__LINE__);

error_log("TRACE:\t".__LINE__. "\t".__FILE__.":\t".(microtime(true) - $startTime));

// WORLDKNOWLEDGE STUFF - Only run if WorldKnowledge is enabled in profile
// Helper function to properly check boolean values (handles string "false" from form submissions)
if (!function_exists('isWorldKnowledgeSettingEnabled')) {
    function isWorldKnowledgeSettingEnabled($value) {
        if ($value === null) return false;
        if ($value === false || $value === 'false' || $value === '0' || $value === 0) return false;
        if ($value === true || $value === 'true' || $value === '1' || $value === 1) return true;
        return (bool)$value;
    }
}

$minimeEnabled = isMinimeT5Enabled();
$worldknowledgeCustomEnabled = isWorldKnowledgeSettingEnabled(\Synth\Bootstrap::config("WORLDKNOWLEDGE_CUSTOM") ?? false);
$worldknowledgeInfiniumEnabled = isWorldKnowledgeSettingEnabled(\Synth\Bootstrap::config("WORLDKNOWLEDGE_INFINIUM") ?? false);
$locationWorldKnowledgeEnabled = isWorldKnowledgeSettingEnabled(\Synth\Bootstrap::config("LOCATION_WORLDKNOWLEDGE") ?? true);

// Debug: Log the actual values being checked BEFORE the conditional
error_log("[WORLDKNOWLEDGE CHECK] MINIME_T5(auto)=" . ($minimeEnabled ? 'Y' : 'N')
    . " | WORLDKNOWLEDGE_CUSTOM=" . var_export(\Synth\Bootstrap::config("WORLDKNOWLEDGE_CUSTOM") ?? null, true)
    . " (enabled=" . ($worldknowledgeCustomEnabled ? 'Y' : 'N') . ")"
    . " | WORLDKNOWLEDGE_INFINIUM=" . var_export(\Synth\Bootstrap::config("WORLDKNOWLEDGE_INFINIUM") ?? null, true)
    . " (enabled=" . ($worldknowledgeInfiniumEnabled ? 'Y' : 'N') . ")");

if ($worldknowledgeInfiniumEnabled) {
    Logger::phaseStart("worldknowledge_processor", [
        "npc" => \Synth\Bootstrap::config("SYNTH_NAME") ?? "",
    ]);
    require(__DIR__."/processor/worldknowledge.php");
    Logger::phaseEnd("worldknowledge_processor", [
        "npc" => \Synth\Bootstrap::config("SYNTH_NAME") ?? "",
        "hint_chars" => strlen((string)(\Synth\Bootstrap::config("WORLDKNOWLEDGE_HINT") ?? "")),
    ], "info");
}

error_log("TRACE:\t".__LINE__. "\t".__FILE__.":\t".(microtime(true) - $startTime));

// The offered memory row, Narrator visibility, short-term memory, compact history, world context and the owned rechat
// chain (managers/ContextManager).
$turnCompactHistory = \Synth\Managers\ContextManager\TurnHistoryCompaction::apply($turnContext, $contextDataHistoric,
    $contextDataWorld, $memoryInjectionCtx);
$contextDataFull = $turnCompactHistory->contextDataFull;
$compactHistoryBlock = $turnCompactHistory->compactHistoryBlock;
require_once __DIR__ . DIRECTORY_SEPARATOR . "managers" . DIRECTORY_SEPARATOR . "Relationships"
    . DIRECTORY_SEPARATOR . "Legacy" . DIRECTORY_SEPARATOR . "context_pre.php";

// audit_log(__FILE__." [WORLDKNOWLEDGE]  ".__LINE__);

// Player bio/appearance is surfaced through the nearby actors section.


// The system prompt (managers/PromptManager), which the call building reads.
$turnSystemPrompt = \Synth\Managers\PromptManager\TurnPromptBuilder::build($turnContext, $compactHistoryBlock);

/**********************
CALL BUILDING
***********************/
// The model call's messages, with a funcret follow-up's tool call and result (formerly processor/funcret.php)
// (managers/DialogueManager).
$contextData = \Synth\Managers\DialogueManager\TurnCallBuilder::build($turnContext, $turnSystemPrompt, $contextDataFull,
    $memoryInjectionCtx, $request, $LAST_ROLE);

//returnLines(["Mmm..let me think"]);

// The AVOID_LLM_CALL stop, the diary request, then the model call and its retry (managers/DialogueManager).
\Synth\Managers\DialogueManager\TurnModelCall::run($turnContext, $talkedSoFar, $alreadysent);

// Relationship evaluation must see the complete turn. Run it only after the
// stream and any retry have finished, but before the JSON response closes.
synth_protocol_assert_request_active();
require_once __DIR__ . DIRECTORY_SEPARATOR . "managers" . DIRECTORY_SEPARATOR . "Relationships"
    . DIRECTORY_SEPARATOR . "Legacy" . DIRECTORY_SEPARATOR . "postrequest.php";


// Outcome bookkeeping after the model call (managers/DialogueManager).
\Synth\Managers\DialogueManager\TurnResponse::recordOutcome($turnContext, $talkedSoFar, $alreadysent, $receivedData, $ERROR_TRIGGERED,
    $player_rewrite_speech);



synth_buffer_response_close();


if (php_sapi_name()=="cli" && !getenv('PHPUNIT_TEST')) {
    echo PHP_EOL;
    file_put_contents("log/debug_comm_".basename(__FILE__).".log", print_r(\Synth\Bootstrap::config("DEBUG_DATA"), true));


}


// POST PROCESS TASKS
// MAIN lock release, JSON emit, private thought, client close and deferred TTS (managers/DialogueManager).
$synthResponseEmittedBeforePostrequest = \Synth\Managers\DialogueManager\TurnResponse::emit($turnContext);

// Topic, post-reply memory search and scene classifier, formerly processor/postrequest.php (managers/MemoryManager).
\Synth\Managers\MemoryManager\TurnPostRequest::run($turnContext, $synthResponseEmittedBeforePostrequest, $memoryInjectionCtx);

Logger::phaseEnd("turn", [
    "status" => "complete",
    "type" => $gameRequest[0] ?? "",
    "lines" => count(\Synth\Bootstrap::config("SYNTH_JSON_RESPONSE_LINES") ?? []),
    "files_generated" => count(\Synth\Bootstrap::config("TRACK")["FILES_GENERATED"] ?? []),
], "info");


?>
