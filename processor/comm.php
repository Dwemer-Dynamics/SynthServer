<?php
require_once __DIR__ . '/../lib/autoload.php';
require_once(\Synth\Bootstrap::enginePath()."/workers/Profiles/Native/dynamic_update_util.php");
require_once(\Synth\Bootstrap::enginePath()."/managers/ContextManager/Native/utils_game_timestamp.php");
require_once(\Synth\Bootstrap::enginePath()."/managers/SaveState/Native/playthrough_snapshot.php");
require_once(\Synth\Bootstrap::enginePath()."/managers/SaveState/Native/save_rollback.php");
require_once(\Synth\Bootstrap::enginePath()."/lib/core/game_plugins.php");
require_once(\Synth\Bootstrap::enginePath()."/managers/TtsStudio/Native/player_tts_helpers.php");

// The prologue, init and the wipe, request and speech receipt events (managers/ListenerManager, R07b). A bogus init
// load ends comm.php early, as before.
if (!\Synth\Managers\ListenerManager\TurnEvents::handleEarly($turnContext, $MUST_END)) {
    return;
}

if (in_array($gameRequest[0], \Synth\Managers\ListenerManager\TurnEvents::EARLY_TYPES, true)) {
    // Handled by TurnEvents::handleEarly().
} elseif ($gameRequest[0] == "togglemodel") {

    $newModel=DMtoggleModel();
    if (function_exists('synth_buffer_command_response_line')) {
        synth_buffer_command_response_line((string)\Synth\Bootstrap::config("SYNTH_NAME"), "ToggleModel", ["model" => $newModel]);
    } else {
        Logger::warn("[actions] ToggleModel requested before JSON response buffer was available");
    }

    $db->insert(
        'core_context_event',
        array(
            'ts' => $gameRequest[1],
            'gamets' => $gameRequest[2],
            'type' => "togglemodel",
            'data' => $newModel,
            'sess' => 'pending',
            'localts' => time(),
            'people' => \Synth\Managers\ListenerManager\TurnEvents::resolvePeopleForIncomingEvent("togglemodel", $newModel)
        )
    );

    $MUST_END=true;

} elseif ($gameRequest[0] == "death") {

    $MUST_END=true;

} elseif ($gameRequest[0] == "quest") {
    //13333334
    if (($gameRequest[2]>13333334)||($gameRequest[2]<13333332)) {  // ?? How this works.
        
        if (strpos($gameRequest[3],'New quest ""')) {
          // plugin couldn't get quest name  
            $MUST_END=true;
        } else if (stripos($gameRequest[3],'Storyline Tracker')!==false) {
            // SYNTH internal quest tracker entries are not gameplay quest events.
            $MUST_END=true;

    } else {
            logEvent($gameRequest);
            
        }
    } else
        $MUST_END=true;
    /*
    if (isset(\Synth\Bootstrap::config("FEATURES")["MISC"]["QUEST_COMMENT"]))
        if (\Synth\Bootstrap::config("FEATURES")["MISC"]["QUEST_COMMENT"]===false)
            $MUST_END=true;
    */
    // Check if quest comments are enabled for narrator
    try {
        $narrator = new Narrator();
        
        if ($narrator->getBool('enabled', true) && $narrator->getBool('quest_comment_enabled', false)) {
            $questCommentChance = $narrator->getInt('quest_comment_chance', 10);
            $randomChance = random_int(1, 100);
            
            if ($randomChance > $questCommentChance) {
                $MUST_END = true;
            } else {
                // Chance check passed, now check cooldown
                $cooldownMinutes = $narrator->getInt('quest_comment_cooldown', 3);
                $cooldownSeconds = $cooldownMinutes * 60;
                
                // Fetch last quest comment timestamp
                $lastQuestCommentTs = ['value' => \Synth\Managers\ConfigManager\ConfigManager::shared()->get('conf', 'QUEST_COMMENT_LAST_TIMESTAMP')];
                $currentTime = time();
                
                $canTrigger = true;
                if ($lastQuestCommentTs && isset($lastQuestCommentTs['value'])) {
                    $timeSinceLastComment = $currentTime - intval($lastQuestCommentTs['value']);
                    if ($timeSinceLastComment < $cooldownSeconds) {
                        $canTrigger = false;
                        Logger::info("Quest comment on cooldown. {$timeSinceLastComment}s since last, need {$cooldownSeconds}s");
                    }
                }
                
                if (!$canTrigger) {
                    $MUST_END = true;
                } else {
                    // Queue the event in eventlog so it shows up in context
                    $db->insert(
                        'core_context_event',
                        array(
                            'ts' => $gameRequest[1],
                            'gamets' => $gameRequest[2],
                            'type' => 'narrator_quest_comment',
                            'data' => $gameRequest[3],
                            'sess' => 'complete', // Mark as complete so it doesn't get processed again
                            'localts' => $currentTime,
                            'people' => \Synth\Managers\ListenerManager\TurnEvents::resolvePeopleForIncomingEvent('narrator_quest_comment', $gameRequest[3] ?? "")
                        )
                    );
                    
                    // Update timestamp for successful quest comment
                    \Synth\Managers\ConfigManager\ConfigManager::shared()->set('conf', "QUEST_COMMENT_LAST_TIMESTAMP", $currentTime);
                    
                    // Store flag to trigger narrator after init processing
                    \Synth\Bootstrap::set('TRIGGER_NARRATOR_QUEST_COMMENT', true);
                    
                    Logger::info("Narrator quest comment will be triggered");
                }
            }
        } else {
            $MUST_END = true;
        }
    } catch (Exception $e) {
        Logger::warn("Could not check narrator quest comment settings: " . $e->getMessage());
        $MUST_END = true;
    }
} elseif ($gameRequest[0] == "just_say") {
    
    returnLines([trim($gameRequest[3])]);
    
    $MUST_END=true;
    
} elseif ($gameRequest[0] == "playerdied") {
    
    
    // Timeline Break autosnapshot: detect large rollback and snapshot before pruning
    try {
        $prevGamets = DataLastKnownGameTS();
        $incomingGamets = intval($gameRequest[2]);
        $snapshotId = timeline_break_snapshot_if_needed($prevGamets, $incomingGamets);
        if ($snapshotId > 0) {
            Logger::info("TimelineBreak: Created snapshot id {$snapshotId} prior to death rollback prune");
        }
    } catch (Exception $e) {
        Logger::warn("TimelineBreak: Snapshot attempt (playerdied) failed: ".$e->getMessage());
    }

    $lastSaveHistory=$db->fetchAll("select gamets from core_context_event where type='infosave' order by ts desc limit 1 offset 0");
    if (isset($lastSaveHistory[0]["ts"])) {
        $lastSave=$lastSaveHistory[0]["ts"];
        
        $db->delete("core_context_event", "gamets>$lastSave ");
        
        $db->delete("core_speech", "gamets>$lastSave  ");

        if (\Synth\Bootstrap::config("FEATURES")["MEMORY_EMBEDDING"]["ENABLED"]) {
            $results = $db->query("select gamets_truncated,uid from core_memory where source_type='summary' AND gamets_truncated>$lastSave");
            while ($memoryRow = $db->fetchArray($results)) {
                deleteElement($memoryRow["uid"]);
            }
        }
        $db->delete("core_memory", "gamets_truncated>$lastSave  ");
        $db->delete("core_memory_log", "gamets>$lastSave  ");

        //die(print_r($gameRequest,true));
        $db->update("core_response_log", "sent=0", "sent=1 and (action='synth_dialogue_response')");
        $db->insert(
            'core_context_event',
            array(
                'ts' => $gameRequest[1],
                'gamets' => $gameRequest[2],
                'type' => $gameRequest[0],
                'data' => $gameRequest[3],
                'sess' => 'pending',
                'localts' => time(),
                'people' => \Synth\Managers\ListenerManager\TurnEvents::resolvePeopleForIncomingEvent($gameRequest[0], $gameRequest[3] ?? "")
            )
        );
    }
    
    
    $MUST_END=true;
    
} elseif ($gameRequest[0] == "setconf") {
    
    // logEvent($gameRequest);

    $rawSetconfPayload = trim((string)($gameRequest[3] ?? ""));
    $decodedSetconf = is_string($gameRequest[3] ?? null) ? json_decode($gameRequest[3], true) : null;
    if (is_array($decodedSetconf)) {
        $vars = [
            trim(strval($decodedSetconf["setting"] ?? $decodedSetconf["id"] ?? $decodedSetconf["key"] ?? "")),
            trim(strval($decodedSetconf["value"] ?? "")),
        ];
        if (($vars[0] ?? "") === "" && !empty($decodedSetconf["synth_mode"])) {
            $vars[0] = "synth_mode";
            $vars[1] = trim(strval($decodedSetconf["synth_mode"]));
        }
    } elseif (strpos($rawSetconfPayload, "@") !== false) {
        $rawParts = explode("@", $rawSetconfPayload, 2);
        $vars = [
            trim((string)($rawParts[0] ?? "")),
            trim((string)($rawParts[1] ?? "")),
        ];
    } else {
        Logger::warn("Ignoring non-JSON setconf payload");
        $MUST_END=true;
        return;
    }
    if ($vars[0]=="synth_context_mode") {
        $cRw=['value' => \Synth\Managers\ConfigManager\ConfigManager::shared()->get('conf', $vars[0])];
        $vars[1]=(isset($cRw["value"])&&$cRw["value"]=="1")?"0":"1";
        synthQueueCommandResponse(
            "rolemaster",
            "DebugNotification",
            ["message" => "Focus on Chat mode ".($vars[1] ? "enabled" : "disabled")]
        );
    } else if ($vars[0]=="synth_mode") {
        $mode = strtoupper(trim((string)($vars[1] ?? "STANDARD")));
        $modeLabels = [
            "STANDARD" => "Standard",
            "WHISPER" => "Whisper",
            "CLOSE" => "Close",
            "SHOUT" => "Shout",
            "NARRATOR" => "Narrator",
            "DIRECTOR" => "Director",
            "INJECTION_LOG" => "Inject Event",
            "INJECTION_CHAT" => "Inject & Chat",
            "CHEATMODE" => "Cheat Mode",
        ];
        if (!isset($modeLabels[$mode])) {
            Logger::warn("Invalid synth_mode requested: ".$vars[1]);
            $mode = "STANDARD";
        }
        // The global mode shares the audience gate and reset with every other mode writer, never the generic upsert.
        require_once __DIR__.'/../managers/ContextManager/Native/synth_control.php';
        try {
            synth_control_write_global_mode($db, $mode);
        } catch (Throwable $error) {
            Logger::error("Mode change failed: ".$error->getMessage());
        }
        $MUST_END=true;
        return;
    } else if ($vars[0]=="synth_profile_model") {
        $slot = isset($vars[1]) ? intval($vars[1]) : 1;
        $slot = max(1, min(4, $slot));
        $vars[1] = (string)$slot;
        $slotLabels = [
            1 => "Standard",
            2 => "Fast",
            3 => "Powerful",
            4 => "Experimental",
        ];
        synthQueueCommandResponse(
            "rolemaster",
            "DebugNotification",
            ["message" => "LLM profile: ".$slotLabels[$slot]]
        );
    } else if ($vars[0]=="synth_renamenpc") {
        // Convert signed to unsigned using bitwise AND
        $unsignedInt = ($vars[3]+0) & 0xFFFFFFFF;
        // Represent as 8-digit zero-padded hex with 0x prefix
        $unsignedIntHex = '0x' . strtoupper(str_pad(dechex($unsignedInt), 8, '0', STR_PAD_LEFT));
            
        $npcMaster=new NpcMaster();
        $oldNpcData=$npcMaster->getByName($vars[1]);
        $newNpcData=$npcMaster->getByName($vars[2]);
        
        if (!$newNpcData) {
            createProfile($vars[2]);
            $newNpcData=$npcMaster->getByName($vars[2]);
        }

        $npcMaster->renameNPC($vars[1],$vars[2]);

            synthQueueCommandResponse(
                "rolemaster",
                "RenameNPC",
                [
                    "refid" => $unsignedIntHex,
                    "name" => $db->escape($vars[2]),
                ]
            );
            
        }
        

        \Synth\Managers\ConfigManager\ConfigManager::shared()->set('conf', $vars[0], $vars[1]);
    
    
    $MUST_END=true;
    
} elseif (strpos($gameRequest[0], "infosave")===0) {    // user saves. lets backup all NPC state.

    \Synth\Lib\Logger::log(\Synth\Lib\Logger::INFO, 'INFOSAVE', "Backup all profiles");
    logEvent($gameRequest);

    $npcMaster=new NpcMaster();
    $npcMaster->backupAllNpcs($gameRequest[2]);
    $MUST_END=true;
    
} elseif (strpos($gameRequest[0], "info")===0) {    // info_whatever requests

    logEvent($gameRequest);

    $MUST_END=true;

} elseif (strpos($gameRequest[0], "updateprofile_narrator")===0) {
    
    Logger::info("updateprofile_narrator: Direct narrator dynamic profile update requested");
    synth_buffer_command_response_line("The Narrator", "DebugNotification", ["message" => "Updating The Narrator dynamic profile..."]);
    
    try {
        $success = processNarratorDynamicProfile($db);
        if ($success) {
            synth_buffer_command_response_line("The Narrator", "DebugNotification", ["message" => "The Narrator dynamic profile updated."]);
            Logger::info("updateprofile_narrator: Successfully updated The Narrator dynamic profile");
        } else {
            synth_buffer_command_response_line("The Narrator", "DebugNotification", ["message" => "The Narrator dynamic profile update failed."]);
            Logger::warn("updateprofile_narrator: Failed to update The Narrator dynamic profile");
        }
    } catch (Throwable $e) {
        synth_buffer_command_response_line("The Narrator", "DebugNotification", ["message" => "The Narrator dynamic profile update failed."]);
        Logger::error("updateprofile_narrator: Error updating The Narrator dynamic profile: " . $e->getMessage());
    }
    
    terminate();
    
} elseif (strpos($gameRequest[0], "updateprofiles_batch_async")===0) {
    
    // Async batch processing for timer-based dynamic profile updates.
    // Native v2 additionally retains the immutable request owner and canonical profile links.
    
    if (!isset($gameRequest[3]) || empty($gameRequest[3])) {
        Logger::debug("updateprofiles_batch_async: No NPCs provided");
        die();
    }
    
    $decodedProfilePayload = is_string($gameRequest[3] ?? null) ? json_decode($gameRequest[3], true) : null;
    if (!is_array($decodedProfilePayload) || !isset($decodedProfilePayload["npcs"]) || !is_array($decodedProfilePayload["npcs"])) {
        Logger::warn("updateprofiles_batch_async: Ignoring non-JSON profile update payload");
        die();
    }
    $npcList = $decodedProfilePayload["npcs"];
    $enabledNPCs = [];
    
    // Native v2 keys are stable actor bindings re-derived from the claimed request, never display names.
    $nativeBindings = null;
    $requestEvent = \Synth\Bootstrap::requestEvent()['json'] ?? [];
    if (($requestEvent['protocol_version'] ?? 1) === 2) {
        $nativeBindings = [];
        try {
            if (empty(\Synth\Bootstrap::claimedRequest()) || ($requestEvent['type'] ?? '') !== 'profile_refresh') {
                throw new LogicException('Native profile eligibility requires its claimed profile refresh.');
            }
            require_once(\Synth\Bootstrap::enginePath() . "/workers/Profiles/Native/synth_profile_scope.php");
            synth_protocol_assert_request_active();
            $nativeBindings = synth_profile_refresh_bindings(\Synth\Bootstrap::db(), $requestEvent, true);
        } catch (SYNTHProtocolCancelled $error) {
            throw $error;
        } catch (Throwable $e) {
            Logger::error("updateprofiles_batch_async: Native profile bindings unavailable: " . $e->getMessage());
            synth_buffer_command_response_line("The Narrator", "DebugNotification", [
                "message" => "Unable to queue dynamic profile updates.",
            ]);
            terminate();
        }
    }

    Logger::info("updateprofiles_batch_async: Checking " . count($npcList) . " NPCs for enabled dynamic profiles");
    
    // First pass: quickly check which NPCs have DYNAMIC_PROFILE enabled
    foreach ($npcList as $npcName) {
        $npcName = trim($npcName);
        if (empty($npcName)) continue;
        if ($nativeBindings !== null && !isset($nativeBindings[$npcName])) {
            Logger::warn("updateprofiles_batch_async: Skipping unbound native profile key");
            continue;
        }
        
        // Handle The Narrator separately
        if ($npcName === "The Narrator") {
            $narrator = new Narrator();
            
            // Check if narrator has dynamic profile enabled
            if ($narrator->getBool('dynamic_profile', false)) {
                $enabledNPCs[] = $npcName;
                Logger::debug("updateprofiles_batch_async: The Narrator has dynamic profile enabled");
            }
            continue;
        }
        
        // Check if profile exists for this NPC
        if ($nativeBindings !== null) {
            $binding = $nativeBindings[$npcName];
            $npcData = empty($binding['narrator']) ? \Synth\Bootstrap::db()->fetchOne('SELECT * FROM public.core_npc WHERE id=' . intval($binding['npc_id'] ?? 0)
                . ' AND actor_identity_id=' . intval($binding['actor_identity_id'] ?? 0) . ' LIMIT 1') : null;
        } else {
            $npcMaster=new NpcMaster();
            $npcData=$npcMaster->getByName($npcName);
        }
        if (!$npcData) {
            continue;
        }
        
        // Check if DYNAMIC_PROFILE is enabled for this NPC
        $isDynamicEnabled = $npcData["dynamic_profile"] ?? \Synth\Bootstrap::config("DYNAMIC_PROFILE") ?? false;

        // Check  if DYNAMIC_PROFILE is enabled for NPC's profile.
        $profile=new CoreProfile();
        $currentProfileData=$profile->getById($npcData["profile_id"]);
        $profile_metadata=json_decode($currentProfileData["metadata"] ?? "",true);
        if (!is_array($profile_metadata)) {
            $profile_metadata = [];
        }
        if (!empty($profile_metadata["DYNAMIC_PROFILE_ENABLED"]))
            $isDynamicEnabled=true;
        

        if ($isDynamicEnabled) {
            $enabledNPCs[] = $npcName;
        }
    }
    
    $enabledCount = count($enabledNPCs);
    
    // Persist work before acknowledging it; the service manager drains the queue.
    if ($enabledCount > 0) {
        try {
            $queueId = queueDynamicProfileBatch($enabledNPCs, $gameRequest);
            synth_buffer_command_response_line("The Narrator", "DebugNotification", [
                "message" => "Updating $enabledCount dynamic profile" . ($enabledCount == 1 ? "" : "s") . "...",
            ]);
            Logger::info("updateprofiles_batch_async: Queued $enabledCount profiles as $queueId: " . implode(', ', $enabledNPCs));
        } catch (Throwable $e) {
            Logger::error("updateprofiles_batch_async: Failed to queue profiles: " . $e->getMessage());
            synth_buffer_command_response_line("The Narrator", "DebugNotification", [
                "message" => "Unable to queue dynamic profile updates.",
            ]);
        }
    } else {
        Logger::info("updateprofiles_batch_async: No profiles to update - none had DYNAMIC_PROFILE enabled");
    }

    terminate();
    
} elseif (strpos($gameRequest[0], "waitstart")===0) {
    
    
    if (isset($gameRequest[3]) && $gameRequest[3]) {
        \Synth\Managers\ConfigManager\ConfigManager::shared()->set('conf', "last_waitstart", $gameRequest[2]);
    }
    
    // AUTO_DIARY functionality - trigger diary entries for nearby NPCs with auto_diary_enabled
    Logger::info("WAITSTART event: Processing auto-diary for nearby NPCs");
    processAutoDiary($gameRequest, "waitstart");
    
    $MUST_END=true;
    
    
} elseif (strpos($gameRequest[0], "goodnight")===0) {    // goodnight event
    
    // Log the goodnight event
    $db->insert(
        'core_context_event',
        array(
            'ts' => $gameRequest[1],
            'gamets' => $gameRequest[2],
            'type' => $gameRequest[0],
            'data' => isset($gameRequest[3]) ? $gameRequest[3] : '',
            'sess' => 'pending',
            'localts' => time(),
            'people' => \Synth\Managers\ListenerManager\TurnEvents::resolvePeopleForIncomingEvent($gameRequest[0], $gameRequest[3] ?? "")
        )
    );
    
    // AUTO_DIARY functionality - trigger diary entries for nearby NPCs with auto_diary_enabled
    Logger::info("GOODNIGHT event: Processing auto-diary for nearby NPCs");
    processAutoDiary($gameRequest, "goodnight");
    
    $MUST_END=true;
    
    
} elseif (strpos($gameRequest[0], "waitstop")===0) {
    
    $lastgameTs=['value' => \Synth\Managers\ConfigManager\ConfigManager::shared()->get('conf', 'last_waitstart')];
    
    $elapsed=($gameRequest[2]-$lastgameTs["value"])* 0.0000024;
    $db->insert(
        'core_context_event',
        array(
            'ts' => $gameRequest[1],
            'gamets' => $gameRequest[2],
            'type' => "info_timeforward",
            'data' => "$elapsed hours have passed. Current date/time: ".convert_gamets2fallout_long_date($gameRequest[2]),
            'sess' => 'pending',
            'localts' => time(),
            'people' => \Synth\Managers\ListenerManager\TurnEvents::resolvePeopleForIncomingEvent("info_timeforward", "$elapsed hours have passed. Current date/time: ".convert_gamets2fallout_long_date($gameRequest[2]))
        )
    );

    $MUST_END=true;
    
    
} elseif (strpos($gameRequest[0], "diary_narrator")===0) {
    
    Logger::info("diary_narrator: Direct narrator diary request received");
    
    if (empty(\Synth\Bootstrap::config('NARRATOR_DIARY_ENABLED'))) {
        synth_buffer_command_response_line("The Narrator", "DebugNotification", ["message" => "Narrator diary is disabled."]);
        Logger::warn("diary_narrator: Narrator diary is disabled");
        terminate();
    }
    
    synth_buffer_command_response_line("The Narrator", "DebugNotification", ["message" => "The Narrator is writing a diary entry..."]);
    
    try {
        $success = generateFollowerDiary("The Narrator", $gameRequest, "manual_narrator");
        if (!$success) {
            synth_buffer_command_response_line("The Narrator", "DebugNotification", ["message" => "The Narrator diary update failed."]);
            Logger::warn("diary_narrator: Failed to generate narrator diary entry");
        } else {
            Logger::info("diary_narrator: Successfully generated narrator diary entry");
        }
    } catch (Throwable $e) {
        synth_buffer_command_response_line("The Narrator", "DebugNotification", ["message" => "The Narrator diary update failed."]);
        Logger::error("diary_narrator: Error generating narrator diary entry: " . $e->getMessage());
    }
    
    terminate();
    
} elseif (strpos($gameRequest[0], "diary_player")===0) {
    
    Logger::info("diary_player: Direct player diary request received");
    
    if (!isPlayerDiaryEnabled()) {
        $playerName = \Synth\Bootstrap::has('PLAYER_NAME') && trim((string)\Synth\Bootstrap::config("PLAYER_NAME")) !== ''
            ? trim((string)\Synth\Bootstrap::config("PLAYER_NAME"))
            : "Player";
        synth_buffer_command_response_line($playerName, "DebugNotification", ["message" => $playerName . " diary is disabled."]);
        Logger::warn("diary_player: Player diary is disabled");
        terminate();
    }
    
    if (!class_exists('Player')) {
        }
    $player = new Player();
    $playerName = getConfiguredPlayerDiaryName($player);
    
    synth_buffer_command_response_line($playerName, "DebugNotification", ["message" => "Writing diary entry for " . $playerName]);
    
    try {
        $success = generatePlayerDiary($gameRequest, "manual_player");
        if (!$success) {
            synth_buffer_command_response_line($playerName, "DebugNotification", ["message" => $playerName . " diary update failed."]);
            Logger::warn("diary_player: Failed to generate player diary entry");
        } else {
            Logger::info("diary_player: Successfully generated player diary entry");
        }
    } catch (Throwable $e) {
        synth_buffer_command_response_line($playerName, "DebugNotification", ["message" => $playerName . " diary update failed."]);
        Logger::error("diary_player: Error generating player diary entry: " . $e->getMessage());
    }
    
    terminate();
    
} elseif (strpos($gameRequest[0], "diary_nearby")===0) {    // diary_nearby event - manual trigger for all NPCs in range
    
    // Process diary entries for all nearby NPCs (not just followers)
    processNearbyDiary($gameRequest, "manual_nearby");
    
    $MUST_END=true;
    
    
} elseif (strpos($gameRequest[0], "core_profile_assign")===0) {    // diary_nearby event - manual trigger for all NPCs in range
    
    // logEvent($gameRequest);

    $activeProfile = function_exists('synthRuntimeGetActiveProfile') ? synthRuntimeGetActiveProfile() : null;
    if ($activeProfile !== null) {
        $npcMaster=new NpcMaster();
        $currentNpcData=$npcMaster->getByMD5($activeProfile);
        $profileMgr=new CoreProfile();
        $profileData=$profileMgr->getBySlot($gameRequest[3]);
        if (is_array($currentNpcData)) {
            $currentNpcData["profile_id"]=$profileData["id"];
            $npcMaster->updateByArray($currentNpcData);
            \Synth\Lib\Logger::log(\Synth\Lib\Logger::INFO, 'CORE SYSTEM', "<{$currentNpcData["npc_name"]}> asigned to slot <{$profileData["label"]}>");
            
        } else {
            \Synth\Lib\Logger::log(\Synth\Lib\Logger::INFO, 'CORE SYSTEM', "No valid NPC found {$activeProfile}");
        }
    } else {
        \Synth\Lib\Logger::log(\Synth\Lib\Logger::INFO, 'CORE SYSTEM', "No valid profile specified");
    }
    
    $MUST_END=true;
    
    
} elseif (strpos($gameRequest[0], "switchrace")===0) {    // diary_nearby event - manual trigger for all NPCs in range
    
    logEvent($gameRequest);
    
    $MUST_END=true;
    
    
} 

