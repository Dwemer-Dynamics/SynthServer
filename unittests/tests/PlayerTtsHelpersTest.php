<?php declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once(__DIR__ . DIRECTORY_SEPARATOR . ".." . DIRECTORY_SEPARATOR . ".." . DIRECTORY_SEPARATOR . "managers/TtsStudio/Native/player_tts_helpers.php");
require_once(__DIR__ . DIRECTORY_SEPARATOR . ".." . DIRECTORY_SEPARATOR . ".." . DIRECTORY_SEPARATOR . "managers/ListenerManager/Native/synth_runtime.php");
require_once(__DIR__ . DIRECTORY_SEPARATOR . ".." . DIRECTORY_SEPARATOR . ".." . DIRECTORY_SEPARATOR . "managers/ListenerManager/Native/request.php");
require_once(__DIR__ . DIRECTORY_SEPARATOR . ".." . DIRECTORY_SEPARATOR . ".." . DIRECTORY_SEPARATOR . "lib" . DIRECTORY_SEPARATOR . "chat_helper_functions.php");
require_once(__DIR__ . DIRECTORY_SEPARATOR . ".." . DIRECTORY_SEPARATOR . ".." . DIRECTORY_SEPARATOR . "managers/MessageHandler/Native/response.php");

final class PlayerTtsHelpersTest extends TestCase
{
    public function testOwnedNativeInputEchoIsTextOnlyWithoutVoiceWorkAndKeepsOwnership(): void
    {
        $root=var_export(dirname(__DIR__,2),true);
        $code=<<<'PHP'
$root=ROOT_PATH;
require $root.'/lib/legacy_logger.php';
require $root.'/lib/chat_helper_functions.php';
require_once $root.'/managers/MessageHandler/Native/response.php';
require_once $root.'/managers/TtsStudio/Native/player_tts_helpers.php';
function audit_log($file=''): void {}
$GLOBALS['db']=new class {
    public string $case='';
    public int $voiceQueries=0;
    public int $ownerQueries=0;
    public int $workQueries=0;
    public function escape(string $value): string { return $value; }
    public function escapeLiteral(string $value): string { return "'".$value."'"; }
    public function query(string $query): never { $this->workQueries++;throw new LogicException('unexpected_echo_work'); }
    public function fetchOne(string $query): ?array {
        if (!str_contains($query,'public.core_request_execution')) { $this->voiceQueries++;return null; }
        $this->ownerQueries++;
        return ['state'=>$this->case==='cancelled'?'cancelled':'streaming','error_code'=>null,
            'runtime_state'=>'active','active_generation'=>$this->case==='generation'?8:7,
            'active_turn_id'=>$this->case==='turn'?'turn:other':'turn:echo',
            'active_turn_sequence'=>$this->case==='sequence'?10:9];
    }
};
require_once $root.'/unittests/tests/DaoTestDoubles.php';DaoTestDoubles::ownerFrom($GLOBALS['db']);
$result=[];
foreach (['text','audio','cancelled','generation','turn','sequence','skip','cache_only','legacy','narrator','unclaimed','no_capability'] as $case) {
    $GLOBALS['db']->case=$case;$GLOBALS['db']->voiceQueries=0;$GLOBALS['db']->ownerQueries=0;$GLOBALS['db']->workQueries=0;
    $event=['protocol_version'=>$case==='legacy'?1:2,'type'=>$case==='narrator'?'trigger':($case==='audio'?'input_audio':'input_text'),
        'session_id'=>'session:echo','request_id'=>'echo:'.$case,'turn_id'=>'turn:echo','generation'=>7,
        'context_sequence'=>9,'capabilities'=>['dialogue.turn_ownership']];
    if ($case==='no_capability') $event['capabilities']=[];
    $GLOBALS['SYNTH_REQUEST_EVENT']=['json'=>$event];
    $GLOBALS['SYNTH_PROTOCOL_REQUEST_CLAIMED']=!in_array($case,['legacy','unclaimed'],true);
    $GLOBALS['SYNTH_NAME']='Codsworth';$GLOBALS['PLAYER_NAME']='Nora';$GLOBALS['SYNTH_SPEECH_ROLE']='npc';
    $GLOBALS['TTSFUNCTION']='cartesia';$GLOBALS['PATCH_OVERRIDE_VOICE']='npc-voice-retained';
    $GLOBALS['PLAYER_TTS_WRITE_OUTPUT']=$case!=='cache_only';$GLOBALS['SYNTH_SKIP_PLAYER_TTS']=$case==='skip';
    $GLOBALS['SYNTH_JSON_RESPONSE_LINES']=[];$GLOBALS['SYNTH_DEFERRED_TTS']=[];
    $GLOBALS['SYNTH_RESPONSE_SPEAKER_FORMID']='0x0001CA7D';
    $gameRequest=['inputtext',0,0,json_encode(['schema'=>'synth.input.v1','text'=>'Stay here.'])];
    $before=$gameRequest;$cancelled=false;
    try {
        // The pipeline now acknowledges native input before expensive prompt construction.
        // The later normal processor must preserve the original line without echoing it twice.
        if (in_array($case,['text','audio'],true)) synth_emit_native_player_transcript($gameRequest);
        include $root.'/processor/player_tts.php';
    }
    catch (SYNTHProtocolCancelled) { $cancelled=true; }
    $result[$case]=['lines'=>$GLOBALS['SYNTH_JSON_RESPONSE_LINES'],'voice_queries'=>$GLOBALS['db']->voiceQueries,
        'owner_queries'=>$GLOBALS['db']->ownerQueries,'cancelled'=>$cancelled,'event_unchanged'=>$event===$GLOBALS['SYNTH_REQUEST_EVENT']['json'],
        'work_queries'=>$GLOBALS['db']->workQueries,'deferred'=>$GLOBALS['SYNTH_DEFERRED_TTS'],
        'tts_modules'=>array_values(array_filter(get_included_files(),static fn($file)=>in_array(basename($file),['synth_tts_plan.php','synth_tts_jobs.php','tts-cartesia.php'],true))),
        'input_unchanged'=>$before===$gameRequest,'role'=>$GLOBALS['SYNTH_SPEECH_ROLE'],'name'=>$GLOBALS['SYNTH_NAME'],
        'driver'=>$GLOBALS['TTSFUNCTION'],'voice'=>$GLOBALS['PATCH_OVERRIDE_VOICE']];
}
echo json_encode($result,JSON_THROW_ON_ERROR);
PHP;
        $output=shell_exec(escapeshellarg(PHP_BINARY).' -r '.escapeshellarg(str_replace('ROOT_PATH',$root,$code)));
        $results=json_decode(strval($output),true,flags:JSON_THROW_ON_ERROR);
        foreach ($results as $case=>$result) {
            $this->assertSame('npc',$result['role'],$case);
            $this->assertSame('Codsworth',$result['name'],$case);
            $this->assertSame('cartesia',$result['driver'],$case);
            $this->assertSame('npc-voice-retained',$result['voice'],$case);
            $this->assertTrue($result['event_unchanged'],$case);
            $this->assertTrue($result['input_unchanged'],$case);
        }
        foreach (['text','audio'] as $case) {
            $this->assertCount(1,$results[$case]['lines'],'Early acknowledgement must not repeat at LLM dispatch');
            $line=$results[$case]['lines'][0];
            $this->assertSame(0,$results[$case]['voice_queries']);
            $this->assertGreaterThan(0,$results[$case]['owner_queries']);
            $this->assertSame('Player',$line['speaker']);
            $this->assertSame('player',$line['speech_role']);
            $this->assertSame('Stay here.',$line['text']);
            $this->assertSame('__player_text_only',$line['listener']);
            $this->assertTrue($line['text_only']);
            $this->assertArrayNotHasKey('speaker_formid',$line);
            $this->assertArrayNotHasKey('tts_cache_key',$line);
            $this->assertArrayNotHasKey('tts_text',$line);
            $this->assertSame(0,$results[$case]['work_queries']);
            $this->assertSame([],$results[$case]['deferred']);
            $this->assertSame([],$results[$case]['tts_modules']);
        }
        foreach (['cancelled','generation','turn','sequence'] as $case) {
            $this->assertTrue($results[$case]['cancelled'],$case);
            $this->assertSame([],$results[$case]['lines'],$case);
            $this->assertSame(0,$results[$case]['voice_queries'],$case);
        }
        $this->assertSame([],$results['skip']['lines']);
        $this->assertSame(0,$results['skip']['voice_queries']);
        foreach (['cache_only','legacy','narrator','unclaimed','no_capability'] as $case) $this->assertGreaterThan(0,$results[$case]['voice_queries'],$case);
    }

