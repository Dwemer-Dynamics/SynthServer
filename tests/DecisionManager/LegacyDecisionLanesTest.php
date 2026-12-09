<?php

declare(strict_types=1);

namespace Synth\Tests\DecisionManager;

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;
use Synth\Drivers\Llm\Drivers\JevDecisionsDriver;
use Synth\Managers\ActionsManager\TwoStepActions;
use Synth\Managers\DecisionManager\ChoiceQuestion;
use Synth\Managers\DecisionManager\ChoiceResult;
use Synth\Managers\DecisionManager\TypedChoice;

// The two SYNTH callers on the decision service: Jev (action.jev) and two-step (action.two_step) keep their wire
// formats and answers. Database-free, like TwoStepActionTest: the catalogue comes from globals.
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class LegacyDecisionLanesTest extends TestCase
{
    private array $event;

    protected function setUp(): void
    {
        ini_set('error_log', PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null');
        $root = dirname(__DIR__, 2);
        $GLOBALS['PLAYER_NAME'] = 'Nora';
        $GLOBALS['SYNTH_NAME'] = 'Codsworth';
        $GLOBALS['IS_NPC'] = true;
        $GLOBALS['SYNTH_ACTION_CATALOG_DB_READY'] = false;
        $GLOBALS['db'] = null;
        require_once $root . '/lib/autoload.php';
        require_once $root . '/lib/legacy_logger.php';
        require_once $root . '/managers/MessageHandler/Native/synth_protocol_state.php';
        require_once $root . '/managers/ListenerManager/Native/request.php';
        require_once $root . '/functions/functions.php';
        require_once $root . '/managers/ActionsManager/Native/synth_jev_actions.php';
        restore_error_handler();
        $this->event = ['protocol_version' => 2, 'type' => 'input_text', 'runtime_variant' => 'flat', 'session_id' => 's1', 'request_id' => 'r1',
            'generation' => 1, 'context_sequence' => 1, 'payload' => ['text' => 'Codsworth, follow me.', 'control' => ['mode' => 'STANDARD']],
            'capabilities' => ['dialogue.turn_ownership', 'action.order_verified', 'action.follow', 'action.inspect_actor', 'action.stop_following']];
        foreach (['Follow', 'Inspect', 'StopFollowing'] as $code) {
            $GLOBALS['F_NAMES'][$code] = $code;
        }
        $GLOBALS['ENABLED_FUNCTIONS'] = ['Follow', 'Inspect', 'StopFollowing'];
        $GLOBALS['FUNCTIONS'] = [
            ['name' => 'Follow', 'description' => 'Follow a target', 'parameters' => ['type' => 'object', 'properties' => ['target' => ['type' => 'string', 'description' => 'Who']], 'required' => ['target']]],
            ['name' => 'Inspect', 'description' => 'Inspect an actor', 'parameters' => ['type' => 'object', 'properties' => ['target' => ['type' => 'string', 'enum' => ['Wolf', 'Piper']]], 'required' => ['target']]],
            ['name' => 'StopFollowing', 'description' => 'Stop following', 'parameters' => ['type' => 'object', 'properties' => []]],
        ];
        $GLOBALS['SYNTH_CLIENT_CAPABILITIES'] = $this->event['capabilities'];
        $GLOBALS['SYNTH_REQUEST_EVENT'] = ['json' => $this->event];
        $GLOBALS['FUNCTIONS_ARE_ENABLED'] = true;
        $GLOBALS['TWO_STEP_ACTIONS_ENABLED'] = true;
        unset($GLOBALS['SYNTH_JEV_ACTION_POLICY']);
    }

    private function arm(): void
    {
        $GLOBALS['SYNTH_PROTOCOL_REQUEST_CLAIMED'] = true;
        TwoStepActions::prepare($this->event);
        $GLOBALS['SYNTH_PROTOCOL_REQUEST_CLAIMED'] = false;
    }

    public function testTwoStepAnswersAreIdenticalThroughTheDecisionLane(): void
    {
        $catalog = TwoStepActions::catalog($this->event);
        $answers = ['{"action":"Follow","arguments":{"target":"Nora"}}', "```json\n{\"action\":\"StopFollowing\"}\n```",
            '{"action":"Inspect","arguments":{"target":"wolf"}}', '{"action":"none","arguments":{}}', '{"action":"Talk"}',
            '', 'Follow Nora', '[]', '{"action":["Follow"]}', '{"action":"Teleport","arguments":{}}', '{"action":"Follow"}',
            '{"action":"Follow","arguments":["Nora"]}', '{"action":"Inspect","arguments":{"target":"Deathclaw"}}',
            '{"action":" StopFollowing "}', str_repeat(' ', 4000) . '{"action":"Follow","arguments":{"target":"Nora"}}'];
        foreach ($answers as $answer) {
            $this->arm();
            $calls = 0;
            $picked = TwoStepActions::resolve($this->event, 'Right behind you.', static function (array $messages) use ($answer, &$calls): string {
                $calls++;
                return $answer;
            });
            // The legacy behaviour was exactly parse() of the one answer.
            $this->assertSame(TwoStepActions::parse($answer, $catalog), $picked, $answer);
            $this->assertSame(1, $calls, 'still one provider call: ' . $answer);
            $this->assertSame($picked === null ? 'none' : 'selected', $GLOBALS['SYNTH_TWO_STEP_DIAGNOSTIC']['reason'], $answer);
        }
    }

    public function testTwoStepQuestionIsAClosedChoiceOverTheCatalogueWithNoPolicyFallback(): void
    {
        $catalog = TwoStepActions::catalog($this->event);
        $messages = TwoStepActions::messages($catalog, 'Follow me.', 'Right behind you.', 'Codsworth');
        $question = TwoStepActions::question($catalog, $messages);
        $this->assertSame('action.two_step', $question->purpose);
        $this->assertSame(['Follow', 'Inspect', 'StopFollowing', ChoiceQuestion::NONE], $question->ids());
        $this->assertSame(ChoiceQuestion::NO_POLICY, $question->fallback);
        $this->assertSame($messages, $question->chatMessages);
        $recorder = new RecordingRecorder();
        $result = (new TypedChoice(complete: static fn (): string => '{"action":"Follow","arguments":{"target":"Nora"}}', recorder: $recorder))->choose($question);
        $this->assertSame(['Follow', ChoiceResult::SOURCE_MODEL], [$result->chosen, $result->source]);
        $row = $recorder->begun[0];
        $this->assertSame('decision.action.two_step', $row['purpose']);
        $this->assertStringNotContainsString('Follow me.', json_encode($recorder->begun));
        $this->assertStringNotContainsString('Right behind you.', json_encode($recorder->begun));
        $this->assertStringNotContainsString('Nora', json_encode($recorder->begun), 'the raw answer is never stored');
    }

    public function testTwoStepFailuresKeepTheirLegacyReasons(): void
    {
        $this->arm();
        TwoStepActions::resolve($this->event, 'ok', static fn (): string => throw new \RuntimeException('secret-key-leak'));
        $this->assertSame('error', $GLOBALS['SYNTH_TWO_STEP_DIAGNOSTIC']['reason']);
        $this->arm();
        TwoStepActions::resolve($this->event, 'ok', static fn (): string => throw new \DomainException('provider_unsupported'));
        $this->assertSame('provider_unsupported', $GLOBALS['SYNTH_TWO_STEP_DIAGNOSTIC']['reason']);
        $this->arm();
        $GLOBALS['TWO_STEP_ACTION_TIMEOUT_MS'] = 500;
        TwoStepActions::resolve($this->event, 'ok', static function (): string {
            usleep(600000);
            return '{"action":"StopFollowing"}';
        });
        $this->assertSame('timeout', $GLOBALS['SYNTH_TWO_STEP_DIAGNOSTIC']['reason']);
    }

    public function testCancelledTurnIsRethrownNotTurnedIntoAFallback(): void
    {
        $this->expectException(\SYNTHProtocolCancelled::class);
        (new TypedChoice(complete: static fn (): string => throw new \SYNTHProtocolCancelled('stopped')))->choose(new ChoiceQuestion(
            purpose: 'test.cancel', instruction: 'Pick.', context: [],
            options: [['id' => 'a', 'description' => 'A.'], ['id' => 'b', 'description' => 'B.']], fallback: 'a'));
    }

    public function testJevWireBodyIsUnchangedByTheDecisionQuestion(): void
    {
        $actor = ['form_id' => '0x00001234', 'display_name' => 'Codsworth'];
        $GLOBALS['F_DESCRIPTIONS'] = ['Follow' => 'Follow a target', 'Inspect' => 'Inspect an actor', 'StopFollowing' => 'Stop following'];
        $legacy = synth_jev_action_request($this->event, null, $actor, ['captured' => false]);
        $this->assertIsArray($legacy);
        $question = synth_jev_action_question($legacy, 350, 0.8);
        $this->assertSame('action.jev', $question->purpose);
        $this->assertSame(['Follow', 'Inspect', 'StopFollowing', 'Talk', ChoiceQuestion::NONE], $question->ids());
        $this->assertSame([ChoiceQuestion::FLOOR_JEV_CONFIDENCE, 0.8, 350, ChoiceQuestion::NO_POLICY],
            [$question->floorMode, $question->confidenceFloor, $question->timeoutMs, $question->fallback]);
        $sent = JevDecisionsDriver::requestBody($question, 'typesafe/jev-1.13');
        $this->assertSame($legacy + ['model' => 'typesafe/jev-1.13'], $sent);
        $this->assertSame(json_encode($legacy + ['model' => 'typesafe/jev-1.13']), json_encode($sent));
    }

    public function testJevLegacyReasonsMapFromTheDecisionResult(): void
    {
        $result = static fn (string $chosen, string $source, ?string $reason, ?string $detail = null): ChoiceResult
            => new ChoiceResult([], $chosen, $source, $reason, 1, null, $detail);
        $this->assertSame('selected', synth_jev_action_reason($result('WaitHere', 'model', null)));
        $this->assertSame('abstained', synth_jev_action_reason($result('none', 'model', null)));
        $this->assertSame('abstained', synth_jev_action_reason($result('none', 'fallback', 'low_confidence')));
        $this->assertSame('abstained', synth_jev_action_reason($result('none', 'fallback', 'invalid_answer')));
        $this->assertSame('not_configured', synth_jev_action_reason($result('none', 'fallback', 'no_connector')));
        $this->assertSame('timeout', synth_jev_action_reason($result('none', 'fallback', 'timeout')));
        $this->assertSame('http_error', synth_jev_action_reason($result('none', 'fallback', 'call_failed', 'http_error')));
        $this->assertSame('error', synth_jev_action_reason($result('none', 'fallback', 'call_failed', 'malformed')));
    }
}
