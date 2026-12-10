<?php

/**
 * The Roleplay pages' read-only routes; included by routes.php. Every route is GET or HEAD only and writes nothing.
 *
 * - GET roleplay/event-types           every Event Log type with its count (the Events page's type filter).
 * - GET roleplay/adventure             the Adventure journal's days: {"days": [{day, date, events}]}, oldest first.
 * - GET roleplay/adventure?day=N       one day's chapter: {day, date, events: [{rowid, type, text, people, location,
 *                                      time}], truncated}.
 *
 * The Event Log lines themselves come from the read-only edit API (/edit/context-event). Gates: the dashboard's
 * management guard (allowed host, same-origin), as the edit API's reads. The answers hold private playthrough text, so
 * they are never cached. Unknown query names answer 400. A database failure answers 503 and logs only the exception class.
 */
declare(strict_types=1);

require_once dirname(__DIR__, 3) . '/lib/autoload.php';
require_once dirname(__DIR__, 3) . '/lib/management_request_guard.php';
require_once dirname(__DIR__, 3) . '/lib/runtime_bootstrap.php';

use Synth\Core\Entities\System\ContextEvent;
use Synth\Managers\ContextManager\AdventureJournal;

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
    $allowed = [
        'roleplay/event-types' => [],
        'roleplay/adventure' => ['day'],
    ][$route];
    foreach ($_GET as $name => $value) {
        if (!in_array($name, $allowed, true) || !is_string($value)) {
            synthApiRefuse(400, 'Unknown or repeated query option: ' . (is_string($name) ? $name : '?'), 'unknown_parameter');
            return;
        }
    }
    $day = null;
    if (isset($_GET['day'])) {
        $day = filter_var($_GET['day'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 100000000]]);
        if ($day === false) {
            synthApiRefuse(400, 'day must be a game day number.', 'invalid');
            return;
        }
    }

    try {
        synthRuntimeBootstrapIfNeeded(dirname(__DIR__, 3), ['run_db_updates' => false]);
        \Synth\Core\DbManager\Database::boot(\Synth\Bootstrap::db());
        $answer = match ($route) {
            'roleplay/event-types' => ['types' => ContextEvent::typeCounts()],
            'roleplay/adventure' => $day === null ? ['days' => (new AdventureJournal())->days()] : (new AdventureJournal())->chapter($day),
        };
    } catch (\Throwable $error) {
        \Synth\Lib\Logger::log(\Synth\Lib\Logger::ERROR, 'roleplay', $route . ' read failed: ' . get_class($error));
        synthApiRefuse(503, 'The data could not be read right now.', 'unavailable');
        return;
    }
    synthApiSend(200, ['ok' => true] + $answer);
})((string) $route);
