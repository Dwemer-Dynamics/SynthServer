<?php

/**
 * Home's and the Player page's reads; included by routes.php. Both routes are GET or HEAD only and write nothing.
 *
 * - GET home/summary    the dashboard figures: event count and newest event time, the five newest dialogue lines, the
 *                       latest reported world state, the quests the game reported, location and mod counts, and the
 *                       recorded LLM requests (Ok and total) over 24h, 72h, 7d and lifetime.
 * - GET player/summary  the player's background (player-scope settings), the newest player diary entries, the
 *                       reported quests and the newest note, terminal, magazine and holotape reads.
 *
 * Neither calls a provider or the game. Gates: the dashboard's management guard (allowed host, same-origin), as the
 * edit API's reads. The answers hold private playthrough text, so they are never cached. Any query option answers
 * 400. A database failure answers 503 and logs only the exception class.
 */
declare(strict_types=1);

require_once dirname(__DIR__, 3) . '/lib/autoload.php';
require_once dirname(__DIR__, 3) . '/lib/management_request_guard.php';
require_once dirname(__DIR__, 3) . '/lib/runtime_bootstrap.php';
require_once dirname(__DIR__, 3) . '/managers/ConfigManager/ConfigManager.php';

use Synth\Core\Entities\System\AuditRequest;
use Synth\Core\Entities\System\ContextEvent;
use Synth\Core\Entities\System\DiaryResult;
use Synth\Core\Entities\System\LocationLegacy;
use Synth\Core\Entities\System\Plugins;
use Synth\Core\Entities\System\Quest;
use Synth\Managers\ConfigManager\ConfigManager;

if (!isset($route, $method)) {
    http_response_code(404);
    return;
}

(static function (string $route): void {
    if (!headers_sent()) {
        header('Cache-Control: no-store');
        header('X-Content-Type-Options: nosniff');
    }
    if (PHP_SAPI !== 'cli' && synthManagementRequestRefusal($_SERVER, 'browser') !== null) {
        synthApiRefuse(403, 'Request not allowed', 'forbidden');
        return;
    }
    if ($_GET !== []) {
        synthApiRefuse(400, 'This route takes no query options.', 'unknown_parameter');
        return;
    }

    try {
        synthRuntimeBootstrapIfNeeded(dirname(__DIR__, 3), ['run_db_updates' => false]);
        \Synth\Core\DbManager\Database::boot(\Synth\Bootstrap::db());
        if ($route === 'home/summary') {
            $answer = ContextEvent::homeSummary(5) + [
                'quests' => Quest::activeList(6),
                'locations' => LocationLegacy::count(),
                'mods' => Plugins::count(),
                'llm_requests' => AuditRequest::outcomeCounts(),
            ];
        } else {
            $settings = ConfigManager::shared()->getMany('player', ['player_name', 'appearance', 'bio', 'bio_known_by_all',
                'speech_style', 'diary_enabled', 'auto_diary_enabled', 'auto_diary_wait_enabled']);
            $flag = static fn (string $key): bool => in_array(strtolower(trim($settings[$key] ?? '')), ['1', 'true', 'yes', 'on'], true);
            $answer = [
                'player' => [
                    'name' => trim($settings['player_name'] ?? ''),
                    'appearance' => $settings['appearance'] ?? '',
                    'bio' => $settings['bio'] ?? '',
                    'bio_known_by_all' => $flag('bio_known_by_all'),
                    'speech_style' => $settings['speech_style'] ?? '',
                    'diary_enabled' => $flag('diary_enabled'),
                    'auto_diary_enabled' => $flag('auto_diary_enabled'),
                    'auto_diary_wait_enabled' => $flag('auto_diary_wait_enabled'),
                ],
                'diary' => DiaryResult::playerEntries(5),
                'quests' => Quest::activeList(50),
                'readables' => ContextEvent::readingEvents(25),
            ];
        }
    } catch (\Throwable $error) {
        \Synth\Lib\Logger::log(\Synth\Lib\Logger::ERROR, 'home', $route . ' read failed: ' . get_class($error));
        synthApiRefuse(503, 'The data could not be read right now.', 'unavailable');
        return;
    }
    synthApiSend(200, ['ok' => true] + $answer);
})((string) $route);
