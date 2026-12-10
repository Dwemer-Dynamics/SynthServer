<?php
// The classic TTS Studio page. Every tab and action moved to /ui/tts-studio (P43, P43b); a GET or HEAD answers 302 there
// through ui/public/legacy-redirects.php, and any other request is sent to the Studio with 303.
require_once __DIR__ . DIRECTORY_SEPARATOR . 'tmpl' . DIRECTORY_SEPARATOR . 'nav_bridge.php';
synth_legacy_redirect_send();
$scriptName = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
header('Location: ' . substr($scriptName, 0, max(0, (int) strrpos($scriptName, '/ui/'))) . '/ui/tts-studio', true, 303);
header('Cache-Control: no-store');
