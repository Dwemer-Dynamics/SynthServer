<?php declare(strict_types=1);

require_once dirname(__DIR__).'/Fixtures/DatabaseTestCase.php';
require_once dirname(__DIR__, 2).'/managers/ListenerManager/Native/request.php';
require_once dirname(__DIR__, 2).'/managers/MessageHandler/Native/response.php';
require_once dirname(__DIR__, 2).'/managers/ActionsManager/Native/action_catalog.php';

use Synth\Managers\ActionsManager\ActionRegistry;
use Synth\Managers\ContextManager\NpcActionOutcomes;

// The action registry against a disposable database: the Action Editor's rows over the declarations, and receipts
// stored once and shown in <action_outcomes>.
final class ActionRegistryDatabaseTest extends DatabaseTestCase
{
    private array $saved = [];

    public function setUp(): void
    {
        parent::setUp();
        foreach (['db', 'SYNTH_ACTION_CATALOG_ROWS_BY_CODE', 'SYNTH_REQUEST_EVENT', 'gameRequest', 'NARRATOR_ROLEPLAY_NAME'] as $key) {
            $this->saved[$key] = [array_key_exists($key, $GLOBALS), $GLOBALS[$key] ?? null];
        }
        $GLOBALS['db'] = new sql();
        unset($GLOBALS['SYNTH_ACTION_CATALOG_ROWS_BY_CODE']);
    }

    public function tearDown(): void
    {
        foreach ($this->saved as $key => [$had, $value]) {
            if ($had) {
                $GLOBALS[$key] = $value;
            } else {
                unset($GLOBALS[$key]);
            }
        }
        parent::tearDown();
    }

    // Probe: an Action Editor row changes the prompt text, never the wire name; copied shipped text is not an edit.
    public function testTheCatalogMergesActionEditorRowsOverTheDeclarations(): void
    {
        $db = $GLOBALS['db'];
        self::assertTrue(synthActionCatalogDbReady());
        $barterBase = $db->fetchOne("SELECT * FROM public.core_action WHERE code_name='Barter'");
        self::assertIsArray($barterBase, 'The fresh install seeds the shipped catalog.');
        $db->execQuery("DELETE FROM public.core_action_custom");
        foreach ([
            ['GiveCapsTo', 'Hand_Over_Caps', 'Hand over some caps.', '', 'false', '{"type":"object","required":[],"properties":{"amount":{"type":"string","description":"How many caps."}}}',
                '{"cooldown_seconds":999,"dispatch":"server_action"}'],
            // A toggle saved by the editor copies the stored base row: its text is the shipped text, not an edit.
            ['Barter', $barterBase['action_name'], $barterBase['description'], $barterBase['return_message'], 'true',
                is_string($barterBase['parameters_json']) ? $barterBase['parameters_json'] : json_encode($barterBase['parameters_json']), '{}'],
        ] as [$code, $name, $description, $return, $active, $parameters, $metadata]) {
            $db->execQuery('INSERT INTO public.core_action_custom (code_name,action_name,description,return_message,available_to_npc,
                available_to_followers,available_to_narrator,is_activated,parameters_json,metadata,game_function)
                VALUES ('.implode(',', array_map([$db, 'escapeLiteral'], [$code, $name, $description, $return])).',true,false,false,'
                .$active.','.$db->escapeLiteral($parameters).'::jsonb,'.$db->escapeLiteral($metadata).'::jsonb,true)');
        }
        $rows = synthGetActionCatalogRowsByCode();
        self::assertSame('Hand_Over_Caps', $rows['GiveCapsTo']['action_name']);
        self::assertSame('Hand over some caps.', $rows['GiveCapsTo']['description']);
        self::assertFalse($rows['GiveCapsTo']['is_activated']);
        self::assertFalse($rows['GiveCapsTo']['available_to_followers']);
        self::assertSame('How many caps.', $rows['GiveCapsTo']['parameters_json']['properties']['amount']['description']);
        self::assertSame(ActionRegistry::find('GiveCapsTo')->parameters['required'], $rows['GiveCapsTo']['parameters_json']['required']);
        self::assertSame('plugin_command', $rows['GiveCapsTo']['metadata']['dispatch']);
        self::assertArrayNotHasKey('cooldown_seconds', $rows['GiveCapsTo']['metadata']);
        self::assertSame('give_caps_to', ActionRegistry::find('GiveCapsTo')->wireName());
        // The copied Barter row keeps the declaration's text and schema.
        self::assertSame(ActionRegistry::find('Barter')->description, $rows['Barter']['description']);
        self::assertSame(['target', 'item', 'amount'], $rows['Barter']['parameters_json']['required']);
        self::assertCount(36, array_intersect(array_keys($rows), ActionRegistry::codes()));
        $db->execQuery("DELETE FROM public.core_action_custom");
    }

