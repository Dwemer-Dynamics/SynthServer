<?php

namespace Synth\Managers\ListenerManager;

use Synth\Managers\DialogueManager\TurnContext;

// The game events of an admitted legacy turn that need no model call, formerly processor/comm.php: the request
// prologue, game load (init), wipe, the queued response poll (request) and the speech receipts (_speech_abort,
// _speech). Each event's code moved unchanged into its own method; $MUST_END is comm.php's flag that the request needs
// no model call, passed by reference.
// No strict_types: the moved code calls legacy functions with the same loosely typed values as before.
final class TurnEvents
{
    // The event types handled by handleEarly() after init; comm.php skips them in its own event chain.
    public const EARLY_TYPES = ["wipe", "request", "_speech_abort", "_speech"];

    // The prologue, init and the early event types. Returns false when init ignored a bogus load and ended comm.php.
    public static function handleEarly(TurnContext $turn, &$MUST_END): bool
    {
        $gameRequest = &$turn->gameRequest;

        $MUST_END=false;

        if (!isset($gameRequest[3])) {
            $gameRequest[3] = '';
        }
        $gameRequest[3] = @mb_convert_encoding((string)$gameRequest[3], 'UTF-8', 'UTF-8');

        // Auto-sync player_name when game prefix doesn't match what core_player has.
        // Plugin sends "<PlayerName>: <text>" - that prefix is the live player name from Fallout.
        if (function_exists('synthMaybeSyncPlayerName')
            && in_array($gameRequest[0] ?? '', ['inputtext', 'inputtext_s'], true)
            && preg_match('/^([A-Za-z][A-Za-z0-9_\' -]{0,40}):\s/', (string)$gameRequest[3], $_synthPlayerNameMatch)) {
            synthMaybeSyncPlayerName($_synthPlayerNameMatch[1]);
        }

        if ($gameRequest[0] == "init") { // Reset responses if init sent (Think about this)
            if (!self::init($turn, $MUST_END)) {
                return false;
            }
        }

        if ($gameRequest[0] == "wipe") { // Reset reponses if init sent (Think about this)
            self::wipe($turn, $MUST_END);
        } elseif ($gameRequest[0] == "request") { // Just requested response
            self::pollResponses($turn, $MUST_END);
        } elseif ($gameRequest[0] == "_speech_abort") {
            self::speechAbort($turn, $MUST_END);
        } elseif ($gameRequest[0] == "_speech") {
            self::speechReceipt($turn, $MUST_END);
        }
        return true;
    }

    // The people of an incoming event row: the event's scoped audience, from the cached people when the plugin did not
    // name them. Public until the rest of comm.php moves here.
    public static function resolvePeopleForIncomingEvent($eventType, $eventData, $fallbackPeople = "")
    {
        $strictModeEnabled = function_exists("isStrictSpatialPeopleModeEnabled") ? isStrictSpatialPeopleModeEnabled() : false;
        $normalizedEventType = strtolower((string)$eventType);
        $pluginAuthoritativeActorEvents = [
            "inputtext",
            "inputtext_s",
            "narrator_inputtext",
            "chat"
        ];
        $isPluginAuthoritativeActorEvent = in_array($normalizedEventType, $pluginAuthoritativeActorEvents, true);

        if ($fallbackPeople === "") {
            if ($isPluginAuthoritativeActorEvent) {
                $fallbackPeople = "";
            } elseif (\Synth\Bootstrap::has('CACHE_PEOPLE_LIMITED') && trim((string)\Synth\Bootstrap::config("CACHE_PEOPLE_LIMITED")) !== "") {
                $fallbackPeople = (string)\Synth\Bootstrap::config("CACHE_PEOPLE_LIMITED");
            } elseif (\Synth\Bootstrap::has('CACHE_PEOPLE') && trim((string)\Synth\Bootstrap::config("CACHE_PEOPLE")) !== "") {
                $fallbackPeople = (string)\Synth\Bootstrap::config("CACHE_PEOPLE");
            } elseif (!$strictModeEnabled) {
                $fallbackPeople = DataBeingsInCloseRange(true);
            }
        }

        return buildScopedPeopleForEvent(
            $eventType,
            $eventData,
            \Synth\Bootstrap::config("SYNTH_NAME") ?? "",
            $fallbackPeople
        );
    }

