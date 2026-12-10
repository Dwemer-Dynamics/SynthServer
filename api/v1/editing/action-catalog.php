<?php

/**
 * The Action Catalog's read-only routes (managers/ActionsManager/ActionCatalog); included by routes.php. GET or HEAD only;
 * nothing is written.
 *
 * - GET edit/action-catalog                          every built-in action as declared, with its Action Editor row
 *                                                    merged over it (text and activation only), and the custom actions.
 * - GET edit/action-catalog/actor?name=&scope=       one NPC's view: each action's state in the scope (npc, follower or
 *                                                    narrator; default npc), cooldowns in game time from the stored
 *                                                    records, and the NPC's newest action receipts.
 *
 * Gates: the dashboard's management guard (allowed host, same-origin), as the edit API's reads. The answers name NPCs
 * of a playthrough, so they are never cached. Unknown query names answer 400. A database failure answers 503 and logs
 * only the exception class.
 */
declare(strict_types=1);

require_once dirname(__DIR__, 3) . '/lib/autoload.php';
require_once dirname(__DIR__, 3) . '/lib/management_request_guard.php';
require_once dirname(__DIR__, 3) . '/lib/runtime_bootstrap.php';

use Synth\Managers\ActionsManager\ActionCatalog;

if (!isset($route, $method)) {
    http_response_code(404);
    return;
}

(static function (string $route, string $method): void {
    if (!headers_sent()) {
        header('Cache-Control: no-store');
        header('X-Content-Type-Options: nosniff');
    }
    if (PHP_SAPI !== 'cli' && synthManagementRequestRefusal($_SERVER, 'browser') !== null) {
        synthApiRefuse(403, 'Request not allowed', 'forbidden');
        return;
    }
    if (!in_array($method, ['GET', 'HEAD'], true)) {
        header('Allow: GET, HEAD');
        synthApiRefuse(405, 'Method not allowed');
        return;
    }
    $allowed = $route === 'edit/action-catalog/actor' ? ['name', 'scope'] : [];
    foreach ($_GET as $name => $value) {
        if (!in_array($name, $allowed, true) || !is_string($value)) {
            synthApiRefuse(400, 'Unknown or repeated query option: ' . (is_string($name) ? $name : '?'), 'unknown_parameter');
            return;
        }
    }
    $actor = trim((string) ($_GET['name'] ?? ''));
    $scope = (string) ($_GET['scope'] ?? 'npc');
    if ($route === 'edit/action-catalog/actor'
        && ($actor === '' || strlen($actor) > 128 || !mb_check_encoding($actor, 'UTF-8') || preg_match('/[\x00-\x1F\x7F]/', $actor) === 1
            || !in_array($scope, ['npc', 'follower', 'narrator'], true))) {
        synthApiRefuse(400, 'Give an NPC name (up to 128 characters) and a scope of npc, follower or narrator.', 'invalid');
        return;
    }

    try {
        synthRuntimeBootstrapIfNeeded(dirname(__DIR__, 3), ['run_db_updates' => false]);
        \Synth\Core\DbManager\Database::boot(\Synth\Bootstrap::db());
        $answer = $route === 'edit/action-catalog' ? ActionCatalog::read() : ActionCatalog::forActor($actor, $scope);
    } catch (\Throwable $error) {
        \Synth\Lib\Logger::log(\Synth\Lib\Logger::ERROR, 'action-catalog', $route . ' read failed: ' . get_class($error));
        synthApiRefuse(503, 'The action catalog could not be read right now.', 'unavailable');
        return;
    }
    synthApiSend(200, ['ok' => true] + $answer);
})((string) $route, (string) $method);
