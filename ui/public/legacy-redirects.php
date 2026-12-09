<?php

/**
 * The legacy redirect table: old dashboard URLs that now open a Slim/Twig page. ui/public/index.php reads it as
 * $legacyRedirect (old Slim-side URLs), and the old ui/*.php scripts read it through synth_legacy_redirect_send()
 * (ui/tmpl/nav_bridge.php), so a bookmark of a ported page answers 302 whichever server path it takes.
 *
 * Keys are paths relative to ui/: a legacy script (control_panel.php) or a Slim path (configuration). Each rule:
 *   tab   optional: the rule applies only when ?tab= has this value; without it, to every request of that path.
 *   to    the new URL, relative to the UI base path (/ui), with its own query.
 *   drop  query names not carried to the new URL (default: tab and embed). Every other argument travels along,
 *         unless the new URL already names it.
 *
 * Each page port (R12) adds its rows here; the cutover (R13) retires the legacy scripts these rows point away from.
 * Include-only: ui/public/ serves only index.php.
 */
declare(strict_types=1);

return [
    // System Health (Control Panel > Diagnostics), the first page on the Slim/Twig pattern.
    'system_health.php' => [
        ['to' => '/?section=control&tab=health'],
    ],
    'control_panel.php' => [
        ['tab' => 'health', 'to' => '/?section=control&tab=health'],
    ],
];
