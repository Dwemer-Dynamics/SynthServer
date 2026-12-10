<?php

declare(strict_types=1);

/**
 * Serves /api/v1/edit/pipvision/{id}: changing or deleting one PipVision capture from the Roleplay page's gallery
 * (managers/VisualContext/PipVisionGallery).
 *
 * - PATCH  edit/pipvision/{id}  {"description"?, "locked"?, "active"?}; a native capture's description is
 *                               refused (400), only its flags change.
 * - DELETE edit/pipvision/{id}  removes the capture and its legacy picture file.
 * 404 for an unknown capture. Gates, before the runtime boots: a direct loopback peer, the dashboard's host and
 * same-origin checks, and "X-Synth-Request: edit-api" (the edit API's write guards). Answers are never cached.
 */

require_once dirname(__DIR__, 3) . '/lib/autoload.php';
require_once dirname(__DIR__, 3) . '/lib/management_request_guard.php';
require_once dirname(__DIR__, 3) . '/lib/RequestBody.php';
require_once dirname(__DIR__, 3) . '/lib/runtime_bootstrap.php';

use Synth\Managers\VisualContext\PipVisionGallery;

(static function () use ($route, $method): void {
    if (!in_array($method, ['PATCH', 'DELETE'], true)) {
        header('Allow: PATCH, DELETE');
        synthApiRefuse(405, 'Method not allowed');
        return;
    }
    if (PHP_SAPI !== 'cli' && (!\Synth\Lib\LocalAccess::isDirectLoopbackClient($_SERVER)
        || synthManagementRequestRefusal($_SERVER, 'browser', true) !== null
        || ($_SERVER['HTTP_X_SYNTH_REQUEST'] ?? '') !== 'edit-api')) {
        synthApiRefuse(403, 'Request not allowed', 'forbidden');
        return;
    }
    $idText = substr((string) $route, strlen('edit/pipvision/'));
    if (preg_match('/\A[1-9][0-9]{0,17}\z/', $idText) !== 1) {
        synthApiRefuse(404, 'No such capture', 'not_found');
        return;
    }
    if ($_GET !== []) {
        synthApiRefuse(400, 'This route takes no query options', 'unknown_parameter');
        return;
    }
    $body = [];
    if ($method === 'PATCH') {
        \Synth\Lib\RequestBody::limit(65536);
        $raw = \Synth\Lib\RequestBody::read();
        $body = is_string($raw) ? json_decode($raw, true, 4) : null;
        if (!is_array($body) || array_is_list($body)) {
            synthApiRefuse(400, 'Send a JSON object', 'invalid');
            return;
        }
    }

    try {
        synthRuntimeBootstrapIfNeeded(dirname(__DIR__, 3), ['run_db_updates' => false]);
        \Synth\Core\DbManager\Database::boot(\Synth\Bootstrap::db());
        $gallery = new PipVisionGallery(dirname(__DIR__, 3));
        $id = (int) $idText;
        if (!($method === 'PATCH' ? $gallery->edit($id, $body) : $gallery->delete($id))) {
            synthApiRefuse(404, 'No such capture', 'not_found');
            return;
        }
        synthApiSend(200, ['ok' => true]);
    } catch (\InvalidArgumentException $error) {
        synthApiRefuse(400, $error->getMessage(), 'invalid');
    } catch (\Throwable $error) {
        \Synth\Lib\Logger::log(\Synth\Lib\Logger::ERROR, 'roleplay', 'pipvision edit failed: ' . get_class($error));
        synthApiRefuse(500, 'The capture could not be changed', 'internal');
    }
})();