// Trigger narrator welcome message if flagged during init
if (\Synth\Bootstrap::has('TRIGGER_NARRATOR_WELCOME') && \Synth\Bootstrap::config("TRIGGER_NARRATOR_WELCOME")) {
    // Change the request type to narrator_welcome so main.php processes it
    $gameRequest[0] = "narrator_welcome";
    $MUST_END = false; // Don't end, continue to main.php
    
    // Load narrator profile
    $narrator = new Narrator();
    
    // Get narrator profile ID
    $narratorProfileId = $narrator->getProfileId();
    if (!$narratorProfileId) {
        // Try to find The Narrator profile
        $narratorProfile = ['id' => \Synth\Core\DbManager\Dao\ProfileDao::current($db)->findIdByName('The Narrator')];
        if ($narratorProfile && isset($narratorProfile['id'])) {
            $narratorProfileId = $narratorProfile['id'];
        }
    }
    
    if ($narratorProfileId) {
        if (function_exists('synthRuntimeSetActiveProfile')) {
            synthRuntimeSetActiveProfile($narratorProfileId);
        } else {
            \Synth\Bootstrap::set('active_profile', $narratorProfileId);
        }
    } else {
        Logger::warn("[NARRATOR_WELCOME] Could not find narrator profile, welcome message cancelled");
        $MUST_END = true;
    }
}

