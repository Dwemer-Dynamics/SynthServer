<?php declare(strict_types=1);

require_once dirname(__DIR__).'/Fixtures/DatabaseTestCase.php';

use Synth\Core\Doctrine\EntityManagerFactory;

// The location catalog tables and the authored relationship table: their DAOs, bounds and database checks.
final class NewStorageTest extends DatabaseTestCase
{
    private function boot(sql $db): void
    {
        $entities = EntityManagerFactory::forSharedSession($db);
        require_once dirname(__DIR__, 2).'/core/dbmanager/Database.php';
        \Synth\Core\DbManager\Database::bootWith($entities);
    }

    public function testLocationCatalogStoresMarkersStateAndAncestry(): void
    {
        $db = new sql();
        try {
            $this->boot($db);
            $locations = \Synth\Core\DbManager\Dao\LocationDao::shared();
            $world = \Synth\Core\DbManager\Dao\WorldspaceDao::shared()->upsert(['plugin' => 'Fallout4.esm', 'baseid' => 0x3C]);
            $this->assertSame($world, \Synth\Core\DbManager\Dao\WorldspaceDao::shared()->upsert(['plugin' => 'fallout4.esm', 'baseid' => 0x3C, 'name' => 'Commonwealth']));
            $this->assertSame($world, (int) \Synth\Core\DbManager\Dao\WorldspaceDao::shared()->findByRef('FALLOUT4.ESM', 0x3C)->toArray()['map_worldspace_id'], 'a worldspace maps to itself by default');

            $root = $locations->upsert(['plugin' => 'Fallout4.esm', 'baseid' => 1, 'name' => 'Commonwealth', 'keywords' => ['LocTypeRegion']]);
            $child = $locations->upsert(['plugin' => 'fallout4.esm', 'baseid' => 2, 'name' => 'Sanctuary', 'parent_plugin' => 'Fallout4.esm', 'parent_baseid' => 1, 'tags' => ['settlement']]);
            $this->assertSame($child, $locations->upsert(['plugin' => 'fallout4.esm', 'baseid' => 2, 'name' => 'Sanctuary Hills']), 'the same reference updates, it never duplicates');
            $db->execQuery("UPDATE public.core_location SET parent_location_id = $root WHERE location_id = $child");
            $this->assertSame(['Sanctuary Hills', 'Commonwealth'], array_column($locations->ancestry($child), 'name'));
            $this->assertCount(1, $locations->ancestry($child, 1));
            $found = \Synth\Core\Entities\System\Location::fromMapped($locations->findByRef('Fallout4.ESM', 2))->toArray();
            $this->assertSame(['Sanctuary Hills', 'game', 'none', ['settlement']], [$found['name'], $found['kind'], $found['position_source'], $found['tags']]);

            $marker = ['marker_type' => 'map_marker', 'plugin' => 'Fallout4.esm', 'baseid' => 77, 'worldspace_id' => $world, 'x' => 12.5, 'y' => -3.0, 'z' => 0.0];
            $this->assertSame(2, $locations->replaceMarkers($child, [$marker, ['marker_type' => 'location_center', 'plugin' => 'fallout4.esm', 'baseid' => 78, 'interior' => true]]));
            $this->assertSame(1, $locations->replaceMarkers($child, [$marker]), 'a record replaces its markers');
            $this->assertSame('1', (string) $db->fetchOne("SELECT count(*) AS n FROM public.core_location_marker WHERE location_id = $child")['n']);

            $states = \Synth\Core\DbManager\Dao\LocationStateDao::shared();
            $states->observe('pt-1', $child, true, null);
            $states->observe('pt-1', $child, null, true);
            $state = $states->find('pt-1', $child)->toArray();
            $this->assertSame([true, true], [$state['cleared'], $state['discovered']], 'a null never overwrites a known value');
            $this->assertNull($states->find('pt-2', $child));

            foreach ([
                "INSERT INTO public.core_location (plugin, baseid, name, map_x, map_y) VALUES ('a.esm', 1, 'X', 0, 0)",
                "INSERT INTO public.core_location (plugin, baseid, name, map_x) VALUES ('a.esm', 2, 'X', 5)",
                "INSERT INTO public.core_location (plugin, baseid, name) VALUES ('A.ESM', 3, 'X')",
                "INSERT INTO public.core_location_marker (location_id, marker_type, plugin, baseid, interior, worldspace_id) VALUES ($child, 'workshop', 'a.esm', 9, true, $world)",
            ] as $sql) {
                $this->assertFalse($this->tryStatement($db, $sql), "must be refused: $sql");
            }
            $db->execQuery("DELETE FROM public.core_location WHERE location_id = $child");
            $this->assertSame('0', (string) $db->fetchOne("SELECT count(*) AS n FROM public.core_location_marker WHERE location_id = $child")['n'], 'markers cascade');
        } finally {
            $db->close();
        }
    }

