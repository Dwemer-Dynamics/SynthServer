<?php declare(strict_types=1);

require_once dirname(__DIR__).'/Fixtures/DatabaseTestCase.php';
require_once dirname(__DIR__,2).'/workers/Relationships/Native/synth_relationship_dispatch.php';
require_once dirname(__DIR__,2).'/workers/Relationships/Native/synth_relationship_interaction_dispatch.php';

/** The real request-active guard is retained inside a disposable database transaction. */
final class NativeRelationshipDispatchFixtureDatabase
{
    private ?array $lockOwner=null;
    public function __construct(private $connection) {}
    public function escapeLiteral(string $value): string {return pg_escape_literal($this->connection,$value);}
    public function getCatalogueSqlConnection(): \PgSql\Connection {return $this->connection;}
    public function GetLastError(): string {return pg_last_error($this->connection);}
    public function execQuery(string $sql,array $params=[]) {
        $result=$params ? pg_query_params($this->connection,$sql,$params) : pg_query($this->connection,$sql);
        if (!$result) throw new RuntimeException('Disposable relationship query failed');
        return $result;
    }
    public function insert(string $table,array $data): bool {
        if ($table!=='core_context_event' || ($data['type'] ?? '')!=='funccall') throw new LogicException('Unexpected fixture insert');
        $event=$GLOBALS['SYNTH_REQUEST_EVENT']['json'];
        $data['synth_session_id']=$event['session_id'];$data['synth_generation']=$event['generation'];
        $data['synth_context_sequence']=$event['context_sequence'];$data['synth_request_id']=$event['request_id'];
        $columns=array_keys($data);$values=implode(',',array_map(static fn($i)=>'$'.($i+1),array_keys($columns)));
        $playthrough=$this->fetchOne('SELECT playthrough_id FROM public.core_runtime_context WHERE session_id='.$this->escapeLiteral($event['session_id'])
            .' AND generation='.intval($event['generation']).' AND snapshot_sequence='.intval($event['context_sequence']))['playthrough_id'];
        $query='WITH inserted AS (INSERT INTO public.core_context_event ('.implode(',',$columns).') VALUES ('.$values.') RETURNING *)
            INSERT INTO public.core_history_event(session_id,generation,context_sequence,request_id,playthrough_id,eventlog_rowid,event_payload)
            SELECT synth_session_id,synth_generation,synth_context_sequence,synth_request_id,$'.(count($columns)+1).',rowid,to_jsonb(inserted) FROM inserted';
        $this->execQuery($query,[...array_values($data),$playthrough]);return true;
    }
    public function fetchArray($result) {return pg_fetch_assoc($result);}
    public function fetchOne(string $sql): ?array {return pg_fetch_assoc($this->execQuery($sql)) ?: null;}
    public function fetchAll(string $sql): array {return pg_fetch_all($this->execQuery($sql)) ?: [];}
    public function isTransactionIdle(): bool {return pg_transaction_status($this->connection)===PGSQL_TRANSACTION_IDLE;}
    public function withNativeRequestLock(callable $operation,int $statementTimeoutMs=0) {
        $event=$GLOBALS['SYNTH_REQUEST_EVENT']['json'] ?? [];
        if (empty($GLOBALS['SYNTH_PROTOCOL_REQUEST_CLAIMED']) || ($event['protocol_version'] ?? null)!==2)
            throw new LogicException('Fixture requires a claimed native owner');
        if ($this->lockOwner!==null) {
            if ($this->lockOwner!==$event) throw new LogicException('Fixture nested owner changed');
            synth_protocol_assert_request_active();
            return $operation($this->connection,$event);
        }
        $this->execQuery('BEGIN ISOLATION LEVEL READ COMMITTED');
        try {
            $this->execQuery("SET LOCAL lock_timeout='2s'");
            if (!pg_query_params($this->connection,"SELECT set_config('statement_timeout',$1,true)",[(string)max(1,min(2000,$statementTimeoutMs ?: 2000))])
                || !pg_query_params($this->connection,'SELECT pg_advisory_xact_lock(hashtext($1))',[$event['session_id']]))
                throw new RuntimeException('Disposable relationship lock unavailable');
            synth_protocol_assert_request_active();$this->lockOwner=$event;
            $value=$operation($this->connection,$event);$this->execQuery('COMMIT');return $value;
        } finally {
            $this->lockOwner=null;
            if (!$this->isTransactionIdle()) pg_query($this->connection,'ROLLBACK');
        }
    }
}

final class NativeRelationshipDispatchTest extends DatabaseTestCase
{
    private $connection;
    private NativeRelationshipDispatchFixtureDatabase $database;
    private array $savedGlobals=[];
    private array $parent;
    private array $context;
    private int $actorId;
    private int $playerId;
    private int $profileId;
    private int $npcId;
    private int $inputHistoryId;

