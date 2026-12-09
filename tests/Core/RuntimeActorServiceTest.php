<?php declare(strict_types=1);

require_once dirname(__DIR__).'/Fixtures/DatabaseTestCase.php';

use Synth\Core\DbManager\Dao\ContextEventDao;
use Synth\Core\DbManager\Dao\NpcRuntimeActorDao;
use Synth\Core\DbManager\Dao\PluginManifestRevisionDao;
use Synth\Managers\NpcRegistration\RuntimeActorService;
use Synth\Managers\ReferenceResolver\PendingReferences;
use Synth\Managers\ReferenceResolver\ReferenceResolver;

// identity.runtime_actors end to end below the HTTP layer: the session check, register (registered, existing, re_adopted,
// registry_full, rebind_required), retire and sync results, a deferred context reference that resolves when its actor
// registers, the init manifest record, and the latest manifest revision after a load order returns.
final class RuntimeActorServiceTest extends DatabaseTestCase
{
    private const PT = 'pt-p04-service';
    private const SESSION = 'sess-p04-service';
    private const ID1 = '3e2f4051-6273-4d84-9e95-a6f708192a3b';
    private const ID2 = '4f405162-7384-4e95-8fa6-b7081920a3b4';
    private const ID3 = '50516273-8495-4fa6-a0b7-c81920a3b4c5';
    private const CAPS = ['identity.runtime_actors', 'dialogue.turn_ownership'];