    // Auto Chat never echoes its intent. Only the accepted line is published, once per owner, as the player's own
    // speech addressed to the exact target under its deterministic utterance id; cancellation publishes nothing.
    public function testAutoChatPublishesOnlyItsAcceptedLineOnceAndNeverEchoesIntent(): void
    {
        $root=var_export(dirname(__DIR__,2),true);
        $code=<<<'PHP'
$root=ROOT_PATH;
require $root.'/lib/legacy_logger.php';
require $root.'/lib/chat_helper_functions.php';
require_once $root.'/managers/MessageHandler/Native/response.php';
require_once $root.'/managers/TtsStudio/Native/player_tts_helpers.php';
function audit_log($file=''): void {}
$GLOBALS['db']=new class {
    public bool $cancel=false;
    public function escape(string $value): string { return $value; }
    public function escapeLiteral(string $value): string { return "'".$value."'"; }
    public function query(string $query): never { throw new LogicException('unexpected_publication_work'); }
    public function fetchOne(string $query): ?array {
        if (!str_contains($query,'public.core_request_execution')) return null;
        return ['state'=>$this->cancel?'cancelled':'streaming','error_code'=>null,'runtime_state'=>'active',
            'active_generation'=>7,'active_turn_id'=>'turn:auto','active_turn_sequence'=>9];
    }
};
require_once $root.'/unittests/tests/DaoTestDoubles.php';DaoTestDoubles::ownerFrom($GLOBALS['db']);
$target=['form_id'=>'0x0001A4D7','origin_plugin'=>'Fallout4.esm','playthrough_id'=>'pt-auto','display_name'=>'Piper'];
$result=[];
foreach (['accepted','repeated','unaccepted','cancelled','ordinary','buffer_failure'] as $case) {
    $event=['protocol_version'=>2,'type'=>'input_text','session_id'=>'session:auto','request_id'=>'auto:'.$case,'turn_id'=>'turn:auto',
        'generation'=>7,'context_sequence'=>9,'capabilities'=>['dialogue.turn_ownership'],
        'payload'=>['text'=>'[sarcastic] ask about the paper','control'=>['mode'=>$case==='ordinary'?'STANDARD':'AUTOCHAT','model_slot'=>1]]];
    $GLOBALS['SYNTH_REQUEST_EVENT']=['json'=>$event];$GLOBALS['SYNTH_PROTOCOL_REQUEST_CLAIMED']=true;$GLOBALS['db']->cancel=false;
    $GLOBALS['SYNTH_NAME']='Piper';$GLOBALS['PLAYER_NAME']='Nora';$GLOBALS['SYNTH_SPEECH_ROLE']='npc';$GLOBALS['TTSFUNCTION']='none';
    $GLOBALS['SYNTH_JSON_RESPONSE_LINES']=[];
    unset($GLOBALS['SYNTH_AUTOCHAT'],$GLOBALS['SYNTH_NATIVE_PLAYER_TRANSCRIPT_OWNER']);
    if (in_array($case,['accepted','repeated','cancelled','buffer_failure'],true)) $GLOBALS['SYNTH_AUTOCHAT']=['text'=>'So, Publick Occurrences still printing lies?',
        'target'=>$target,'utterance_id'=>synth_autochat_utterance_id($event),'published'=>false];
    $gameRequest=['inputtext',0,0,'Nora: So, Publick Occurrences still printing lies? (Talking to Piper)'];
    $echo=synth_emit_native_player_transcript($gameRequest);
    $GLOBALS['db']->cancel=$case==='cancelled';
    // A buffer that cannot take the line makes publication throw out of the player processor.
    if ($case==='buffer_failure') $GLOBALS['SYNTH_JSON_RESPONSE_LINES']='unbufferable';
    $error='';
    try {
        include $root.'/processor/player_tts.php';
        if ($case==='repeated') include $root.'/processor/player_tts.php';
    } catch (SYNTHProtocolCancelled) { $error='cancelled'; }
    catch (Error) { $error='buffer_failed'; }
    $published=$GLOBALS['SYNTH_AUTOCHAT']['published'] ?? null;
    // Nothing was marked published, so the same owner's line is still publishable exactly once.
    if ($case==='buffer_failure') { $GLOBALS['SYNTH_JSON_RESPONSE_LINES']=[]; synth_autochat_emit_player_line(false); }
    $result[$case]=['published'=>$published,'echo'=>$echo,'lines'=>$GLOBALS['SYNTH_JSON_RESPONSE_LINES'],'error'=>$error,'role'=>$GLOBALS['SYNTH_SPEECH_ROLE'],
        'utterance'=>synth_autochat_utterance_id($event),'event_unchanged'=>$event===$GLOBALS['SYNTH_REQUEST_EVENT']['json']];
}
echo json_encode($result,JSON_THROW_ON_ERROR);
PHP;
        $output=shell_exec(escapeshellarg(PHP_BINARY).' -r '.escapeshellarg(str_replace('ROOT_PATH',$root,$code)));
        $results=json_decode(strval($output),true,flags:JSON_THROW_ON_ERROR);
        foreach ($results as $case=>$result) {
            $this->assertSame('npc',$result['role'],$case);
            $this->assertTrue($result['event_unchanged'],$case);
            $this->assertSame($case==='ordinary',$result['echo'],$case);
        }
        $this->assertSame(['buffer_failed',false,true],[$results['buffer_failure']['error'],$results['buffer_failure']['published'],$results['accepted']['published']]);
        foreach (['accepted','repeated','buffer_failure'] as $case) {
            $this->assertCount(1,$results[$case]['lines'],$case);
            $line=$results[$case]['lines'][0];
            $this->assertSame(['Player','player','So, Publick Occurrences still printing lies?','Piper','0x0001A4D7','Fallout4.esm',
                $results[$case]['utterance'],true],[$line['speaker'],$line['speech_role'],$line['text'],$line['listener'],
                $line['listener_formid'],$line['metadata']['listener_plugin'],$line['utterance_id'],$line['text_only']],$case);
            $this->assertStringNotContainsString('sarcastic',json_encode($line),$case);
        }
        $this->assertNotSame($results['accepted']['utterance'],$results['repeated']['utterance']);
        foreach (['unaccepted','cancelled'] as $case) $this->assertSame([],$results[$case]['lines'],$case);
        $this->assertSame('cancelled',$results['cancelled']['error']);
        $this->assertSame('__player_text_only',$results['ordinary']['lines'][0]['listener']);
    }