    // Game load: rolls back data after the loaded save, aborts in-flight speech, logs the init row, stores the plugin
    // version, clears old cached audio and may flag the Narrator welcome. Returns false for the ignored bogus load.
    private static function init(TurnContext $turn, &$MUST_END): bool
    {
        $db = $turn->db;
        $gameRequest = &$turn->gameRequest;

        // avoid a rare case where fallout briefly reverts to level 1 Prisoner during load
        // Moved Dynamic Updates functions here
        if ($gameRequest[2] == "10000000") {
            \Logger::warn("Ignoring init with a gamets of 10000000.");
            $MUST_END=true;
            return false;
        }
        $now=time();

        \Synth\Lib\Logger::log(\Synth\Lib\Logger::INFO, 'INIT', "Pruning SYNTH data after loaded-save gamets {$gameRequest[2]}");
        synthMaybeHandleIncomingGametsRollback($gameRequest[2], 'init', true);
        try {
            \Synth\Core\DbManager\Dao\ContextEventDao::current($db)->abortInFlightChat(
                array_values(array_unique(array_merge(synthGetInFlightChatDeliveryStates(), ['playing'])))
            );
            \Logger::info("[INIT] Aborted stale in-flight dialogue delivery rows after game load");
        } catch (\Throwable $e) {
            \Logger::warn("[INIT] Could not abort stale in-flight dialogue rows: " . $e->getMessage());
        }
        $db->insert(
            'core_context_event',
            array(
                'ts' => $gameRequest[1],
                'gamets' => $gameRequest[2],
                'type' => $gameRequest[0],
                'data' => $gameRequest[3],
                'sess' => 'pending',
                'localts' => time(),
                'people' => self::resolvePeopleForIncomingEvent($gameRequest[0], $gameRequest[3] ?? "")
            )
        );
        
        if (isset($gameRequest[3]) && preg_match('/^\d+(?:\.\d+){1,3}/', trim((string)$gameRequest[3]))) {
            \Synth\Managers\ConfigManager\ConfigManager::shared()->set('conf', "plugin_dll_version", $gameRequest[3]);
        }

        \Logger::trace("INIT PROCESSING ".(time()-$now));
        // Delete TTS(STT cache
        $directory = dirname(__DIR__, 2).DIRECTORY_SEPARATOR."soundcache";

        touch(dirname(__DIR__, 2).DIRECTORY_SEPARATOR."soundcache".DIRECTORY_SEPARATOR.".placeholder");
        $sixHoursAgo = time() - (6 * 60 * 60);

        $handle = opendir($directory);
        if ($handle) {
            while (false !== ($file = readdir($handle))) {
                $filePath = $directory . DIRECTORY_SEPARATOR . $file;

                if (is_file($filePath)) {
                    if (strpos($filePath, ".placeholder")!==false) {
                        continue;
                    }
                    $fileMTime = filemtime($filePath);
                    if ($fileMTime < $sixHoursAgo) {
                        @unlink($filePath);
                    }
                }
            }
            closedir($handle);
        }
        
        /* Restore NPCs state */
          
        $npcMaster=new \NpcMaster();
        $npcMaster->restoreNPC($gameRequest[2]);
        \Logger::trace("POST INIT PROCESSING ".(time()-$now));
        
        // Narrator Welcome Message on Load
        try {
            $narrator = new \Narrator();
            
            // Check if narrator is enabled and welcome message is enabled
            if ($narrator->getBool('enabled', true) && $narrator->getBool('welcome_enabled', false)) {
                // Get cooldown from narrator settings (in minutes, default 10)
                $cooldownMinutes = $narrator->getInt('welcome_cooldown', 10);
                $cooldownSeconds = $cooldownMinutes * 60;
                
                // Check cooldown
                $lastWelcomeTs = ['value' => \Synth\Managers\ConfigManager\ConfigManager::shared()->get('conf', 'last_narrator_welcome')];
                $currentTime = time();
                
                $canTrigger = true;
                if ($lastWelcomeTs && isset($lastWelcomeTs['value'])) {
                    $timeSinceLastWelcome = $currentTime - intval($lastWelcomeTs['value']);
                    if ($timeSinceLastWelcome < $cooldownSeconds) {
                        $canTrigger = false;
                        \Logger::debug("Narrator welcome message on cooldown. {$timeSinceLastWelcome}s since last, need {$cooldownSeconds}s");
                    }
                }
                
                if ($canTrigger) {
                    // Queue the event in eventlog so it shows up in context
                    $db->insert(
                        'core_context_event',
                        array(
                            'ts' => $gameRequest[1],
                            'gamets' => $gameRequest[2],
                            'type' => 'narrator_welcome',
                            'data' => 'Narrator welcome message triggered on game load',
                            'sess' => 'complete', // Mark as complete so it doesn't get processed again
                            'localts' => $currentTime,
                            'people' => self::resolvePeopleForIncomingEvent('narrator_welcome', 'Narrator welcome message triggered on game load')
                        )
                    );
                    
                    // Update last welcome timestamp
                    \Synth\Managers\ConfigManager\ConfigManager::shared()->set('conf', 'last_narrator_welcome', (string)$currentTime);
                    
                    // Store flag to trigger narrator after init processing
                    \Synth\Bootstrap::set('TRIGGER_NARRATOR_WELCOME', true);
                    
                    \Logger::info("Narrator welcome message will be triggered");
                }
            }
        } catch (\Exception $e) {
            \Logger::warn("Could not trigger narrator welcome message: " . $e->getMessage());
        }
        
        $MUST_END=true;


        return true;
    }

