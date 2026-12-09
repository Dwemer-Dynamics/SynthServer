<?php

/**
 * PATCH player/background: saves the Player page's background fields (player-scope settings); included by routes.php.
 *
 * The body is a JSON object of at least one of: appearance, bio, speech_style (strings of at most 20000 characters)
 * and bio_known_by_all, diary_enabled, auto_diary_enabled, auto_diary_wait_enabled (booleans). They are stored as
 * the legacy Player page stores them (true/false for bio_known_by_all, 1/0 for the diary switches), all in one
 * statement. The player name is the game's and is not writable here.
 *
 * Gates: the edit API's write gate (LocalAccess, the management guard with origin evidence, and
 * "X-Synth-Request: edit-api"). Answers carry a fixed message; a failure logs only the exception class.
 */
declare(strict_types=1);

require_once dirname(__DIR__, 3) . '/lib/autoload.php';
require_once dirname(__DIR__, 3) . '/lib/management_request_guard.php';
require_once dirname(__DIR__, 3) . '/lib/RequestBody.php';
require_once dirname(__DIR__, 3) . '/lib/runtime_bootstrap.php';
require_once dirname(__DIR__, 3) . '/managers/ConfigManager/ConfigManager.php';

use Synth\Managers\ConfigManager\ConfigManager;

if (!isset($route, $method)) {
    http_response_code(404);
    return;
}

(static function (): void {
    if (!headers_sent()) {
        header('Cache-Control: no-store');
        header('X-Content-Type-Options: nosniff');
    }
    if (PHP_SAPI !== 'cli' && (
        !\Synth\Lib\LocalAccess::allows($_SERVER, synthManagementConfiguredHosts())
        || synthManagementRequestRefusal($_SERVER, 'browser', true) !== null
        || ($_SERVER['HTTP_X_SYNTH_REQUEST'] ?? '') !== 'edit-api'
    )) {
        synthApiRefuse(403, 'Request not allowed', 'forbidden');
        return;
    }
    if ($_GET !== []) {
        synthApiRefuse(400, 'This route takes no query options.', 'unknown_parameter');
        return;
    }
    \Synth\Lib\RequestBody::limit(262144);
    $raw = \Synth\Lib\RequestBody::read();
    try {
        $body = is_string($raw) && str_starts_with(ltrim($raw), '{') ? json_decode($raw, true, 4, JSON_THROW_ON_ERROR) : null;
    } catch (\JsonException) {
        $body = null;
    }
    if (!is_array($body) || $body === []) {
        synthApiRefuse(400, 'The request body must be a JSON object of player fields.', 'bad_body');
        return;
    }

    $texts = ['appearance', 'bio', 'speech_style'];
    $flags = ['bio_known_by_all' => ['true', 'false'], 'diary_enabled' => ['1', '0'], 'auto_diary_enabled' => ['1', '0'],
        'auto_diary_wait_enabled' => ['1', '0']];
    $values = [];
    foreach ($body as $name => $value) {
        if (in_array($name, $texts, true) && is_string($value) && preg_match('//u', $value) === 1 && mb_strlen($value) <= 20000) {
            $values[$name] = $value;
        } elseif (isset($flags[$name]) && is_bool($value)) {
            $values[$name] = $flags[$name][$value ? 0 : 1];
        } else {
            synthApiRefuse(400, 'Unknown or invalid player field: ' . (is_string($name) ? $name : '?'), 'bad_field');
            return;
        }
    }

    try {
        synthRuntimeBootstrapIfNeeded(dirname(__DIR__, 3), ['run_db_updates' => false]);
        \Synth\Core\DbManager\Database::boot(\Synth\Bootstrap::db());
        if (!ConfigManager::shared()->setMany('player', $values)) {
            throw new \RuntimeException('player settings were not stored');
        }
    } catch (\Throwable $error) {
        \Synth\Lib\Logger::log(\Synth\Lib\Logger::ERROR, 'player', 'background save failed: ' . get_class($error));
        synthApiRefuse(503, 'The player background could not be saved right now.', 'unavailable');
        return;
    }
    synthApiSend(200, ['ok' => true, 'saved' => array_keys($values)]);
})();