// Trigger narrator quest comment if flagged during quest event
if (\Synth\Bootstrap::has('TRIGGER_NARRATOR_QUEST_COMMENT') && \Synth\Bootstrap::config("TRIGGER_NARRATOR_QUEST_COMMENT")) {
    // Change the request type to narrator_quest_comment so main.php processes it
    $gameRequest[0] = "narrator_quest_comment";
    $MUST_END = false; // Don't end, continue to main.php
    
    // Load narrator profile
    $narrator = new Narrator();
    
    // Get narrator profile ID
    $narratorProfileId = $narrator->getProfileId();
    if (!$narratorProfileId) {
        // Try to find The Narrator profile
        $narratorProfile = ['id' => \Synth\Core\DbManager\Dao\ProfileDao::current($db)->findIdByName('The Narrator')];
        if ($narratorProfile && isset($narratorProfile['id'])) {
            $narratorProfileId = $narratorProfile['id'];
        }
    }
    
    if ($narratorProfileId) {
        if (function_exists('synthRuntimeSetActiveProfile')) {
            synthRuntimeSetActiveProfile($narratorProfileId);
        } else {
            \Synth\Bootstrap::set('active_profile', $narratorProfileId);
        }
    } else {
        Logger::warn("[NARRATOR_QUEST_COMMENT] Could not find narrator profile, quest comment cancelled");
        $MUST_END = true;
    }
}

?>