    public function setUp(): void {
        parent::setUp();
        foreach (['db','SYNTH_REQUEST_EVENT','SYNTH_PROTOCOL_REQUEST_CLAIMED','RELATIONSHIP_SYSTEM_ENABLED',
            'RELLLM_CONNECTOR','SYNTH_RELATIONSHIP_RESPONSE_CAPTURE','SYNTH_RELATIONSHIP_JOB_LEASE','SYNTH_INTERACTION_JOB_LEASE',
            'SYNTH_AMBIENT_NPC_EXCHANGE','SYNTH_INPUT_TARGET','SYNTH_INPUT_TARGET_IDENTITY','SYNTH_PLAYER_IDENTITY',
            'SYNTH_TURN_ACTOR_STATES','SYNTH_EXTERNAL_REQUEST','SYNTH_RESPONSE_SPEAKER_FORMID','SYNTH_TURN_QUEST_PROMPT',
            'SYNTH_TURN_ACTIVE_QUESTS','SYNTH_TURN_NEARBY_ITEMS','SYNTH_TURN_POINTS_OF_INTEREST','SYNTH_TURN_WORLD_STATE','gameRequest'] as $key)
            $this->savedGlobals[$key]=[array_key_exists($key,$GLOBALS),$GLOBALS[$key] ?? null];
        $this->connection=pg_connect('host=localhost dbname=testdb user=dwemer password=dwemer',PGSQL_CONNECT_FORCE_NEW);
        $this->assertNotFalse($this->connection);$this->query('SET search_path TO synth,synth_meta,public');
        $this->database=new NativeRelationshipDispatchFixtureDatabase($this->connection);
        $GLOBALS['db']=$this->database;$GLOBALS['RELATIONSHIP_SYSTEM_ENABLED']=true;$GLOBALS['RELLLM_CONNECTOR']=5;
        $GLOBALS['SYNTH_PROTOCOL_REQUEST_CLAIMED']=true;
        unset($GLOBALS['SYNTH_RELATIONSHIP_JOB_LEASE'],$GLOBALS['SYNTH_INTERACTION_JOB_LEASE']);
        $player=['form_id'=>'0x00000014','origin_plugin'=>'Fallout4.esm','playthrough_id'=>'relationship-dispatch-save','display_name'=>'Nora'];
        $actor=['form_id'=>'0x00002F1F','origin_plugin'=>'Fallout4.esm','playthrough_id'=>'relationship-dispatch-save','display_name'=>'Piper Wright'];
        $this->playerId=$this->identity($player);$this->actorId=$this->identity($actor);
        $this->profileId=(int)pg_fetch_assoc($this->query("INSERT INTO public.core_profiles(label) VALUES('Synthetic relationship dispatcher') RETURNING id"))['id'];
        $this->npcId=(int)pg_fetch_assoc($this->query('INSERT INTO public.core_npc(npc_name,profile_id,actor_identity_id) VALUES($1,$2,$3) RETURNING id',
            [$actor['display_name'],$this->profileId,$this->actorId]))['id'];
        $this->context=['playthrough_id'=>'relationship-dispatch-save','snapshot_sequence'=>1,'player'=>$player,'target'=>$actor,
            'audience'=>[$actor],'audience_observation'=>'complete','world'=>['location'=>'Diamond City','game_time_ticks'=>1000,
                'interior'=>false,'scene'=>['cell'=>['form_id'=>'0x00018AA2','origin_plugin'=>'Fallout4.esm'],
                    'worldspace'=>['form_id'=>'0x0000003C','origin_plugin'=>'Fallout4.esm']]]];
        $this->parent=['schema'=>'synth.event.v2','protocol_version'=>2,'type'=>'input_text','session_id'=>'relationship-dispatch-session',
            'request_id'=>'relationship-parent','turn_id'=>'relationship-turn','generation'=>1,'context_sequence'=>1,
            'game'=>'fo4','runtime_variant'=>'flat','client_version'=>'fixture','runtime_version'=>'fixture',
            'capabilities'=>['dialogue.text','dialogue.turn_ownership','context.saved_anchor'],
            'payload'=>['text'=>'Thank you for helping me.']];
        $this->query("INSERT INTO public.core_runtime_session(session_id,playthrough_id,game,runtime_variant,client_version,runtime_version,
                active_generation,capabilities,state,active_turn_id,active_turn_sequence)
            VALUES('relationship-dispatch-session','relationship-dispatch-save','fo4','flat','fixture','fixture',1,'[]','active','relationship-turn',1)");
        $this->request($this->parent,true);
        // History references the insertion context through the real foreign key.
        foreach ([1,2,3] as $sequence) {
            $context=$this->context;$context['snapshot_sequence']=$sequence;
            $this->query("INSERT INTO public.core_runtime_context
                    (session_id,generation,snapshot_sequence,playthrough_id,player_identity_id,target_identity_id,audience_identity_ids,context_payload,history_event_id)
                VALUES('relationship-dispatch-session',1,$1,'relationship-dispatch-save',$2,$3,$4::jsonb,$5::jsonb,NULL)",
                [$sequence,$this->playerId,$this->actorId,$this->json([$this->actorId]),$this->json($context)]);
        }
        $payload=['type'=>'inputtext','data'=>'Nora: Thank you for helping me.','people'=>'|Nora|Piper Wright|',
            'delivery_state'=>'received','gamets'=>1000,'localts'=>1000,'ts'=>1000,'rowid'=>910001];
        $history=(int)pg_fetch_assoc($this->query("INSERT INTO public.core_history_event
                (session_id,generation,context_sequence,request_id,playthrough_id,eventlog_rowid,event_payload)
            VALUES('relationship-dispatch-session',1,1,'relationship-parent','relationship-dispatch-save',910001,$1::jsonb) RETURNING id",[$this->json($payload)]))['id'];
        $this->inputHistoryId=$history;
        $this->query("UPDATE public.core_runtime_context SET history_event_id=$1 WHERE session_id='relationship-dispatch-session'",[$history]);
        $GLOBALS['SYNTH_REQUEST_EVENT']=['json'=>$this->parent];
        $this->response($this->parent);
        synth_relationship_begin_response();
        $line=synth_relationship_capture_line($actor['display_name'],'You are welcome.');
        synth_relationship_capture_route($line,'Player','fixture:dialogue');
        synth_relationship_finish_response(true);
        $body=pg_fetch_assoc($this->query("SELECT encode(response_body,'hex') AS body FROM public.core_request_execution WHERE request_id='relationship-parent'"))['body'];
        synth_relationship_store_response($this->database,$this->parent,hex2bin($body));
        $this->assertSame('1',pg_fetch_assoc($this->query('SELECT count(*) AS n FROM public.core_relationship_response_input'))['n']);
    }

    public function tearDown(): void {
        if (isset($this->connection)) pg_close($this->connection);
        parent::tearDown();
        foreach ($this->savedGlobals as $key=>[$exists,$value]) {
            if ($exists) $GLOBALS[$key]=$value;else unset($GLOBALS[$key]);
        }
    }
    private function query(string $sql,array $params=[]) {
        $result=$params ? pg_query_params($this->connection,$sql,$params) : pg_query($this->connection,$sql);
        if (!$result) throw new RuntimeException('Disposable relationship fixture query failed');return $result;
    }
    private function json(array $value): string {return json_encode($value,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);}
    private function identity(array $actor): int {
        return (int)pg_fetch_assoc($this->query('INSERT INTO public.core_actor_identity(full_form_id,origin_plugin,playthrough_id,display_name) VALUES($1,$2,$3,$4) RETURNING id',
            [$actor['form_id'],$actor['origin_plugin'],$actor['playthrough_id'],$actor['display_name']]))['id'];
    }
    private function request(array $event,bool $older=false): void {
        $canonical=synth_protocol_canonical_json($event);$hash=hash('sha256',$canonical);
        $this->query("INSERT INTO public.core_request_execution(session_id,request_id,turn_id,generation,request_sha256,event_type,state,claimed_at)
            VALUES($1,$2,$3,1,$4,$5,'complete',clock_timestamp()-CASE WHEN $6::boolean THEN INTERVAL '2 seconds' ELSE INTERVAL '0 seconds' END)",
            [$event['session_id'],$event['request_id'],$event['turn_id'],$hash,$event['type'],$older ? 'true' : 'false']);
        $this->query('INSERT INTO public.core_protocol_event(session_id,request_id,turn_id,generation,event_type,canonical_event,event_sha256) VALUES($1,$2,$3,1,$4,$5::jsonb,$6)',
            [$event['session_id'],$event['request_id'],$event['turn_id'],$event['type'],$canonical,$hash]);
    }
    // An Auto Chat root also carries its one generated player line, routed to the target under its utterance id.
    private function response(array $event,?array $listener=null,?array $speaker=null,?string $generated=null): string {
        $listener ??= $this->context['player'];$speaker ??= $this->context['target'];
        $lines=[];
        foreach (['response_start'=>['server_version'=>'fixture'],'player'=>['speaker'=>$this->context['player'],'text'=>$generated],
            'dialogue'=>['speaker'=>$speaker,'text'=>'You are welcome.'],'response_end'=>['status'=>'complete']] as $type=>$payload) {
            if ($type==='player' && $generated===null) continue;
            $lines[$type]=$this->json(['schema'=>'synth.response.line.v2','protocol_version'=>2,'game'=>'fo4','request_id'=>$event['request_id'],
                'turn_id'=>$event['turn_id'],'generation'=>1,'context_sequence'=>$event['context_sequence'],'runtime_variant'=>'flat','line_id'=>'fixture:'.$type,
                'type'=>$type==='player' ? 'dialogue' : $type,'payload'=>$payload])."\n";
        }
        if ($generated!==null) $this->query("INSERT INTO public.core_dialogue_route(session_id,request_id,line_id,line_sha256,generation,context_sequence,speaker,listener_state,listener,utterance_id)
            VALUES($1,$2,'fixture:player',$3,1,$4,$5::jsonb,'addressed',$6::jsonb,$7)",
            [$event['session_id'],$event['request_id'],hash('sha256',$lines['player']),$event['context_sequence'],
                $this->json($this->context['player']),$this->json($this->context['target']),synth_autochat_utterance_id($event)]);
        $body=implode('',$lines);$this->query("UPDATE public.core_request_execution SET response_body=decode($1,'hex') WHERE request_id=$2",[bin2hex($body),$event['request_id']]);
        $this->query("INSERT INTO public.core_dialogue_route(session_id,request_id,line_id,line_sha256,generation,context_sequence,speaker,listener_state,listener)
            VALUES($1,$2,'fixture:dialogue',$3,1,$4,$5::jsonb,'addressed',$6::jsonb)",
            [$event['session_id'],$event['request_id'],hash('sha256',$lines['dialogue']),$event['context_sequence'],$this->json($speaker),$this->json($listener)]);
        return hash('sha256',$body);
    }
    private function continuation(string $role,bool $prepared=true,?array $parent=null,?int $chainId=null,bool $scene=true,?array $capturedActor=null): array {
        $parent ??= $this->parent;
        if ($chainId===null && in_array($parent['type'],['input_text','input_audio'],true)) {
            // Production root admission freezes this policy before a chain can exist.
            $policy=['private'=>false,'rounds'=>3,'probability'=>100,'mode'=>'conversational','allow_actions'=>false,
                'random_narration'=>false,'narration_chance'=>0,'narration_cooldown'=>0];
            $this->query("INSERT INTO public.core_dialogue_origin_policy(session_id,request_id,execution_mode,policy,input_text)
                VALUES($1,$2,'STANDARD',$3::jsonb,$4) ON CONFLICT(session_id,request_id) DO NOTHING",
                [$parent['session_id'],$parent['request_id'],$this->json($policy),$parent['payload']['text'] ?? null]);
        }
        $body=pg_fetch_assoc($this->query("SELECT encode(response_body,'hex') AS body FROM public.core_request_execution WHERE request_id=$1",[$parent['request_id']]))['body'];
        $child=$parent;$child['request_id']='relationship-child-'.$role.'-'.($chainId ?? 'first');$child['type']='trigger';
        $child['capabilities']=array_values(array_unique([...$child['capabilities'],'dialogue.rechat.ownership','dialogue.rechat.scene']));
        $child['payload']=['kind'=>'rechat','actor'=>$capturedActor ?? $this->context['target'],'reply_to_request_id'=>$parent['request_id'],
            'reply_to_line_id'=>'fixture:dialogue','scene_context_sequence'=>($parent['payload']['scene_context_sequence'] ?? 1)+1];
        if (!$scene) {
            $child['capabilities']=array_values(array_diff($child['capabilities'],['dialogue.rechat.scene']));
            unset($child['payload']['scene_context_sequence']);
        }
        $this->request($child);
        if ($chainId===null) {
            $policy=['source_profile_id'=>$this->profileId,'source_actor_identity_id'=>$this->actorId];
            $chainId=(int)pg_fetch_assoc($this->query("INSERT INTO public.core_rechat_chain
                    (session_id,root_request_id,generation,context_sequence,turn_id,runtime_variant,mode,policy,budget,used_rounds,terminal_reason)
                VALUES($1,$2,1,1,$3,'flat','conversational',$4::jsonb,3,$5,$6) RETURNING id",
                [$parent['session_id'],$parent['request_id'],$parent['turn_id'],$this->json($policy),$role==='terminal' ? 0 : 1,$role==='terminal' ? 'no_candidate' : null]))['id'];
        } elseif ($role==='terminal') $this->query("UPDATE public.core_rechat_chain SET terminal_reason='no_candidate' WHERE id=$1",[$chainId]);
        $round=1;
        if ($role==='npc' && $parent['type']==='trigger') {
            $round=(int)pg_fetch_assoc($this->query('SELECT COALESCE(max(round_number),0)+1 AS n FROM public.core_rechat_continuation WHERE chain_id=$1',[$chainId]))['n'];
            $this->query('UPDATE public.core_rechat_chain SET used_rounds=$1 WHERE id=$2',[$round,$chainId]);
        }
        $this->query("INSERT INTO public.core_rechat_continuation
                (session_id,request_id,chain_id,parent_request_id,parent_line_id,parent_response_sha256,round_number,status,terminal_reason)
            VALUES($1,$2,$3,$4,'fixture:dialogue',$5,$6,$7,$8)",
            [$child['session_id'],$child['request_id'],$chainId,$parent['request_id'],hash('sha256',hex2bin($body)),
                $role==='terminal' ? null : $round,$role==='terminal' ? 'terminal' : 'reserved',$role==='terminal' ? 'no_candidate' : null]);
        $this->query("INSERT INTO public.core_rechat_selection
                (session_id,request_id,role,actor_identity_id,npc_id,profile_id,identity,terminal_reason,prepared_at)
            VALUES($1,$2,$3,$4,$5,$6,$7::jsonb,$8,CASE WHEN $9::boolean THEN clock_timestamp() END)",
            [$child['session_id'],$child['request_id'],$role,$role==='npc' ? $this->actorId : null,$role==='npc' ? $this->npcId : null,
                $role==='terminal' ? null : $this->profileId,$role==='npc' ? $this->json($this->context['target']) : null,
                $role==='terminal' ? 'no_candidate' : null,$prepared ? 'true' : 'false']);
        return [$child,$chainId];
    }
    public static function rechatSceneStopCases(): array {
        return [
            'exterior cell changed'=>['cell',true],
            'exterior worldspace changed'=>['worldspace',true],
            'interior cell changed'=>['interior-cell',true],
            'interior transition'=>['interior-transition',true],
            'missing original scene'=>['missing-original-scene',false],
            'missing fresh scene'=>['missing-fresh-scene',false],
            'different player'=>['different-player',false],
            'different physical target'=>['different-target',false],
            'unavailable audience'=>['unavailable-audience',false],
            'stale fresh snapshot'=>['stale-snapshot',false],
            'changed canonical child'=>['changed-child',false],
            'incomplete parent body'=>['incomplete-parent',false],
            'forged parent route'=>['forged-parent-route',false],
        ];
    }
    #[\PHPUnit\Framework\Attributes\DataProvider('rechatSceneStopCases')]
    public function testRechatSceneChangesStopNormallyOnlyWithExactParentAndPhysicalIdentity(string $case,bool $normalStop): void {
        [$child,$chain]=$this->continuation('npc');
        // Exercise a new request: an existing choice must not be needed to stop a moved scene.
        $this->query('DELETE FROM public.core_rechat_chain WHERE id=$1',[$chain]);
        $original=$this->context;$fresh=$this->context;$fresh['snapshot_sequence']=2;
        $fresh['world']['scene']['cell']['form_id']='0x00018AA3';
        switch ($case) {
            case 'worldspace':$fresh['world']['scene']['worldspace']['form_id']='0x0000003D';break;
            case 'interior-cell':
                $original['world']['interior']=true;$original['world']['scene']['worldspace']=null;
                $fresh['world']['interior']=true;$fresh['world']['scene']['worldspace']=null;break;
            case 'interior-transition':$fresh['world']['interior']=true;$fresh['world']['scene']['worldspace']=null;break;
            case 'missing-original-scene':unset($original['world']['scene']);break;
            case 'missing-fresh-scene':unset($fresh['world']['scene']);break;
            case 'different-player':$fresh['player']['form_id']='0x00000015';break;
            case 'different-target':$fresh['target']['form_id']='0x00000016';break;
            case 'unavailable-audience':$fresh['audience_observation']='unavailable';break;
            case 'incomplete-parent':$this->query("UPDATE public.core_request_execution SET response_body=convert_to('{}','UTF8') WHERE request_id=$1",[$this->parent['request_id']]);break;
            case 'forged-parent-route':$this->query("UPDATE public.core_dialogue_route SET line_sha256=repeat('f',64) WHERE request_id=$1",[$this->parent['request_id']]);break;
        }
        foreach ([1=>$original,2=>$fresh] as $sequence=>$payload) {
            $this->query('UPDATE public.core_runtime_context SET context_payload=$1::jsonb WHERE snapshot_sequence=$2',[$this->json($payload),$sequence]);
        }
        $this->query("UPDATE public.core_runtime_context SET received_at=(SELECT claimed_at FROM public.core_request_execution WHERE request_id=$1)-INTERVAL '100 milliseconds' WHERE snapshot_sequence=2",[$child['request_id']]);
        if ($case==='stale-snapshot') $this->query("UPDATE public.core_runtime_context SET received_at=received_at-INTERVAL '11 seconds' WHERE snapshot_sequence=2");
        if ($case==='changed-child') $this->query("UPDATE public.core_protocol_event SET canonical_event=jsonb_set(canonical_event,'{client_version}','\"forged\"') WHERE request_id=$1",[$child['request_id']]);
        $GLOBALS['SYNTH_REQUEST_EVENT']=['json'=>$child];
        $request=['trigger',1,2,'unchanged'];$before=$request;$stop='old-stop';
        $failure=null;$admitted=null;
        try {$admitted=synth_protocol_bind_trigger_context($this->database,$child,$request,$stop);}
        catch (LogicException $error) {$failure=$error;}
        if ($normalStop) {
            $this->assertNull($failure,'A proven physical-scene change is a normal safe stop.');
            $this->assertFalse($admitted);$this->assertSame('ineligible',$stop);
        } else {
            $this->assertNotNull($failure,'Unproven parent or physical identity must remain an error.');
            $this->assertNotSame('SYNTHRechatSceneChanged',get_class($failure),'Only a fully proven scene change reaches normal stop classification.');
            $this->assertNull($stop);
        }
        $this->assertSame($before,$request);$this->assertSame($child,$GLOBALS['SYNTH_REQUEST_EVENT']['json']);
        foreach (['core_rechat_chain','core_rechat_continuation','core_rechat_selection'] as $table)
            $this->assertSame('0',pg_fetch_assoc($this->query('SELECT count(*) AS n FROM public.'.$table))['n'],'Stopping must not reserve or publish a responder.');
    }
    public static function closeContinuationCases(): array {
        return ['captured bystander still near'=>['near'],'captured bystander moved past 200'=>['moved'],
            'addressed speaker moved past 200'=>['speaker'],'missing bystander position'=>['unknown'],'rounds disabled'=>['rounds'],
            'scene without fresh capture'=>['no-scene'],'sleeping bystander'=>['sleeping'],
            'unconscious bystander'=>['unconscious']];
    }
    #[\PHPUnit\Framework\Attributes\DataProvider('closeContinuationCases')]
    public function testCloseContinuationHearsOnlyCapturedGroupStillWithinRange(string $case): void {
        require_once dirname(__DIR__,2).'/managers/ContextManager/Native/synth_dialogue_policy.php';
        $nick=$this->secondaryNpc([1,2,3],['form_id'=>'0x00002F25','origin_plugin'=>'Fallout4.esm',
            'playthrough_id'=>'relationship-dispatch-save','display_name'=>'Nick Valentine'])['identity'];
        $newcomer=$this->secondaryNpc([2],['form_id'=>'0x0001A4E7','origin_plugin'=>'Fallout4.esm',
            'playthrough_id'=>'relationship-dispatch-save','display_name'=>'Deacon'])['identity'];
        $piper=$this->context['target'];
        [$child,$chain]=$this->continuation('npc',true,null,null,$case!=='no-scene');
        $this->query('DELETE FROM public.core_rechat_chain WHERE id=$1',[$chain]);
        $settings=['RECHAT_H'=>$case==='rounds' ? 0 : 1,'RECHAT_P'=>100,'RECHAT_MODE'=>'conversational','RECHAT_ALLOW_ACTIONS'=>false,
            'RANDOM_NARATION'=>true,'RANDOM_NARATION_CHANCE'=>100,'RANDOM_NARRATION_COOLDOWN'=>0];
        $this->query("INSERT INTO public.core_dialogue_origin_policy(session_id,request_id,execution_mode,policy,input_text)
            VALUES($1,$2,'CLOSE',$3::jsonb,$4) ON CONFLICT(session_id,request_id)
                DO UPDATE SET execution_mode=EXCLUDED.execution_mode,policy=EXCLUDED.policy,input_text=EXCLUDED.input_text",
            [$this->parent['session_id'],$this->parent['request_id'],
            $this->json(synth_dialogue_origin_policy($settings,'CLOSE')),$this->parent['payload']['text']]);
        // SYNTHETIC body distances: the client captured Piper and Nick; the fresh scene also names a newcomer.
        $state=static fn(array $actor,?float $distance): array=>['actor'=>$actor,'alive'=>true,'disabled'=>false,'life_state'=>'alive',
            'posture'=>'normal','race'=>'HumanRace','position'=>['x'=>$distance ?? 0,'y'=>0,'z'=>0]]+($distance===null ? [] : ['distance'=>$distance]);
        $captured=json_decode(pg_fetch_assoc($this->query('SELECT context_payload FROM public.core_runtime_context WHERE snapshot_sequence=1'))['context_payload'],true,flags:JSON_THROW_ON_ERROR);
        $captured['actor_states']=[$state($piper,150.0),$state($nick,180.0)];
        $this->query('UPDATE public.core_runtime_context SET context_payload=$1::jsonb WHERE snapshot_sequence=1',[$this->json($captured)]);
        $fresh=json_decode(pg_fetch_assoc($this->query('SELECT context_payload FROM public.core_runtime_context WHERE snapshot_sequence=2'))['context_payload'],true,flags:JSON_THROW_ON_ERROR);
        $fresh['actor_states']=[$state($piper,$case==='speaker' ? 250.0 : 150.0),
            $state($nick,match ($case) {'moved'=>200.5,'unknown'=>null,default=>200.0}),$state($newcomer,40.0)];
        if ($case==='sleeping') $fresh['actor_states'][1]['posture']='sleeping';
        if ($case==='unconscious') $fresh['actor_states'][1]['life_state']='unconscious';
        $this->query("UPDATE public.core_runtime_context SET context_payload=$1::jsonb,
                received_at=(SELECT claimed_at FROM public.core_request_execution WHERE request_id=$2)-INTERVAL '100 milliseconds'
            WHERE snapshot_sequence=2",[$this->json($fresh),$child['request_id']]);
        $GLOBALS['SYNTH_REQUEST_EVENT']=['json'=>$child];
        $request=['trigger',1,2,'unchanged'];$stop=null;
        $admitted=synth_protocol_bind_trigger_context($this->database,$child,$request,$stop);
        $selection=pg_fetch_assoc($this->query("SELECT s.role,s.identity,c.policy FROM public.core_rechat_selection s
            JOIN public.core_rechat_continuation d USING(session_id,request_id) JOIN public.core_rechat_chain c ON c.id=d.chain_id"));
        if ($case==='speaker') {
            // A departed addressed speaker stops before any responder is reserved or a provider is asked.
            $this->assertFalse($admitted);$this->assertSame('ineligible',$stop);$this->assertFalse($selection);
            return;
        }
        $policy=json_decode($selection['policy'],true,flags:JSON_THROW_ON_ERROR);
        $this->assertFalse($policy['private']);$this->assertFalse($policy['random_narration'],'Close never schedules the narrator');
        if ($case!=='near') {
            // No newcomer, departed or unproven bystander may answer, and disabled rounds make no extra provider request.
            $this->assertFalse($admitted);$this->assertSame('terminal',$selection['role']);
            $this->assertSame($case==='rounds' ? 'budget_exhausted' : 'no_candidate',$stop);
            return;
        }
        $this->assertTrue($admitted);$this->assertSame('npc',$selection['role']);
        $this->assertSame('0x00002F25',json_decode($selection['identity'],true)['form_id']);
        $this->assertSame('|Piper Wright|Nick Valentine|',$request[4],'prompt people come from the narrowed Close group');
        $context=synth_protocol_current_context($this->database,$child);
        $this->assertSame(['0x00002F1F','0x00002F25'],array_column($context['payload']['audience'],'form_id'));
        $this->assertSame(['0x00002F1F','0x00002F25'],array_column(array_column($context['payload']['actor_states'],'actor'),'form_id'));
        // Listener routing resolves only inside the narrowed group; a newcomer named by the model stays unrouted.
        $this->assertSame('addressed',synth_response_listener_route($nick,['listener'=>'Piper Wright'],$context['payload'],$child)['availability']);
        $this->assertSame('unavailable',synth_response_listener_route($nick,['listener'=>'Deacon'],$context['payload'],$child)['availability']);
    }
    private function ambientFixture(bool $robot=false): array {
        require_once dirname(__DIR__,2).'/managers/ContextManager/Native/synth_ambient_npc.php';
        $npc=$this->secondaryNpc([1,2]);
        $this->query('UPDATE public.core_npc SET md5=md5(npc_name) WHERE id IN ($1,$2)',[$this->npcId,$npc['npc_id']]);
        $this->query('UPDATE public.core_profiles SET metadata=$1::jsonb WHERE id=$2',[$this->json(['RECHAT_H'=>4,'RECHAT_P'=>100]),$npc['profile_id']]);
        $payload=json_decode(pg_fetch_assoc($this->query('SELECT context_payload FROM public.core_runtime_context WHERE snapshot_sequence=1'))['context_payload'],true,flags:JSON_THROW_ON_ERROR);
        $payload['actor_states']=[];
        foreach ([$payload['player'],$payload['target'],$npc['identity']] as $index=>$identity) {
            $payload['actor_states'][]=['actor'=>$identity,'alive'=>true,'disabled'=>false,'in_combat'=>false,
                'hostile_to_player'=>false,'talking_to_player'=>false,'life_state'=>'alive','posture'=>'normal',
                'race'=>$robot && $index===1 ? 'HandyRace' : 'HumanRace','distance'=>100+$index*100,
                'line_of_sight'=>'unknown','position'=>['x'=>$index*100,'y'=>0,'z'=>0]];
        }
        foreach ([1,2] as $sequence) {$payload['snapshot_sequence']=$sequence;
            $this->query('UPDATE public.core_runtime_context SET context_payload=$1::jsonb WHERE snapshot_sequence=$2',[$this->json($payload),$sequence]);}
        $event=$this->parent;$event['type']='trigger';$event['request_id']='ambient-origin';$event['turn_id']='ambient-turn';
        $event['capabilities']=array_values(array_unique([...$event['capabilities'],'dialogue.ambient_npc','dialogue.rechat.ownership','dialogue.rechat.scene','dialogue.listener_identity']));
        $event['payload']=['kind'=>'bored','actor'=>$payload['target']];
        $this->request($event);
        $this->query("UPDATE public.core_request_execution SET state='claimed' WHERE request_id=$1",[$event['request_id']]);
        $this->query('UPDATE public.core_runtime_session SET active_turn_id=$1,active_turn_sequence=1',[$event['turn_id']]);
        $this->query("UPDATE public.core_runtime_context SET received_at=(SELECT claimed_at FROM public.core_request_execution WHERE request_id=$1)-INTERVAL '100 milliseconds'",[$event['request_id']]);
        $GLOBALS['SYNTH_REQUEST_EVENT']=['json'=>$event];unset($GLOBALS['SYNTH_AMBIENT_NPC_EXCHANGE']);
        return [$event,$npc];
    }
    public static function ambientModelListeners(): array {
        return ['omitted'=>['',false],'player'=>['Player',false],'third NPC'=>['Someone else',false],'Handy robot'=>['Player',true]];
    }
    #[\PHPUnit\Framework\Attributes\DataProvider('ambientModelListeners')]
    public function testAmbientNpcOriginEmitsOwnedListenerAndStartsOnlyItsRealBoundedContinuation(string $modelListener,bool $robot): void {
        require_once dirname(__DIR__,2).'/managers/ContextManager/Native/synth_dialogue_policy.php';
        [$event,$npc]=$this->ambientFixture($robot);$request=['bored',1,2,''];$stop=null;
        $this->assertTrue(synth_protocol_bind_trigger_context($this->database,$event,$request,$stop));
        $pair=synth_ambient_npc_projection($event);$this->assertNotNull($pair);
        $this->assertSame(synth_protocol_canonical_json($npc['identity']),synth_protocol_canonical_json($pair['listener']));
        $this->assertStringContainsString('not the player',synth_ambient_npc_cue($pair));
        synth_dialogue_capture_origin_policy($this->database,$event,
            ['RECHAT_H'=>2,'RECHAT_P'=>100,'RECHAT_ALLOW_ACTIONS'=>false,'RECHAT_MODE'=>'random',
                'RANDOM_NARATION'=>false,'RANDOM_NARATION_CHANCE'=>0,'RANDOM_NARRATION_COOLDOWN'=>0],'STANDARD');
        $lines=[];
        foreach (['response_start'=>['server_version'=>'fixture'],'dialogue'=>['speaker'=>$pair['speaker'],'text'=>'A short public hello.'],
            'response_end'=>['status'=>'complete']] as $type=>$payload)
            $lines[$type]=$this->json(['schema'=>'synth.response.line.v2','protocol_version'=>2,'game'=>'fo4','request_id'=>$event['request_id'],
                'turn_id'=>$event['turn_id'],'generation'=>1,'context_sequence'=>1,'runtime_variant'=>'flat',
                'line_id'=>'fixture:'.$type,'type'=>$type,'payload'=>$payload])."\n";
        $lines['dialogue']=synth_rechat_record_emitted_route($this->database,$event,$lines['dialogue'],
            ['listener'=>$modelListener,'utterance_id'=>'ambient:utterance']);
        $wire=json_decode($lines['dialogue'],true,flags:JSON_THROW_ON_ERROR);
        $this->assertSame(synth_protocol_canonical_json($pair['listener']),synth_protocol_canonical_json($wire['payload']['listener']));
        synth_relationship_begin_response();$token=synth_relationship_capture_line($pair['speaker']['display_name'],'A short public hello.');
        synth_relationship_capture_route($token,$modelListener,'ambient:utterance');synth_relationship_finish_response(true);
        $body=implode('',$lines);
        $this->query("UPDATE public.core_request_execution SET state='complete',response_body=convert_to($1,'UTF8'),completed_at=clock_timestamp() WHERE request_id=$2",[$body,$event['request_id']]);
        synth_relationship_store_response($this->database,$event,$body);
        $receipt=pg_fetch_assoc($this->query('SELECT response_payload FROM public.core_relationship_response_input WHERE request_id=$1',[$event['request_id']]));
        $this->assertNotFalse($receipt);
        $frozen=json_decode($receipt['response_payload'],true,flags:JSON_THROW_ON_ERROR);
        $this->assertSame(synth_protocol_canonical_json($pair['listener']),synth_protocol_canonical_json($frozen['entries'][0]['routing']['listener']));
        $this->assertSame([],$frozen['input_events'],'An ambient origin must not manufacture player input.');
        [$child,$chain]=$this->continuation('npc',true,$event);$this->query('DELETE FROM public.core_rechat_chain WHERE id=$1',[$chain]);
        $GLOBALS['SYNTH_REQUEST_EVENT']=['json'=>$child];
        require_once dirname(__DIR__,2).'/managers/Conversation/Rechat/synth_rechat_prepare.php';
        $prepared=synth_rechat_prepare_continuation($this->database,$child);
        $this->assertSame(synth_protocol_canonical_json($npc['identity']),synth_protocol_canonical_json($prepared['selection']['identity']));
        $chain=pg_fetch_assoc($this->query('SELECT budget,used_rounds FROM public.core_rechat_chain'));
        $this->assertSame(['budget'=>'4','used_rounds'=>'1'],$chain);
        $this->assertSame($child,$GLOBALS['SYNTH_REQUEST_EVENT']['json']);
    }
    public function testAmbientNpcProfileLoadsExactCapturedSpeakerAndPreservesInputConfiguration(): void {
        [$event]=$this->ambientFixture(true);$request=['bored',1,2,''];
        $this->assertTrue(synth_protocol_bind_trigger_context($this->database,$event,$request));
        $connector=(int)pg_fetch_assoc($this->query('SELECT id FROM public.core_llm_connector ORDER BY id LIMIT 1'))['id'];
        $this->query('UPDATE public.core_profiles SET llm_primary_id=$1 WHERE id=$2',[$connector,$this->profileId]);
        $previous=$GLOBALS;
        try {
            $GLOBALS['active_profile']=md5('The Narrator');$GLOBALS['SYNTH_NAME']='The Narrator';
            $GLOBALS['STTFUNCTION']='preserved-input-stt';
            // The disposable fixture session is not a shared Doctrine session; settings read as unset here.
            \Synth\Managers\ConfigManager\ConfigManager::inject(new class extends \Synth\Managers\ConfigManager\ConfigManager {
                public function __construct() {}
                public function get(string $scope,string $key,?string $default=null): ?string { return $default; }
            });
            $loaded=synth_ambient_npc_load_profile($this->database,$event);
            $this->assertSame($this->actorId,(int)$loaded['character']['actor_identity_id']);
            $this->assertSame($this->profileId,(int)$loaded['profile']['id']);
            $this->assertSame($this->context['target']['display_name'],$GLOBALS['SYNTH_NAME']);
            $this->assertSame('preserved-input-stt',$GLOBALS['STTFUNCTION']);
            $this->assertSame($event,$GLOBALS['SYNTH_REQUEST_EVENT']['json']);
        } finally {
            \Synth\Managers\ConfigManager\ConfigManager::inject(null);
            foreach (array_keys($GLOBALS) as $key) if (!array_key_exists($key,$previous)) unset($GLOBALS[$key]);
            foreach ($previous as $key=>$value) $GLOBALS[$key]=$value;
        }
    }
    public static function ambientEmissionClosedCases(): array {
        return ['not prepared'=>['not prepared'],'player speaker'=>['player speaker'],'narrator speaker'=>['narrator speaker'],
            'listener rebound'=>['listener rebound'],'other owner projection'=>['other owner projection']];
    }
    #[\PHPUnit\Framework\Attributes\DataProvider('ambientEmissionClosedCases')]
    public function testAmbientNpcEmissionCannotSwitchPreparedSpeakerListenerOrOwner(string $case): void {
        [$event,$npc]=$this->ambientFixture();
        if ($case==='listener rebound') {
            $third=$this->secondaryNpc([1],['form_id'=>'0xFF001234','origin_plugin'=>'Fallout4.esm','playthrough_id'=>'relationship-dispatch-save','display_name'=>'Another NPC']);
            $payload=json_decode(pg_fetch_assoc($this->query('SELECT context_payload FROM public.core_runtime_context WHERE snapshot_sequence=1'))['context_payload'],true,flags:JSON_THROW_ON_ERROR);
            $state=$payload['actor_states'][2];$state['actor']=$third['identity'];$payload['actor_states'][]=$state;
            $this->query('UPDATE public.core_runtime_context SET context_payload=$1::jsonb WHERE snapshot_sequence=1',[$this->json($payload)]);
        }
        $request=['bored',1,2,''];$this->assertTrue(synth_protocol_bind_trigger_context($this->database,$event,$request));
        $speaker=$this->context['target'];
        if ($case==='not prepared') unset($GLOBALS['SYNTH_AMBIENT_NPC_EXCHANGE']);
        if ($case==='player speaker') $speaker=$this->context['player'];
        if ($case==='narrator speaker') $speaker=['kind'=>'narrator','id'=>'narrator'];
        if ($case==='listener rebound') $this->query('UPDATE public.core_npc SET profile_id=NULL WHERE id=$1',[$npc['npc_id']]);
        if ($case==='other owner projection') $GLOBALS['SYNTH_AMBIENT_NPC_EXCHANGE']['request_sha256']=str_repeat('f',64);
        $wire=$this->json(['schema'=>'synth.response.line.v2','protocol_version'=>2,'game'=>'fo4','request_id'=>$event['request_id'],
            'turn_id'=>$event['turn_id'],'generation'=>1,'context_sequence'=>1,'runtime_variant'=>'flat',
            'line_id'=>'ambient:dialogue','type'=>'dialogue','payload'=>['speaker'=>$speaker,'text'=>'Synthetic speech.']])."\n";
        try {synth_rechat_record_emitted_route($this->database,$event,$wire,[]);$this->fail('An unproven ambient route was emitted.');}
        catch (LogicException $error) {$this->assertStringStartsWith('ambient_',$error->getMessage());}
        $this->assertSame('0',pg_fetch_assoc($this->query('SELECT count(*) AS n FROM public.core_dialogue_route WHERE request_id=$1',[$event['request_id']]))['n']);
    }
    public static function ambientClosedCases(): array {
        $cases=['one NPC','no profile','dead','sleeping','combat','hostile','talking to player',
            'blocked sight','unknown sight too far','pair too far','position unavailable','feral','unknown race',
            'player combat','audience unavailable','scene unavailable','private mode','cooldown','stale snapshot',
            'forged child','wrong physical target','foreign listener'];
        return array_combine($cases,array_map(static fn($case)=>[$case],$cases));
    }
    #[\PHPUnit\Framework\Attributes\DataProvider('ambientClosedCases')]
    public function testAmbientNpcOriginCannotUseUnsafeOrUnprovenParticipants(string $case): void {
        [$event,$npc]=$this->ambientFixture();
        $payload=json_decode(pg_fetch_assoc($this->query('SELECT context_payload FROM public.core_runtime_context WHERE snapshot_sequence=1'))['context_payload'],true,flags:JSON_THROW_ON_ERROR);
        switch ($case) {
            case 'one NPC':$payload['audience']=[$payload['target']];break;
            case 'no profile':$this->query('UPDATE public.core_npc SET profile_id=NULL WHERE id=$1',[$npc['npc_id']]);break;
            case 'dead':$payload['actor_states'][2]['alive']=false;break;
            case 'sleeping':$payload['actor_states'][2]['posture']='sleeping';break;
            case 'combat':$payload['actor_states'][2]['in_combat']=true;break;
            case 'hostile':$payload['actor_states'][2]['hostile_to_player']=true;break;
            case 'talking to player':$payload['actor_states'][2]['talking_to_player']=true;break;
            case 'blocked sight':$payload['actor_states'][2]['line_of_sight']='blocked';break;
            case 'unknown sight too far':$payload['actor_states'][2]['distance']=785;break;
            case 'pair too far':$payload['actor_states'][2]['position']['x']=1000;break;
            case 'position unavailable':unset($payload['actor_states'][2]['position']);break;
            case 'feral':$payload['actor_states'][2]['race']='FeralGhoulRace';break;
            case 'unknown race':$payload['actor_states'][2]['race']='UnknownRace';break;
            case 'player combat':$payload['actor_states'][0]['in_combat']=true;break;
            case 'audience unavailable':$payload['audience_observation']='unavailable';break;
            case 'scene unavailable':unset($payload['world']['scene']);break;
            case 'private mode':$this->query("INSERT INTO public.core_config_setting (scope, config_key, config_value) VALUES ('conf', 'synth_mode','WHISPER') ON CONFLICT (scope, config_key) DO UPDATE SET config_value='WHISPER'");break;
            case 'wrong physical target':$payload['target']['form_id']='0x00001234';break;
            case 'foreign listener':$payload['audience'][1]['playthrough_id']='another-save';break;
            case 'cooldown':
                $prior=$event;$prior['request_id']='earlier-ambient';$this->request($prior);
                $this->query("UPDATE public.core_request_execution SET claimed_at=(SELECT claimed_at FROM public.core_request_execution WHERE request_id=$1)-INTERVAL '20 seconds' WHERE request_id=$2",[$event['request_id'],$prior['request_id']]);break;
            case 'stale snapshot':$this->query("UPDATE public.core_runtime_context SET received_at=received_at-INTERVAL '11 seconds' WHERE snapshot_sequence=1");break;
            case 'forged child':$this->query("UPDATE public.core_protocol_event SET canonical_event=jsonb_set(canonical_event,'{client_version}','\"forged\"') WHERE request_id=$1",[$event['request_id']]);break;
        }
        $this->query('UPDATE public.core_runtime_context SET context_payload=$1::jsonb WHERE snapshot_sequence=1',[$this->json($payload)]);
        $request=['bored',1,2,'unchanged'];$before=$request;$stop=null;$failure=null;$admitted=null;
        try {$admitted=synth_protocol_bind_trigger_context($this->database,$event,$request,$stop);}
        catch (LogicException $error) {$failure=$error;}
        $this->assertNotTrue($admitted,$case);$this->assertSame($before,$request);
        $this->assertNull(synth_ambient_npc_projection($event));$this->assertSame($event,$GLOBALS['SYNTH_REQUEST_EVENT']['json']);
        foreach (['core_rechat_chain','core_rechat_continuation','core_rechat_selection'] as $table)
            $this->assertSame('0',pg_fetch_assoc($this->query('SELECT count(*) AS n FROM public.'.$table))['n']);
    }
    public function testRandomRechatUsesOnlyViableModesWhileExplicitTightRemainsClosed(): void {
        [$event]=$this->ambientFixture();
        $candidates=$this->database->withNativeRequestLock(fn($connection)=>synth_rechat_load_candidates($connection,$this->database,$event));
        $proof=['speaker'=>$this->context['target'],'listener_state'=>'addressed','listener'=>$this->context['player']];
        $this->assertNull(synth_rechat_initial_candidate_plan($candidates,$proof,'tight')['candidate']);
        for ($attempt=0;$attempt<30;++$attempt) {
            $plan=synth_rechat_initial_candidate_plan($candidates,$proof,'random');
            $this->assertContains($plan['mode'],['conversational','group']);$this->assertNotNull($plan['candidate']);
        }
        $single=[$candidates[0]];
        $this->assertSame('no_candidate',synth_rechat_initial_candidate_plan($single,$proof,'random')['terminal_reason']);
        $single[0]['state']['alive']=false;
        $this->assertSame('ineligible',synth_rechat_initial_candidate_plan($single,$proof,'random')['terminal_reason']);
    }
    public static function closedSelections(): array {
        $cases=[];
        foreach ([false,true] as $pair) foreach (['terminal'=>['terminal',true],'narrator'=>['narrator',true],'unprepared NPC'=>['npc',false]] as $label=>$args)
            $cases[($pair ? 'pair ' : 'player ').$label]=[...$args,$pair];
        return $cases;
    }
    #[\PHPUnit\Framework\Attributes\DataProvider('closedSelections')]
    public function testClosedContinuationCannotMaskCompletedNpcOrigin(string $role,bool $prepared,bool $pair): void {
        [$child]=$this->continuation($role,$prepared);
        $origin=synth_relationship_reserve_dispatch($this->database,$pair);
        $this->assertNotNull($origin);
        $this->assertSame($this->parent['request_id'],$origin['request_id'],'Terminal/non-NPC continuations cannot own automatic relationship learning');
        $this->assertNotSame($child['request_id'],$origin['request_id']);
    }
    #[\PHPUnit\Framework\Attributes\DataProvider('closedSelections')]
    public function testClosedContinuationCannotInventMissingCompletedOrigin(string $role,bool $prepared,bool $pair): void {
        $this->continuation($role,$prepared);
        $this->query("UPDATE public.core_request_execution SET state='cancelled' WHERE request_id='relationship-parent'");
        $this->assertNull(synth_relationship_reserve_dispatch($this->database,$pair));
    }
    public function testPreparedNpcRemainsOriginForBothIndependentLanes(): void {
        [$child]=$this->continuation('npc');
        foreach ([false,true] as $pair) {
            $origin=synth_relationship_reserve_dispatch($this->database,$pair);
            $this->assertSame($child['request_id'],$origin['request_id']);
            $this->assertNull(synth_relationship_reserve_dispatch($this->database,$pair),'Each lane retains its bounded cooldown');
        }
    }
    public function testStoppedNpcChainCannotMaskCompletedOrigin(): void {
        [$npc,$chain]=$this->continuation('npc');$this->response($npc);
        $this->continuation('terminal',true,$npc,$chain);
        foreach ([false,true] as $pair) $this->assertSame($this->parent['request_id'],synth_relationship_reserve_dispatch($this->database,$pair)['request_id']);
    }
    public function testTerminalContinuationAllowsOneUnchangedEvaluationWithoutScoreInflation(): void {
        $this->continuation('terminal');$calls=0;
        $result=synth_relationship_dispatch($this->database,function(array $input) use (&$calls): string {
            ++$calls;$this->assertTrue($this->database->isTransactionIdle());
            $this->assertSame($this->parent['request_id'],$input['owner']['request_id']);
            return '{"changes":{}}';
        },true);
        $this->assertNotNull($result);$this->assertSame(1,$calls);
        $this->assertSame('1',pg_fetch_assoc($this->query('SELECT count(*) AS n FROM public.core_relationship_result'))['n']);
        $this->assertSame('0',pg_fetch_assoc($this->query('SELECT count(*) AS n FROM public.core_relationship_revision'))['n']);
        $this->assertSame('ready',pg_fetch_assoc($this->query("SELECT state FROM public.core_worker_job WHERE job_type='relationship'"))['state']);
        $this->query("UPDATE public.core_runtime_session SET relationship_dispatch_after=clock_timestamp()-INTERVAL '1 second'");
        $this->assertNull(synth_relationship_dispatch($this->database,function() use (&$calls): string {++$calls;return '{"changes":{}}';},true));
        $this->assertSame(1,$calls,'An unchanged ready result suppresses duplicate provider work');
        $this->assertSame($this->parent,$GLOBALS['SYNTH_REQUEST_EVENT']['json']);
    }
    public static function giftReceiptKinds(): array {return ['direct'=>[false], 'menu'=>[true], 'rollover before dispatch'=>[true,'before'], 'rollover during provider'=>[true,'during'], 'cancel during provider'=>[true,'cancel'], 'rechat waits for gift publication'=>[true,'profile_lock'],
        'unheard thank-you'=>[false,'none',true], 'unheard menu rollover'=>[true,'before',true], 'unheard cancellation'=>[true,'cancel',true],
        'unaddressed thank-you'=>[false,'none',true,false], 'hearing after appraisal freeze'=>[false,'late_voice',true]];}
    #[\PHPUnit\Framework\Attributes\DataProvider('giftReceiptKinds')]
    public function testAcceptedPlayerGiftFreezesRecipientPerspectiveAndEvaluatesOnce(bool $menu,string $rollover='none',bool $receipts=false,bool $addressed=true): void {
        $player=$this->context['player'];$npc=$this->context['target'];
        $item=['form_id'=>'0x00001234','origin_plugin'=>'Fallout4.esm','display_name'=>'Fixture pistol',
            'count'=>2,'form_type'=>43,'value'=>99,'weight'=>3,'equipped'=>false];
        $context=$this->context;$context['actor_states']=[
            ['actor'=>$player,'inventory'=>[$item],'inventory_observation'=>'complete'],
            ['actor'=>$npc,'inventory'=>[],'inventory_observation'=>'complete']];
        $this->query('UPDATE public.core_runtime_context SET context_payload=$1::jsonb WHERE snapshot_sequence=1',[$this->json($context)]);
        $this->query("UPDATE public.core_npc SET npc_static_bio='Synthetic protector of Sanctuary.',personality='Cautious and practical.',goals='Keep my family safe.' WHERE id=$1",[$this->npcId]);
        $parent=$this->parent;$parent['request_id']='gift-input';$parent['payload']=['text'=>'Take my Fixture pistol'];
        $parent['capabilities']=array_merge($parent['capabilities'],['action.give_item_to','action.transfer_inventory',
            'action.inventory_observation','action.take_item_from_player','action.player_item_inventory']);
        if ($menu) {$parent['payload']['text']='I have a gift for you';$parent['capabilities']=array_merge($parent['capabilities'],['action.open_inventory','action.gift_menu_inventory']);}
        if ($receipts) $parent['capabilities'][]='dialogue.delivery_receipts';
        $this->request($parent);
        // The action-result continuation inherits the original gift input's saved policy.
        $policy=['private'=>false,'rounds'=>3,'probability'=>100,'mode'=>'conversational','allow_actions'=>true,
            'random_narration'=>false,'narration_chance'=>0,'narration_cooldown'=>0];
        $this->query("INSERT INTO public.core_dialogue_origin_policy(session_id,request_id,execution_mode,policy,input_text)
            VALUES($1,$2,'STANDARD',$3::jsonb,$4)",
            [$parent['session_id'],$parent['request_id'],$this->json($policy),$parent['payload']['text']]);
        $GLOBALS['SYNTH_REQUEST_EVENT']=['json'=>$parent];
        $action=['schema'=>'synth.action.v1','action_id'=>'gift:one','idempotency_key'=>'gift:key',
            'name'=>'take_item_from_player','capability'=>'action.take_item_from_player','server_code'=>'TakeItemFromPlayer',
            'actor'=>$npc,'target'=>$player,'arguments'=>['item'=>'Fixture pistol','amount'=>1],'deadline_ms'=>30000];
        if ($menu) {$action['name']='open_inventory';$action['capability']='action.open_inventory';$action['server_code']='OpenInventory';$action['arguments']=[];}
        synth_protocol_record_action_intent($this->database,$action);
        require_once dirname(__DIR__,2).'/managers/MessageHandler/Native/response.php';
        $GLOBALS['SYNTH_REQUEST_EVENT']=$parent+['json'=>$parent];
        unset($action['server_code']);
        $action['arguments']=(object)$action['arguments'];
        $parentBody=synth_protocol_encode_response_line('response_start',['server_version'=>'fixture'],'start')
            .synth_protocol_encode_response_line('action',['action'=>$action],'action')
            .synth_protocol_encode_response_line('response_end',['status'=>'complete'],'end');
        $this->query("UPDATE public.core_request_execution SET response_body=decode($1,'hex') WHERE request_id=$2",
            [bin2hex($parentBody),$parent['request_id']]);
        $after=$item;$after['count']=1;
        $receipt=$parent;$receipt['request_id']='gift-result';$receipt['type']='action_result';
        $receipt['payload']=['result'=>['schema'=>'synth.action.transfer-result.v2','action_id'=>'gift:one','idempotency_key'=>'gift:key',
            'status'=>'succeeded','detail'=>'transfer inventory counts verified',
            'inventory'=>['actor'=>$player,'items'=>[$after],'observation'=>'complete'],
            'recipient_inventory'=>['actor'=>$npc,'items'=>[$after],'observation'=>'complete']]];
        $this->request($receipt);$GLOBALS['SYNTH_REQUEST_EVENT']=['json'=>$receipt];
        $this->database->withNativeRequestLock(function() use($receipt) {
            synth_protocol_persist_action_result($this->database,$receipt,$receipt['session_id']);
        });
        $gift=synth_player_gift_for_event($this->database,$receipt);
        $this->assertNotNull($gift);$this->assertSame(1,$menu?$gift['items'][0]['amount']:$gift['amount']);
        $gameRequest=['',0,0,''];synth_protocol_bind_action_result($this->database,$receipt,$gameRequest);
        $bound=json_decode($gameRequest[3],true,flags:JSON_THROW_ON_ERROR);
        $details=json_decode($bound['result'],true,flags:JSON_THROW_ON_ERROR);
        $this->assertSame($gift,$details['verified_gift']);
        $this->response($receipt);
        $replyText='This will help keep my family safe.'.($receipts ? ' UNHEARDGIFT.' : '');
        if ($receipts) {
            require_once dirname(__DIR__,2).'/core/entities/dialogue.php';
            $wire=pg_fetch_assoc($this->query("SELECT encode(response_body,'hex') body FROM public.core_request_execution WHERE request_id='gift-result'"))['body'];
            $marked=[];
            foreach (explode("\n",trim(hex2bin($wire))) as $line) {
                $value=json_decode($line,true);
                if ($value['type']==='dialogue') {$value['payload']['receipt_required']=true;$value['payload']['text']=$replyText;}
                $line=$this->json($value)."\n";$marked[]=$line;
                if ($value['type']==='dialogue') $this->query("UPDATE public.core_dialogue_route SET line_sha256=$1,utterance_id='gift-thank-you'
                    WHERE request_id='gift-result' AND line_id='fixture:dialogue'",[hash('sha256',$line)]);
            }
            $this->query("UPDATE public.core_request_execution SET response_body=decode($1,'hex') WHERE request_id='gift-result'",[bin2hex(implode('',$marked))]);
            $this->query("INSERT INTO public.core_dialogue_utterance(session_id,request_id,line_id,turn_id,generation,context_sequence,
                speaker_identity_id,character_id,text,text_sha256,state,receipt_request_id,receipt_at)
                VALUES($1,'gift-result','fixture:dialogue',$2,1,1,$3,$4,$5,$6,$7,$8,CASE WHEN $7='generated' THEN NULL ELSE NOW() END)",
                [$receipt['session_id'],$receipt['turn_id'],$this->actorId,\Synth\Core\CharacterKey::of($npc),$replyText,hash('sha256',$replyText),
                 $rollover==='late_voice' ? 'generated' : 'interrupted',$rollover==='late_voice' ? null : 'gift-voice-interrupted']);
            if (!$addressed) $this->query("UPDATE public.core_dialogue_route SET listener_state='unavailable',listener=NULL WHERE request_id='gift-result'");
        }
        synth_relationship_begin_response();
        $line=synth_relationship_capture_line($npc['display_name'],$replyText);
        synth_relationship_capture_route($line,$addressed ? 'Player' : 'Unknown recipient',$receipts ? 'gift-thank-you' : 'fixture:dialogue');synth_relationship_finish_response(true);
        $body=pg_fetch_assoc($this->query("SELECT encode(response_body,'hex') AS body FROM public.core_request_execution WHERE request_id='gift-result'"))['body'];
        synth_relationship_store_response($this->database,$receipt,hex2bin($body));
        $row=pg_fetch_assoc($this->query("SELECT response_payload->>'verified_gift_action_id' AS gift
            FROM public.core_relationship_response_input WHERE request_id='gift-result'"));
        $this->assertSame($gift['action_id'],$row['gift']);
        if ($receipts) $this->assertSame([],$this->database->fetchAll(synth_relationship_visible_cte($this->database,$receipt,true,sourceHistoryIds:[])
            ." SELECT history_event_id FROM relationship_response_evidence WHERE request_id='gift-result'"),'a gift fact never makes its unheard speech eligible');
        $this->assertSame('0',pg_fetch_assoc($this->query("SELECT count(*) AS n FROM public.core_relationship_evaluation
            WHERE request_id='gift-result'"))['n'],'Reply completion leaves appraisal preparation to the worker.');

        [$child,$chain]=$this->continuation('npc',true,$receipt);
        $this->response($child);
        $this->query("UPDATE public.core_request_execution SET claimed_at=clock_timestamp()+INTERVAL '1 second' WHERE request_id=$1",[$child['request_id']]);
        $origin=synth_relationship_reserve_dispatch($this->database);
        $this->assertSame($child['request_id'],$origin['request_id'],'Rechat remains the ordinary dispatch origin.');
        $this->query("UPDATE public.core_runtime_session SET relationship_dispatch_after=clock_timestamp()-INTERVAL '1 second'");
        $this->query('UPDATE public.core_runtime_session SET capabilities=$1::jsonb',[$this->json($receipt['capabilities'])]);
        if ($rollover!=='none') {
            $init=$receipt;$init['type']='init';$init['request_id']='gift-init';$init['turn_id']='gift-init-turn';
            $init['context_sequence']=0;$init['payload']=new stdClass();
            $this->request($init);
        }
        if ($rollover==='before') $this->admitRetainedNextTurn($receipt);
        $calls=0;$frozenSnapshot=null;
        $generate=function(array $frozen) use(&$calls,&$frozenSnapshot,$gift,$receipt,$rollover,$receipts,$npc,$player,$replyText): string {
            ++$calls;
            $frozenSnapshot=$frozen;
            $this->assertTrue($this->database->isTransactionIdle());
            $this->assertSame($receipt['request_id'],$frozen['owner']['request_id']);
            $this->assertEquals($gift,$frozen['received_gift']['fact']);
            $this->assertSame('Keep my family safe.',$frozen['received_gift']['recipient_perspective']['fields']['goals']);
            $this->assertSame('Synthetic protector of Sanctuary.',$frozen['received_gift']['recipient_perspective']['biography']);
            $this->assertSame([],$frozen['response']['input_events'],'The action result is gift evidence, not fabricated player speech.');
            if ($rollover==='during') {
                $previous=$GLOBALS['SYNTH_REQUEST_EVENT'];
                $this->admitRetainedNextTurn($receipt);
                $GLOBALS['SYNTH_REQUEST_EVENT']=$previous;
            } elseif ($rollover==='cancel') {
                $this->cancelRetainedOwner($receipt,false);
            } elseif ($rollover==='late_voice') {
                // Advance this delivery fixture after the factual job is frozen, without mutating its candidate or job.
                $this->database->withNativeRequestLock(function() use($receipt,$npc,$player,$replyText) {
                    $voice=$receipt;$voice['request_id']='gift-voice-late';$voice['type']='speech_receipt';
                    $voice['payload']=['dialogue_request_id'=>$receipt['request_id'],'line_id'=>'fixture:dialogue','character'=>$npc,'outcome'=>'audio_completed'];
                    $this->request($voice);
                    $this->query("UPDATE public.core_dialogue_utterance SET state='spoken',receipt_request_id='gift-voice-late',receipt_at=NOW()
                        WHERE request_id='gift-result' AND state='generated'");
                    $payload=['type'=>'chat','data'=>$npc['display_name'].': '.$replyText.' (talking to '.$player['display_name'].')',
                        'people'=>'|Nora|Piper Wright|','delivery_state'=>'spoken','utterance_id'=>'gift-thank-you','gamets'=>1000,'ts'=>1000,'rowid'=>940001];
                    $this->query("INSERT INTO public.core_history_event(session_id,generation,context_sequence,request_id,playthrough_id,event_payload,eventlog_rowid)
                        VALUES($1,1,1,'gift-result','relationship-dispatch-save',$2::jsonb,940001)",[$receipt['session_id'],$this->json($payload)]);
                });
            }
            $prompt=synth_relationship_evaluation_prompt($frozen);$this->assertStringContainsString('recipient_perspective',$prompt[1]['content']);
            if ($receipts) {
                $this->assertTrue($frozen['gift_only']);$this->assertSame([],$frozen['player_lines']);
                $this->assertSame([],$frozen['response']['entries']);$this->assertArrayNotHasKey('delivery_lines',$frozen['response']);
                $this->assertStringNotContainsString('UNHEARDGIFT',$prompt[1]['content']);
            }
            return '{"changes":{"Player":{"delta":4,"reason":"Useful protection for my family."}}}';
        };
        if ($rollover==='cancel') {
            try {
                synth_relationship_dispatch($this->database,$generate,true);
                $this->fail('Cancellation must revoke the retained gift worker.');
            } catch (SYNTHProtocolCancelled $error) {
                $this->assertSame('request_cancelled',$error->getMessage());
            }
            $this->assertSame(1,$calls);
            $this->assertSame('cancelled',pg_fetch_assoc($this->query("SELECT state FROM public.core_worker_job
                WHERE request_id='gift-result' AND job_type='relationship'"))['state']);
            $this->assertSame('0',pg_fetch_assoc($this->query('SELECT count(*) AS n FROM public.core_relationship_result'))['n']);
            return;
        }
        $this->assertNotNull(synth_relationship_dispatch($this->database,$generate,true));
        $evaluation=(int)pg_fetch_assoc($this->query("SELECT id FROM public.core_relationship_evaluation WHERE request_id='gift-result'"))['id'];
        $job=pg_fetch_assoc($this->query('SELECT id,state FROM public.core_worker_job WHERE relationship_evaluation_id=$1',[$evaluation]));
        $this->assertSame('ready',$job['state']);
        if ($receipts) $this->assertEquals($frozenSnapshot,json_decode(pg_fetch_assoc($this->query(
            'SELECT input_payload FROM public.core_relationship_evaluation WHERE id=$1',[$evaluation]))['input_payload'],true),'later hearing cannot backfill frozen gift speech');
        $saved=pg_fetch_assoc($this->query('SELECT v.affinity FROM public.core_relationship_revision v
            JOIN public.core_relationship_result r ON r.history_event_id=v.result_history_event_id WHERE r.evaluation_id=$1',[$evaluation]));
        $this->assertSame('4',$saved['affinity']);
        $this->assertNull(synth_relationship_run_persisted_job($this->database,(int)$job['id'],$generate));
        $this->assertSame(1,$calls,'A receipt replay cannot multiply gift appreciation.');
        $this->assertSame('reserved',pg_fetch_assoc($this->query('SELECT status FROM public.core_rechat_continuation WHERE chain_id=$1',[$chain]))['status']);
        if ($rollover==='profile_lock') $this->assertGiftRechatProfileSurvivesLockContention($child);
        if ($rollover!=='none') return;
        $duplicate=$receipt;$duplicate['request_id']='gift-result-replayed';$this->request($duplicate);
        $GLOBALS['SYNTH_REQUEST_EVENT']=['json'=>$duplicate];
        $this->database->withNativeRequestLock(function() use($duplicate) {synth_protocol_persist_action_result($this->database,$duplicate,$duplicate['session_id']);});
        $this->response($duplicate);synth_relationship_begin_response();
        $line=synth_relationship_capture_line($npc['display_name'],'Thank you again.');
        synth_relationship_capture_route($line,'Player','fixture:dialogue');synth_relationship_finish_response(true);
        $duplicateBody=pg_fetch_assoc($this->query("SELECT encode(response_body,'hex') AS body FROM public.core_request_execution WHERE request_id='gift-result-replayed'"))['body'];
        synth_relationship_store_response($this->database,$duplicate,hex2bin($duplicateBody));
        $duplicateResponse=(int)pg_fetch_assoc($this->query("SELECT history_event_id FROM public.core_relationship_response_input WHERE request_id='gift-result-replayed'"))['history_event_id'];
        $this->assertNull(synth_relationship_capture_evaluation($this->database,$duplicateResponse,'No duplicate gift reward.',true));
        $this->assertSame('1',pg_fetch_assoc($this->query('SELECT count(*) AS n FROM public.core_relationship_result WHERE evaluation_id=$1',[$evaluation]))['n']);

        $this->query("UPDATE public.core_runtime_context SET history_event_id=(SELECT max(id) FROM public.core_history_event)
            WHERE snapshot_sequence=3");
        $this->assertSame('4',$this->savedRelationship($this->savedSelector())['affinity'] ?? null,
            'Read back the verified post-transfer inventory context before cancellation.');
        $this->cancelRetainedOwner($receipt,$menu);
        $owner=pg_fetch_assoc($this->query("SELECT state,response_body FROM public.core_request_execution WHERE request_id='gift-result'"));
        $this->assertSame('cancelled',$owner['state']);
        $this->assertNull($owner['response_body']);
        $this->assertSame('4',$this->savedRelationship($this->savedSelector())['affinity'] ?? null,
            'A later cancellation clears delivery but preserves an already-published gift appraisal.');
        $this->assertNull($this->savedRelationship($this->savedSelector(2)),'An earlier save cannot see the later gift appraisal.');
        $this->query("UPDATE public.core_action_result SET result=jsonb_set(result,'{inventory,items,0,count}','99')
            WHERE action_id='gift:one'");
        $this->assertNull($this->savedRelationship($this->savedSelector()),'A mismatched inventory receipt cannot restore affinity.');
    }

    private function evaluationJob(): int {
        $response=(int)pg_fetch_assoc($this->query('SELECT history_event_id FROM public.core_relationship_response_input'))['history_event_id'];
        $evaluation=synth_relationship_capture_evaluation($this->database,$response,'Evaluate only synthetic relationship evidence.',true);
        $this->assertNotNull($evaluation);
        $job=synth_relationship_enqueue_evaluation($this->database,$evaluation);
        $this->assertNotNull($job);return $job;
    }
    // Auto Chat's generated player row is one deterministic stage of its owner: the exact row is reused, a conflicting
    // text is refused and a cancelled owner writes nothing. Real sql::insertNativeHistoryOnce under the claim lock.
    public function testAutoChatPlayerHistoryStageIsInsertedOnceReusedExactlyAndRefusesConflict(): void {
        $event=$this->parent;$event['request_id']='relationship-autochat';
        $event['payload']=['text'=>'[grateful] thank her','control'=>['mode'=>'AUTOCHAT','model_slot'=>1]];
        $this->request($event);
        $script=<<<'PHP'
require 'lib/postgresql.class.php';
require_once 'managers/MessageHandler/Native/synth_protocol_state.php';
require_once 'managers/Conversation/Rechat/synth_autochat.php';
$db=new sql();
$GLOBALS['db']=$db;$GLOBALS['SYNTH_PROTOCOL_REQUEST_CLAIMED']=true;
$event=json_decode(stream_get_contents(STDIN),true,flags:JSON_THROW_ON_ERROR);
$GLOBALS['SYNTH_REQUEST_EVENT']=['json'=>$event];
$stage=static function (string $text, string $gamets, int $localts) use ($db,$event): string {
    $data='Nora: '.$text.' (Talking to Piper Wright)';
    $GLOBALS['SYNTH_AUTOCHAT']=['text'=>$text,'target'=>[],'player'=>'Nora','utterance_id'=>synth_autochat_utterance_id($event),
        'published'=>false,'data'=>$data];
    try {
        synth_autochat_record_history($db,['type'=>'inputtext','data'=>$data,'sess'=>'web',
            'localts'=>$localts,'ts'=>1000,'gamets'=>$gamets,'people'=>'|Nora|Piper Wright|','location'=>'','party'=>'']);
        return 'stored';
    } catch (SYNTHProtocolCancelled) { return 'cancelled'; }
    catch (LogicException $error) { return $error->getMessage(); }
};
$results=[];
// "text@gamets"; processing time differs on every re-entry and is never compared.
foreach (explode(',',$argv[1] ?? '') as $i=>$item) { [$text,$gamets]=explode('@',$item)+[1=>'1000']; $results[]=$stage($text,$gamets,1000+$i); }
echo json_encode(['results'=>$results,'idle'=>$db->isTransactionIdle()],JSON_THROW_ON_ERROR);
PHP;
        $run=function (string $texts) use ($script,$event): array {
            $environment=synthTestDatabaseEnvironment(['SYNTH_DB_NAME'=>'testdb']);unset($environment['PHPUNIT_TEST']);
            $process=proc_open([PHP_BINARY,'-r',$script,'--',$texts],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,dirname(__DIR__,2),$environment);
            $this->assertIsResource($process);
            fwrite($pipes[0],$this->json($event));fclose($pipes[0]);
            $output=stream_get_contents($pipes[1]);$diagnostic=stream_get_contents($pipes[2]);
            fclose($pipes[1]);fclose($pipes[2]);proc_close($process);
            return json_decode($output,true,flags:JSON_THROW_ON_ERROR)+['diagnostic'=>$diagnostic];
        };
        $rows=fn(): array => pg_fetch_all($this->query("SELECT e.data,e.utterance_id,e.delivery_state,h.event_payload->>'delivery_state' AS payload_state
            FROM public.core_context_event e JOIN public.core_history_event h ON h.eventlog_rowid=e.rowid WHERE h.request_id='relationship-autochat'")) ?: [];
        // Same logical stage re-entered (new processing time) is reused; other text or game time is a conflict.
        $first=$run('Thanks for the help.,Thanks for the help.,Something else.,Thanks for the help.@2000');
        $this->assertSame(['stored','stored','native_history_stage_conflict','native_history_stage_conflict'],$first['results'],$first['diagnostic']);
        $this->assertTrue($first['idle']);
        $this->assertCount(1,$rows());
        $this->assertSame('Nora: Thanks for the help. (Talking to Piper Wright)',$rows()[0]['data']);
        $this->assertStringStartsWith('autochat.',$rows()[0]['utterance_id']);
        // Accepted generated input, set explicitly before any wire output; never spoken or emitted.
        $this->assertSame(['received','received'],[$rows()[0]['delivery_state'],$rows()[0]['payload_state']]);
        // A history payload that disagrees with its eventlog row, or a stage row of another generation, is never reused.
        $this->query("UPDATE public.core_history_event SET event_payload=event_payload||'{\"data\":\"Nora: Other.\"}'::jsonb WHERE request_id='relationship-autochat'");
        $this->assertSame(['native_history_stage_conflict'],$run('Thanks for the help.')['results']);
        $this->query("UPDATE public.core_history_event h SET event_payload=to_jsonb(e) FROM public.core_context_event e WHERE h.eventlog_rowid=e.rowid AND h.request_id='relationship-autochat'");
        $this->assertSame(['stored'],$run('Thanks for the help.')['results']);
        $this->query("UPDATE public.core_context_event SET synth_generation=synth_generation+1 WHERE synth_request_id='relationship-autochat'");
        $this->assertSame(['native_history_stage_conflict'],$run('Thanks for the help.')['results']);
        $this->query("UPDATE public.core_context_event SET synth_generation=synth_generation-1 WHERE synth_request_id='relationship-autochat'");
        // The root stage is written with no scene and no hearer projection; a row claiming either is not this stage.
        $this->query("UPDATE public.core_history_event SET scene_context_sequence=context_sequence WHERE request_id='relationship-autochat'");
        $this->assertSame(['native_history_stage_conflict'],$run('Thanks for the help.')['results']);
        $this->query("UPDATE public.core_history_event SET scene_context_sequence=NULL WHERE request_id='relationship-autochat'");
        $this->query("UPDATE public.core_history_event SET event_payload=event_payload||'{\"synth_dialogue_hearer_ids\":[]}'::jsonb WHERE request_id='relationship-autochat'");
        $this->assertSame(['native_history_stage_conflict'],$run('Thanks for the help.')['results']);
        $this->query("UPDATE public.core_history_event SET event_payload=event_payload-'synth_dialogue_hearer_ids' WHERE request_id='relationship-autochat'");
        $this->assertSame(['stored'],$run('Thanks for the help.')['results']);
        $this->assertCount(1,$rows());
        // A second row under the same stage key is never reconciled by picking one.
        $this->query("INSERT INTO public.core_context_event(type,data,sess,localts,ts,gamets,people,location,party,utterance_id,synth_session_id,
                synth_generation,synth_context_sequence,synth_request_id) SELECT type,data,sess,localts,ts,gamets,people,location,party,
                utterance_id,synth_session_id,synth_generation,synth_context_sequence,synth_request_id FROM public.core_context_event WHERE synth_request_id='relationship-autochat'");
        $this->query("INSERT INTO public.core_history_event(session_id,generation,context_sequence,request_id,playthrough_id,eventlog_rowid,event_payload)
            SELECT synth_session_id,synth_generation,synth_context_sequence,synth_request_id,'relationship-dispatch-save',max(rowid),'{}'::jsonb
            FROM public.core_context_event WHERE synth_request_id='relationship-autochat' GROUP BY 1,2,3,4");
        $this->assertSame(['native_history_stage_conflict'],$run('Thanks for the help.')['results']);
        $this->query("UPDATE public.core_runtime_session SET active_turn_sequence=2 WHERE session_id='relationship-dispatch-session'");
        $this->assertSame(['cancelled'],$run('Thanks for the help.')['results']);
        $this->assertCount(2,$rows());
    }
    // A continuation of an Auto Chat root recalls the root's one generated line from its completed body and recorded
    // route through the real locked history reader, never the frozen raw intent. Any unproven route, hash, speaker,
    // listener, utterance, body or mode fails closed, and the restored proof reads the same history again.
    public function testAutoChatRootContinuationHistoryUsesOnlyTheProvenGeneratedLineOnce(): void {
        require_once dirname(__DIR__,2).'/managers/Conversation/Rechat/synth_autochat.php';
        require_once dirname(__DIR__,2).'/managers/Conversation/Rechat/synth_rechat_history.php';
        $root=$this->parent;$root['request_id']='relationship-autochat-root';
        $root['payload']=['text'=>'[grateful] thank her','control'=>['mode'=>'AUTOCHAT','model_slot'=>1]];
        $generated='Thanks for pulling me out of there.';
        $this->request($root);
        $this->response($root,null,null,$generated);
        // Root admission freezes Auto Chat with the raw intent before any chain exists.
        $this->query("INSERT INTO public.core_dialogue_origin_policy(session_id,request_id,execution_mode,policy,input_text)
            VALUES($1,$2,'AUTOCHAT','{}'::jsonb,$3)",[$root['session_id'],$root['request_id'],$root['payload']['text']]);
        [$child]=$this->continuation('npc',true,$root,null,false);
        $GLOBALS['SYNTH_REQUEST_EVENT']=['json'=>$child];
        $expected=synth_protocol_canonical_json(['truncated'=>false,'messages'=>[
            ['request_id'=>$root['request_id'],'role'=>'player','speaker'=>$this->context['player'],'text'=>$generated],
            ['request_id'=>$root['request_id'],'line_id'=>'fixture:dialogue','role'=>'npc','speaker'=>$this->context['target'],'text'=>'You are welcome.']]]);
        $read=function () use ($child,$expected,$generated,$root): void {
            $history=synth_rechat_history($this->database,$child);
            $this->assertSame($expected,synth_protocol_canonical_json($history));
            // The prompt carries this exact encoding: the generated line once, the raw intent never.
            $prompt=json_encode($history,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
            $this->assertSame(1,substr_count($prompt,$generated));
            $this->assertStringNotContainsString($root['payload']['text'],$prompt);
        };
        $read();
        $hash=pg_fetch_assoc($this->query("SELECT line_sha256 FROM public.core_dialogue_route WHERE request_id=$1 AND line_id='fixture:player'",[$root['request_id']]))['line_sha256'];
        $body=hex2bin(pg_fetch_assoc($this->query("SELECT encode(response_body,'hex') AS body FROM public.core_request_execution WHERE request_id=$1",[$root['request_id']]))['body']);
        $stripped=implode('',preg_grep('/"line_id":"fixture:player"/',preg_split('/(?<=\n)/',$body,-1,PREG_SPLIT_NO_EMPTY),PREG_GREP_INVERT));
        $this->assertNotSame($body,$stripped);
        $route=static fn(string $set): string => "UPDATE public.core_dialogue_route SET $set WHERE request_id='relationship-autochat-root' AND line_id<>'fixture:dialogue'";
        // The continuation's reserved parent hash follows the body, so only the missing generated line can refuse it.
        $completed=static fn(string $bytes): string => "UPDATE public.core_request_execution SET response_body=decode('".bin2hex($bytes)."','hex')
                WHERE request_id='relationship-autochat-root';
            UPDATE public.core_rechat_continuation SET parent_response_sha256='".hash('sha256',$bytes)."' WHERE parent_request_id='relationship-autochat-root'";
        $mode=static fn(string $mode): string => "UPDATE public.core_dialogue_origin_policy SET execution_mode='$mode' WHERE request_id='relationship-autochat-root'";
        $target=pg_escape_literal($this->connection,$this->json($this->context['target']));
        $utterance=synth_autochat_utterance_id($root);
        foreach (['missing route'=>[$route("line_id='fixture:moved'"),$route("line_id='fixture:player'"),'rechat_prepared_parent_unavailable'],
            'line hash'=>[$route("line_sha256=repeat('0',64)"),$route("line_sha256='$hash'"),'rechat_prepared_parent_unavailable'],
            'swapped speaker'=>[$route('speaker=listener,listener=speaker'),$route('speaker=listener,listener=speaker'),'rechat_prepared_parent_unavailable'],
            'foreign listener'=>[$route('listener=speaker'),$route("listener=$target::jsonb"),'rechat_history_autochat_unproven'],
            'foreign utterance'=>[$route("utterance_id='autochat.foreign'"),$route("utterance_id='$utterance'"),'rechat_history_autochat_unproven'],
            'missing utterance'=>[$route('utterance_id=NULL'),$route("utterance_id='$utterance'"),'rechat_history_autochat_unproven'],
            'body without generated line'=>[$completed($stripped),$completed($body),'rechat_history_autochat_unproven'],
            'raw-intent policy'=>[$mode('STANDARD'),$mode('AUTOCHAT'),'rechat_history_autochat_unproven']] as $case=>[$mutate,$restore,$error]) {
            $this->query($mutate);
            try { synth_rechat_history($this->database,$child); $this->fail('Unproven Auto Chat root history accepted: '.$case); }
            catch (LogicException $refused) { $this->assertSame($error,$refused->getMessage(),$case); }
            $this->query($restore);
            $read();
        }
    }

    // Rechat ancestry requires heard lines, and the relationship candidate stays immutable until delivery qualifies it.
    public static function receiptEvaluationModes(): array { return ['inline'=>[false],'dedicated'=>[true]]; }

    #[\PHPUnit\Framework\Attributes\DataProvider('receiptEvaluationModes')]
    public function testReceiptEnrolledLinesReachRechatAncestryOnlyWhenHeard(bool $dedicated): void {
        require_once dirname(__DIR__,2).'/managers/Conversation/Rechat/synth_rechat_history.php';
        require_once dirname(__DIR__,2).'/core/entities/dialogue.php';
        $GLOBALS['RELLLM_CONNECTOR']=$dedicated ? 5 : 0;
        $root=$this->parent;$root['request_id']='relationship-receipt-root';
        $root['capabilities'][]='dialogue.delivery_receipts';
        $this->request($root);
        $speaker=$this->context['target'];
        $wire=fn(string $id,string $type,array $payload): string => $this->json(['schema'=>'synth.response.line.v2','protocol_version'=>2,
            'game'=>'fo4','request_id'=>$root['request_id'],'turn_id'=>$root['turn_id'],'generation'=>1,'context_sequence'=>1,
            'runtime_variant'=>'flat','line_id'=>$id,'type'=>$type,'payload'=>$payload])."\n";
        $lines=[$wire('fixture:start','response_start',['server_version'=>'fixture']),
            'fixture:first'=>$wire('fixture:first','dialogue',['speaker'=>$speaker,'text'=>'First line A.','receipt_required'=>true]),
            'fixture:dialogue'=>$wire('fixture:dialogue','dialogue',['speaker'=>$speaker,'text'=>'Parent line B.','receipt_required'=>true]),
            $wire('fixture:end','response_end',['status'=>'complete'])];
        $body=implode('',$lines);
        $this->query("UPDATE public.core_request_execution SET response_body=decode($1,'hex') WHERE request_id=$2",[bin2hex($body),$root['request_id']]);
        foreach (['fixture:first','fixture:dialogue'] as $id) {
            $this->query("INSERT INTO public.core_dialogue_route(session_id,request_id,line_id,line_sha256,generation,context_sequence,speaker,listener_state,listener,utterance_id)
                VALUES($1,$2,$3,$4,1,1,$5::jsonb,'addressed',$6::jsonb,$7)",[$root['session_id'],$root['request_id'],$id,hash('sha256',$lines[$id]),
                    $this->json($speaker),$this->json($this->context['player']),'utt.'.str_replace(':','-',$id)]);
            $text=json_decode($lines[$id],true)['payload']['text'];
            $this->query("INSERT INTO public.core_dialogue_utterance(session_id,request_id,line_id,turn_id,generation,context_sequence,
                    speaker_identity_id,character_id,text,text_sha256) VALUES($1,$2,$3,$4,1,1,$5,$6,$7,$8)",
                [$root['session_id'],$root['request_id'],$id,$root['turn_id'],$this->actorId,\Synth\Core\CharacterKey::of($speaker),$text,hash('sha256',$text)]);
        }
        // A frozen candidate preserves the original entries, without admitting unheard speech as evidence.
        $input=['type'=>'inputtext','data'=>'Nora: Thank you for helping me.','people'=>'|Nora|Piper Wright|',
            'delivery_state'=>'received','gamets'=>1000,'localts'=>1000,'ts'=>1000,'rowid'=>910002];
        $this->query("INSERT INTO public.core_history_event(session_id,generation,context_sequence,request_id,playthrough_id,eventlog_rowid,event_payload)
            VALUES($1,1,1,$2,'relationship-dispatch-save',910002,$3::jsonb)",[$root['session_id'],$root['request_id'],$this->json($input)]);
        $GLOBALS['SYNTH_REQUEST_EVENT']=['json'=>$root];
        synth_relationship_begin_response();
        foreach (['fixture:first'=>'First line A.','fixture:dialogue'=>'Parent line B.'] as $id=>$text)
            synth_relationship_capture_route(synth_relationship_capture_line($speaker['display_name'],
                $text.(!$dedicated && $id==='fixture:first' ? ' #REL:Player=+5#' : '')),'Player','utt.'.str_replace(':','-',$id));
        synth_relationship_finish_response(true);
        synth_relationship_store_response($this->database,$root,$body);
        $frozen=pg_fetch_assoc($this->query('SELECT history_event_id,response_payload FROM public.core_relationship_response_input WHERE request_id=$1',[$root['request_id']]));
        $this->assertNotFalse($frozen);
        $this->assertCount(2,json_decode($frozen['response_payload'],true)['entries']);
        $this->assertSame(['fixture:first','fixture:dialogue'],json_decode($frozen['response_payload'],true)['delivery_lines']);
        $this->assertCount(1,json_decode($frozen['response_payload'],true)['input_events']);
        $responseId=(int)$frozen['history_event_id'];
        $this->query('UPDATE public.core_runtime_context SET history_event_id=$1 WHERE snapshot_sequence=1',[$responseId]);
        $eligible=fn(bool $current): array => $this->database->fetchAll(synth_relationship_visible_cte($this->database,$root,$current,sourceHistoryIds:[])
            .' SELECT history_event_id FROM relationship_response_evidence WHERE history_event_id='.$responseId);
        $this->assertSame([],$eligible(true));

        [$child,$chainId]=$this->continuation('npc',true,$root,null,false);
        $GLOBALS['SYNTH_REQUEST_EVENT']=['json'=>$child];
        $npc=fn(): array => array_values(array_column(array_filter(synth_rechat_history($this->database,$child)['messages'],
            static fn(array $message): bool => $message['role']==='npc'),'text'));
        $state=function(string $id,string $value) use($root,$speaker,$lines): void {
            $receiptId='receipt:'.$id.':'.$value;
            if (in_array($value,['spoken','presented'],true)) {
                $receipt=$root;$receipt['request_id']=$receiptId;$receipt['type']='speech_receipt';
                $receipt['payload']=['dialogue_request_id'=>$root['request_id'],'line_id'=>$id,'character'=>$speaker,
                    'outcome'=>$value==='spoken' ? 'audio_completed' : 'text_presented'];
                if (!pg_fetch_assoc($this->query('SELECT 1 FROM public.core_protocol_event WHERE request_id=$1',[$receiptId]))) {
                    $this->request($receipt);
                    $recordId=920000+($id==='fixture:first' ? 0 : 10)+($value==='spoken' ? 1 : 2);
                    $payload=['type'=>'chat','data'=>$speaker['display_name'].': '.json_decode($lines[$id],true)['payload']['text'].' (talking to Nora)',
                        'people'=>'|Nora|Piper Wright|','delivery_state'=>$value,'utterance_id'=>'utt.'.str_replace(':','-',$id),'gamets'=>1000,'ts'=>1000,'rowid'=>$recordId];
                    $this->query("INSERT INTO public.core_history_event(session_id,generation,context_sequence,request_id,playthrough_id,event_payload,eventlog_rowid)
                        VALUES($1,1,1,$2,'relationship-dispatch-save',$3::jsonb,$4)",[$root['session_id'],$root['request_id'],$this->json($payload),$recordId]);
                }
            }
            $this->query("UPDATE public.core_dialogue_utterance SET state=$1,receipt_request_id=CASE WHEN $1='generated' THEN NULL ELSE $4 END,
                receipt_at=CASE WHEN $1='generated' THEN NULL ELSE NOW() END WHERE request_id=$2 AND line_id=$3",[$value,$root['request_id'],$id,$receiptId]);
        };
        try { $npc(); $this->fail('a pending parent entered rechat history'); }
        catch (LogicException $refused) { $this->assertSame('rechat_history_parent_mismatch',$refused->getMessage()); }
        try { synth_rechat_reserve_continuation($this->database,$child,[]); $this->fail('a pending parent reserved a continuation'); }
        catch (LogicException $refused) { $this->assertSame('rechat_parent_not_heard',$refused->getMessage()); }
        $state('fixture:dialogue','spoken');
        $this->assertSame(['Parent line B.'],$npc(),'an unheard sibling stays out once the parent line is heard');
        $this->assertSame([],$eligible(true),'one heard sibling cannot admit the whole response');
        $state('fixture:first','interrupted');
        $this->assertSame(['Parent line B.'],$npc(),'an interrupted sibling never appears');
        $state('fixture:first','spoken');$state('fixture:dialogue','presented');
        $this->assertSame(['First line A.','Parent line B.'],$npc(),'heard (spoken or presented) lines each appear once');
        $this->assertCount(1,$eligible(true));
        $this->assertSame([],$eligible(false),'a saved cutoff containing the candidate cannot acquire later heard dependencies');
        foreach (['interrupted','failed'] as $terminal) {
            $state('fixture:dialogue',$terminal);
            try { $npc(); $this->fail("a child of a $terminal parent line read ancestry or fell back to a heard sibling"); }
            catch (LogicException $refused) { $this->assertSame('rechat_history_parent_mismatch',$refused->getMessage()); }
            $this->assertSame([],$eligible(true));
        }
        $state('fixture:dialogue','spoken');
        $this->assertSame($frozen['response_payload'],pg_fetch_assoc($this->query('SELECT response_payload FROM public.core_relationship_response_input WHERE history_event_id=$1',[$responseId]))['response_payload']);
        $GLOBALS['SYNTH_REQUEST_EVENT']=['json'=>$root];
        if ($dedicated) {
            $evaluation=synth_relationship_capture_evaluation($this->database,$responseId,'Synthetic delivered appraisal.',true);
            $this->assertNotNull($evaluation);
            $this->assertSame($evaluation,synth_relationship_capture_evaluation($this->database,$responseId,'Synthetic delivered appraisal.',true));
        } else {
            $this->assertNotNull(synth_relationship_dispatch_inline($this->database),'eligible frozen inline directives resume through the verified worker');
            $this->query('UPDATE public.core_runtime_session SET relationship_dispatch_after=NULL');
            $this->assertNull(synth_relationship_dispatch_inline($this->database),'an applied inline response is never reapplied');
        }
        $this->query('UPDATE public.core_runtime_context SET history_event_id=(SELECT max(id) FROM public.core_history_event) WHERE snapshot_sequence=1');
        $this->assertCount(1,$eligible(false));
        $GLOBALS['SYNTH_REQUEST_EVENT']=['json'=>$child];
        // An older (non-prospective) ancestor contributes only heard lines.
        $state('fixture:first','generated');$state('fixture:dialogue','spoken');
        $older=$this->database->withNativeRequestLock(static fn($connection) =>
            synth_rechat_history_response($connection,$child,$root['request_id'],$chainId));
        $this->assertSame(['Parent line B.'],array_values(array_column($older['messages'],'text')));
        $this->query('DELETE FROM public.core_dialogue_utterance WHERE request_id=$1 AND line_id=$2',[$root['request_id'],'fixture:first']);
        try { $npc(); $this->fail('a marked line without its enrolment read as ancestry'); }
        catch (LogicException $refused) { $this->assertSame('rechat_history_receipt_line_unenrolled',$refused->getMessage()); }
    }

    public function testCompletedInputCancellationCannotGenerateOrPublishResult(): void {
        $this->query("UPDATE public.core_request_execution SET error_code='request_cancelled',response_body=NULL WHERE request_id='relationship-parent'");
        $calls=0;
        try {
            synth_relationship_dispatch($this->database,function() use (&$calls): string {++$calls;return '{"changes":{}}';},true);
            $this->fail('A completed but cancelled input cannot authorize late relationship work');
        } catch (SYNTHProtocolCancelled $error) {$this->assertSame('request_cancelled',$error->getMessage());}
        $this->assertSame(0,$calls);
        foreach (['public.core_relationship_result','public.core_relationship_revision','public.core_worker_job'] as $table)
            $this->assertSame('0',pg_fetch_assoc($this->query('SELECT count(*) AS n FROM '.$table))['n']);
        $this->assertSame($this->parent,$GLOBALS['SYNTH_REQUEST_EVENT']['json']);
    }
    public function testExpiredReplacedLeaseCannotPublishOrExtendJobDeadline(): void {
        $job=$this->evaluationJob();$before=pg_fetch_assoc($this->query('SELECT deadline_at FROM public.core_worker_job WHERE id=$1',[$job]));
        $first=synth_relationship_claim_evaluation($this->database,$job);$this->assertNotNull($first);
        $this->query("UPDATE public.core_worker_job SET lease_until=clock_timestamp()-INTERVAL '1 second' WHERE id=$1",[$job]);
        $second=synth_relationship_claim_evaluation($this->database,$job);$this->assertNotNull($second);
        $this->assertNotSame($first['lease_token'],$second['lease_token']);$this->assertSame('2',$second['attempts']);
        try {
            synth_relationship_complete_evaluation($this->database,$job,$first['lease_token'],'{"changes":{"Player":{"delta":50}}}');
            $this->fail('The expired token must not change a replacement attempt');
        } catch (SYNTHProtocolCancelled $error) {$this->assertSame('relationship_lease_lost',$error->getMessage());}
        $this->assertSame('0',pg_fetch_assoc($this->query('SELECT count(*) AS n FROM public.core_relationship_result'))['n']);
        $result=synth_relationship_complete_evaluation($this->database,$job,$second['lease_token'],'{"changes":{}}');
        $this->assertGreaterThan(0,$result);
        $after=pg_fetch_assoc($this->query('SELECT state,attempts,deadline_at FROM public.core_worker_job WHERE id=$1',[$job]));
        $this->assertSame('ready',$after['state']);$this->assertSame('2',$after['attempts']);$this->assertSame($before['deadline_at'],$after['deadline_at']);
        $this->assertSame('0',pg_fetch_assoc($this->query('SELECT count(*) AS n FROM public.core_relationship_revision'))['n']);
        $this->assertSame($result,synth_relationship_complete_evaluation($this->database,$job,$second['lease_token'],'{"changes":{}}'));
        $this->assertNull(synth_relationship_enqueue_evaluation($this->database,(int)pg_fetch_assoc($this->query('SELECT relationship_evaluation_id FROM public.core_worker_job WHERE id=$1',[$job]))['relationship_evaluation_id']));
    }
    public function testExpiredThirdAttemptRetainsTerminalBudget(): void {
        $job=$this->evaluationJob();$before=pg_fetch_assoc($this->query('SELECT deadline_at FROM public.core_worker_job WHERE id=$1',[$job]));
        for ($attempt=1;$attempt<=3;++$attempt) {
            $claimed=synth_relationship_claim_evaluation($this->database,$job);$this->assertNotNull($claimed);
            $this->assertSame((string)$attempt,$claimed['attempts']);
            $this->query("UPDATE public.core_worker_job SET lease_until=clock_timestamp()-INTERVAL '1 second' WHERE id=$1",[$job]);
        }
        $this->assertNull(synth_relationship_claim_evaluation($this->database,$job));
        $after=pg_fetch_assoc($this->query('SELECT state,attempts,deadline_at,last_error FROM public.core_worker_job WHERE id=$1',[$job]));
        $this->assertSame('failed',$after['state']);$this->assertSame('3',$after['attempts']);
        $this->assertSame('lease_expired',$after['last_error']);$this->assertSame($before['deadline_at'],$after['deadline_at']);
        $this->assertSame('0',pg_fetch_assoc($this->query('SELECT count(*) AS n FROM public.core_relationship_result'))['n']);
    }
    public function testPublicationRequiresSavedFrontierAndEarlierSaveExcludesLaterResult(): void {
        $job=$this->evaluationJob();$claimed=synth_relationship_claim_evaluation($this->database,$job);$this->assertNotNull($claimed);
        synth_relationship_complete_evaluation($this->database,$job,$claimed['lease_token'],
            '{"changes":{"Player":{"delta":2,"reason":"Synthetic appreciation"}}}');
        $this->assertSame('unknown',synth_relationship_read($this->database,'Player')['availability'],
            'Publication beyond this saved cutoff must not become visible immediately');
        $frontier=(int)pg_fetch_assoc($this->query('SELECT max(history_event_id) AS id FROM public.core_relationship_revision'))['id'];
        $this->query("UPDATE public.core_runtime_context SET history_event_id=$1 WHERE session_id='relationship-dispatch-session' AND snapshot_sequence=2",[$frontier]);
        $later=$this->parent;$later['request_id']='relationship-later';$later['turn_id']='relationship-later-turn';$later['context_sequence']=2;
        $this->request($later);$this->query("UPDATE public.core_runtime_session SET active_turn_id=$1,active_turn_sequence=2 WHERE session_id='relationship-dispatch-session'",[$later['turn_id']]);
        $GLOBALS['SYNTH_REQUEST_EVENT']=['json'=>$later];
        $visible=synth_relationship_read($this->database,'Player');$this->assertSame('available',$visible['availability']);
        $this->assertSame(2,$visible['relationship']['aff']);$this->assertSame($frontier,$visible['relationship']['revision']);
        $earlier=$this->parent;$earlier['session_id']='relationship-earlier-session';$earlier['request_id']='relationship-earlier';$earlier['turn_id']='relationship-earlier-turn';
        $this->query("INSERT INTO public.core_runtime_session(session_id,playthrough_id,game,runtime_variant,client_version,runtime_version,
                active_generation,capabilities,state,active_turn_id,active_turn_sequence)
            VALUES('relationship-earlier-session','relationship-dispatch-save','fo4','flat','fixture','fixture',1,'[]','active',$1,1)",[$earlier['turn_id']]);
        $context=$this->context;$context['loaded_context']=['session_id'=>$this->parent['session_id'],'generation'=>1,
            'context_sequence'=>1,'playthrough_id'=>'relationship-dispatch-save'];
        $this->query("INSERT INTO public.core_runtime_context(session_id,generation,snapshot_sequence,playthrough_id,player_identity_id,
                target_identity_id,audience_identity_ids,context_payload,history_event_id)
            SELECT 'relationship-earlier-session',1,1,playthrough_id,player_identity_id,target_identity_id,audience_identity_ids,$1::jsonb,history_event_id
            FROM public.core_runtime_context WHERE session_id='relationship-dispatch-session' AND snapshot_sequence=1",[$this->json($context)]);
        $this->request($earlier);$GLOBALS['SYNTH_REQUEST_EVENT']=['json'=>$earlier];
        $this->assertSame('unknown',synth_relationship_read($this->database,'Player')['availability'],
            'A separately restored earlier anchor must exclude the later relationship result');
    }
    private function savedSelector(int $sequence=3,string $lane='flat'): array {
        return ['protocol_version'=>2,'session_id'=>$this->parent['session_id'],'generation'=>1,
            'context_sequence'=>$sequence,'runtime_variant'=>$lane];
    }
    private function assertGiftRechatProfileSurvivesLockContention(array $child): void {
        require_once dirname(__DIR__,2).'/managers/Conversation/Rechat/synth_rechat_profile.php';
        $connector=pg_fetch_assoc($this->query('SELECT id FROM public.core_llm_connector ORDER BY id LIMIT 1'));
        $this->assertNotFalse($connector);
        $this->query('UPDATE public.core_profiles SET llm_primary_id=$1,llm_secondary_id=$1,llm_tertiary_id=$1,llm_quaternary_id=$1
            WHERE id=$2',[$connector['id'],$this->profileId]);
        $this->query('UPDATE public.core_npc SET md5=$1 WHERE id=$2',[md5('Fixture Piper Wright'),$this->npcId]);
        $locker=pg_connect('host=localhost dbname=testdb user=dwemer password=dwemer',PGSQL_CONNECT_FORCE_NEW);
        $this->assertNotFalse($locker);
        $script=<<<'PHP'
require 'lib/postgresql.class.php';
require_once 'managers/Conversation/Rechat/synth_rechat_profile.php';
$db=new sql();
$GLOBALS['db']=$db;
$GLOBALS['SYNTH_PROTOCOL_REQUEST_CLAIMED']=true;
echo "ready\n";
flush();
$event=json_decode(stream_get_contents(STDIN),true,flags:JSON_THROW_ON_ERROR);
$GLOBALS['SYNTH_REQUEST_EVENT']=$event+['json'=>$event];
$profile=synth_rechat_load_profile($db,$event);
echo json_encode(['actor'=>(int)$profile['character']['actor_identity_id'],'profile'=>(int)$profile['profile']['id'],
    'connector'=>(int)$profile['connector']['id'],'idle'=>$db->isTransactionIdle()],JSON_THROW_ON_ERROR);
PHP;
        $environment=synthTestDatabaseEnvironment(['SYNTH_DB_NAME'=>'testdb']);
        unset($environment['PHPUNIT_TEST']);
        $process=proc_open([PHP_BINARY,'-r',$script],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],
            $pipes,dirname(__DIR__,2),$environment);
        $this->assertIsResource($process);
        try {
            stream_set_timeout($pipes[1],10);
            $this->assertSame("ready\n",fgets($pipes[1]));
            $lockPid=pg_get_pid($locker);
            $session=pg_escape_literal($locker,$child['session_id']);
            $this->assertTrue(pg_send_query($locker,"BEGIN; SELECT pg_advisory_xact_lock(hashtext($session)); SELECT pg_sleep(2.8); COMMIT;"));
            $held=false;
            for ($attempt=0;$attempt<100;++$attempt) {
                $held=pg_fetch_assoc($this->query("SELECT 1 FROM pg_locks WHERE locktype='advisory' AND pid=$1 AND granted",[$lockPid]))!==false;
                if ($held) break;
                usleep(10000);
            }
            $this->assertTrue($held);
            $start=hrtime(true);
            fwrite($pipes[0],$this->json($child));
            fclose($pipes[0]);
            $output=stream_get_contents($pipes[1]);
            $diagnostic=stream_get_contents($pipes[2]);
            $this->assertGreaterThan(1.9,(hrtime(true)-$start)/1e9,'The first lock attempt must time out in the fixture.');
            $this->assertSame(['actor'=>$this->actorId,'profile'=>$this->profileId,'connector'=>(int)$connector['id'],'idle'=>true],
                json_decode($output,true),$diagnostic);
        } finally {
            pg_close($locker);
            foreach ($pipes as $pipe) if (is_resource($pipe)) fclose($pipe);
            proc_terminate($process);
            proc_close($process);
        }
    }

    private function savedRelationship(array $selector,?int $reader=null): ?array {
        return $this->database->fetchOne(synth_relationship_visible_cte($this->database,$selector,false,$reader ?? $this->actorId)
            .'SELECT history_event_id,affinity,prior_history_event_id,result_history_event_id FROM native_relationships'
            .' WHERE actor_identity_id='.($reader ?? $this->actorId).' AND subject_identity_id='.$this->playerId
            .' ORDER BY history_event_id DESC LIMIT 1');
    }
    private function completeCapturedOwner(array $owner): void {
        $this->response($owner);
        $body=hex2bin(pg_fetch_assoc($this->query('SELECT encode(response_body,\'hex\') AS body FROM public.core_request_execution WHERE request_id=$1',[$owner['request_id']]))['body']);
        $this->query("UPDATE public.core_request_execution SET state='claimed',completed_at=NULL WHERE request_id=$1",[$owner['request_id']]);
        $GLOBALS['SYNTH_REQUEST_EVENT']=['json'=>$owner,'request_id'=>$owner['request_id'],'runtime_variant'=>$owner['runtime_variant']];
        synth_protocol_complete_request($this->database,'complete','application/x-ndjson',$body);
        $this->captureOwnedSpeech($owner,$this->context['target'],'Player');
    }
    private function publishedRetainedFixture(string $type='input_text'): array {
        // The dispatcher consumes the oldest eligible receipt, independently of its current owner.
        // Settle the setup exchange so this regression can only evaluate the fresh receipt.
        $baselineCalls=0;$baseline=synth_relationship_dispatch($this->database,function() use(&$baselineCalls): string {
            ++$baselineCalls;return '{"changes":{}}';
        },true);
        $this->assertNotNull($baseline);$this->assertSame(1,$baselineCalls);
        $owner=$this->parent;$owner['request_id']='retained-origin';$owner['turn_id']='retained-turn';$owner['context_sequence']=2;
        $owner['type']=$type;$owner['payload']=['text'=>'I appreciate the help.'];
        if ($type==='input_audio') $owner['payload']=['media'=>['schema'=>'synth.media.v1','media_id'=>'media/'.str_repeat('b',64),
            'content_type'=>'audio/wav','sha256'=>str_repeat('b',64),'size'=>44]];
        if ($type==='activate') $owner['payload']=['actor'=>$this->context['target'],'source'=>'manual'];
        $this->request($owner);$this->query("UPDATE public.core_runtime_session SET active_turn_id=$1,active_turn_sequence=2",[$owner['turn_id']]);
        if (in_array($type,['input_text','input_audio'],true)) {
            $input=['type'=>$type==='input_audio' ? 'inputtext_s' : 'inputtext','data'=>'Nora: I appreciate the help.',
                'people'=>'|Nora|Piper Wright|','delivery_state'=>'received','gamets'=>1000,'localts'=>1000,'ts'=>1000,'rowid'=>910003];
            $this->query("INSERT INTO public.core_history_event
                (session_id,generation,context_sequence,request_id,playthrough_id,eventlog_rowid,event_payload)
                VALUES('relationship-dispatch-session',1,2,$1,'relationship-dispatch-save',910003,$2::jsonb)",[$owner['request_id'],$this->json($input)]);
        }
        $this->query("UPDATE public.core_runtime_context SET history_event_id=(SELECT max(id) FROM public.core_history_event)
            WHERE session_id='relationship-dispatch-session' AND snapshot_sequence=2");
        $this->completeCapturedOwner($owner);
        $freshResponse=pg_fetch_assoc($this->query('SELECT history_event_id FROM public.core_relationship_response_input WHERE request_id=$1',[$owner['request_id']]));
        $this->assertNotFalse($freshResponse);
        $this->query("UPDATE public.core_runtime_session SET relationship_dispatch_after=clock_timestamp()-INTERVAL '1 second'");$calls=0;
        $result=synth_relationship_dispatch($this->database,function(array $input) use(&$calls,$owner,$freshResponse): string {
            ++$calls;$this->assertTrue($this->database->isTransactionIdle());
            $this->assertSame(synth_protocol_canonical_json($owner),synth_protocol_canonical_json($input['owner']));
            $this->assertSame(synth_protocol_canonical_json($owner),synth_protocol_canonical_json($input['response']['request']));
            $this->assertSame((int)$freshResponse['history_event_id'],$input['response_id']);
            return '{"changes":{"Player":{"delta":2,"reason":"Synthetic appreciation"}}}';
        },true);
        $this->assertNotNull($result);$this->assertSame(1,$calls);
        $row=pg_fetch_assoc($this->query('SELECT revision.history_event_id AS revision,result.history_event_id AS result,result.job_id,
                evaluation.id AS evaluation,evaluation.response_history_event_id AS response,owner.completed_at
            FROM public.core_relationship_revision revision JOIN public.core_relationship_result result ON result.history_event_id=revision.result_history_event_id
            JOIN public.core_relationship_evaluation evaluation ON evaluation.id=result.evaluation_id
            JOIN public.core_request_execution owner ON owner.session_id=evaluation.session_id AND owner.request_id=evaluation.request_id
            WHERE evaluation.request_id=$1',[$owner['request_id']]));
        $this->assertNotFalse($row);$this->assertNotNull($row['completed_at']);
        $this->assertSame($freshResponse['history_event_id'],$row['response']);
        $this->query("UPDATE public.core_runtime_context SET history_event_id=$1 WHERE session_id='relationship-dispatch-session' AND snapshot_sequence=3",[$row['revision']]);
        $this->assertSame('2',$this->savedRelationship($this->savedSelector())['affinity']);
        return ['owner'=>$owner,'row'=>$row];
    }
    private function cancelRetainedOwner(array $owner,bool $anchored): void {
        $caps=$owner['capabilities'];if ($anchored) $caps[]='dialogue.turn_cancel';
        $this->query('UPDATE public.core_runtime_session SET capabilities=$1::jsonb',[$this->json($caps)]);
        $init=$owner;$init['type']='init';$init['request_id']='retention-init';$init['turn_id']='retention-init-turn';
        $init['context_sequence']=0;$init['capabilities']=$caps;$init['payload']=new stdClass();$this->request($init);
        $request=$owner['request_id'];
        if ($anchored) {
            $context=$owner;$context['type']='context';$context['request_id']='retention-context';$context['context_sequence']=0;
            $context['capabilities']=$caps;
            $context['payload']=json_decode(pg_fetch_assoc($this->query('SELECT context_payload FROM public.core_runtime_context WHERE snapshot_sequence=$1',
                [$owner['context_sequence']]))['context_payload'],true,flags:JSON_THROW_ON_ERROR);
            $this->request($context);$request=$context['request_id'];
        }
        $cancel=$owner;$cancel['type']='cancel';$cancel['request_id']='retention-cancel';$cancel['turn_id']='retention-cancel-turn';
        $cancel['context_sequence']=0;$cancel['capabilities']=$caps;$cancel['payload']=['cancel_request_id'=>$request];
        $this->assertSame('accepted',synth_protocol_claim_request($this->database,$cancel)['status']);
    }
    private function admitRetainedNextTurn(array $owner): array {
        $next=$owner;$next['type']='input_text';$next['request_id']='retention-next';$next['turn_id']='retention-next-turn';
        $next['context_sequence']=3;$next['payload']=['text'=>'What shall we do next?'];
        $next['capabilities']=json_decode(pg_fetch_assoc($this->query('SELECT capabilities FROM public.core_runtime_session'))['capabilities'],true,flags:JSON_THROW_ON_ERROR);
        $this->assertSame('accepted',synth_protocol_claim_request($this->database,$next)['status']);
        $GLOBALS['SYNTH_REQUEST_EVENT']=['json'=>$next];return $next;
    }
    public static function retainedCompletedInputs(): array {
        $cases=[];foreach (['input_text','input_audio'] as $type) foreach ([false,true] as $anchored)
            $cases[$type.' '.($anchored ? 'turn cancellation' : 'request cancellation')]=[$type,$anchored];return $cases;
    }
    #[\PHPUnit\Framework\Attributes\DataProvider('retainedCompletedInputs')]
    public function testCompletedRelationshipSurvivesCancellationAndNewSavedTurn(string $type,bool $anchored): void {
        ['owner'=>$owner,'row'=>$row]=$this->publishedRetainedFixture($type);
        $this->cancelRetainedOwner($owner,$anchored);$this->admitRetainedNextTurn($owner);
        $retired=pg_fetch_assoc($this->query('SELECT state,error_code,response_body,completed_at FROM public.core_request_execution WHERE request_id=$1',[$owner['request_id']]));
        $this->assertSame('complete',$retired['state']);$this->assertNull($retired['response_body']);
        $this->assertSame($anchored ? 'turn_cancelled' : 'request_cancelled',$retired['error_code']);
        $this->assertSame($row['completed_at'],$retired['completed_at']);
        $visible=$this->savedRelationship($this->savedSelector());$this->assertNotNull($visible);
        $this->assertSame('2',$visible['affinity']);$this->assertSame($row['revision'],$visible['history_event_id']);
        $this->assertSame($row['result'],$visible['result_history_event_id']);
        $this->assertSame('2',pg_fetch_assoc($this->query('SELECT count(*) AS n FROM public.core_relationship_result'))['n']);
        $this->assertSame('1',pg_fetch_assoc($this->query('SELECT count(*) AS n FROM public.core_relationship_revision'))['n']);
        $this->assertSame('ready',pg_fetch_assoc($this->query('SELECT state FROM public.core_worker_job WHERE id=$1',[$row['job_id']]))['state']);
        $replay=synth_protocol_claim_request($this->database,$owner);$this->assertSame('replay',$replay['status']);
        $this->assertSame('',$replay['body']);$this->assertSame($retired['error_code'],$replay['error_code']);
        $GLOBALS['SYNTH_REQUEST_EVENT']=['json'=>$owner];
        try {synth_relationship_capture_evaluation($this->database,(int)$row['response'],'No late evaluation.',true);
            $this->fail('A retained historical receipt must not authorize late work');
        } catch (SYNTHProtocolCancelled $error) {$this->assertSame('request_cancelled',$error->getMessage());}
    }
    public function testRetiredResponseCannotUseCurrentResponseFrontierException(): void {
        ['owner'=>$owner,'row'=>$row]=$this->publishedRetainedFixture();$this->cancelRetainedOwner($owner,false);
        $cte=synth_relationship_visible_cte($this->database,$owner,true,$this->actorId);
        $this->assertSame('0',$this->database->fetchOne($cte.'SELECT count(*) AS n FROM relationship_response_evidence WHERE history_event_id='.$row['response'])['n']);
        $this->assertNull($this->savedRelationship($this->savedSelector(2)));
        $this->assertSame('2',$this->savedRelationship($this->savedSelector())['affinity']);
    }
    public static function invalidRetiredCompletions(): array {
        return ['missing completion timestamp'=>["completed_at=NULL"],'missing cancellation'=>["error_code=NULL"],
            'unrelated failure'=>["error_code='relationship_lease_lost'"],
            'non-null mismatched body'=>["response_body=decode('00','hex')"]];
    }
    #[\PHPUnit\Framework\Attributes\DataProvider('invalidRetiredCompletions')]
    public function testRetiredReceiptRequiresRetainedCompletionAndExactCancellation(string $mutation): void {
        ['owner'=>$owner]=$this->publishedRetainedFixture();$this->cancelRetainedOwner($owner,false);
        $this->query('UPDATE public.core_request_execution SET '.$mutation.' WHERE request_id=$1',[$owner['request_id']]);
        $this->assertNull($this->savedRelationship($this->savedSelector()));
    }
    public function testCompletedNonPlayerReceiptCannotUseCancellationRetention(): void {
        ['owner'=>$owner]=$this->publishedRetainedFixture('activate');$this->cancelRetainedOwner($owner,false);
        $this->assertSame('cancelled',pg_fetch_assoc($this->query('SELECT state FROM public.core_request_execution WHERE request_id=$1',[$owner['request_id']]))['state']);
        $this->assertNull($this->savedRelationship($this->savedSelector()));
        $this->query("UPDATE public.core_request_execution SET state='complete' WHERE request_id=$1",[$owner['request_id']]);
        $this->assertNull($this->savedRelationship($this->savedSelector()),'Even a complete non-player receipt cannot use the retired-input branch');
    }
    public function testCancelledCompletedReceiptRemainsPriorOfLaterPlayerUpdate(): void {
        ['owner'=>$owner,'row'=>$row]=$this->publishedRetainedFixture();$this->cancelRetainedOwner($owner,true);
        $next=$this->admitRetainedNextTurn($owner);
        $input=['type'=>'inputtext','data'=>'Nora: Let us continue.','people'=>'|Nora|Piper Wright|',
            'delivery_state'=>'received','gamets'=>1000,'localts'=>1000,'ts'=>1000,'rowid'=>910004];
        // The processed input belongs to the already admitted, unchanged canonical text.
        $input['data']='Nora: '.$next['payload']['text'];
        $this->query("INSERT INTO public.core_history_event(session_id,generation,context_sequence,request_id,playthrough_id,eventlog_rowid,event_payload)
            VALUES('relationship-dispatch-session',1,3,$1,'relationship-dispatch-save',910004,$2::jsonb)",[$next['request_id'],$this->json($input)]);
        $this->completeCapturedOwner($next);$this->query("UPDATE public.core_runtime_session SET relationship_dispatch_after=clock_timestamp()-INTERVAL '1 second'");
        $calls=0;$result=synth_relationship_dispatch($this->database,function(array $evaluation) use(&$calls,$row): string {
            ++$calls;$this->assertSame((int)$row['revision'],$evaluation['subjects'][0]['relationship']['revision']);
            $this->assertSame(2,$evaluation['subjects'][0]['relationship']['aff']);
            return '{"changes":{"Player":{"delta":3,"reason":"Synthetic continuing trust"}}}';
        },true);
        $this->assertNotNull($result);$this->assertSame(1,$calls);
        $latest=pg_fetch_assoc($this->query('SELECT history_event_id,prior_history_event_id,affinity FROM public.core_relationship_revision ORDER BY history_event_id DESC LIMIT 1'));
        $this->assertSame($row['revision'],$latest['prior_history_event_id']);$this->assertSame('5',$latest['affinity']);
        $context=$this->context;$context['snapshot_sequence']=4;
        $this->query("INSERT INTO public.core_runtime_context(session_id,generation,snapshot_sequence,playthrough_id,player_identity_id,target_identity_id,audience_identity_ids,context_payload,history_event_id)
            VALUES('relationship-dispatch-session',1,4,'relationship-dispatch-save',$1,$2,$3::jsonb,$4::jsonb,$5)",
            [$this->playerId,$this->actorId,$this->json([$this->actorId]),$this->json($context),$latest['history_event_id']]);
        $this->assertSame('5',$this->savedRelationship($this->savedSelector(4))['affinity']);
        $this->assertSame('3',pg_fetch_assoc($this->query('SELECT count(*) AS n FROM public.core_relationship_result'))['n']);
        $this->assertSame('2',pg_fetch_assoc($this->query('SELECT count(*) AS n FROM public.core_relationship_revision'))['n']);
    }
    public static function forbiddenChainReasons(): array {
        $cases=[];
        foreach ([false,true] as $pair) foreach (['private','no_candidate','ineligible'] as $reason)
            $cases[($pair ? 'pair ' : 'player ').$reason]=[$pair,$reason];
        return $cases;
    }
    #[\PHPUnit\Framework\Attributes\DataProvider('forbiddenChainReasons')]
    public function testForbiddenNpcChainCannotOwnEitherLane(bool $pair,string $reason): void {
        [, $chain]=$this->continuation('npc');
        $this->query('UPDATE public.core_rechat_chain SET terminal_reason=$1 WHERE id=$2',[$reason,$chain]);
        $this->assertSame($this->parent['request_id'],synth_relationship_reserve_dispatch($this->database,$pair)['request_id']);
    }
    private function secondaryNpc(array $sequences,?array $identity=null): array {
        $identity ??=['form_id'=>'0x0001A4D7','origin_plugin'=>'Fallout4.esm','playthrough_id'=>'relationship-dispatch-save','display_name'=>'Preston Garvey'];
        $id=$this->identity($identity);
        $profile=(int)pg_fetch_assoc($this->query("INSERT INTO public.core_profiles(label) VALUES('Synthetic addressed NPC') RETURNING id"))['id'];
        $npc=(int)pg_fetch_assoc($this->query('INSERT INTO public.core_npc(npc_name,profile_id,actor_identity_id) VALUES($1,$2,$3) RETURNING id',
            [$identity['display_name'],$profile,$id]))['id'];
        foreach ($sequences as $sequence) {
            $stored=pg_fetch_assoc($this->query("SELECT context_payload,audience_identity_ids FROM public.core_runtime_context WHERE session_id='relationship-dispatch-session' AND snapshot_sequence=$1",[$sequence]));
            $this->assertNotFalse($stored);
            $context=json_decode($stored['context_payload'],true,flags:JSON_THROW_ON_ERROR);$context['audience'][]=$identity;
            $audience=array_values(array_unique([...json_decode($stored['audience_identity_ids'],true,flags:JSON_THROW_ON_ERROR),$id]));
            $this->query("UPDATE public.core_runtime_context SET context_payload=$1::jsonb,audience_identity_ids=$2::jsonb
                WHERE session_id='relationship-dispatch-session' AND snapshot_sequence=$3",[$this->json($context),$this->json($audience),$sequence]);
        }
        return ['identity'=>$identity,'actor_id'=>$id,'profile_id'=>$profile,'npc_id'=>$npc];
    }
    private function captureOwnedSpeech(array $owner,array $speaker,string $listener): void {
        $GLOBALS['SYNTH_REQUEST_EVENT']=['json'=>$owner];
        synth_relationship_begin_response();
        $line=synth_relationship_capture_line($speaker['display_name'],'You are welcome.');
        synth_relationship_capture_route($line,$listener,'fixture:dialogue');synth_relationship_finish_response(true);
        $body=pg_fetch_assoc($this->query("SELECT encode(response_body,'hex') AS body FROM public.core_request_execution WHERE request_id=$1",[$owner['request_id']]))['body'];
        synth_relationship_store_response($this->database,$owner,hex2bin($body));
    }
    public function testAddressedNpcPairPublishesIndependentDirectionsOnceWithoutPlayerAttribution(): void {
        // Consume the separate valid earlier player exchange without changing its score.
        // Otherwise the player lane is entitled to evaluate that unrelated frozen response.
        $baselineCalls=0;
        $baseline=synth_relationship_dispatch($this->database,function() use (&$baselineCalls): string {++$baselineCalls;return '{"changes":{}}';},true);
        $this->assertNotNull($baseline);$this->assertSame(1,$baselineCalls);
        $npc=$this->secondaryNpc([2,3]);$owner=$this->parent;
        $owner['request_id']='relationship-pair-origin';$owner['turn_id']='relationship-pair-turn';$owner['context_sequence']=2;
        $owner['payload']['text']='Please speak to each other.';
        $this->request($owner);$this->query("UPDATE public.core_runtime_session SET active_turn_id=$1,active_turn_sequence=2",[$owner['turn_id']]);
        $input=['type'=>'inputtext','data'=>'Nora: Please speak to each other.','people'=>'|Nora|Piper Wright|Preston Garvey|',
            'delivery_state'=>'received','gamets'=>1000,'localts'=>1000,'ts'=>1000,'rowid'=>910002];
        $history=(int)pg_fetch_assoc($this->query("INSERT INTO public.core_history_event
                (session_id,generation,context_sequence,request_id,playthrough_id,eventlog_rowid,event_payload)
            VALUES('relationship-dispatch-session',1,2,$1,'relationship-dispatch-save',910002,$2::jsonb) RETURNING id",[$owner['request_id'],$this->json($input)]))['id'];
        $this->query("UPDATE public.core_runtime_context SET history_event_id=$1 WHERE session_id='relationship-dispatch-session' AND snapshot_sequence=2",[$history]);
        $this->response($owner,$npc['identity']);$this->captureOwnedSpeech($owner,$this->context['target'],$npc['identity']['display_name']);
        $calls=0;
        $result=synth_relationship_dispatch_interaction($this->database,function(array $input) use (&$calls,$npc,$owner): string {
            ++$calls;$this->assertTrue($this->database->isTransactionIdle());
            $this->assertSame($owner['request_id'],$input['owner']['request_id']);
            $this->assertSame($this->actorId,$input['interaction']['actor_ids']['speaker']);
            $this->assertSame($npc['actor_id'],$input['interaction']['actor_ids']['listener']);
            return '{"speaker":{"delta":3,"reason":"Synthetic encouragement"},"listener":{"delta":-2,"reason":"Synthetic caution"}}';
        });
        $this->assertNotNull($result);$this->assertSame(1,$calls);
        $directions=pg_fetch_all($this->query('SELECT actor_identity_id,subject_identity_id,affinity FROM public.core_relationship_revision ORDER BY actor_identity_id'));
        $this->assertSame([
            ['actor_identity_id'=>(string)$this->actorId,'subject_identity_id'=>(string)$npc['actor_id'],'affinity'=>'3'],
            ['actor_identity_id'=>(string)$npc['actor_id'],'subject_identity_id'=>(string)$this->actorId,'affinity'=>'-2'],
        ],$directions);
        $this->assertSame('1',pg_fetch_assoc($this->query('SELECT count(*) AS n FROM public.core_relationship_interaction_result'))['n']);
        $this->assertSame('0',pg_fetch_assoc($this->query('SELECT count(*) AS n FROM public.core_relationship_revision WHERE subject_identity_id=$1',[$this->playerId]))['n']);
        $this->query("UPDATE public.core_runtime_session SET interaction_dispatch_after=clock_timestamp()-INTERVAL '1 second'");
        $this->assertNull(synth_relationship_dispatch_interaction($this->database,function() use (&$calls): string {++$calls;return '{}';}));
        $this->query("UPDATE public.core_runtime_session SET relationship_dispatch_after=clock_timestamp()-INTERVAL '1 second'");
        $this->assertNull(synth_relationship_dispatch($this->database,function() use (&$calls): string {++$calls;return '{"changes":{}}';},true));
        $this->assertSame(1,$calls,'Addressed NPC speech cannot generate duplicate or player-attributed evaluation');
    }
    public function testDistinctSelectedResponderCannotInheritCapturedTargetsPrivateEvidence(): void {
        $npc=$this->secondaryNpc([1,2,3]);
        $this->query("UPDATE public.core_dialogue_route SET listener=$1::jsonb WHERE request_id='relationship-parent'",[$this->json($npc['identity'])]);
        [$child,$chain]=$this->continuation('npc');
        $this->query("UPDATE public.core_rechat_chain SET policy=jsonb_set(policy,'{private}','false') WHERE id=$1",[$chain]);
        $this->query("UPDATE public.core_rechat_selection SET actor_identity_id=$1,npc_id=$2,profile_id=$3,identity=$4::jsonb WHERE request_id=$5",
            [$npc['actor_id'],$npc['npc_id'],$npc['profile_id'],$this->json($npc['identity']),$child['request_id']]);
        $this->response($child,$this->context['player'],$npc['identity']);
        $this->captureOwnedSpeech($child,$npc['identity'],'Player');
        $GLOBALS['SYNTH_REQUEST_EVENT']=['json'=>$child];
        $receipt=pg_fetch_assoc($this->query('SELECT history_event_id,actor_identity_id FROM public.core_relationship_response_input WHERE request_id=$1',[$child['request_id']]));
        $this->assertNotFalse($receipt,'The public prepared responder must retain its own accepted speech.');
        $this->assertSame((string)$npc['actor_id'],$receipt['actor_identity_id']);
        $selected=synth_protocol_response_actor_identity($this->database,$child,synth_protocol_current_context($this->database,$child));
        $actual=array_intersect_key($selected,array_flip(array_keys($npc['identity'])));$expected=$npc['identity'];
        ksort($actual);ksort($expected);$this->assertSame($expected,$actual);
        $cte=synth_relationship_visible_cte($this->database,$child,true,$npc['actor_id']);
        $this->assertSame('1',$this->database->fetchOne($cte.'SELECT count(*) AS n FROM relationship_response_evidence WHERE history_event_id='.$receipt['history_event_id'])['n'],
            'Own B response evidence is admitted while A private input stays excluded.');
        $this->assertSame('0',$this->database->fetchOne($cte.'SELECT count(*) AS n FROM native_history WHERE history_event_id='.$this->inputHistoryId." AND type='inputtext'")['n'],
            'Being present in the scene does not expose the captured target\'s private player input');
        $calls=0;
        $this->assertNull(synth_relationship_dispatch($this->database,function() use (&$calls): string {++$calls;return '{"changes":{"Player":{"delta":99}}}';},true));
        $this->assertSame(0,$calls);
        $this->assertSame('0',pg_fetch_assoc($this->query('SELECT count(*) AS n FROM public.core_relationship_result'))['n']);
        $this->assertSame('0',pg_fetch_assoc($this->query('SELECT count(*) AS n FROM public.core_relationship_revision'))['n']);
        $this->assertSame($child,$GLOBALS['SYNTH_REQUEST_EVENT']['json']);
    }

    private function savedPair(int $reader,int $subject,int $sequence=3,?array $selector=null,bool $current=false): ?array {
        return $this->database->fetchOne(synth_relationship_visible_cte($this->database,$selector ?? $this->savedSelector($sequence),$current,$reader)
            .'SELECT history_event_id,affinity,interaction_result_history_event_id FROM native_relationships'
            .' WHERE actor_identity_id='.$reader.' AND subject_identity_id='.$subject.' ORDER BY history_event_id DESC LIMIT 1');
    }
    private function publicNpcParent(array $npc): array {
        $baselineCalls=0;$this->assertNotNull(synth_relationship_dispatch($this->database,function() use(&$baselineCalls): string {
            ++$baselineCalls;return '{"changes":{}}';
        },true));$this->assertSame(1,$baselineCalls);
        $parent=$this->parent;
        $parent['request_id']='public-pair-parent';$parent['turn_id']='public-pair-turn';
        $parent['payload']['text']='Please have a public discussion.';
        $this->request($parent);$this->query('UPDATE public.core_runtime_session SET active_turn_id=$1,active_turn_sequence=1',[$parent['turn_id']]);
        $input=['type'=>'inputtext','data'=>'Nora: Please have a public discussion.','people'=>'|Nora|Piper Wright|Preston Garvey|',
            'delivery_state'=>'received','gamets'=>1000,'localts'=>1000,'ts'=>1000,'rowid'=>910004];
        $incoming=(int)pg_fetch_assoc($this->query("INSERT INTO public.core_history_event
                (session_id,generation,context_sequence,request_id,playthrough_id,eventlog_rowid,event_payload)
            VALUES('relationship-dispatch-session',1,1,$1,'relationship-dispatch-save',910004,$2::jsonb) RETURNING id",
            [$parent['request_id'],$this->json($input)]))['id'];
        $this->query('UPDATE public.core_runtime_context SET history_event_id=$1 WHERE snapshot_sequence=1',[$incoming]);
        $this->response($parent,$npc['identity']);$this->captureOwnedSpeech($parent,$this->context['target'],$npc['identity']['display_name']);
        $parentReceipt=pg_fetch_assoc($this->query('SELECT history_event_id,actor_identity_id FROM public.core_relationship_response_input WHERE request_id=$1',[$parent['request_id']]));
        $this->assertNotFalse($parentReceipt,'The public parent A->B must have a durable accepted receipt.');
        $this->assertSame((string)$this->actorId,$parentReceipt['actor_identity_id']);
        $this->query('UPDATE public.core_runtime_context SET history_event_id=$1 WHERE snapshot_sequence=2',[$parentReceipt['history_event_id']]);
        return ['parent'=>$parent,'receipt'=>$parentReceipt];
    }

    public function testPreparedResponderUsesFreshOwnCombatTargetWithoutWritingOtherTargetsToHistory(): void {
        $npc=$this->secondaryNpc([1,2,3]);
        $this->parent['capabilities'][]='context.combat_targets';
        $this->parent['capabilities'][]='context.enemy_awareness';
        $sample=json_decode(file_get_contents(dirname(__DIR__,2).'/protocol/v2/fixtures/valid/context-combat-identified.json'),true,flags:JSON_THROW_ON_ERROR)['payload']['actor_states'][0];
        $makeState=static function(array $identity,string $name,int $target) use($sample): array {
            $state=$sample;$state['actor']=$identity;$state['base_form_id']=$identity['form_id'];
            $state['combat_target']=['observation'=>'identified','actor'=>['form_id'=>sprintf('0x%08X',$target),
                'origin_plugin'=>'Fallout4.esm','playthrough_id'=>$identity['playthrough_id'],'display_name'=>$name],'race'=>'HumanRace'];
            $visible=$state['combat_target']['actor'];$visible['form_id']=sprintf('0x%08X',$target+16);$visible['display_name']=$name.' visible';
            $recent=$visible;$recent['form_id']=sprintf('0x%08X',$target+32);$recent['display_name']=$name.' recent';
            $state['enemy_awareness']=['current'=>[['actor'=>$visible,'race'=>'HumanRace','distance'=>120,'hostile'=>true,
                'in_combat'=>true,'line_of_sight'=>'visible']],
                'recent'=>[['actor'=>$recent,'race'=>'HumanRace','observation'=>'seen_hostile','age_ms'=>500]]];
            return $state;
        };
        foreach ([1,2] as $sequence) {
            $context=json_decode(pg_fetch_assoc($this->query('SELECT context_payload FROM public.core_runtime_context WHERE snapshot_sequence=$1',[$sequence]))['context_payload'],true,flags:JSON_THROW_ON_ERROR);
            $context['actor_states']=[
                $makeState($this->context['target'],$sequence===1 ? 'Earlier root opponent' : 'Current scene focus opponent',0xFF000121),
                $makeState($npc['identity'],$sequence===1 ? 'Earlier responder opponent' : 'Current prepared responder opponent',0xFF000122)];
            $this->query('UPDATE public.core_runtime_context SET context_payload=$1::jsonb,received_at=clock_timestamp() WHERE snapshot_sequence=$2',[$this->json($context),$sequence]);
        }
        ['parent'=>$parent]=$this->publicNpcParent($npc);
        [$owner,$chain]=$this->continuation('npc',true,$parent);
        $this->query('UPDATE public.core_rechat_selection SET actor_identity_id=$1,npc_id=$2,profile_id=$3,identity=$4::jsonb WHERE request_id=$5',
            [$npc['actor_id'],$npc['npc_id'],$npc['profile_id'],$this->json($npc['identity']),$owner['request_id']]);
        $policy=['mode'=>'conversational','private'=>false,'rounds'=>3,'probability'=>100,'allow_actions'=>false,
            'random_narration'=>false,'narration_chance'=>0,'narration_cooldown'=>0,
            'source_profile_id'=>$this->profileId,'source_actor_identity_id'=>$this->actorId];
        $this->query('UPDATE public.core_rechat_chain SET policy=$1::jsonb WHERE id=$2',[$this->json($policy),$chain]);
        $this->query('UPDATE public.core_runtime_session SET capabilities=$1::jsonb',[$this->json($owner['capabilities'])]);
        $GLOBALS['SYNTH_REQUEST_EVENT']=['json'=>$owner];
        $rootBefore=pg_fetch_assoc($this->query('SELECT context_payload::text AS payload FROM public.core_runtime_context WHERE snapshot_sequence=1'))['payload'];
        $sceneBefore=pg_fetch_assoc($this->query('SELECT context_payload::text AS payload FROM public.core_runtime_context WHERE snapshot_sequence=2'))['payload'];
        $previous=[];
        foreach (['SYNTH_TURN_ACTOR_STATES','SYNTH_INPUT_TARGET_IDENTITY','SYNTH_EXTERNAL_REQUEST','gameRequest'] as $key) $previous[$key]=$GLOBALS[$key] ?? null;
        try {
            $request=['trigger',1,2,''];
            $this->assertTrue(synth_protocol_bind_trigger_context($this->database,$owner,$request));
            $this->assertSame(synth_protocol_canonical_json($npc['identity']),synth_protocol_canonical_json($GLOBALS['SYNTH_INPUT_TARGET_IDENTITY']));
            $prompt=synth_protocol_current_combat_target_prompt($GLOBALS['SYNTH_TURN_ACTOR_STATES'],$GLOBALS['SYNTH_INPUT_TARGET_IDENTITY']);
            $this->assertStringContainsString('Current prepared responder opponent',$prompt);
            $this->assertStringContainsString('0xFF000122',$prompt);
            $this->assertStringNotContainsString('Current scene focus opponent',$prompt);
            $this->assertStringNotContainsString('Earlier responder opponent',$prompt);
            $observer=synth_combat_observer_message($owner,$GLOBALS['SYNTH_TURN_ACTOR_STATES'],$GLOBALS['SYNTH_INPUT_TARGET_IDENTITY'],$this->context['player']);
            $this->assertSame('system',$observer['role']);
            $this->assertStringContainsString('Current prepared responder opponent',$observer['content']);
            $this->assertStringContainsString('0xFF000122',$observer['content']);
            $this->assertStringNotContainsString('Current scene focus opponent',$observer['content']);
            $this->assertStringNotContainsString('Earlier responder opponent',$observer['content']);
            $this->assertStringContainsString('Current prepared responder opponent visible',$observer['content']);
            $this->assertStringContainsString('Current prepared responder opponent recent',$observer['content']);
            $this->assertStringNotContainsString('Current scene focus opponent visible',$observer['content']);
            $this->assertStringNotContainsString('Earlier responder opponent recent',$observer['content']);
            $this->assertStringNotContainsString('combat_target',$request[3]);
            $this->assertStringNotContainsString('enemy_awareness',$request[3]);
            $this->assertStringNotContainsString('opponent',$request[3]);
            $this->assertStringNotContainsString('combat_target',json_encode($GLOBALS['SYNTH_EXTERNAL_REQUEST']));
            $this->assertStringNotContainsString('enemy_awareness',json_encode($GLOBALS['SYNTH_EXTERNAL_REQUEST']));
            $this->assertSame($rootBefore,pg_fetch_assoc($this->query('SELECT context_payload::text AS payload FROM public.core_runtime_context WHERE snapshot_sequence=1'))['payload']);
            $this->assertSame($sceneBefore,pg_fetch_assoc($this->query('SELECT context_payload::text AS payload FROM public.core_runtime_context WHERE snapshot_sequence=2'))['payload']);
            $this->assertSame(synth_protocol_canonical_json([$this->context['target'],$npc['identity']]),
                synth_protocol_canonical_json(json_decode($sceneBefore,true,flags:JSON_THROW_ON_ERROR)['audience']));
        } finally {
            foreach ($previous as $key=>$value) if ($value===null) unset($GLOBALS[$key]);else $GLOBALS[$key]=$value;
        }
    }

    public function testPreparedNpcResponderPublishesItsOwnReceiptAndRetainsBothSavedDirections(): void {
        // The root target starts A->B; the prepared responder then emits B->A at the same canonical root.
        $npc=$this->secondaryNpc([1,2,3]);
        ['parent'=>$parent,'receipt'=>$parentReceipt]=$this->publicNpcParent($npc);
        [$owner,$chain]=$this->continuation('npc',true,$parent);
        $this->query('UPDATE public.core_rechat_selection SET actor_identity_id=$1,npc_id=$2,profile_id=$3,identity=$4::jsonb WHERE request_id=$5',
            [$npc['actor_id'],$npc['npc_id'],$npc['profile_id'],$this->json($npc['identity']),$owner['request_id']]);
        $policy=['mode'=>'conversational','private'=>false,'rounds'=>3,'probability'=>100,'allow_actions'=>false,
            'random_narration'=>false,'narration_chance'=>0,'narration_cooldown'=>0,
            'source_profile_id'=>$this->profileId,'source_actor_identity_id'=>$this->actorId];
        $this->query('UPDATE public.core_rechat_chain SET policy=$1::jsonb WHERE id=$2',[$this->json($policy),$chain]);
        $this->query('UPDATE public.core_runtime_session SET capabilities=$1::jsonb',[$this->json($owner['capabilities'])]);
        $this->response($owner,$this->context['target'],$npc['identity']);
        $bytes=hex2bin(pg_fetch_assoc($this->query("SELECT encode(response_body,'hex') AS body FROM public.core_request_execution WHERE request_id=$1",[$owner['request_id']]))['body']);
        $this->query("UPDATE public.core_request_execution SET state='claimed',completed_at=NULL WHERE request_id=$1",[$owner['request_id']]);
        $GLOBALS['SYNTH_REQUEST_EVENT']=['json'=>$owner,'request_id'=>$owner['request_id'],'runtime_variant'=>$owner['runtime_variant']];
        synth_protocol_complete_request($this->database,'complete','application/x-ndjson',$bytes);
        $this->captureOwnedSpeech($owner,$npc['identity'],$this->context['target']['display_name']);
        $receipt=pg_fetch_assoc($this->query('SELECT history_event_id,actor_identity_id,response_payload FROM public.core_relationship_response_input WHERE request_id=$1',[$owner['request_id']]));
        $this->assertNotFalse($receipt);
        $snapshot=synth_protocol_current_context($this->database,$owner);
        $this->assertSame(synth_protocol_canonical_json($this->context['target']),synth_protocol_canonical_json($snapshot['payload']['target']),'The captured canonical scene target remains A.');
        $this->assertSame(1,$owner['context_sequence']);$this->assertSame(2,$snapshot['payload']['snapshot_sequence']);
        $source=$this->database->fetchOne(synth_protocol_history_cte($this->database,$owner).'SELECT reader_identity_id FROM native_history_scopes LIMIT 1');
        $this->assertSame((string)$npc['actor_id'],$source['reader_identity_id'],'Source evidence uses the prepared responder B.');
        $this->assertSame((string)$npc['actor_id'],$receipt['actor_identity_id'],
            'A prepared B->A reply must be published under B, even though the captured root target is A.');
        $payload=json_decode($receipt['response_payload'],true,flags:JSON_THROW_ON_ERROR);
        $this->assertSame(synth_protocol_canonical_json($owner),synth_protocol_canonical_json($payload['request']));
        $this->assertSame($npc['identity']['form_id'],$payload['entries'][0]['speaker']['form_id']);
        $this->assertSame($this->context['target']['form_id'],$payload['entries'][0]['routing']['listener']['form_id']);
        $canonical=pg_fetch_assoc($this->query('SELECT canonical_event FROM public.core_protocol_event WHERE request_id=$1',[$owner['request_id']]));
        $this->assertSame(synth_protocol_canonical_json($owner),synth_protocol_canonical_json(json_decode($canonical['canonical_event'],true,flags:JSON_THROW_ON_ERROR)));
        $this->query("UPDATE public.core_runtime_session SET interaction_dispatch_after=clock_timestamp()-INTERVAL '1 second'");
        $calls=0;$result=synth_relationship_dispatch_interaction($this->database,function(array $input) use(&$calls,$owner,$receipt,$npc): string {
            ++$calls;$this->assertTrue($this->database->isTransactionIdle());
            $this->assertSame(synth_protocol_canonical_json($owner),synth_protocol_canonical_json($input['owner']));
            $this->assertSame(synth_protocol_canonical_json($owner),synth_protocol_canonical_json($input['response']['request']));
            $this->assertSame((int)$receipt['history_event_id'],$input['interaction']['response_id']);
            $this->assertSame($npc['actor_id'],$input['interaction']['actor_ids']['speaker']);
            $this->assertSame($this->actorId,$input['interaction']['actor_ids']['listener']);
            $this->assertSame(2,$input['context']['snapshot_sequence']);
            return '{"speaker":{"delta":3,"reason":"Synthetic encouragement"},"listener":{"delta":-2,"reason":"Synthetic caution"}}';
        });$this->assertNotNull($result);$this->assertSame(1,$calls);
        $this->assertSame('1',pg_fetch_assoc($this->query('SELECT count(*) AS n FROM public.core_relationship_interaction_evaluation'))['n']);
        $this->assertSame('1',pg_fetch_assoc($this->query('SELECT count(*) AS n FROM public.core_relationship_interaction_result'))['n']);
        $revisions=pg_fetch_all($this->query('SELECT history_event_id,actor_identity_id,subject_identity_id,affinity FROM public.core_relationship_revision ORDER BY actor_identity_id'));
        $this->assertCount(2,$revisions);
        $this->assertSame([
            ['actor_identity_id'=>(string)$this->actorId,'subject_identity_id'=>(string)$npc['actor_id'],'affinity'=>'-2'],
            ['actor_identity_id'=>(string)$npc['actor_id'],'subject_identity_id'=>(string)$this->actorId,'affinity'=>'3'],
        ],array_map(static fn(array $row): array=>array_diff_key($row,['history_event_id'=>true]),$revisions));
        $this->assertSame('0',pg_fetch_assoc($this->query('SELECT count(*) AS n FROM public.core_relationship_revision WHERE subject_identity_id=$1',[$this->playerId]))['n']);
        $frontier=max(array_map('intval',array_column($revisions,'history_event_id')));
        $this->query('UPDATE public.core_runtime_context SET history_event_id=$1 WHERE snapshot_sequence=3',[$frontier]);
        $before=[$this->savedPair($npc['actor_id'],$this->actorId),$this->savedPair($this->actorId,$npc['actor_id'])];
        $this->assertNotNull($before[0]);$this->assertNotNull($before[1]);
        $this->assertSame('3',$before[0]['affinity']);$this->assertSame('-2',$before[1]['affinity']);
        $this->assertNull($this->savedPair($npc['actor_id'],$this->actorId,1));
        $this->assertNull($this->savedPair($this->actorId,$npc['actor_id'],1));
        $this->cancelRetainedOwner($owner,true);$this->admitRetainedNextTurn($owner);
        $this->assertSame($before,[$this->savedPair($npc['actor_id'],$this->actorId),$this->savedPair($this->actorId,$npc['actor_id'])],
            'Both accepted responder directions survive Stop at the saved frontier.');
        $loaded=$this->context;$loaded['snapshot_sequence']=1;$loaded['audience'][]=$npc['identity'];
        $loaded['loaded_context']=['session_id'=>$owner['session_id'],'generation'=>1,'context_sequence'=>3,'playthrough_id'=>$this->context['playthrough_id']];
        $this->query("UPDATE public.core_runtime_session SET active_generation=2,state='expired' WHERE session_id=$1",[$owner['session_id']]);
        foreach (['prepared-pair-later'=>3,'prepared-pair-earlier'=>1] as $session=>$sequence) {
            $loaded['loaded_context']['context_sequence']=$sequence;
            $this->query("INSERT INTO public.core_runtime_session(session_id,playthrough_id,game,runtime_variant,client_version,runtime_version,active_generation,capabilities,state)
                VALUES($1,'relationship-dispatch-save','fo4','flat','fixture','fixture',1,'[]','active')",[$session]);
            $this->query("INSERT INTO public.core_runtime_context(session_id,generation,snapshot_sequence,playthrough_id,player_identity_id,target_identity_id,audience_identity_ids,context_payload,history_event_id)
                SELECT $1,1,1,playthrough_id,player_identity_id,target_identity_id,audience_identity_ids,$2::jsonb,history_event_id
                FROM public.core_runtime_context WHERE session_id=$3 AND generation=1 AND snapshot_sequence=$4",
                [$session,$this->json($loaded),$owner['session_id'],$sequence]);
            $selector=['protocol_version'=>2,'session_id'=>$session,'generation'=>1,'context_sequence'=>1,'runtime_variant'=>'flat'];
            $actual=[$this->savedPair($npc['actor_id'],$this->actorId,1,$selector),$this->savedPair($this->actorId,$npc['actor_id'],1,$selector)];
            $this->assertSame($sequence===3 ? $before : [null,null],$actual,
                'Reload inherits the selected saved anchor and excludes the exchange in the earlier save.');
        }
        $this->assertSame(synth_protocol_canonical_json($owner),synth_protocol_canonical_json($payload['request']));
    }

    public function testPreparedNpcGrandchildRetainsDistinctRootParentAndSceneActors(): void {
        $b=$this->secondaryNpc([1,2,3]);
        $c=$this->secondaryNpc([1,2,3],['form_id'=>'0x0001A4D8','origin_plugin'=>'Fallout4.esm',
            'playthrough_id'=>'relationship-dispatch-save','display_name'=>'Jun Long']);
        ['parent'=>$root]=$this->publicNpcParent($b);
        [$parent,$chain]=$this->continuation('npc',true,$root);
        $this->query("UPDATE public.core_rechat_chain SET policy=jsonb_set(policy,'{private}','false') WHERE id=$1",[$chain]);
        $this->query('UPDATE public.core_rechat_selection SET actor_identity_id=$1,npc_id=$2,profile_id=$3,identity=$4::jsonb WHERE request_id=$5',
            [$b['actor_id'],$b['npc_id'],$b['profile_id'],$this->json($b['identity']),$parent['request_id']]);
        $this->query('UPDATE public.core_runtime_session SET capabilities=$1::jsonb',[$this->json($parent['capabilities'])]);
        $this->response($parent,$c['identity'],$b['identity']);$this->captureOwnedSpeech($parent,$b['identity'],$c['identity']['display_name']);
        $parentReceipt=pg_fetch_assoc($this->query('SELECT history_event_id,actor_identity_id FROM public.core_relationship_response_input WHERE request_id=$1',[$parent['request_id']]));
        $this->assertNotFalse($parentReceipt);$this->assertSame((string)$b['actor_id'],$parentReceipt['actor_identity_id']);
        $scene=json_decode(pg_fetch_assoc($this->query('SELECT context_payload FROM public.core_runtime_context WHERE snapshot_sequence=3'))['context_payload'],true,flags:JSON_THROW_ON_ERROR);
        $scene['target']=$b['identity'];
        $this->query('UPDATE public.core_runtime_context SET target_identity_id=$1,context_payload=$2::jsonb,history_event_id=$3,received_at=clock_timestamp() WHERE snapshot_sequence=3',
            [$b['actor_id'],$this->json($scene),$parentReceipt['history_event_id']]);
        $saved=$scene;$saved['snapshot_sequence']=4;
        $this->query("INSERT INTO public.core_runtime_context(session_id,generation,snapshot_sequence,playthrough_id,player_identity_id,target_identity_id,audience_identity_ids,context_payload,history_event_id)
            SELECT session_id,generation,4,playthrough_id,player_identity_id,target_identity_id,audience_identity_ids,$1::jsonb,history_event_id FROM public.core_runtime_context WHERE snapshot_sequence=3",[$this->json($saved)]);
        [$owner]=$this->continuation('npc',true,$parent,$chain,true,$b['identity']);
        $this->query('UPDATE public.core_rechat_selection SET actor_identity_id=$1,npc_id=$2,profile_id=$3,identity=$4::jsonb WHERE request_id=$5',
            [$c['actor_id'],$c['npc_id'],$c['profile_id'],$this->json($c['identity']),$owner['request_id']]);
        $this->response($owner,$b['identity'],$c['identity']);$this->captureOwnedSpeech($owner,$c['identity'],$b['identity']['display_name']);
        $receipt=pg_fetch_assoc($this->query('SELECT history_event_id,actor_identity_id,response_payload FROM public.core_relationship_response_input WHERE request_id=$1',[$owner['request_id']]));
        $this->assertNotFalse($receipt);$this->assertSame((string)$c['actor_id'],$receipt['actor_identity_id']);
        $this->assertSame(1,$owner['context_sequence']);$this->assertSame(3,$owner['payload']['scene_context_sequence']);
        $this->assertSame(synth_protocol_canonical_json($b['identity']),synth_protocol_canonical_json($owner['payload']['actor']));
        $rootContext=json_decode(pg_fetch_assoc($this->query('SELECT context_payload FROM public.core_runtime_context WHERE snapshot_sequence=1'))['context_payload'],true,flags:JSON_THROW_ON_ERROR);
        $this->assertSame(synth_protocol_canonical_json($this->context['target']),synth_protocol_canonical_json($rootContext['target']));
        $this->assertSame(synth_protocol_canonical_json($scene),synth_protocol_canonical_json(synth_protocol_current_context($this->database,$owner)['payload']));
        $payload=json_decode($receipt['response_payload'],true,flags:JSON_THROW_ON_ERROR);
        $this->assertSame(synth_protocol_canonical_json($owner),synth_protocol_canonical_json($payload['request']));
        $this->assertSame($c['identity']['form_id'],$payload['entries'][0]['speaker']['form_id']);
        $this->assertSame($b['identity']['form_id'],$payload['entries'][0]['routing']['listener']['form_id']);
        $this->query("UPDATE public.core_runtime_session SET interaction_dispatch_after=clock_timestamp()-INTERVAL '1 second'");
        $calls=0;$result=synth_relationship_dispatch_interaction($this->database,function(array $input) use(&$calls,$owner,$receipt,$b,$c): string {
            ++$calls;$this->assertTrue($this->database->isTransactionIdle());
            $this->assertSame(synth_protocol_canonical_json($owner),synth_protocol_canonical_json($input['owner']));
            $this->assertSame(synth_protocol_canonical_json($owner),synth_protocol_canonical_json($input['response']['request']));
            $this->assertSame((int)$receipt['history_event_id'],$input['interaction']['response_id']);
            $this->assertSame($c['actor_id'],$input['interaction']['actor_ids']['speaker']);$this->assertSame($b['actor_id'],$input['interaction']['actor_ids']['listener']);
            $this->assertSame(3,$input['context']['snapshot_sequence']);
            return '{"speaker":{"delta":3,"reason":"Synthetic encouragement"},"listener":{"delta":-2,"reason":"Synthetic caution"}}';
        });$this->assertNotNull($result);$this->assertSame(1,$calls);
        $job=pg_fetch_assoc($this->query('SELECT job.actor_identity_id,job.state,evaluation.speaker_identity_id,evaluation.listener_identity_id FROM public.core_worker_job job
            JOIN public.core_relationship_interaction_evaluation evaluation ON evaluation.id=job.relationship_interaction_id WHERE evaluation.request_id=$1',[$owner['request_id']]));
        $this->assertSame((string)$c['actor_id'],$job['actor_identity_id']);$this->assertSame((string)$c['actor_id'],$job['speaker_identity_id']);
        $this->assertSame((string)$b['actor_id'],$job['listener_identity_id']);$this->assertSame('ready',$job['state']);
        $this->assertSame('1',pg_fetch_assoc($this->query('SELECT count(*) AS n FROM public.core_relationship_interaction_evaluation'))['n']);
        $this->assertSame('1',pg_fetch_assoc($this->query('SELECT count(*) AS n FROM public.core_relationship_interaction_result'))['n']);
        $this->assertSame('2',pg_fetch_assoc($this->query('SELECT count(*) AS n FROM public.core_relationship_revision'))['n']);
        $frontier=(int)pg_fetch_assoc($this->query('SELECT max(history_event_id) AS n FROM public.core_relationship_revision'))['n'];
        $this->query('UPDATE public.core_runtime_context SET history_event_id=$1 WHERE snapshot_sequence=4',[$frontier]);
        $before=[$this->savedPair($c['actor_id'],$b['actor_id'],4),$this->savedPair($b['actor_id'],$c['actor_id'],4)];
        $this->assertNotNull($before[0]);$this->assertNotNull($before[1]);$this->assertSame('3',$before[0]['affinity']);$this->assertSame('-2',$before[1]['affinity']);
        $this->assertNull($this->savedPair($c['actor_id'],$b['actor_id'],2));$this->assertNull($this->savedPair($b['actor_id'],$c['actor_id'],2));
        $this->cancelRetainedOwner($owner,true);$this->admitRetainedNextTurn($owner);
        $this->assertSame($before,[$this->savedPair($c['actor_id'],$b['actor_id'],4),$this->savedPair($b['actor_id'],$c['actor_id'],4)]);
        $this->query("UPDATE public.core_runtime_session SET active_generation=2,state='expired' WHERE session_id=$1",[$owner['session_id']]);
        foreach (['grandchild-later'=>4,'grandchild-earlier'=>2] as $session=>$sequence) {
            $loaded=$saved;$loaded['snapshot_sequence']=1;$loaded['loaded_context']=['session_id'=>$owner['session_id'],'generation'=>1,
                'context_sequence'=>$sequence,'playthrough_id'=>$this->context['playthrough_id']];
            $this->query("INSERT INTO public.core_runtime_session(session_id,playthrough_id,game,runtime_variant,client_version,runtime_version,active_generation,capabilities,state)
                VALUES($1,'relationship-dispatch-save','fo4','flat','fixture','fixture',1,'[]','active')",[$session]);
            $this->query("INSERT INTO public.core_runtime_context(session_id,generation,snapshot_sequence,playthrough_id,player_identity_id,target_identity_id,audience_identity_ids,context_payload,history_event_id)
                SELECT $1,1,1,playthrough_id,player_identity_id,target_identity_id,audience_identity_ids,$2::jsonb,history_event_id FROM public.core_runtime_context WHERE session_id=$3 AND generation=1 AND snapshot_sequence=$4",
                [$session,$this->json($loaded),$owner['session_id'],$sequence]);
            $selector=['protocol_version'=>2,'session_id'=>$session,'generation'=>1,'context_sequence'=>1,'runtime_variant'=>'flat'];
            $this->assertSame($sequence===4 ? $before : [null,null],[$this->savedPair($c['actor_id'],$b['actor_id'],1,$selector),$this->savedPair($b['actor_id'],$c['actor_id'],1,$selector)]);
        }
    }

    private function publishedNpcPair(bool $scene,bool $backlog=false): array {
        // Consume the independent setup exchange before asserting the new exact source identity.
        $baselineCalls=0;$this->assertNotNull(synth_relationship_dispatch($this->database,function() use(&$baselineCalls): string {
            ++$baselineCalls;return '{"changes":{}}';
        },true));$this->assertSame(1,$baselineCalls);
        $npc=$this->secondaryNpc([1,2,3]);$older=null;
        if ($backlog) {
            $parent=$this->parent;$parent['request_id']='older-addressed-root';$this->request($parent,true);
            $input=['type'=>'inputtext','data'=>'Nora: Earlier public greeting.','people'=>'|Nora|Piper Wright|Preston Garvey|',
                'delivery_state'=>'received','gamets'=>1000,'localts'=>1000,'ts'=>1000,'rowid'=>930001];
            $this->query("INSERT INTO public.core_history_event(session_id,generation,context_sequence,request_id,playthrough_id,eventlog_rowid,event_payload)
                VALUES('relationship-dispatch-session',1,1,$1,'relationship-dispatch-save',930001,$2::jsonb)",[$parent['request_id'],$this->json($input)]);
            $this->response($parent,$npc['identity']);$this->captureOwnedSpeech($parent,$this->context['target'],$npc['identity']['display_name']);
            $older=pg_fetch_assoc($this->query('SELECT history_event_id,response_payload FROM public.core_relationship_response_input WHERE request_id=$1',[$parent['request_id']]));
            $this->assertNotFalse($older);
            $this->query('UPDATE public.core_request_execution SET completed_at=clock_timestamp() WHERE request_id=$1',[$parent['request_id']]);
            $this->query('UPDATE public.core_runtime_context SET history_event_id=$1 WHERE snapshot_sequence=2',[$older['history_event_id']]);
        }
        [$owner,$chain]=$this->continuation('npc',true,null,null,$scene);
        $this->query('UPDATE public.core_runtime_session SET capabilities=$1::jsonb',[$this->json($owner['capabilities'])]);
        $policy=['mode'=>'conversational','private'=>false,'rounds'=>3,'probability'=>100,'allow_actions'=>false,
            'random_narration'=>false,'narration_chance'=>0,'narration_cooldown'=>0,
            'source_profile_id'=>$this->profileId,'source_actor_identity_id'=>$this->actorId];
        $this->query('UPDATE public.core_rechat_chain SET policy=$1::jsonb WHERE id=$2',[$this->json($policy),$chain]);
        $this->response($owner,$npc['identity']);
        $bytes=hex2bin(pg_fetch_assoc($this->query("SELECT encode(response_body,'hex') AS body FROM public.core_request_execution WHERE request_id=$1",
            [$owner['request_id']]))['body']);
        $this->query("UPDATE public.core_request_execution SET state='claimed',completed_at=NULL WHERE request_id=$1",[$owner['request_id']]);
        $GLOBALS['SYNTH_REQUEST_EVENT']=['json'=>$owner,'request_id'=>$owner['request_id'],'runtime_variant'=>$owner['runtime_variant']];
        synth_protocol_complete_request($this->database,'complete','application/x-ndjson',$bytes);
        $this->captureOwnedSpeech($owner,$this->context['target'],$npc['identity']['display_name']);
        $fresh=pg_fetch_assoc($this->query('SELECT history_event_id,response_payload FROM public.core_relationship_response_input WHERE request_id=$1',[$owner['request_id']]));
        $this->assertNotFalse($fresh);$this->query("UPDATE public.core_runtime_session SET interaction_dispatch_after=clock_timestamp()-INTERVAL '1 second'");
        $calls=0;$result=synth_relationship_dispatch_interaction($this->database,function(array $input) use(&$calls,$owner,$fresh,$npc,$scene): string {
            ++$calls;$this->assertTrue($this->database->isTransactionIdle());
            $this->assertSame(synth_protocol_canonical_json($owner),synth_protocol_canonical_json($input['owner']));
            $this->assertSame(synth_protocol_canonical_json($owner),synth_protocol_canonical_json($input['response']['request']));
            $this->assertSame((int)$fresh['history_event_id'],$input['interaction']['response_id']);
            $this->assertSame($scene ? 2 : 1,$input['context']['snapshot_sequence']);
            $this->assertSame($this->actorId,$input['interaction']['actor_ids']['speaker']);
            $this->assertSame($npc['actor_id'],$input['interaction']['actor_ids']['listener']);
            return '{"speaker":{"delta":3,"reason":"Synthetic encouragement"},"listener":{"delta":-2,"reason":"Synthetic caution"}}';
        });$this->assertNotNull($result);$this->assertSame(1,$calls);
        $row=pg_fetch_assoc($this->query('SELECT result.history_event_id AS result,result.job_id,evaluation.id AS evaluation,
                evaluation.response_history_event_id AS response,job.lease_token,job.state,
                evaluation.input_sha256=history.event_payload->>\'evaluation_sha256\' AS input_bound,
                encode(sha256(convert_to(result.result_payload::text,\'UTF8\')),\'hex\')=history.event_payload->>\'result_sha256\' AS result_bound
            FROM public.core_relationship_interaction_result result JOIN public.core_relationship_interaction_evaluation evaluation ON evaluation.id=result.interaction_id
            JOIN public.core_worker_job job ON job.id=result.job_id JOIN public.core_history_event history ON history.id=result.history_event_id
            WHERE evaluation.request_id=$1',[$owner['request_id']]));
        $this->assertNotFalse($row);$this->assertSame($fresh['history_event_id'],$row['response']);
        $this->assertSame('ready',$row['state']);$this->assertSame('t',$row['input_bound']);$this->assertSame('t',$row['result_bound']);
        $revisions=pg_fetch_all($this->query('SELECT history_event_id,actor_identity_id,subject_identity_id,affinity FROM public.core_relationship_revision
            WHERE interaction_result_history_event_id=$1 ORDER BY actor_identity_id',[$row['result']]));
        $this->assertCount(2,$revisions);$frontier=max(array_map('intval',array_column($revisions,'history_event_id')));
        $this->query("UPDATE public.core_runtime_context SET history_event_id=$1 WHERE session_id='relationship-dispatch-session' AND snapshot_sequence=3",[$frontier]);
        return ['owner'=>$owner,'row'=>$row,'npc'=>$npc,'chain'=>$chain,'frontier'=>$frontier,'older'=>$older];
    }
    public static function acceptedNpcPairs(): array {
        $cases=[];foreach ([false,true] as $scene) foreach ([false,true] as $turn)
            $cases[($scene ? 'scene' : 'no scene').' '.($turn ? 'turn cancellation' : 'request cancellation')]=[$scene,$turn];return $cases;
    }
    #[\PHPUnit\Framework\Attributes\DataProvider('acceptedNpcPairs')]
    public function testAcceptedNpcRechatPairRetainsBothSavedDirections(bool $scene,bool $turn): void {
        ['owner'=>$owner,'row'=>$row,'npc'=>$npc]=$this->publishedNpcPair($scene);
        $before=[$this->savedPair($this->actorId,$npc['actor_id']),$this->savedPair($npc['actor_id'],$this->actorId)];
        $this->assertNotNull($before[0],'An accepted scene pair must be readable before cancellation.');$this->assertNotNull($before[1]);
        $this->assertSame('3',$before[0]['affinity']);$this->assertSame('-2',$before[1]['affinity']);
        $this->assertSame($row['result'],$before[0]['interaction_result_history_event_id']);
        foreach ([[$this->actorId,$npc['actor_id']],[$npc['actor_id'],$this->actorId]] as [$reader,$subject])
            $this->assertNull($this->savedPair($reader,$subject,2),'A saved frontier before publication excludes either direction.');
        $this->cancelRetainedOwner($owner,$turn);$this->admitRetainedNextTurn($owner);
        $retired=pg_fetch_assoc($this->query('SELECT state,error_code,response_body IS NULL AS cleared FROM public.core_request_execution WHERE request_id=$1',[$owner['request_id']]));
        $this->assertSame(['state'=>'cancelled','error_code'=>$turn ? 'turn_cancelled' : 'request_cancelled','cleared'=>'t'],$retired);
        $this->assertSame($before,[$this->savedPair($this->actorId,$npc['actor_id']),$this->savedPair($npc['actor_id'],$this->actorId)],
            'Already accepted paired directions survive normal cancellation at the same saved frontier.');
        $cte=synth_relationship_visible_cte($this->database,$this->savedSelector(),false,$this->actorId);
        $this->assertSame('0',$this->database->fetchOne($cte.'SELECT count(*) AS n FROM relationship_graph_responses WHERE history_event_id='.$row['response'])['n']);
        $this->assertSame('0',$this->database->fetchOne($cte.'SELECT count(*) AS n FROM relationship_graph_sources WHERE history_event_id='.$row['response'])['n']);
        $selector=$this->savedSelector(1);$selector['request_id']=$owner['request_id'];
        $this->assertNull($this->savedPair($this->actorId,$npc['actor_id'],1,$selector,true),'The current-response exception cannot admit a pair publication beyond the saved frontier.');
        $replay=synth_protocol_claim_request($this->database,$owner);$this->assertSame('replay',$replay['status']);$this->assertSame('',$replay['body']);
        $GLOBALS['SYNTH_REQUEST_EVENT']=['json'=>$owner];
        try {synth_relationship_capture_interaction_evaluation($this->database,(int)$row['response'],0,'No late paired work.');
            $this->fail('Historical pair evidence cannot authorize late capture');
        } catch (SYNTHProtocolCancelled $error) {$this->assertSame('request_cancelled',$error->getMessage());}
        try {synth_relationship_complete_interaction($this->database,(int)$row['job_id'],$row['lease_token'],'{}');
            $this->fail('Historical pair evidence cannot authorize late publication');
        } catch (SYNTHProtocolCancelled $error) {$this->assertSame('request_cancelled',$error->getMessage());}
        $this->assertSame('ready',pg_fetch_assoc($this->query('SELECT state FROM public.core_worker_job WHERE id=$1',[$row['job_id']]))['state']);
        $this->assertSame('1',pg_fetch_assoc($this->query('SELECT count(*) AS n FROM public.core_relationship_interaction_result'))['n']);
        $this->assertSame('2',pg_fetch_assoc($this->query('SELECT count(*) AS n FROM public.core_relationship_revision'))['n']);
    }
    public function testAcceptedNpcPairSurvivesLaterChainClosureAndProfileRemoval(): void {
        ['owner'=>$owner,'row'=>$row,'npc'=>$npc,'chain'=>$chain]=$this->publishedNpcPair(true);
        $before=[$this->savedPair($this->actorId,$npc['actor_id']),$this->savedPair($npc['actor_id'],$this->actorId)];
        $this->assertNotNull($before[0]);$this->assertNotNull($before[1]);
        $this->query("UPDATE public.core_rechat_chain SET terminal_reason='no_candidate' WHERE id=$1",[$chain]);
        $this->query('DELETE FROM public.core_npc WHERE id=$1',[$this->npcId]);
        $this->cancelRetainedOwner($owner,true);$this->admitRetainedNextTurn($owner);
        $this->assertSame($before,[$this->savedPair($this->actorId,$npc['actor_id']),$this->savedPair($npc['actor_id'],$this->actorId)]);
        $this->assertSame('ready',pg_fetch_assoc($this->query('SELECT state FROM public.core_worker_job WHERE id=$1',[$row['job_id']]))['state']);
    }
    public function testCompleteOriginalNpcPairDoesNotRequireOptionalParentReceipt(): void {
        ['row'=>$row,'npc'=>$npc]=$this->publishedNpcPair(false);
        // The parent lookup has no optional receipt; existing FK-protected setup evidence is retained separately.
        $unrelated=$this->parent;$unrelated['request_id']='fixture-unrelated-parent';$unrelated['turn_id']='fixture-unrelated-turn';$this->request($unrelated);
        $this->query("UPDATE public.core_relationship_response_input SET request_id=$1 WHERE request_id='relationship-parent'",[$unrelated['request_id']]);
        $this->assertSame('0',pg_fetch_assoc($this->query("SELECT count(*) AS n FROM public.core_relationship_response_input WHERE request_id='relationship-parent'"))['n']);
        $this->assertSame('3',$this->savedPair($this->actorId,$npc['actor_id'])['affinity']);
        $this->assertSame('-2',$this->savedPair($npc['actor_id'],$this->actorId)['affinity']);
        $this->assertSame($row['result'],$this->savedPair($this->actorId,$npc['actor_id'])['interaction_result_history_event_id']);
    }
    private function replacePairFrozenInput(array $fixture,array $input,bool $replaceOwner=false): void {
        $row=$fixture['row'];$owner=$input['owner'];
        if ($replaceOwner) {
            $canonical=synth_protocol_canonical_json($owner);$hash=hash('sha256',$canonical);
            $input['response']['request']=$owner;$input['response']['request_sha256']=$hash;
            $this->query('UPDATE public.core_protocol_event SET canonical_event=$1::jsonb,event_sha256=$2 WHERE request_id=$3',[$canonical,$hash,$fixture['owner']['request_id']]);
            $this->query('UPDATE public.core_request_execution SET request_sha256=$1 WHERE request_id=$2',[$hash,$fixture['owner']['request_id']]);
            $this->query('UPDATE public.core_relationship_response_input SET response_payload=$1::jsonb WHERE history_event_id=$2',[$this->json($input['response']),$row['response']]);
            $this->query("UPDATE public.core_history_event history SET event_payload=jsonb_set(history.event_payload,'{response_payload_sha256}',
                to_jsonb(encode(sha256(convert_to(receipt.response_payload::text,'UTF8')),'hex')))
                FROM public.core_relationship_response_input receipt WHERE history.id=receipt.history_event_id AND history.id=$1",[$row['response']]);
        }
        $this->query("UPDATE public.core_relationship_interaction_evaluation SET input_payload=$1::jsonb,
            input_sha256=encode(sha256(convert_to(($1::jsonb)::text,'UTF8')),'hex') WHERE id=$2",[$this->json($input),$row['evaluation']]);
        $this->query("UPDATE public.core_history_event history SET event_payload=jsonb_set(history.event_payload,'{evaluation_sha256}',to_jsonb(evaluation.input_sha256))
            FROM public.core_relationship_interaction_evaluation evaluation WHERE evaluation.id=$1 AND history.id=$2",[$row['evaluation'],$row['result']]);
    }
    public static function invalidSavedPairEvidence(): array {
        return array_combine([
            'receipt digest','receipt payload','frozen input','result digest','unready job','unprepared selection','narrator selection',
            'private policy','selection actor','parent receipt actor','parent receipt digest','parent frozen source','parent canonical request','parent route actor',
            'automatic activate parent',
            'unsupported cancellation','incomplete owner','retained wrong body','wrong runtime lane',
            'string scene sequence','oversized scene sequence','missing scene capability','scene timing','scene cell',
            'scene player','scene target','scene playthrough','scene audience','scalar scene audience','missing effective context',
        ],array_map(static fn(string $case): array=>[$case],[
            'receipt digest','receipt payload','frozen input','result digest','unready job','unprepared selection','narrator selection',
            'private policy','selection actor','parent receipt actor','parent receipt digest','parent frozen source','parent canonical request','parent route actor',
            'automatic activate parent',
            'unsupported cancellation','incomplete owner','retained wrong body','wrong runtime lane',
            'string scene sequence','oversized scene sequence','missing scene capability','scene timing','scene cell',
            'scene player','scene target','scene playthrough','scene audience','scalar scene audience','missing effective context',
        ]));
    }
    #[\PHPUnit\Framework\Attributes\DataProvider('invalidSavedPairEvidence')]
    public function testAcceptedNpcPairRejectsAlteredHistoricalProof(string $case): void {
        $fixture=$this->publishedNpcPair(true);['owner'=>$owner,'row'=>$row,'npc'=>$npc,'chain'=>$chain]=$fixture;
        $this->assertNotNull($this->savedPair($this->actorId,$npc['actor_id']));
        $this->assertNotNull($this->savedPair($npc['actor_id'],$this->actorId));
        $this->cancelRetainedOwner($owner,true);$this->admitRetainedNextTurn($owner);
        $input=json_decode(pg_fetch_assoc($this->query('SELECT input_payload FROM public.core_relationship_interaction_evaluation WHERE id=$1',[$row['evaluation']]))['input_payload'],true,flags:JSON_THROW_ON_ERROR);
        switch ($case) {
            case 'receipt digest':$this->query("UPDATE public.core_relationship_response_input SET response_sha256=repeat('0',64) WHERE history_event_id=$1",[$row['response']]);break;
            case 'receipt payload':$this->query("UPDATE public.core_relationship_response_input SET response_payload=jsonb_set(response_payload,'{entries,0,text}','\"Changed\"') WHERE history_event_id=$1",[$row['response']]);break;
            case 'frozen input':$this->query("UPDATE public.core_relationship_interaction_evaluation SET input_payload=jsonb_set(input_payload,'{context,snapshot_sequence}','1') WHERE id=$1",[$row['evaluation']]);break;
            case 'result digest':$this->query("UPDATE public.core_relationship_interaction_result SET result_payload=jsonb_set(result_payload,'{changes,0,state,aff}','99') WHERE history_event_id=$1",[$row['result']]);break;
            case 'unready job':$this->query("UPDATE public.core_worker_job SET state='cancelled' WHERE id=$1",[$row['job_id']]);break;
            case 'unprepared selection':$this->query('UPDATE public.core_rechat_selection SET prepared_at=NULL WHERE request_id=$1',[$owner['request_id']]);break;
            case 'narrator selection':$this->query("UPDATE public.core_rechat_selection SET role='narrator',actor_identity_id=NULL,npc_id=NULL,identity=NULL WHERE request_id=$1",[$owner['request_id']]);break;
            case 'private policy':$this->query("UPDATE public.core_rechat_chain SET policy=jsonb_set(policy,'{private}','true') WHERE id=$1",[$chain]);break;
            case 'selection actor':$this->query('UPDATE public.core_rechat_selection SET actor_identity_id=$1,identity=$2::jsonb WHERE request_id=$3',[$npc['actor_id'],$this->json($npc['identity']),$owner['request_id']]);break;
            case 'parent receipt actor':$this->query("UPDATE public.core_relationship_response_input SET actor_identity_id=$1 WHERE request_id='relationship-parent'",[$npc['actor_id']]);break;
            case 'parent receipt digest':$this->query("UPDATE public.core_relationship_response_input SET response_sha256=repeat('0',64) WHERE request_id='relationship-parent'");break;
            case 'parent frozen source':$this->query("UPDATE public.core_relationship_response_input SET response_payload=jsonb_set(response_payload,'{input_events,0,event,data}','\"Other input\"') WHERE request_id='relationship-parent'");
                $this->query("UPDATE public.core_history_event history SET event_payload=jsonb_set(history.event_payload,'{response_payload_sha256}',
                    to_jsonb(encode(sha256(convert_to(receipt.response_payload::text,'UTF8')),'hex'))) FROM public.core_relationship_response_input receipt
                    WHERE history.id=receipt.history_event_id AND receipt.request_id='relationship-parent'");break;
            case 'parent canonical request':$this->query("UPDATE public.core_protocol_event SET canonical_event=jsonb_set(canonical_event,'{context_sequence}','2') WHERE request_id='relationship-parent'");break;
            case 'parent route actor':$this->query("UPDATE public.core_dialogue_route SET speaker=$1::jsonb WHERE request_id='relationship-parent'",[$this->json($npc['identity'])]);break;
            case 'automatic activate parent':
                $parent=$this->parent;$parent['type']='activate';$parent['payload']=['source'=>'automatic'];
                $canonical=synth_protocol_canonical_json($parent);$hash=hash('sha256',$canonical);
                $receipt=json_decode(pg_fetch_assoc($this->query("SELECT response_payload FROM public.core_relationship_response_input WHERE request_id='relationship-parent'"))['response_payload'],true,flags:JSON_THROW_ON_ERROR);
                $receipt['request']=$parent;$receipt['request_sha256']=$hash;$receipt['input_events']=[];
                $this->query("UPDATE public.core_protocol_event SET canonical_event=$1::jsonb,event_type='activate',event_sha256=$2 WHERE request_id='relationship-parent'",[$canonical,$hash]);
                $this->query("UPDATE public.core_request_execution SET event_type='activate',request_sha256=$1 WHERE request_id='relationship-parent'",[$hash]);
                $this->query("UPDATE public.core_relationship_response_input SET response_payload=$1::jsonb WHERE request_id='relationship-parent'",[$this->json($receipt)]);
                $this->query("DELETE FROM public.core_relationship_response_source WHERE response_history_event_id IN (SELECT history_event_id FROM public.core_relationship_response_input WHERE request_id='relationship-parent')");
                $this->query("UPDATE public.core_history_event history SET event_payload=jsonb_set(history.event_payload,'{response_payload_sha256}',
                    to_jsonb(encode(sha256(convert_to(receipt.response_payload::text,'UTF8')),'hex'))) FROM public.core_relationship_response_input receipt
                    WHERE history.id=receipt.history_event_id AND receipt.request_id='relationship-parent'");break;
            case 'unsupported cancellation':$this->query("UPDATE public.core_request_execution SET error_code='relationship_lease_lost' WHERE request_id=$1",[$owner['request_id']]);break;
            case 'incomplete owner':$this->query("UPDATE public.core_request_execution SET state='claimed',error_code=NULL WHERE request_id=$1",[$owner['request_id']]);break;
            case 'retained wrong body':$this->query("UPDATE public.core_request_execution SET response_body=decode('00','hex') WHERE request_id=$1",[$owner['request_id']]);break;
            case 'wrong runtime lane':$input['owner']['runtime_variant']='vr';$this->replacePairFrozenInput($fixture,$input,true);break;
            case 'string scene sequence':$input['owner']['payload']['scene_context_sequence']='2';$this->replacePairFrozenInput($fixture,$input,true);break;
            case 'oversized scene sequence':$input['owner']['payload']['scene_context_sequence']=PHP_INT_MAX;$this->replacePairFrozenInput($fixture,$input,true);break;
            case 'missing scene capability':$input['owner']['capabilities']=array_values(array_diff($input['owner']['capabilities'],['dialogue.rechat.scene']));$this->replacePairFrozenInput($fixture,$input,true);break;
            case 'scene timing':$this->query("UPDATE public.core_runtime_context SET received_at=clock_timestamp()+INTERVAL '1 minute' WHERE snapshot_sequence=2");break;
            case 'missing effective context':$input['owner']['payload']['scene_context_sequence']=99;$this->replacePairFrozenInput($fixture,$input,true);break;
            default:
                $context=$input['context'];
                if ($case==='scene cell') $context['world']['scene']['cell']['form_id']='0x00018AA3';
                elseif ($case==='scene player') $context['player']['form_id']='0x00000015';
                elseif ($case==='scene target') $context['target']=$npc['identity'];
                elseif ($case==='scene playthrough') $context['playthrough_id']='other-saved-game';
                elseif ($case==='scene audience') $context['audience']=[];
                elseif ($case==='scalar scene audience') $context['audience']='unobserved';
                $input['context']=$context;$this->replacePairFrozenInput($fixture,$input);
                $this->query('UPDATE public.core_runtime_context SET context_payload=$1::jsonb WHERE snapshot_sequence=2',[$this->json($context)]);break;
        }
        $this->assertNull($this->savedPair($this->actorId,$npc['actor_id']),'Corrupt historical proof cannot retain the speaker direction.');
        $this->assertNull($this->savedPair($npc['actor_id'],$this->actorId),'Corrupt historical proof cannot retain the listener direction.');
    }
    public function testAcceptedNpcPairRemainsVisibleThroughLoadedAncestryAfterSourceGenerationChanges(): void {
        ['owner'=>$owner,'npc'=>$npc,'frontier'=>$frontier]=$this->publishedNpcPair(true);
        $this->cancelRetainedOwner($owner,true);$this->admitRetainedNextTurn($owner);
        $before=[$this->savedPair($this->actorId,$npc['actor_id']),$this->savedPair($npc['actor_id'],$this->actorId)];
        $this->assertNotNull($before[0]);$this->assertNotNull($before[1]);
        $loaded=$this->context;$loaded['snapshot_sequence']=1;$loaded['audience'][]=$npc['identity'];
        $loaded['loaded_context']=['session_id'=>$owner['session_id'],'generation'=>1,'context_sequence'=>3,'playthrough_id'=>$this->context['playthrough_id']];
        $this->query("UPDATE public.core_runtime_session SET active_generation=2,state='expired' WHERE session_id=$1",[$owner['session_id']]);
        $this->query("INSERT INTO public.core_runtime_session(session_id,playthrough_id,game,runtime_variant,client_version,runtime_version,active_generation,capabilities,state)
            VALUES('relationship-restored-session','relationship-dispatch-save','fo4','flat','fixture','fixture',1,'[]','active')");
        $this->query("INSERT INTO public.core_runtime_context(session_id,generation,snapshot_sequence,playthrough_id,player_identity_id,target_identity_id,audience_identity_ids,context_payload,history_event_id)
            VALUES('relationship-restored-session',1,1,'relationship-dispatch-save',$1,$2,$3::jsonb,$4::jsonb,$5)",
            [$this->playerId,$this->actorId,$this->json([$this->actorId,$npc['actor_id']]),$this->json($loaded),$frontier]);
        $selector=['protocol_version'=>2,'session_id'=>'relationship-restored-session','generation'=>1,'context_sequence'=>1,'runtime_variant'=>'flat'];
        $this->assertSame($before,[$this->savedPair($this->actorId,$npc['actor_id'],1,$selector),$this->savedPair($npc['actor_id'],$this->actorId,1,$selector)]);
        $wrong=$selector;$wrong['runtime_variant']='vr';$this->assertNull($this->savedPair($this->actorId,$npc['actor_id'],1,$wrong));
        $loaded['loaded_context']['playthrough_id']='other-saved-game';
        $this->query("UPDATE public.core_runtime_context SET context_payload=$1::jsonb WHERE session_id='relationship-restored-session'",[$this->json($loaded)]);
        $this->assertNull($this->savedPair($this->actorId,$npc['actor_id'],1,$selector));$this->assertNull($this->savedPair($npc['actor_id'],$this->actorId,1,$selector));
    }
    public static function heardReceiptStates(): array { return [['spoken','audio_completed'],['presented','text_presented']]; }

    // Accepted receipt attribution survives revoked replay bytes; matching names cannot substitute for its actor key.
    #[\PHPUnit\Framework\Attributes\DataProvider('heardReceiptStates')]
    public function testHeardReceiptRetainsCanonicalSpeakerAfterReplayIsCleared(string $state,string $outcome): void
    {
        require_once dirname(__DIR__,2).'/core/entities/dialogue.php';
        require_once dirname(__DIR__,2).'/core/dbmanager/repositories/SaveRepository.php';
        require_once dirname(__DIR__,2).'/managers/ContextManager/Native/synth_history_speech.php';
        $speaker=$this->context['target'];$speaker['display_name']='The Narrator';
        $other=$speaker;$other['form_id']='0x0000AAAA';$otherId=$this->identity($other);
        foreach([1,2,3] as $sequence) {
            $context=$this->context;$context['snapshot_sequence']=$sequence;$context['target']=$speaker;$context['audience']=[$speaker,$other];
            $this->query('UPDATE public.core_runtime_context SET context_payload=$1::jsonb,audience_identity_ids=$2::jsonb
                WHERE session_id=$3 AND snapshot_sequence=$4',[$this->json($context),$this->json([$this->actorId,$otherId]),$this->parent['session_id'],$sequence]);
        }
        $source=$this->parent;$source['request_id']='heard-source';$source['capabilities'][]='dialogue.delivery_receipts';$this->request($source);
        $receipt=$source;$receipt['request_id']='heard-receipt';$receipt['type']='speech_receipt';
        $receipt['payload']=['dialogue_request_id'=>$source['request_id'],'line_id'=>'heard-source:dialogue:1','character'=>$speaker,'outcome'=>$outcome];
        $this->request($receipt);
        $wire=$this->json(['schema'=>'synth.response.line.v2','protocol_version'=>2,'game'=>'fo4','request_id'=>$source['request_id'],
            'turn_id'=>$source['turn_id'],'generation'=>1,'context_sequence'=>1,'runtime_variant'=>'flat','line_id'=>'heard-source:dialogue:1',
            'type'=>'dialogue','payload'=>['speaker'=>$speaker,'text'=>'Retained A.','receipt_required'=>true]])."\n";
        $this->query("INSERT INTO public.core_dialogue_route(session_id,request_id,line_id,line_sha256,generation,context_sequence,
            speaker,listener_state,listener,utterance_id) VALUES($1,$2,'heard-source:dialogue:1',$3,1,1,$4::jsonb,'addressed',$5::jsonb,'speech-tts-A')",
            [$source['session_id'],$source['request_id'],hash('sha256',$wire),$this->json($speaker),$this->json($this->context['player'])]);
        $this->query("INSERT INTO public.core_dialogue_utterance(session_id,request_id,line_id,turn_id,generation,context_sequence,
            speaker_identity_id,character_id,text,text_sha256,state,receipt_request_id,receipt_at)
            VALUES($1,$2,'heard-source:dialogue:1',$3,1,1,$4,$5,'Retained A.',$6,$7,'heard-receipt',NOW())",
            [$source['session_id'],$source['request_id'],$source['turn_id'],$this->actorId,\Synth\Core\CharacterKey::of($speaker),hash('sha256','Retained A.'),$state]);
        $payload=['type'=>'chat','data'=>'The Narrator: Retained A. (talking to Nora)','people'=>'|Nora|The Narrator|',
            'delivery_state'=>$state,'utterance_id'=>'speech-tts-A','gamets'=>1000,'localts'=>1000,'ts'=>1000,'rowid'=>930001];
        $history=(int)pg_fetch_assoc($this->query("INSERT INTO public.core_history_event(session_id,generation,context_sequence,request_id,
            playthrough_id,eventlog_rowid,event_payload) VALUES($1,1,1,$2,'relationship-dispatch-save',930001,$3::jsonb) RETURNING id",
            [$source['session_id'],$source['request_id'],$this->json($payload)]))['id'];
        $this->query("UPDATE public.core_request_execution SET state='cancelled',error_code='turn_cancelled',response_body=NULL WHERE request_id='heard-source'");
        $this->query("UPDATE public.core_runtime_context SET history_event_id=$1 WHERE snapshot_sequence=3",[$history]);
        $reader=$this->parent;$reader['request_id']='heard-reader';$reader['turn_id']='heard-reader-turn';$reader['context_sequence']=3;$this->request($reader);
        $this->query('UPDATE public.core_runtime_session SET active_turn_id=$1,active_turn_sequence=3',[$reader['turn_id']]);
        $GLOBALS['SYNTH_REQUEST_EVENT']=['json'=>$reader];
        $rows=$this->database->fetchAll(synth_protocol_history_cte($this->database,$reader,'The Narrator')." SELECT * FROM native_history WHERE type='chat'");
        $this->assertCount(1,$rows);$this->assertSame((string)$this->actorId,$rows[0]['speaker_identity_id']);
        $proof=synth_history_speech_routes($this->database,$reader,'The Narrator',$rows)[$history];
        $this->assertSame('npc',$proof['role']);$this->assertSame($this->actorId,$proof['speaker_identity_id']);
        $talk=new \Synth\Core\SaveRepository($this->database);
        $chat=static fn(array $rows): array => array_values(array_filter($rows,static fn(array $row): bool => $row['type']==='chat'));
        $this->assertSame('1',$chat($talk->conversationRows($reader,'The Narrator',['spoken','presented'],20))[0]['own']);
        $old=$reader;$old['context_sequence']=1;$this->assertSame([],$chat($talk->conversationRows($old,'The Narrator',['spoken','presented'],20)));
        $this->query("UPDATE public.core_dialogue_utterance SET text_sha256=repeat('0',64) WHERE request_id='heard-source'");
        $this->assertSame([],$chat($talk->conversationRows($reader,'The Narrator',['spoken','presented'],20)),'invalid text proof cannot borrow same-name attribution');
    }

    public function testEarlyRelationshipSourceProjectionRetainsExactVisibilityAndSavedCutoffs(): void
    {
        $row=920000;
        foreach(['inputtext','inputtext_s','chat','backgroundchat','narration','world_context','infoaction'] as $type) {
            foreach(['received','emitted','spoken','presented','derived'] as $delivery) {
                $payload=['type'=>$type,'data'=>'Piper Wright: Synthetic projection boundary.','people'=>'|Nora|Piper Wright|',
                    'delivery_state'=>$delivery,'gamets'=>1000,'localts'=>1000,'ts'=>1000,'rowid'=>++$row];
                $this->query("INSERT INTO public.core_history_event(session_id,generation,context_sequence,request_id,playthrough_id,eventlog_rowid,event_payload)
                    VALUES('relationship-dispatch-session',1,2,'relationship-parent','relationship-dispatch-save',$1,$2::jsonb)",[$row,$this->json($payload)]);
            }
        }
        $this->query("UPDATE public.core_runtime_context SET history_event_id=(SELECT max(id) FROM public.core_history_event)
            WHERE session_id='relationship-dispatch-session' AND snapshot_sequence=2");
        foreach([1,2] as $sequence) {
            $event=$this->parent;$event['context_sequence']=$sequence;
            $cte=synth_relationship_visible_cte($this->database,$event);
            $columns='history_event_id,reader_identity_id,type,data,people,source_location';
            $ordinary=$this->database->fetchAll($cte." SELECT $columns FROM relationship_graph_history
                WHERE type IN ('inputtext','inputtext_s','chat','backgroundchat','narration') AND delivery_state IN ('received','emitted','spoken','presented')
                ORDER BY history_event_id,reader_identity_id");
            $early=$this->database->fetchAll($cte." SELECT $columns FROM relationship_graph_source_history ORDER BY history_event_id,reader_identity_id");
            $this->assertSame($ordinary,$early);
            if($sequence===1)$this->assertCount(1,$early);else $this->assertGreaterThan(1,count($early));
        }
        $this->query("UPDATE public.core_history_event SET event_payload=jsonb_set(event_payload,'{people}','\"|Uninformed|\"'::jsonb)
            WHERE eventlog_rowid>920000");
        $event=$this->parent;$event['context_sequence']=2;$cte=synth_relationship_visible_cte($this->database,$event);
        $this->assertSame('1',$this->database->fetchOne($cte.' SELECT count(*) AS n FROM relationship_graph_source_history')['n']);
    }

    public function testPairDispatchDoesNotAttachOlderSpeechToNewerOwner(): void {
        $fixture=$this->publishedNpcPair(true,true);
        $this->assertNotSame($fixture['older']['history_event_id'],$fixture['row']['response']);
        $this->assertNotNull($this->savedPair($this->actorId,$fixture['npc']['actor_id']));
        $this->assertNotNull($this->savedPair($fixture['npc']['actor_id'],$this->actorId));
        $GLOBALS['SYNTH_REQUEST_EVENT']=['json'=>$fixture['owner']];
        $this->assertNull(synth_relationship_capture_interaction_evaluation($this->database,
            intval($fixture['older']['history_event_id']),0,'Synthetic exact-owner guard'));
    }

    private function acceptedDeferredPublicPairFixture(): array {
        $fixture=$this->publishedNpcPair(true,true);$row=$fixture['row'];$older=$fixture['older'];
        $input=json_decode(pg_fetch_assoc($this->query('SELECT input_payload FROM public.core_relationship_interaction_evaluation WHERE id=$1',[$row['evaluation']]))['input_payload'],true);
        $input['response']=json_decode($older['response_payload'],true);
        $input['interaction']['response_id']=intval($older['history_event_id']);
        $input['lines']=[['entry_index'=>0,'entry'=>$input['response']['entries'][0]]];
        $this->replacePairFrozenInput($fixture,$input);
        // Reconstruct the previously accepted legacy binding, without calling the repaired writer.
        $this->query('UPDATE public.core_relationship_interaction_evaluation SET response_history_event_id=$1 WHERE id=$2',[$older['history_event_id'],$row['evaluation']]);
        $this->query("UPDATE public.core_relationship_revision SET input_payload=jsonb_set(input_payload,'{sources}',jsonb_build_array($1::bigint))
            WHERE interaction_result_history_event_id=$2",[$older['history_event_id'],$row['result']]);
        $this->query("UPDATE public.core_relationship_revision SET input_hash=encode(sha256(convert_to(input_payload::text,'UTF8')),'hex')
            WHERE interaction_result_history_event_id=$1",[$row['result']]);
        $this->query("UPDATE public.core_history_event h SET event_payload=jsonb_set(h.event_payload,'{relationship_input_sha256}',to_jsonb(r.input_hash))
            FROM public.core_relationship_revision r WHERE r.history_event_id=h.id AND r.interaction_result_history_event_id=$1",[$row['result']]);
        $this->query('UPDATE public.core_relationship_revision_source d SET source_history_event_id=$1 FROM public.core_relationship_revision r
            WHERE r.history_event_id=d.relationship_history_event_id AND r.interaction_result_history_event_id=$2',[$older['history_event_id'],$row['result']]);
        return $fixture;
    }
    public function testAcceptedDeferredPublicPairRetainsExactEvidence(): void {
        $fixture=$this->acceptedDeferredPublicPairFixture();$npc=$fixture['npc'];
        $before=[$this->savedPair($this->actorId,$npc['actor_id']),$this->savedPair($npc['actor_id'],$this->actorId)];
        $this->assertNotNull($before[0],'A ready historical public source needs independent evaluator and speech proof.');
        $this->assertNotNull($before[1]);
        $this->assertSame($fixture['row']['result'],$before[0]['interaction_result_history_event_id']);
        $this->assertNull($this->savedPair($this->actorId,$npc['actor_id'],2),'An earlier frontier cannot acquire the later paired result.');
        $this->assertNull($this->savedPair($npc['actor_id'],$this->actorId,2));
        $this->cancelRetainedOwner($fixture['owner'],true);$this->admitRetainedNextTurn($fixture['owner']);
        $after=[$this->savedPair($this->actorId,$npc['actor_id']),$this->savedPair($npc['actor_id'],$this->actorId)];
        $diagnostic=[];
        if ($after!==$before) {
            $cte=synth_relationship_visible_cte($this->database,$this->savedSelector(),false,$this->actorId);
            foreach (['interaction_rechat_response','interaction_rechat_prepared','interaction_rechat_parent','interaction_rechat_provenance','interaction_result_execution'] as $stage)
                $diagnostic[$stage]=$this->database->fetchOne($cte.' SELECT count(*) AS n FROM '.$stage)['n'];
            $diagnostic['source']=$this->database->fetchOne('SELECT state,error_code,response_body IS NULL AS cleared FROM public.core_request_execution WHERE request_id=\'older-addressed-root\'');
            $diagnostic['source_graph']=$this->database->fetchOne($cte.' SELECT count(*) AS n FROM relationship_graph_responses WHERE history_event_id='.intval($fixture['older']['history_event_id']))['n'];
        }
        $this->assertSame($before,$after,json_encode($diagnostic));
    }
    public static function deferredProofMutations(): array {
        return [['source digest'],['source payload'],['private owner'],['unready job']];
    }
    #[\PHPUnit\Framework\Attributes\DataProvider('deferredProofMutations')]
    public function testAcceptedDeferredPublicPairRejectsUnprovenEvidence(string $case): void {
        $fixture=$this->acceptedDeferredPublicPairFixture();$npc=$fixture['npc'];
        switch($case) {
            case 'source digest':$this->query("UPDATE public.core_relationship_response_input SET response_sha256=repeat('a',64) WHERE history_event_id=$1",[$fixture['older']['history_event_id']]);break;
            case 'source payload':$this->query("UPDATE public.core_relationship_response_input SET response_payload=jsonb_set(response_payload,'{entries,0,text}','\"altered\"'::jsonb) WHERE history_event_id=$1",[$fixture['older']['history_event_id']]);break;
            case 'private owner':$this->query("UPDATE public.core_rechat_chain SET policy=jsonb_set(policy,'{private}','true') WHERE id=$1",[$fixture['chain']]);break;
            case 'unready job':$this->query("UPDATE public.core_worker_job SET state='failed' WHERE id=$1",[$fixture['row']['job_id']]);break;
        }
        $this->assertNull($this->savedPair($this->actorId,$npc['actor_id']));
        $this->assertNull($this->savedPair($npc['actor_id'],$this->actorId));
    }
    public function testAcceptedDeferredPublicPairSurvivesLoadedAncestryAndRejectsForeignSave(): void {
        ['owner'=>$owner,'npc'=>$npc,'frontier'=>$frontier]=$this->acceptedDeferredPublicPairFixture();
        $this->cancelRetainedOwner($owner,true);$this->admitRetainedNextTurn($owner);
        $before=[$this->savedPair($this->actorId,$npc['actor_id']),$this->savedPair($npc['actor_id'],$this->actorId)];
        $this->assertNotNull($before[0]);$this->assertNotNull($before[1]);
        $loaded=$this->context;$loaded['snapshot_sequence']=1;$loaded['audience'][]=$npc['identity'];
        $loaded['loaded_context']=['session_id'=>$owner['session_id'],'generation'=>1,'context_sequence'=>3,'playthrough_id'=>$this->context['playthrough_id']];
        $this->query("UPDATE public.core_runtime_session SET active_generation=2,state='expired' WHERE session_id=$1",[$owner['session_id']]);
        $this->query("INSERT INTO public.core_runtime_session(session_id,playthrough_id,game,runtime_variant,client_version,runtime_version,active_generation,capabilities,state)
            VALUES('relationship-restored-session','relationship-dispatch-save','fo4','flat','fixture','fixture',1,'[]','active')");
        $this->query("INSERT INTO public.core_runtime_context(session_id,generation,snapshot_sequence,playthrough_id,player_identity_id,target_identity_id,audience_identity_ids,context_payload,history_event_id)
            VALUES('relationship-restored-session',1,1,'relationship-dispatch-save',$1,$2,$3::jsonb,$4::jsonb,$5)",
            [$this->playerId,$this->actorId,$this->json([$this->actorId,$npc['actor_id']]),$this->json($loaded),$frontier]);
        $selector=['protocol_version'=>2,'session_id'=>'relationship-restored-session','generation'=>1,'context_sequence'=>1,'runtime_variant'=>'flat'];
        $this->assertSame($before,[$this->savedPair($this->actorId,$npc['actor_id'],1,$selector),$this->savedPair($npc['actor_id'],$this->actorId,1,$selector)]);
        $wrong=$selector;$wrong['runtime_variant']='vr';$this->assertNull($this->savedPair($this->actorId,$npc['actor_id'],1,$wrong));
        $loaded['loaded_context']['playthrough_id']='other-saved-game';
        $this->query("UPDATE public.core_runtime_context SET context_payload=$1::jsonb WHERE session_id='relationship-restored-session'",[$this->json($loaded)]);
        $this->assertNull($this->savedPair($this->actorId,$npc['actor_id'],1,$selector));$this->assertNull($this->savedPair($npc['actor_id'],$this->actorId,1,$selector));
    }

}