    public function testOnlyOwnedPortablePlayerSpeechUsesDeferredJobs(): void
    {
        $keys = ['SYNTH_RESPONSE_FORMAT', 'SYNTH_SPEECH_ROLE', 'SYNTH_PROTOCOL_REQUEST_CLAIMED', 'SYNTH_REQUEST_EVENT'];
        $saved = array_intersect_key($GLOBALS, array_flip($keys));
        try {
            $GLOBALS['SYNTH_RESPONSE_FORMAT'] = 'json';
            $GLOBALS['SYNTH_SPEECH_ROLE'] = 'player';
            $GLOBALS['SYNTH_PROTOCOL_REQUEST_CLAIMED'] = true;
            $event = ['protocol_version' => 2, 'type' => 'input_text', 'capabilities' => ['dialogue.turn_ownership']];
            $GLOBALS['SYNTH_REQUEST_EVENT'] = ['json' => $event];
            foreach (['xtts-fastapi', 'chatterbox', 'pockettts', 'cartesia', 'inworld'] as $provider) {
                $plan = ['portable' => true, 'inputs' => ['TTSFUNCTION' => $provider]];
                $this->assertTrue(synth_should_defer_speech_tts($plan), $provider);
                $this->assertFalse(synth_should_defer_speech_tts(array_replace($plan, ['portable' => false])));
            }
            $plan = ['portable' => true, 'inputs' => ['TTSFUNCTION' => 'inworld']];
            foreach (['protocol_version' => 1, 'type' => 'context', 'capabilities' => []] as $field => $value) {
                $GLOBALS['SYNTH_REQUEST_EVENT'] = ['json' => array_replace($event, [$field => $value])];
                $this->assertFalse(synth_should_defer_speech_tts($plan));
            }
            $GLOBALS['SYNTH_REQUEST_EVENT'] = ['json' => $event];
            $this->assertFalse(synth_should_defer_speech_tts(['portable' => true, 'inputs' => ['TTSFUNCTION' => 'none']]));
            $GLOBALS['SYNTH_PROTOCOL_REQUEST_CLAIMED'] = false;
            $this->assertFalse(synth_should_defer_speech_tts($plan));
            $GLOBALS['SYNTH_SPEECH_ROLE'] = 'npc';
            $this->assertTrue(synth_should_defer_speech_tts($plan));
            $GLOBALS['SYNTH_RESPONSE_FORMAT'] = 'legacy';
            $this->assertFalse(synth_should_defer_speech_tts($plan));
        } finally {
            foreach ($keys as $key) unset($GLOBALS[$key]);
            foreach ($saved as $key => $value) $GLOBALS[$key] = $value;
        }
    }

