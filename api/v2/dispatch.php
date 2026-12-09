<?php

// Thin v2 dispatch for explicit native dialogue: see Synth\Api\V2\Dispatcher (api/v2/Dispatcher.php).
// main.php and the tests call this name; loading this file still loads the request, protocol-state, player2-health
// and route helpers it always did.
require_once dirname(__DIR__, 2).'/lib/request.php';
require_once dirname(__DIR__, 2).'/lib/synth_protocol_state.php';
require_once dirname(__DIR__, 2).'/lib/player2_health.php';
require_once dirname(__DIR__, 2).'/bootstrap.php';
require_once __DIR__.'/routes.php';

function synth_api_v2_dispatch(string $root, array $event, string $route): void { \Synth\Api\V2\Dispatcher::dispatch($root, $event, $route); }