    // Wipe: clears the context, quests, speech and memories, logs the row and clears old cached audio.
    private static function wipe(TurnContext $turn, &$MUST_END): void
    {
        $db = $turn->db;
        $gameRequest = &$turn->gameRequest;

        $now=time();
        \Synth\Core\DbManager\Dao\ContextEventDao::current($db)->wipe();
        \Synth\Core\DbManager\Dao\QuestDao::current($db)->deleteAll();
        \Synth\Core\DbManager\Dao\SpeechDao::current($db)->deleteAll();

        if (\Synth\Bootstrap::config("FEATURES")["MEMORY_EMBEDDING"]["ENABLED"]) {
            foreach (\Synth\Core\DbManager\Dao\MemoryDao::current($db)->summaryUidsAfter(intval($gameRequest[2])) as $summaryUid) {
                deleteElement($summaryUid);
            }
        }
        \Synth\Core\DbManager\Dao\MemoryDao::current($db)->deleteAll();
        \Synth\Core\DbManager\Dao\MemoryLogDao::current($db)->deleteAll();

        //die(print_r($gameRequest,true));
        \Synth\Core\DbManager\Dao\ResponseLogDao::current($db)->markDialogueResponsesUnsent();
        $db->insert(
            'core_context_event',
            array(
                'ts' => $gameRequest[1],
                'gamets' => $gameRequest[2],
                'type' => $gameRequest[0],
                'data' => $gameRequest[3],
                'sess' => 'pending',
                'localts' => time(),
                'people' => self::resolvePeopleForIncomingEvent($gameRequest[0], $gameRequest[3] ?? "")
            )
        );

        // Delete TTS(STT cache
        $directory = dirname(__DIR__, 2).DIRECTORY_SEPARATOR."soundcache";

        touch(dirname(__DIR__, 2).DIRECTORY_SEPARATOR."soundcache".DIRECTORY_SEPARATOR.".placeholder");
        $sixHoursAgo = time() - (6 * 60 * 60);

        $handle = opendir($directory);
        if ($handle) {
            while (false !== ($file = readdir($handle))) {
                $filePath = $directory . DIRECTORY_SEPARATOR . $file;

                if (is_file($filePath)) {
                    if (strpos($filePath, ".placeholder")!==false) {
                        continue;
                    }
                    $fileMTime = filemtime($filePath);
                    if ($fileMTime < $sixHoursAgo) {
                        @unlink($filePath);
                    }
                }
            }
            closedir($handle);
        }
        

        $MUST_END=true;


    }

    // The plugin's poll for queued responses.
    private static function pollResponses(TurnContext $turn, &$MUST_END): void
    {
        $db = $turn->db;
        $gameRequest = &$turn->gameRequest;

        $responseDataMl = DataDequeue(time()+1);// Allow responses queued up to 1 second in the future
        foreach ($responseDataMl as $responseData) {
            synth_buffer_response_line(
                (string)($responseData["actor"] ?? ""),
                (string)($responseData["action"] ?? ""),
                (string)($responseData["text"] ?? "")
            );
        }
        
        if (time()%5==0) {
            logEvent($gameRequest);
        }
        
        $MUST_END=true;

    }