    public function testAuthoredRelationshipsAreRevisionedBoundedAndPromptSafe(): void
    {
        $db = new sql();
        try {
            $this->boot($db);
            $dao = \Synth\Core\DbManager\Dao\RelationshipConfigDao::shared();
            $this->assertTrue($dao->create('pt-1', 10, 11, ['relation_detail' => 'Old friends', 'private_notes' => 'secret', 'automatic_updates_locked' => true, 'baseline_affinity' => 40]));
            $this->assertFalse($dao->create('pt-1', 10, 11, []), 'a pair is created once');
            $row = \Synth\Core\Entities\System\RelationshipConfig::fromMapped($dao->read('pt-1', 10, 11))->toArray();
            $this->assertSame([1, 1, 0, true, 40], [$row['revision'], $row['affinity_baseline_revision'], $row['type_baseline_revision'], $row['automatic_updates_locked'], $row['baseline_affinity']]);
            $this->assertNull($dao->read('pt-1', 11, 10), 'pairs are directed');
            $this->assertNull($dao->read('pt-2', 10, 11), 'rows are playthrough scoped');

            $safe = $dao->readForPrompt('pt-1', 10, [11, 12]);
            $this->assertSame([11], array_keys($safe));
            $this->assertArrayNotHasKey('private_notes', $safe[11]);
            $this->assertArrayNotHasKey('automatic_updates_locked', $safe[11]);
            $this->assertSame('Old friends', $dao->readPromptSafe('pt-1', 10, 11)['relation_detail']);
            $this->assertSame([], $dao->readForPrompt('pt-1', 10, []));

            $this->assertSame('accepted', $dao->update('pt-1', 10, 11, ['custom_info' => 'Met at the vault', 'baseline_type' => 'friends'], 1));
            $this->assertSame('stale_revision', $dao->update('pt-1', 10, 11, ['custom_info' => 'lost update'], 1));
            $this->assertSame('not_found', $dao->update('pt-1', 10, 99, ['custom_info' => 'x'], 1));
            $row = \Synth\Core\Entities\System\RelationshipConfig::fromMapped($dao->read('pt-1', 10, 11))->toArray();
            $this->assertSame([2, 1, 2, 'Met at the vault'], [$row['revision'], $row['affinity_baseline_revision'], $row['type_baseline_revision'], $row['custom_info']],
                'a changed baseline records the revision it was set at');
            $this->assertSame('revision_exhausted', $dao->update('pt-1', 10, 11, ['custom_info' => 'x'], PHP_INT_MAX));

            foreach ([
                fn () => $dao->create('pt-1', 5, 5, []),
                fn () => $dao->create('pt-1', 5, 6, ['relation_detail' => str_repeat('x', 513)]),
                fn () => $dao->create('pt-1', 5, 6, ['baseline_affinity' => 101]),
                fn () => $dao->create('pt-1', 5, 6, ['baseline_type' => 'Not Valid']),
                fn () => $dao->readForPrompt('pt-1', 10, range(1, 9)),
            ] as $call) {
                try {
                    $call();
                    $this->fail('An out-of-bounds relationship must be refused');
                } catch (InvalidArgumentException) {
                    $this->addToAssertionCount(1);
                }
            }
        } finally {
            $db->close();
        }
    }