    // Probe: a receipt is stored once and renders in the actor's <action_outcomes>; a cheat action's belongs to the narrator.
    public function testReceiptsAreStoredOnceAndRenderInActionOutcomes(): void
    {
        $db = $GLOBALS['db'];
        $GLOBALS['NARRATOR_ROLEPLAY_NAME'] = 'The Narrator';
        $GLOBALS['gameRequest'] = ['inputtext', time(), 0, ''];
        $event = ['protocol_version' => 2, 'session_id' => 'receipt-session', 'request_id' => 'receipt-request', 'generation' => 3];
        $refusal = \Synth\Managers\ActionsManager\ActionReceipt::refusal(['session_id' => 'receipt-session', 'request_id' => 'r0', 'generation' => 3],
            'Codsworth', '0x0001CA7D', 'Follow', 'cooldown', 0);
        self::assertTrue(\Synth\Managers\ActionsManager\ActionReceipt::record($db, $refusal));
        self::assertFalse(\Synth\Managers\ActionsManager\ActionReceipt::record($db, $refusal), 'One receipt per action.');
        synth_protocol_record_action_receipt($db, $event, ['action_name' => 'GiveCapsTo', 'actor_name' => 'Codsworth', 'actor_form_id' => '0x0001CA7D'],
            ['action_id' => 'action:give-1', 'status' => 'succeeded']);
        // A cheat action's result without the player's receipt is refused, and the director never runs.
        synth_protocol_record_action_receipt($db, $event, ['action_name' => 'spawn_caps', 'actor_name' => 'Nora', 'actor_form_id' => '0x00000014'],
            ['action_id' => 'action:spawn-1', 'status' => 'succeeded']);
        synth_protocol_record_action_receipt($db, $event, ['action_name' => 'DirectorCommand', 'actor_name' => 'Nora', 'arguments' => '{"instruction":"x"}'],
            ['action_id' => 'action:director-1', 'status' => 'succeeded']);
        $other = $event;
        $other['session_id'] = 'other-session';
        synth_protocol_record_action_receipt($db, $other, ['action_name' => 'Attack', 'actor_name' => 'Codsworth'], ['action_id' => 'action:attack-1', 'status' => 'failed']);

        $spawn = \Synth\Core\DbManager\Dao\ActionReceiptDao::current($db)->forAction('action:spawn-1');
        self::assertSame(['The Narrator', 'SpawnCaps', 'refused', 'binding_mismatch'], [$spawn['actor_name'], $spawn['action'], $spawn['outcome'], $spawn['reason']]);
        $director = \Synth\Core\DbManager\Dao\ActionReceiptDao::current($db)->forAction('action:director-1');
        self::assertSame(['refused', 'binding_mismatch'], [$director['outcome'], $director['reason']]);
        self::assertEmpty($db->fetchOne("SELECT 1 AS hit FROM public.core_action_issued WHERE action='DirectorCommand'"));

        $codsworth = NpcActionOutcomes::prompt(NpcActionOutcomes::read($db, 'receipt-session', 'codsworth'));
        self::assertStringContainsString('<outcome>follow: did not happen (it was done too recently)</outcome>', $codsworth);
        self::assertStringContainsString('<outcome>give caps to: happened</outcome>', $codsworth);
        self::assertStringNotContainsString('attack', $codsworth, 'Another session is never shown.');
        $narrator = NpcActionOutcomes::prompt(NpcActionOutcomes::read($db, 'receipt-session', 'The Narrator'));
        self::assertStringContainsString('<outcome>spawn caps: did not happen (it no longer matched the conversation)</outcome>', $narrator);
        self::assertSame('', NpcActionOutcomes::prompt(NpcActionOutcomes::read($db, 'receipt-session', 'Codsworth',
            new DateTimeImmutable('+1 hour'))), 'Receipts older than the window are not shown.');
    }
}