    private function session(sql $db, array $capabilities = self::CAPS, string $playthrough = self::PT): void
    {
        $db->execQuery('DELETE FROM public.core_runtime_session WHERE session_id = $1', [self::SESSION]);
        $db->execQuery("INSERT INTO public.core_runtime_session (session_id, playthrough_id, game, runtime_variant, client_version,
            runtime_version, active_generation, capabilities) VALUES ($1, $2, 'fo4', 'flat', '1.0.0', '1.10.163', 1, CAST($3 AS jsonb))",
            [self::SESSION, $playthrough, json_encode($capabilities)]);
    }

    private function event(string $type, array $payload, int $generation = 1): array
    {
        return ['protocol_version' => 2, 'type' => $type, 'session_id' => self::SESSION, 'generation' => $generation,
            'context_sequence' => 0, 'payload' => ['playthrough_id' => self::PT] + $payload];
    }

    private function actor(string $id, string $form, string $name, array $extra = []): array
    {
        return ['runtime_actor_id' => $id, 'form_id' => $form, 'name' => $name] + $extra;
    }

    private function clean(sql $db): void
    {
        $db->execQuery('DELETE FROM public.core_npc_runtime_actor WHERE playthrough_id = $1', [self::PT]);
        $db->execQuery('DELETE FROM public.core_context_event WHERE sess = $1', [self::PT]);
        $db->execQuery('DELETE FROM public.core_plugin_manifest_revision WHERE playthrough_id = $1', [self::PT]);
    }

    public function testRegisterResultsAndSessionRefusals(): void
    {
        $db = new sql();
        try {
            $this->clean($db);
            $this->session($db, ['dialogue.turn_ownership']);
            $service = RuntimeActorService::over($db, 3);
            $register = fn (array $actor) => $service->handle($this->event('runtime_actor_register', ['actor' => $actor]))[0];

            $this->assertSame(['register', 'rejected', 'session_inactive'], array_values(array_intersect_key(
                $register($this->actor(self::ID1, '0xFF004001', 'Settler')), ['operation' => 1, 'status' => 1, 'reason' => 1])),
                'a session that did not negotiate the capability is refused');
            $this->assertNull(NpcRuntimeActorDao::current($db)->find(self::PT, self::ID1));

            $this->session($db);
            $first = $register($this->actor(self::ID1, '0xFF004001', 'Settler', ['fingerprint' => str_repeat('cd', 32)]));
            $this->assertSame('registered', $first['status']);
            $this->assertMatchesRegularExpression('/^chr:[1-9][0-9]*$/', $first['actor_ref']);
            $again = $register($this->actor(self::ID1, '0xFF004002', 'Settler'));
            $this->assertSame(['existing', $first['actor_ref']], [$again['status'], $again['actor_ref']]);

            NpcRuntimeActorDao::current($db)->setStatus(self::PT, self::ID1, 'not_in_save');
            $adopted = $register($this->actor(self::ID2, '0xFF004003', 'Settler', ['fingerprint' => str_repeat('cd', 32),
                'claim_hint' => ['last_form_id' => '0xFF004002']]));
            $this->assertSame(['re_adopted', $first['actor_ref']], [$adopted['status'], $adopted['actor_ref']]);
            $rebind = $register($this->actor(self::ID1, '0xFF004004', 'Settler'));
            $this->assertSame(['rejected', 'rebind_required'], [$rebind['status'], $rebind['reason']], 'a replaced id is never reused');
            $this->assertArrayNotHasKey('actor_ref', $rebind);

            $service->handle($this->event('runtime_actor_register', ['actor' => $this->actor(self::ID3, '0xFF004005', 'Third')]));
            $full = $register($this->actor('61627384-95a6-4b7c-81d2-e3f405162738', '0xFF004006', 'Fourth'));
            $this->assertSame(['rejected', 'registry_full'], [$full['status'], $full['reason']]);

            $other = $this->event('runtime_actor_retire', ['runtime_actor_id' => self::ID3, 'reason' => 'deleted']);
            $other['payload']['playthrough_id'] = 'pt-other';
            $mismatch = $service->handle($other);
            $this->assertSame('playthrough_mismatch', $mismatch[0]['reason']);
            $stale = $service->handle($this->event('runtime_actor_retire', ['runtime_actor_id' => self::ID3, 'reason' => 'deleted'], 2));
            $this->assertSame('session_inactive', $stale[0]['reason'], 'an old generation is refused');
        } finally {
            $db->close();
        }
    }

    public function testRetireSyncAndBatchResults(): void
    {
        $db = new sql();
        try {
            $this->clean($db);
            $this->session($db);
            $service = RuntimeActorService::over($db);
            $batch = $service->handle($this->event('runtime_actor_register', ['actors' => [
                $this->actor(self::ID1, '0xFF005001', 'A'), $this->actor(self::ID2, '0xFF005002', 'B')]]));
            $this->assertSame(['registered', 'registered'], array_column($batch, 'status'));

            $sync = $service->handle($this->event('runtime_actor_sync', ['actors' => [
                ['runtime_actor_id' => self::ID1, 'form_id' => '0xFF005002'], ['runtime_actor_id' => self::ID3, 'form_id' => '0xFF005009']]]))[0];
            $this->assertSame(['sync', 'synced', 1, 1, 1], [$sync['operation'], $sync['status'], $sync['rebound'], $sync['not_in_save'], $sync['ignored']],
                'a listed actor may take a form id another actor held');
            $dao = NpcRuntimeActorDao::current($db);
            $this->assertSame(['FF005002', 'active', 'not_in_save'], [$dao->find(self::PT, self::ID1)->getLastFormId(),
                $dao->find(self::PT, self::ID1)->getStatus(), $dao->find(self::PT, self::ID2)->getStatus()]);

            $unknown = $service->handle($this->event('runtime_actor_retire', ['runtime_actor_id' => self::ID3, 'reason' => 'deleted']))[0];
            $this->assertSame(['rejected', 'unknown_actor'], [$unknown['status'], $unknown['reason']]);
            $retired = $service->handle($this->event('runtime_actor_retire', ['runtime_actor_id' => self::ID1, 'reason' => 'deleted']))[0];
            $this->assertSame(['retired', null], [$retired['status'], $retired['reason']]);
            $this->assertSame('retired', $dao->find(self::PT, self::ID1)->getStatus());
        } finally {
            $db->close();
        }
    }

    public function testDeferredReferenceResolvesWhenTheActorRegisters(): void
    {
        $db = new sql();
        try {
            $this->clean($db);
            $this->session($db);
            $resolver = ReferenceResolver::over($db);
            $pending = new PendingReferences(ContextEventDao::current($db), $resolver);
            $reference = ['reference_kind' => 'runtime_actor', 'runtime_actor_id' => strtoupper(self::ID1), 'form_id' => '0xFF006001',
                'origin_plugin' => 'Fallout4.esm', 'display_name' => 'Settler'];
            $metadata = $pending->forContext(self::PT, ['target' => $reference, 'audience' => [$reference]]);
            $this->assertCount(2, $metadata['unresolved_references']);
            $this->assertSame(['target', 'runtime_actor_unregistered'], [$metadata['unresolved_references'][0]['role'],
                $metadata['unresolved_references'][0]['reason']]);
            $row = pg_fetch_assoc($db->execQuery("INSERT INTO public.core_context_event (rowid, type, data, sess, gamets, localts, context_metadata)
                VALUES (nextval('public.eventlog_rowid_seq'), 'world_context', 'p04', $1, 1, 1, CAST($2 AS jsonb)) RETURNING rowid",
                [self::PT, json_encode($metadata)]));
            $rowid = (int) $row['rowid'];
            $this->assertSame(2, ContextEventDao::current($db)->pendingReferenceCount(self::PT));
            require_once dirname(__DIR__, 2).'/core/dbmanager/repositories/CharacterRepository.php';
            $characters = new \Synth\Core\CharacterRepository($db);
            $this->assertSame('runtime_actor_unregistered', $characters->runtimeTargetReason(self::PT, $reference),
                'an unregistered runtime talk target is refused with the resolver reason');

            $result = RuntimeActorService::over($db)->handle($this->event('runtime_actor_register',
                ['actor' => $this->actor(self::ID1, '0xFF006001', 'Settler')]))[0];
            $this->assertSame('registered', $result['status']);
            $after = ContextEventDao::current($db)->contextMetadata($rowid);
            $this->assertArrayNotHasKey('unresolved_references', $after, 'every pending entry for the actor resolved');
            $this->assertSame([(int) substr($result['actor_ref'], 4)], array_values(array_unique(array_column($after['resolved_references'], 'character_id'))));
            $this->assertSame(0, ContextEventDao::current($db)->pendingReferenceCount(self::PT));
            $this->assertNull($characters->runtimeTargetReason(self::PT, $reference), 'a registered one resolves (and is still not admitted)');

            $now = $pending->forContext(self::PT, ['target' => $reference]);
            $this->assertArrayNotHasKey('unresolved_references', $now, 'a registered actor resolves at once');
            $this->assertSame('runtime_actor', $now['resolved_references'][0]['reference_type']);
        } finally {
            $db->close();
        }
    }

    public function testInitManifestIsRecordedCarriedAndLatestFollowsTheLoadOrder(): void
    {
        $db = new sql();
        try {
            $this->clean($db);
            $db->execQuery('DELETE FROM public.core_plugin_manifest_revision WHERE playthrough_id = $1', ['unbound:flat']);
            $base = [['plugin_name' => 'Fallout4.esm', 'is_light' => false, 'compile_index' => 0]];
            $dlc = array_merge($base, [['plugin_name' => 'DLCRobot.esm', 'is_light' => false, 'compile_index' => 1]]);
            $init = fn (array $plugins) => ['runtime_variant' => 'flat', 'payload' => ['plugins' => $plugins]];

            $db->execQuery('BEGIN');
            ReferenceResolver::recordInitManifest($db, 'unbound:flat', $init($base));
            ReferenceResolver::carryManifest($db, 'unbound:flat', self::PT);
            $db->execQuery('COMMIT');
            $revisions = PluginManifestRevisionDao::current($db);
            $first = $revisions->latest(self::PT);
            $this->assertNotNull($first, 'the init plugin list is recorded and carried to the bound playthrough');
            $this->assertSame(ReferenceResolver::initManifestMessage($base, 'flat')['manifest_sha256'], $first->getManifestSha256());

            $db->execQuery('BEGIN');
            ReferenceResolver::recordInitManifest($db, self::PT, $init($dlc));
            $db->execQuery('COMMIT');
            usleep(10000);
            $db->execQuery('BEGIN');
            ReferenceResolver::recordInitManifest($db, self::PT, $init($base));
            ReferenceResolver::recordInitManifest($db, self::PT, $init([['plugin_name' => "bad\nname", 'compile_index' => 0]]));
            $db->execQuery('COMMIT');
            $this->assertSame($first->getManifestSha256(), PluginManifestRevisionDao::current($db)->latest(self::PT)->getManifestSha256(),
                'returning to an earlier load order makes that revision the latest again; an invalid list changes nothing');
        } finally {
            $db->close();
        }
    }
}