    // LocationStore end to end on the shared fixture: refusals, a replay that changes nothing, the final batch clearing the sync
    // verdict, a changed plugin set bringing it back, and prompt lines that never cross a map worldspace.
    public function testLocationStoreStoresReplaysSyncsAndDescribes(): void
    {
        $db = new sql();
        try {
            $this->boot($db);
            $db->execQuery('DELETE FROM public.core_location_catalog_state');
            $db->execQuery('DELETE FROM public.core_location');
            $db->execQuery('DELETE FROM public.core_worldspace');
            \Synth\Core\DbManager\Dao\PluginsDao::shared()->replaceAll([
                ['plugin_name' => 'Fallout4.esm', 'is_light' => false, 'compile_index' => 0, 'small_file_compile_index' => 0, 'partial_index' => 0, 'formid_prefix' => '00'],
                ['plugin_name' => 'DLCCoast.esm', 'is_light' => false, 'compile_index' => 1, 'small_file_compile_index' => 0, 'partial_index' => 1, 'formid_prefix' => '01'],
                ['plugin_name' => 'Tiny.esl', 'is_light' => true, 'compile_index' => 254, 'small_file_compile_index' => 0, 'partial_index' => 2, 'formid_prefix' => 'FE000'],
            ]);
            $this->assertNotNull(\Synth\Core\DbManager\Dao\RuntimeSessionDao::shared()->upsertInit('session-flat-001', 'playthrough-001', 'flat', '0.1.0', '1.10.163', 7, '["world.location_catalog"]', false));
            $store = new \Synth\Managers\LocationManager\LocationStore($db);
            $names = ['Fallout4.esm', 'DLCCoast.esm', 'Tiny.esl'];
            $this->assertSame(['needs_sync' => true, 'reason' => 'empty'], $store->syncStatus($names));

            $ref = static fn(string $plugin, string $local): array => ['origin_plugin' => $plugin, 'local_form_id' => $local];
            $world = static fn(string $plugin, string $local, string $name): array => ['ref' => $ref($plugin, $local), 'name' => $name, 'parent_ref' => null, 'uses_parent_map' => false];
            $marker = static fn(string $type, string $local, array $worldspace, float $x, float $y): array => ['type' => $type,
                'ref' => $ref($worldspace['ref']['origin_plugin'], $local), 'interior' => false, 'worldspace' => $worldspace,
                'position' => ['x' => $x, 'y' => $y, 'z' => 0.0], 'disabled' => false];
            $commonwealth = $world('Fallout4.esm', '0x00003C', 'Commonwealth');
            $harbor = $world('DLCCoast.esm', '0x000B0F', 'Far Harbor');
            $locations = [
                ['ref' => $ref('Fallout4.esm', '0x002CF0'), 'name' => 'Commonwealth', 'keywords' => [], 'markers' => []],
                ['ref' => $ref('Fallout4.esm', '0x002CEF'), 'name' => 'Diamond City', 'parent_ref' => $ref('Fallout4.esm', '0x002CF0'),
                    'keywords' => ['LocTypeCity'], 'discovered' => true, 'markers' => [$marker('map_marker', '0x0A1B01', $commonwealth, 10000.0, 10000.0)]],
                ['ref' => $ref('Fallout4.esm', '0x002D00'), 'name' => 'Dugout Inn', 'parent_ref' => $ref('Fallout4.esm', '0x002CEF'),
                    'keywords' => ['LocTypeInn'], 'discovered' => true, 'markers' => []],
                ['ref' => $ref('Fallout4.esm', '0x002D01'), 'name' => 'Fenway Ruins', 'parent_ref' => $ref('Fallout4.esm', '0x002CF0'),
                    'keywords' => ['LocTypeDungeon'], 'discovered' => true, 'markers' => [$marker('map_marker', '0x0A1B05', $commonwealth, 10700.0, 10000.0)]],
                ['ref' => $ref('Fallout4.esm', '0x002D02'), 'name' => 'Hidden Cache', 'parent_ref' => $ref('Fallout4.esm', '0x002CF0'),
                    'keywords' => [], 'discovered' => false, 'markers' => [$marker('map_marker', '0x0A1B06', $commonwealth, 10100.0, 10000.0)]],
                ['ref' => $ref('DLCCoast.esm', '0x000100'), 'name' => 'The Last Plank', 'keywords' => ['LocTypeInn'], 'discovered' => true,
                    'markers' => [$marker('map_marker', '0x000101', $harbor, 10050.0, 10000.0)]],
                ['ref' => $ref('Unloaded.esp', '0x000800'), 'name' => 'Nowhere', 'keywords' => [], 'markers' => []],
                ['ref' => $ref('Tiny.esl', '0x001000'), 'name' => 'Too Far', 'keywords' => [], 'markers' => []],
            ];
            $event = ['session_id' => 'session-flat-001', 'generation' => 7, 'runtime_variant' => 'flat', 'payload' => ['mode' => 'batch',
                'playthrough_id' => 'playthrough-001', 'export_id' => 'export-001', 'sequence' => 0, 'final' => false, 'locations' => $locations]];

            $first = $store->store($event);
            $this->assertSame([6, 0, 0], [$first['inserted'], $first['updated'], $first['unchanged']]);
            $this->assertSame([['index' => 6, 'reason' => 'unknown_plugin'], ['index' => 7, 'reason' => 'invalid_light_form']], $first['refused']);
            $this->assertSame(['needs_sync' => true, 'reason' => 'never_exported'], $store->syncStatus($names));
            $replay = $store->store($event);
            $this->assertSame([0, 0, 6], [$replay['inserted'], $replay['updated'], $replay['unchanged']], 'a replayed batch changes nothing');
            $this->assertNull($store->store(['generation' => 6] + $event), 'an older generation writes nothing');

            $inn = \Synth\Core\DbManager\Dao\LocationDao::shared()->placeFacts('fallout4.esm', 0x2D00, 'playthrough-001');
            $this->assertSame(['Diamond City', 'parent', 10000.0], [$inn['region_name'], $inn['position_source'], $inn['map_x']]);

            $event['payload']['final'] = true;
            $event['payload']['sequence'] = 1;
            $event['payload']['locations'] = [$locations[0]];
            $this->assertTrue($store->store($event)['final']);
            $this->assertSame(['needs_sync' => false, 'reason' => null], $store->syncStatus(array_reverse($names)), 'plugin order does not matter');
            $this->assertSame(['needs_sync' => true, 'reason' => 'load_order_changed'], $store->syncStatus(['Fallout4.esm']));

            // In Dugout Inn: the place note names its city; nearby lists discovered places on the Commonwealth map only.
            $payload = ['playthrough_id' => 'playthrough-001', 'world' => ['interior' => true,
                'location_ref' => ['form_id' => '0x00002D00', 'origin_plugin' => 'Fallout4.esm']]];
            $lines = \Synth\Managers\LocationManager\LocationVicinity::lines($payload, $db);
            $this->assertSame('Dugout Inn is an inn. Dugout Inn lies within Diamond City, a city.', $lines['place']);
            $this->assertSame('Known places nearby: Fenway Ruins (about 50 m).', $lines['near'], 'no undiscovered place, no Far Harbor place');
            // In the open in Far Harbor next to an actor: only the Far Harbor map is searched.
            $payload = ['playthrough_id' => 'playthrough-001', 'world' => ['interior' => false,
                'scene' => ['worldspace' => ['form_id' => '0x01000B0F', 'origin_plugin' => 'DLCCoast.esm']]],
                'actor_states' => [['position' => ['x' => 10000.0, 'y' => 10000.0, 'z' => 0.0], 'distance' => 120.0]]];
            $this->assertSame('Known places nearby: The Last Plank (about 50 m).', \Synth\Managers\LocationManager\LocationVicinity::lines($payload, $db)['near']);
            $this->assertSame(['place' => '', 'near' => ''], \Synth\Managers\LocationManager\LocationVicinity::lines(['world' => []], $db));
        } finally {
            $db->close();
        }
    }

    private function tryStatement(sql $db, string $statement): bool
    {
        $db->execQuery('BEGIN');
        $db->execQuery('SAVEPOINT attempt');
        $ok = @$db->execQuery($statement) !== false;
        $db->execQuery($ok ? 'RELEASE SAVEPOINT attempt' : 'ROLLBACK TO SAVEPOINT attempt');
        $db->execQuery('ROLLBACK');

        return $ok;
    }
}
