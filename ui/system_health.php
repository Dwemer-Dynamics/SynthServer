<?php

declare(strict_types=1);

/**
 * System Health moved to the Slim/Twig dashboard: /ui/?section=control&tab=health (templates/control-health.twig,
 * assets/system-health.js). This old URL answers 302 there (ui/public/legacy-redirects.php); the file stays until the
 * UI cutover retires the legacy pages.
 */
require_once __DIR__ . DIRECTORY_SEPARATOR . 'tmpl' . DIRECTORY_SEPARATOR . 'nav_bridge.php';
synth_legacy_redirect_send();

// Not a GET or HEAD request, or no rule matched: nothing lives here any more.
http_response_code(404);
header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: no-store');
echo "Not found.\n";