    public function testPlayerProcessorRestoresSpeechRoleAfterTextOnlyEmptyAndFailedRequests(): void
    {
        $root=var_export(dirname(__DIR__,2),true);
        $code=<<<'PHP'
$root=ROOT_PATH;
require $root.'/lib/legacy_logger.php';
require $root.'/lib/chat_helper_functions.php';
require_once $root.'/managers/MessageHandler/Native/response.php';
require_once $root.'/managers/TtsStudio/Native/player_tts_helpers.php';
function audit_log($file=''): void {}
$GLOBALS['SYNTH_REQUEST_EVENT']=['json'=>['protocol_version'=>2,'type'=>'input_text']];
$GLOBALS['db']=new class {
    public bool $fail=false;
    public array $roles=[];
    public function escape(string $value): string { return $value; }
    public function fetchOne(string $query): ?array {
        $this->roles[]=synth_protocol_current_speech_role();
        if ($this->fail) throw new RuntimeException('player-fixture-failure');
        return null;
    }
};
$results=[];
foreach (['text','empty','failed'] as $case) {
    $GLOBALS['SYNTH_NAME']='Player';
    $GLOBALS['SYNTH_SPEECH_ROLE']='npc';
    $GLOBALS['TTSFUNCTION']='none';
    $GLOBALS['SYNTH_JSON_RESPONSE_LINES']=[];
    $GLOBALS['db']->fail=$case==='failed';
    $gameRequest=['inputtext',0,0,$case==='empty'?'':'hello'];
    $error='';
    try { include $root.'/processor/player_tts.php'; }
    catch (RuntimeException $failure) { $error=$failure->getMessage(); }
    $results[$case]=['role'=>synth_protocol_current_speech_role(),'name'=>$GLOBALS['SYNTH_NAME'],
        'lines'=>$GLOBALS['SYNTH_JSON_RESPONSE_LINES'],'error'=>$error];
}
echo json_encode(['results'=>$results,'observed_roles'=>$GLOBALS['db']->roles],JSON_THROW_ON_ERROR);
PHP;
        $output=shell_exec(escapeshellarg(PHP_BINARY).' -r '.escapeshellarg(str_replace('ROOT_PATH',$root,$code)));
        $result=json_decode(strval($output),true,flags:JSON_THROW_ON_ERROR);
        $this->assertSame(['player','player','player'],$result['observed_roles']);
        foreach ($result['results'] as $case) {
            $this->assertSame('npc',$case['role']);
            $this->assertSame('Player',$case['name']);
        }
        $this->assertSame('player',$result['results']['text']['lines'][0]['speech_role']);
        $this->assertSame('player-fixture-failure',$result['results']['failed']['error']);
        $this->assertSame([],$result['results']['failed']['lines']);
        $this->assertSame([],$result['results']['empty']['lines']);
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['SYNTH_JSON_RESPONSE_LINES']);
    }

    public function testExtractsTextFromJsonPayload(): void
    {
        $payload = json_encode([
            'type' => 'inputtext',
            'text' => 'Hello there',
            'payload' => [
                'text' => 'Nested wins',
            ],
        ]);

        $this->assertSame(
            'Nested wins',
            synthExtractPlayerTtsDialogueLine($payload)
        );
    }

    public function testStripsPlayerPrefixAndUnsafeSeparators(): void
    {
        $this->assertSame(
            'Hello there friend',
            synthExtractPlayerTtsDialogueLine("Graussy: Hello|there\r\nfriend")
        );
    }

    public function testExtractsTextFromSYNTHInputEnvelopeWithTargetSuffix(): void
    {
        $payload = json_encode([
            'schema' => 'synth.input.v1',
            'npc' => 'Doc Mitchell',
            'npc_id' => '0x00104c0f',
            'player' => 'Graussy',
            'text' => 'hello',
            'skip_player_tts' => true,
            'synth_mode' => 'STANDARD',
            'game' => 'fo4',
        ]);

        $this->assertSame('hello', synthExtractPlayerTtsDialogueLine($payload));
        $this->assertTrue(synthShouldSkipPlayerTtsForRequest('inputtext', $payload));
    }

    public function testAdaptsStructuredInputForDialoguePipeline(): void
    {
        $GLOBALS['PLAYER_NAME'] = 'Graussy';
        unset(
            $GLOBALS['SYNTH_STRUCTURED_INPUT_FIELDS'],
            $GLOBALS['SYNTH_PLAYER_INPUT_TEXT'],
            $GLOBALS['SYNTH_INPUT_TARGET'],
            $GLOBALS['SYNTH_SKIP_PLAYER_TTS']
        );

        $payload = json_encode([
            'schema' => 'synth.input.v1',
            'npc' => 'Doc Mitchell',
            'npc_id' => '0x00104c0f',
            'player' => 'Graussy',
            'text' => 'hello',
            'skip_player_tts' => true,
            'audience_snapshot' => [
                'people' => '|Doc Mitchell|Graussy|Veronica|',
            ],
            'game' => 'fo4',
        ]);
        $gameRequest = ['inputtext', '1', '2', $payload];

        $result = synth_adapt_json_input_payload_for_pipeline($gameRequest);

        $this->assertTrue($result['changed']);
        $this->assertSame('Graussy: hello (Talking to Doc Mitchell)', $gameRequest[3]);
        $this->assertSame('hello', $GLOBALS['SYNTH_PLAYER_INPUT_TEXT']);
        $this->assertTrue($GLOBALS['SYNTH_SKIP_PLAYER_TTS']);
        $this->assertSame('{"people":"|Doc Mitchell|Graussy|Veronica|"}', $gameRequest[4]);

        // An explicit Everyone turn names its public audience; the responder stays the transport target.
        $saved = $GLOBALS['SYNTH_REQUEST_EVENT'] ?? null;
        try {
            $GLOBALS['SYNTH_REQUEST_EVENT'] = ['json' => json_decode(file_get_contents(dirname(__DIR__, 2)
                . '/protocol/v2/fixtures/valid/input-text-everyone.json'), true, flags: JSON_THROW_ON_ERROR)];
            $gameRequest = ['inputtext', '1', '2', $payload];
            synth_adapt_json_input_payload_for_pipeline($gameRequest);
            $this->assertSame('Graussy: hello (Talking to everyone)', $gameRequest[3]);
            $this->assertSame('Doc Mitchell', $GLOBALS['SYNTH_INPUT_TARGET']);
            $this->assertSame('Graussy: hello (Shouting to everyone)', convertTalkingTagsToShouting($gameRequest[3]));
            $this->assertTrue(extractTalkTargetMetadata($gameRequest[3])['isBroadcast']);
        } finally {
            if ($saved === null) unset($GLOBALS['SYNTH_REQUEST_EVENT']); else $GLOBALS['SYNTH_REQUEST_EVENT'] = $saved;
        }
    }

    public function testRuntimePlayerTextExtractionRequiresJsonPayload(): void
    {
        $this->assertSame('', synth_extract_player_text('npc=Doc%20Mitchell&player=Graussy&text=hello'));

        $payload = json_encode([
            'schema' => 'synth.input.v1',
            'player' => 'Graussy',
            'text' => 'hello',
        ]);

        $this->assertSame('hello', synth_extract_player_text($payload));
    }

    public function testAudienceSnapshotPeopleCanUseJsonActorArray(): void
    {
        $payload = json_encode([
            'people' => [
                ['name' => 'Graussy'],
                ['actor_name' => 'Doc Mitchell'],
                ['display_name' => 'Veronica'],
                '|Graussy|',
            ],
        ]);

        $this->assertSame('|Graussy|Doc Mitchell|Veronica|', synthDecodeAudienceSnapshotField($payload));
    }

    public function testRechatPayloadPreservesActorFormIds(): void
    {
        $payload = synthParseServerSideRechatPayload(json_encode([
            'speaker' => 'Veronica',
            'listener_hint' => 'Deputy Weld',
            'rechat_target_hint' => 'Deputy Weld',
            'speaker_formid' => '0x000E32A9',
            'listener_formid' => '0x0002F586',
            'target_formid' => '0x0002F586',
        ]));

        $this->assertSame('0x000E32A9', $payload['speaker_formid']);
        $this->assertSame('0x0002F586', $payload['listener_formid']);
        $this->assertSame('0x0002F586', $payload['target_formid']);
    }

    public function testTextOnlyPlayerLineHasNoTtsCacheKey(): void
    {
        $GLOBALS['PLAYER_NAME'] = 'Graussy';
        $GLOBALS['SYNTH_JSON_RESPONSE_LINES'] = [];

        emitPlayerMenuTextOnlyLine('hello there');

        $this->assertCount(1, $GLOBALS['SYNTH_JSON_RESPONSE_LINES']);
        $line = $GLOBALS['SYNTH_JSON_RESPONSE_LINES'][0];
        $this->assertSame('Player', $line['speaker']);
        $this->assertSame('hello there', $line['text']);
        $this->assertSame('__player_text_only', $line['listener']);
        $this->assertArrayNotHasKey('tts_cache_key', $line);
        $this->assertArrayNotHasKey('tts_text', $line);
    }
}
