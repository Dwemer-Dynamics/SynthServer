<?php declare(strict_types=1);

namespace Synth\Tests\ActionsManager;

use PHPUnit\Framework\TestCase;
use Synth\Managers\ActionsManager\ActionRegistry;
use Synth\Managers\ActionsManager\ActionResolver;

// Database-free: the v2 player-confirm contract (fixtures through the real ingress), the persist-side binding of a
// confirm result to a confirm action, and the v1 narrator path that can never confirm.
#[\PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses]
#[\PHPUnit\Framework\Attributes\PreserveGlobalState(false)]
final class PlayerConfirmProtocolTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        ini_set('error_log', PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null');
        $this->root = dirname(__DIR__, 2);
        $GLOBALS['PLAYER_NAME'] = 'Nora';
        $GLOBALS['db'] = null;
        require_once $this->root.'/lib/legacy_logger.php';
        require_once $this->root.'/managers/MessageHandler/Native/synth_protocol_state.php';
        require_once $this->root.'/managers/ListenerManager/Native/request.php';
        restore_error_handler();
    }

    public function testConfirmFixturesPassTheRealIngress(): void
    {
        foreach (['init-player-confirm', 'confirm-result-applied', 'confirm-result-cancelled', 'confirm-result-expired'] as $name) {
            $event = $this->fixture('valid/'.$name.'.json');
            self::assertSame($event, synth_protocol_validate_event($event), $name);
        }
        $invalid = glob($this->root.'/protocol/v2/fixtures/invalid/confirm-*.json');
        self::assertCount(8, $invalid);
        foreach ($invalid as $file) {
            $this->assertRejected('synth_protocol_validate_event(json_decode(file_get_contents('.var_export($file, true).'),true));', basename($file));
        }
        // A receipt may ride on an observed v2 result, and must then be a valid one.
        $observed = $this->fixture('valid/action-inventory.json');
        $observed['payload']['result']['receipt'] = ['outcome' => 'refused', 'reason' => 'command_refused'];
        self::assertSame($observed, synth_protocol_validate_event($observed));
        $file = $this->root.'/protocol/v2/fixtures/valid/action-inventory.json';
        foreach ([
            'reason-for-other-outcome' => ['outcome' => 'applied', 'reason' => 'player_cancel'],
            'extra-key' => ['outcome' => 'applied', 'note' => 'x'],
            'not-object' => 'applied',
        ] as $case => $receipt) {
            $this->assertRejected('$event=json_decode(file_get_contents('.var_export($file, true).'),true);'
                .'$event["payload"]["result"]["receipt"]='.var_export($receipt, true).';synth_protocol_validate_event($event);', $case);
        }
        // The legacy v1 result never carries one.
        $legacy = $this->root.'/protocol/v2/fixtures/valid/action-result.json';
        $this->assertRejected('$event=json_decode(file_get_contents('.var_export($legacy, true).'),true);'
            .'$event["payload"]["result"]["receipt"]=["outcome"=>"applied"];synth_protocol_validate_event($event);', 'v1-receipt');
    }

    public function testTheConfirmActionFixtureIsWhatTheServerBuilds(): void
    {
        $lines = array_values(array_filter(explode("\n", file_get_contents($this->root.'/protocol/v2/fixtures/valid/response-player-confirm.ndjson'))));
        $action = json_decode($lines[1], true, flags: JSON_THROW_ON_ERROR)['payload']['action'];
        $schema = json_decode(file_get_contents($this->root.'/protocol/v2/schemas/confirm-action.schema.json'), true, flags: JSON_THROW_ON_ERROR);
        self::assertSame([], array_diff($schema['required'], array_keys($action)));
        self::assertSame([], array_diff(array_keys($action), array_keys($schema['properties'])));
        $declaration = ActionRegistry::findByWireName($action['name']);
        self::assertSame($declaration->capability, $action['capability']);
        self::assertSame(ActionResolver::CONFIRM_DEADLINE_MS, $action['deadline_ms']);
        self::assertSame(ActionResolver::confirmation($declaration, $action['arguments'], $action['target']['display_name']), $action['confirmation']);
        self::assertEqualsCanonicalizing(
            array_map(static fn (string $code): string => ActionRegistry::find($code)->wireName(), \Synth\Managers\ActionsManager\ActionDefinitions::PLAYER_CONFIRM_CODES),
            $schema['properties']['name']['enum']
        );
    }

    // Probe: a confirm action is answered only by a confirm result, and a confirm result fits no other action.
    public function testPersistenceBindsConfirmResultsToConfirmActionsOnly(): void
    {
        foreach ([['SpawnCaps', 'synth.action.result.v1'], ['spawn_caps', 'synth.action.result.v2'], ['Follow', 'synth.action.confirm-result.v2']] as [$action, $schema]) {
            $this->injectIntent($action);
            try {
                synth_protocol_persist_action_result(new class {}, ['protocol_version' => 2, 'generation' => 2, 'context_sequence' => 7,
                    'payload' => ['result' => ['schema' => $schema, 'action_id' => 'action-1', 'idempotency_key' => 'idem-action-1', 'status' => 'succeeded']]], 'session');
                self::fail("{$action} accepted {$schema}");
            } catch (\DomainException $error) {
                self::assertSame('action_confirm_mismatch', $error->getMessage(), $action);
            }
        }
    }

    // Probe: on v1 (no way to ask the player) the narrator's cheat actions are never sent and the director never runs.
    public function testV1NarratorCheatActionsAreNeverSent(): void
    {
        require_once $this->root.'/functions/functions.php';
        require_once $this->root.'/managers/ActionsManager/Native/narrator_actions.php';
        $GLOBALS['DIRECT_NARRATOR_DIALOGUE'] = true;
        $GLOBALS['SYNTH_REQUEST_EVENT'] = ['json' => ['protocol_version' => 1]];
        $GLOBALS['SYNTH_CLIENT_CAPABILITIES'] = ['action.player_confirm', 'dialogue.turn_ownership'];
        $lines = [
            synthEncodeActionLine('The Narrator', 'SpawnCaps', ['target' => 'Nora', 'amount' => 50]),
            synthEncodeActionLine('The Narrator', 'KillTarget', ['target' => 'Nora']),
            synthEncodeActionLine('The Narrator', 'DirectorCommand', ['instruction' => 'Start a storm']),
            synthEncodeActionLine('The Narrator', 'TeleportActor', ['target' => 'Nora', 'location' => 'Sanctuary']),
            synthEncodeActionLine('The Narrator', 'SpawnItem', ['target' => 'Nora', 'item' => 'Nuka-Cola']),
        ];
        self::assertSame([], synthPostProcessNarratorActions($lines));
    }

    private function injectIntent(string $actionName): void
    {
        $row = ['action_id' => 'action-1', 'idempotency_key' => 'idem-action-1', 'state' => 'issued', 'action_name' => $actionName,
            'expired' => false, 'protocol_version' => 2, 'context_sequence' => 7];
        $connection = $this->createStub(\Doctrine\DBAL\Connection::class);
        $connection->method('fetchAssociative')->willReturn($row);
        $entityManager = $this->createStub(\Doctrine\ORM\EntityManagerInterface::class);
        $entityManager->method('getConnection')->willReturn($connection);
        \Synth\Core\DbManager\Dao\ActionIntentDao::inject(\Synth\Core\DbManager\Dao\ActionIntentDao::using($entityManager));
    }

    /** @return array<string, mixed> */
    private function fixture(string $name): array
    {
        return json_decode(file_get_contents($this->root.'/protocol/v2/fixtures/'.$name), true, flags: JSON_THROW_ON_ERROR);
    }

    private function assertRejected(string $code, string $case): void
    {
        // The code travels base64-encoded: the shell quoting of PHP_BINARY -r differs between Windows and Linux.
        $script = 'eval(base64_decode('.var_export(base64_encode('require '.var_export($this->root.'/vendor/autoload.php', true)
            .';require_once '.var_export($this->root.'/managers/ListenerManager/Native/request.php', true).';'.$code.'echo "ACCEPTED";'), true).'));';
        $output = strval(shell_exec(escapeshellarg(PHP_BINARY).' -r '.escapeshellarg($script)));
        self::assertStringNotContainsString('ACCEPTED', $output, $case);
        self::assertFalse(json_decode($output, true)['ok'] ?? true, $case.': '.$output);
    }
}