    // Speech receipt for aborted utterances.
    private static function speechAbort(TurnContext $turn, &$MUST_END): void
    {
        $db = $turn->db;
        $gameRequest = &$turn->gameRequest;

        error_reporting(E_ALL);
        $abortData = json_decode($gameRequest[3], true);

        if (is_array($abortData)) {
            $utteranceIds = [];
            if (isset($abortData["utterance_ids"]) && is_array($abortData["utterance_ids"])) {
                foreach ($abortData["utterance_ids"] as $utteranceId) {
                    $utteranceId = trim((string)$utteranceId);
                    if ($utteranceId === "") {
                        continue;
                    }
                    $utteranceIds[$utteranceId] = $utteranceId;
                }
            }

            if (!empty($utteranceIds)) {
                \Synth\Core\DbManager\Dao\ContextEventDao::current($db)->abortInFlightChat(synthGetInFlightChatDeliveryStates(), array_values($utteranceIds));
            }
        }

        $MUST_END=true;

    }

    // Speech receipt: binds the spoken line to its chat row, audience and spatial data.
    private static function speechReceipt(TurnContext $turn, &$MUST_END): void
    {
        $db = $turn->db;
        $gameRequest = &$turn->gameRequest;

        error_reporting(E_ALL);
        $speech = json_decode($gameRequest[3], true);
       
        // error_log(print_r($speech,true));
        if (is_array($speech)) {
            $contextEvents = \Synth\Core\DbManager\Dao\ContextEventDao::current($db);
            $speechSpeaker = isset($speech["speaker"]) ? trim((string)$speech["speaker"]) : "";
            $speechListener = isset($speech["listener"]) ? trim((string)$speech["listener"]) : "";
            $speechUtteranceId = isset($speech["utterance_id"]) ? trim((string)$speech["utterance_id"]) : "";
            $audiblePeople = [];
            if (isset($speech["companions"]) && is_array($speech["companions"])) {
                foreach ($speech["companions"] as $companionName) {
                    $companionName = trim((string)$companionName);
                    if ($companionName === "") {
                        continue;
                    }
                    appendUniqueActorName($audiblePeople, $companionName);
                }
            }
            if ($speechSpeaker !== "") {
                appendUniqueActorName($audiblePeople, $speechSpeaker);
            }
            $companionsReformatStr = normalizePeoplePipeList($audiblePeople);

            // Store distance for shouting detection
            $distance = isset($speech["distance"]) ? floatval($speech["distance"]) : 0.0;

            // Store distance globally for context building
            \Synth\Bootstrap::set('LAST_SPEECH_DISTANCE', $distance);

            if (isset($speech["spatial_volume"])) {
                \Synth\Bootstrap::set('LAST_SPEECH_VOLUME', max(0.0, min(1.0, floatval($speech["spatial_volume"]))));
            } else {
                \Synth\Bootstrap::forget('LAST_SPEECH_VOLUME');
            }

            if (isset($speech["spatial_reason"]) && is_string($speech["spatial_reason"])) {
                \Synth\Bootstrap::set('LAST_SPEECH_REASON', trim($speech["spatial_reason"]));
            } else {
                \Synth\Bootstrap::forget('LAST_SPEECH_REASON');
            }

            $topic = isset($speech["debug"]) ? $speech["debug"] : null;
            if (isset($speech["spatial_reason"]) && is_string($speech["spatial_reason"]) && $speech["spatial_reason"] !== "") {
                $spatialTag = "spatial:" . trim($speech["spatial_reason"]);
                $topic = empty($topic) ? $spatialTag : "{$topic}|{$spatialTag}";
            }
            
            \Synth\Core\DbManager\Dao\SpeechDao::current($db)->record(
                array(
                    'ts' => $gameRequest[1],
                    'gamets' => $gameRequest[2],
                    'listener' => $speech["listener"],
                    'speaker' => $speech["speaker"],
                    'speech' => $speech["speech"],
                    'location' => $speech["location"],
                    'companions' => $companionsReformatStr,
                    'sess' => 'pending',
                    'audios' => isset($speech["audios"])?$speech["audios"]:null,
                    'utterance_id' => $speechUtteranceId,
                    'topic' => $topic,
                    'localts' => time()
                )
            );

            $matchedUtteranceRowIds = [];
            if ($speechUtteranceId !== "") {
                foreach ($contextEvents->liveChatRowIdsForUtterance($speechUtteranceId) as $matchedRowId) {
                    $matchedRowId = intval($matchedRowId);
                    if ($matchedRowId > 0) {
                        $matchedUtteranceRowIds[] = $matchedRowId;
                    }
                }
                $matchedUtteranceRowIds = array_values(array_unique($matchedUtteranceRowIds));
            }

            // Plugin-authoritative mode: _speech companions are the source of truth for
            // actor-originated audience scope. For direct NPC replies to player prompts,
            // we temporarily inherit the latest player-scoped audience as SOT until fresh
            // spatial truth is available for that reply.
            $playerName = \Synth\Bootstrap::has('PLAYER_NAME') ? trim((string)\Synth\Bootstrap::config("PLAYER_NAME")) : "";
            $normalizedPlayerName = normalizeActorNameForComparison($playerName);
            $normalizedSpeechSpeaker = normalizeActorNameForComparison($speechSpeaker);
            $normalizedSpeechListener = normalizeActorNameForComparison($speechListener);
            $appendAudienceName = function (&$names, $actorName) {
                $actorName = trim((string)$actorName);
                if ($actorName === "") {
                    return;
                }
                if (normalizeActorNameForComparison($actorName) === "unknown") {
                    return;
                }
                appendUniqueActorName($names, $actorName);
            };
            $isPlayerSpeech = ($normalizedSpeechSpeaker !== "" && $normalizedPlayerName !== "" &&
                               $normalizedSpeechSpeaker === $normalizedPlayerName);
            $isNpcReplyToPlayer = (!$isPlayerSpeech && $normalizedPlayerName !== "" &&
                                   $normalizedSpeechListener === $normalizedPlayerName);
            $speechGamets = intval($gameRequest[2]);
            $payloadCompanionCount = (isset($speech["companions"]) && is_array($speech["companions"])) ? count($speech["companions"]) : 0;
            $hasSpatialReason = isset($speech["spatial_reason"]) && trim((string)$speech["spatial_reason"]) !== "";
            $hasSpatialVolume = array_key_exists("spatial_volume", $speech);
            $hasAuthoritativeSpeechAudience = ($payloadCompanionCount > 0 && ($hasSpatialReason || $hasSpatialVolume));
            $audiblePeoplePipe = $companionsReformatStr;
            if ($audiblePeoplePipe === "") {
                $failClosedPeople = [];
                $appendAudienceName($failClosedPeople, $speechListener);
                $appendAudienceName($failClosedPeople, $speechSpeaker);
                $audiblePeoplePipe = normalizePeoplePipeList($failClosedPeople);
            }

            if ($audiblePeoplePipe !== "") {
                // _speech no longer mutates eventlog.people. It only marks matching rows as spoken.
                if (!$isPlayerSpeech && $speechSpeaker !== "") {
                    $chatRowId = 0;
                    $rowsToUpdate = $matchedUtteranceRowIds;
                    $matchesSpeechListener = function ($chatData) use ($speechListener) {
                        if ($speechListener === "") {
                            return true;
                        }

                        $chatTargetMeta = extractTalkTargetMetadata($chatData);
                        if (!$chatTargetMeta["hasExplicitTarget"]) {
                            return true;
                        }
                        if ($chatTargetMeta["isBroadcast"]) {
                            return false;
                        }
                        if (!empty($chatTargetMeta["targets"])) {
                            return talkTargetsIncludeName($chatTargetMeta["targets"], $speechListener);
                        }
                        return false;
                    };

                    if (!empty($rowsToUpdate)) {
                        $rowsToUpdate = array_values(array_unique(array_map('intval', $rowsToUpdate)));
                        rsort($rowsToUpdate);
                        $chatRowId = intval($rowsToUpdate[0]);
                    } else {
                        // Fast path: same gamets linkage if available.
                        $sameGametsChatRows = $contextEvents->liveChatRowsBySpeakerAtGamets($speechGamets, $speechSpeaker, 40);
                        foreach ((array)$sameGametsChatRows as $sameRow) {
                            $sameRowId = intval($sameRow["rowid"] ?? 0);
                            $sameData = isset($sameRow["data"]) ? (string)$sameRow["data"] : "";
                            if ($sameRowId <= 0 || $sameData === "") {
                                continue;
                            }
                            if (!$matchesSpeechListener($sameData)) {
                                continue;
                            }
                            $rowsToUpdate[] = $sameRowId;
                        }
                        if (!empty($rowsToUpdate)) {
                            $rowsToUpdate = array_values(array_unique(array_map('intval', $rowsToUpdate)));
                            rsort($rowsToUpdate);
                            $chatRowId = intval($rowsToUpdate[0]);
                        }
                    }

                    if ($chatRowId <= 0) {
                        $recentChatRows = $contextEvents->recentLiveChatRowsBySpeaker($speechSpeaker, time() - 180, 60);

                        $expectedSpeech = normalizeDialogTextForComparison($speech["speech"] ?? "");
                        $bestChatRowId = 0;
                        $bestChatGamets = 0;
                        $bestScore = -1;
                        foreach ((array)$recentChatRows as $chatRow) {
                            $chatData = isset($chatRow["data"]) ? (string)$chatRow["data"] : "";
                            if ($chatData === "") {
                                continue;
                            }

                            $chatSpeaker = extractSpeakerNameFromChatEvent($chatData);
                            if (normalizeActorNameForComparison($chatSpeaker) !== normalizeActorNameForComparison($speechSpeaker)) {
                                continue;
                            }

                            $score = 2; // speaker matched
                            $rowGamets = intval($chatRow["gamets"] ?? 0);
                            if ($speechGamets > 0 && $rowGamets === $speechGamets) {
                                $score += 2;
                            }

                            $chatTargetMeta = extractTalkTargetMetadata($chatData);
                            if (!$matchesSpeechListener($chatData)) {
                                continue;
                            }
                            if ($speechListener !== "" && talkTargetsIncludeName($chatTargetMeta["targets"], $speechListener)) {
                                $score += 4;
                            }

                            $chatUtterance = extractCoreUtteranceFromChatEvent($chatData);
                            $chatUtteranceNorm = normalizeDialogTextForComparison($chatUtterance);
                            if ($expectedSpeech !== "" && $chatUtteranceNorm !== "") {
                                if ($chatUtteranceNorm === $expectedSpeech) {
                                    $score += 8;
                                } elseif (
                                    strpos($chatUtteranceNorm, $expectedSpeech) !== false ||
                                    strpos($expectedSpeech, $chatUtteranceNorm) !== false
                                ) {
                                    $score += 4;
                                } else {
                                    // Keep as a weak candidate on speaker/target/gamets match.
                                    // This avoids dropping to strict participant-only rows when text
                                    // normalization diverges slightly between chat and speech payloads.
                                    $score += 1;
                                }
                            }

                            if ($score > $bestScore) {
                                $bestScore = $score;
                                $bestChatRowId = intval($chatRow["rowid"] ?? 0);
                                $bestChatGamets = $rowGamets;
                            }
                            if ($bestScore >= 12) {
                                break;
                            }
                        }

                        if ($bestChatRowId > 0) {
                            $chatRowId = $bestChatRowId;
                            $groupRowIds = [];
                            foreach ((array)$recentChatRows as $groupRow) {
                                $groupRowId = intval($groupRow["rowid"] ?? 0);
                                $groupGamets = intval($groupRow["gamets"] ?? 0);
                                $groupData = isset($groupRow["data"]) ? (string)$groupRow["data"] : "";
                                if ($groupRowId <= 0 || $groupData === "") {
                                    continue;
                                }
                                if ($bestChatGamets > 0 && $groupGamets !== $bestChatGamets) {
                                    continue;
                                }

                                $groupSpeaker = extractSpeakerNameFromChatEvent($groupData);
                                if (normalizeActorNameForComparison($groupSpeaker) !== normalizeActorNameForComparison($speechSpeaker)) {
                                    continue;
                                }
                                if (!$matchesSpeechListener($groupData)) {
                                    continue;
                                }
                                $groupRowIds[] = $groupRowId;
                            }

                            if (empty($groupRowIds)) {
                                $groupRowIds[] = $bestChatRowId;
                            }
                            $rowsToUpdate = array_values(array_unique(array_map('intval', $groupRowIds)));
                            rsort($rowsToUpdate);
                        }
                    }

                    if ($chatRowId > 0) {
                        if (empty($rowsToUpdate)) {
                            $rowsToUpdate = [intval($chatRowId)];
                        }

                        foreach ($rowsToUpdate as $rowIdToUpdate) {
                            if ($rowIdToUpdate <= 0) {
                                continue;
                            }
                            $contextEvents->setLiveChatDeliveryState($rowIdToUpdate, 'spoken');
                        }
                    }
                } elseif (!empty($matchedUtteranceRowIds)) {
                    foreach ($matchedUtteranceRowIds as $matchedRowId) {
                        if ($matchedRowId <= 0) {
                            continue;
                        }
                        $contextEvents->setLiveChatDeliveryState($matchedRowId, 'spoken');
                    }
                }
            }
        } else {
            \Logger::error(__FILE__." data was not an array");

        }
        $MUST_END=true;
    }
}
