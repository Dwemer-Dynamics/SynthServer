<?php

/**
 * The SYNTH shell for the legacy ui/*.php pages: the same top bar, section row and page header as the Slim/Twig
 * dashboard (components/top-nav.twig, components/synth-nav.twig, components/ui.twig page_head), drawn in PHP from
 * ui/nav.php, so a legacy page and a ported page look and navigate alike.
 *
 * ui/tmpl/navbar.php calls synth_nav_render_bar() and synth_nav_render_row(); a page calls synth_page_head() for its
 * header bar. Which menu and tab a page belongs to comes from ui/nav.php (its hrefs, `page`, `default` and `also`
 * entries), never from a list of filenames here. ui/public/index.php loads this file too, for the shared data.
 *
 * Include-only: .htaccess does not serve ui/tmpl/.
 */
declare(strict_types=1);

if (!function_exists('synth_nav')) {

    /** The navigation lists of ui/nav.php, read once per request. */
    function synth_nav(): array
    {
        static $navigation = null;
        if ($navigation === null) {
            $loaded = require dirname(__DIR__) . DIRECTORY_SEPARATOR . 'nav.php';
            $navigation = is_array($loaded) ? $loaded : [];
        }

        return $navigation;
    }

    /** HTML-escapes a text or attribute value. */
    function synth_nav_e($value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }

    /**
     * The running script's path below ui/ (core/npc_master.php, diaries.php), from SCRIPT_NAME. Empty when
     * the script is not below ui/.
     */
    function synth_nav_script(?array $server = null): string
    {
        $server = $server ?? $_SERVER;
        $script = str_replace('\\', '/', (string) ($server['SCRIPT_NAME'] ?? ($server['PHP_SELF'] ?? '')));
        $position = strpos($script, '/ui/');
        if ($position === false) {
            return '';
        }

        return ltrim(substr($script, $position + 4), '/');
    }

    /** Every tab item of the top menus, with the key of the menu that holds it. */
    function synth_nav_items(): array
    {
        $items = [];
        foreach (synth_nav()['menus'] ?? [] as $menu) {
            foreach ($menu['sections'] ?? [] as $section) {
                foreach ($section['items'] ?? [] as $item) {
                    $items[] = ['menu' => $menu['key'], 'item' => $item];
                }
            }
        }

        return $items;
    }

    /**
     * The menu and tab the page belongs to: ['menu' => key|null, 'current' => tab key|null].
     *
     * A tab whose href names this script (and, when the href has a ?tab=, the same tab) wins; with no matching ?tab=,
     * the script's `default` tab; then a tab whose `page` is this script (a classic page opened on its own); then a
     * menu's `also` list. home.php is the Home menu. A tab's own `menu` overrides the menu that lists it.
     */
    function synth_nav_resolve(?string $script = null, ?array $query = null): array
    {
        $script = $script ?? synth_nav_script();
        $query = $query ?? $_GET;
        $tab = isset($query['tab']) && is_string($query['tab']) ? $query['tab'] : null;
        if ($script === 'home.php') {
            return ['menu' => 'home', 'current' => 'home'];
        }

        $found = ['exact' => null, 'default' => null, 'page' => null];
        foreach (synth_nav_items() as $entry) {
            $item = $entry['item'];
            $href = (string) ($item['href'] ?? '');
            $hrefPath = ltrim((string) parse_url($href, PHP_URL_PATH), '/');
            parse_str((string) parse_url($href, PHP_URL_QUERY), $hrefQuery);
            $hrefTab = isset($hrefQuery['tab']) && is_string($hrefQuery['tab']) ? $hrefQuery['tab'] : null;
            if ($hrefPath === $script) {
                if ($found['exact'] === null && ($hrefTab === null || $hrefTab === $tab)) {
                    $found['exact'] = $entry;
                }
                if ($found['default'] === null && !empty($item['default'])) {
                    $found['default'] = $entry;
                }
            }
            if ($found['page'] === null && ($item['page'] ?? null) === $script) {
                $found['page'] = $entry;
            }
        }
        foreach ($found as $entry) {
            if ($entry !== null) {
                return ['menu' => $entry['item']['menu'] ?? $entry['menu'], 'current' => $entry['item']['key']];
            }
        }
        foreach (synth_nav()['menus'] ?? [] as $menu) {
            if (in_array($script, $menu['also'] ?? [], true)) {
                return ['menu' => $menu['key'], 'current' => null];
            }
        }

        return ['menu' => null, 'current' => null];
    }

    /**
     * Where an old dashboard URL now lives, by ui/public/legacy-redirects.php: the full new URL (starting with $uiBase),
     * or null when no rule names this path and query. $path is relative to ui/ (control_panel.php, configuration).
     */
    function synth_legacy_redirect(string $path, array $query, string $uiBase): ?string
    {
        static $table = null;
        if ($table === null) {
            $loaded = require dirname(__DIR__) . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'legacy-redirects.php';
            $table = is_array($loaded) ? $loaded : [];
        }
        $tab = isset($query['tab']) && is_string($query['tab']) ? $query['tab'] : null;
        foreach ($table[$path] ?? [] as $rule) {
            if ((isset($rule['tab']) && $rule['tab'] !== $tab) || (!empty($rule['no_tab']) && $tab !== null)) {
                continue;
            }
            foreach ($rule['match'] ?? [] as $name => $value) {
                if (($query[$name] ?? null) !== $value) {
                    continue 2;
                }
            }
            // A fragment (#player-quests) stays at the end, after any carried arguments.
            [$to, $fragment] = array_pad(explode('#', (string) $rule['to'], 2), 2, null);
            parse_str((string) parse_url($to, PHP_URL_QUERY), $fixed);
            $carried = array_diff_key($query, array_flip($rule['drop'] ?? ['tab', 'embed']), $fixed);
            $carried = empty($rule['root']) ? array_filter($carried, static fn ($value): bool => is_string($value)) : [];
            if ($carried !== []) {
                $to .= (str_contains($to, '?') ? '&' : '?') . http_build_query($carried, '', '&', PHP_QUERY_RFC3986);
            }

            // A root rule's URL is relative to the install root (the /api/v1 downloads), any other to the UI base path.
            $base = rtrim($uiBase, '/');
            if (!empty($rule['root']) && str_ends_with($base, '/ui')) {
                $base = substr($base, 0, -3);
            }

            return $base . $to . ($fragment !== null ? '#' . $fragment : '');
        }

        return null;
    }

    /**
     * For an old ui/*.php script: answers 302 (Cache-Control: no-store) and ends the request when its URL has moved to
     * a Slim/Twig page. Call it before any output, session or database work. Only GET and HEAD are redirected.
     */
    function synth_legacy_redirect_send(?array $server = null, ?array $query = null): void
    {
        $server = $server ?? $_SERVER;
        $method = strtoupper((string) ($server['REQUEST_METHOD'] ?? 'GET'));
        if ($method !== 'GET' && $method !== 'HEAD') {
            return;
        }
        $script = synth_nav_script($server);
        $scriptName = str_replace('\\', '/', (string) ($server['SCRIPT_NAME'] ?? ''));
        $position = strpos($scriptName, '/ui/');
        if ($script === '' || $position === false) {
            return;
        }
        $location = synth_legacy_redirect($script, $query ?? $_GET, substr($scriptName, 0, $position) . '/ui');
        if ($location === null) {
            return;
        }
        header('Location: ' . $location, true, 302);
        header('Cache-Control: no-store');
        exit;
    }

    /** True for a development build (.version_number.txt contains "dev"): the wordmark then reads SYNTH DEV. */
    function synth_nav_dev_build(): bool
    {
        $versionFile = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . '.version_number.txt';
        $version = is_file($versionFile) ? trim((string) file_get_contents($versionFile)) : '';

        return stripos($version, 'dev') !== false;
    }

    /** One link of a top menu panel. */
    function synth_nav_render_top_item(array $item, ?string $current, string $uiBase): string
    {
        $on = $current !== null && ($item['key'] ?? null) === $current;

        return '<a class="synth-top-item' . ($on ? ' active' : '') . '" href="' . synth_nav_e($uiBase . ($item['href'] ?? ''))
            . '"' . ($on ? ' aria-current="page"' : '') . '><span class="synth-top-icon" aria-hidden="true">'
            . synth_nav_e($item['icon'] ?? '') . '</span><span>' . synth_nav_e($item['label'] ?? '') . '</span></a>';
    }

    /** The sections of one menu panel; a lone section has no heading. */
    function synth_nav_render_top_sections(array $sections, ?string $current, string $uiBase, bool $headings): string
    {
        $html = '';
        foreach ($sections as $section) {
            $html .= '<section class="synth-top-section">';
            if ($headings) {
                $html .= '<p class="synth-top-section-head">' . synth_nav_e($section['label'] ?? '') . '</p>';
            }
            $html .= '<ul>';
            foreach ($section['items'] ?? [] as $item) {
                $html .= '<li>' . synth_nav_render_top_item($item, $current, $uiBase) . '</li>';
            }
            $html .= '</ul></section>';
        }

        return $html;
    }

    /**
     * The top bar (markup shared with components/top-nav.twig): the brand image and wordmark (SYNTH Home), the
     * SYNTH menus, the "Pages" menu of narrow screens and the DwemerDistro Home link. The page's menu and tab are
     * marked with a class and aria-current only, so nothing moves.
     */
    function synth_nav_render_bar(string $webRoot, array $state, bool $devBuild): string
    {
        $navigation = synth_nav();
        $uiBase = rtrim($webRoot, '/') . '/ui';
        $menuKey = $state['menu'] ?? null;
        $current = $state['current'] ?? null;
        $home = $menuKey === 'home';

        $html = '<div class="synth-navbar-wrapper"><nav class="synth-navbar synth-top-nav" aria-label="Main navigation">';
        $html .= '<a class="synth-top-brand' . ($home ? ' is-current' : '') . '" href="' . synth_nav_e($uiBase . '/?section=home')
            . '" title="SYNTH Home"' . ($home ? ' aria-current="page"' : '') . '>'
            . '<img src="' . synth_nav_e($uiBase . '/images/synth-navbar.png') . '" alt="SYNTH Home" width="40" height="40">'
            . '<span class="synth-brand-wordmark" aria-hidden="true">SYNTH' . ($devBuild ? ' DEV' : '') . '</span></a>';
        $html .= '<ul class="synth-top-menus">';
        foreach ($navigation['menus'] ?? [] as $index => $menu) {
            $on = ($menu['key'] ?? null) === $menuKey;
            $sections = $menu['sections'] ?? [];
            $html .= '<li><details class="synth-top-menu' . ($on ? ' is-current' : '') . '" data-synth-menu data-menu="'
                . synth_nav_e($menu['key'] ?? '') . '"><summary class="synth-top-link synth-top-title"'
                . ($on ? ' aria-current="true"' : '') . '><span class="synth-top-icon" aria-hidden="true">'
                . synth_nav_e($menu['icon'] ?? '') . '</span><span class="synth-top-label">' . synth_nav_e($menu['label'] ?? '')
                . '</span></summary><div class="synth-top-panel' . ($index >= 2 ? ' synth-top-panel-end' : '')
                . '" style="--synth-panel-columns: ' . count($sections) . '">'
                . synth_nav_render_top_sections($sections, $on ? $current : null, $uiBase, count($sections) > 1)
                . '</div></details></li>';
        }
        $html .= '</ul>';

        // Narrow screens: every section of every menu in one panel, Home first.
        $html .= '<details class="synth-top-menu synth-top-all" data-synth-menu><summary class="synth-top-link">'
            . '<span aria-hidden="true">☰</span> Pages</summary><div class="synth-top-panel synth-top-panel-all">'
            . '<section class="synth-top-section"><p class="synth-top-section-head">SYNTH</p><ul><li>'
            . synth_nav_render_top_item(['key' => 'home', 'icon' => '🏠', 'label' => 'Home', 'href' => '/?section=home'], $home ? 'home' : null, $uiBase)
            . '</li></ul></section>';
        foreach ($navigation['menus'] ?? [] as $menu) {
            $on = ($menu['key'] ?? null) === $menuKey;
            $html .= synth_nav_render_top_sections($menu['sections'] ?? [], $on ? $current : null, $uiBase, true);
        }
        $html .= '</div></details>';
        $html .= '<a class="synth-top-link synth-top-out" href="' . synth_nav_e($navigation['distro_home'] ?? '/Dwemer-Dashboard/index.php')
            . '">DwemerDistro Home<span aria-hidden="true"> ↗</span></a>';
        $html .= '</nav></div>';

        return $html;
    }

    /**
     * The row under the bar (markup shared with components/synth-nav.twig): the tabs of the page's menu as links, in
     * the hub style, with the data-category and data-tab hooks of the hub rows. Empty for Home and for pages in no
     * menu.
     */
    function synth_nav_render_row(string $webRoot, array $state): string
    {
        $menuKey = $state['menu'] ?? null;
        $current = $state['current'] ?? null;
        $groups = [];
        foreach (synth_nav()['menus'] ?? [] as $menu) {
            if (($menu['key'] ?? null) === $menuKey) {
                $groups = $menu['sections'] ?? [];
            }
        }
        if ($groups === []) {
            return '';
        }

        $uiBase = rtrim($webRoot, '/') . '/ui';
        $count = count($groups);
        $html = '<div class="config-navigation synth-subnav" role="navigation" aria-label="Pages in this section">'
            . '<div class="tab-groups' . ($count === 1 ? ' one-group' : ($count === 2 ? ' two-groups' : '')) . '">';
        foreach ($groups as $group) {
            $keys = array_map(static fn(array $item): string => (string) ($item['key'] ?? ''), $group['items'] ?? []);
            $active = $current !== null && in_array($current, $keys, true);
            $html .= '<section class="tab-group' . ($active ? ' active' : '') . '" data-category="' . synth_nav_e($group['key'] ?? '')
                . '" aria-label="' . synth_nav_e($group['label'] ?? '') . '"><div class="tab-group-label">'
                . synth_nav_e($group['label'] ?? '') . '</div><div class="tab-buttons">';
            foreach ($group['items'] ?? [] as $item) {
                $on = $current !== null && ($item['key'] ?? null) === $current;
                $html .= '<a class="tab-button' . ($on ? ' active' : '') . '" href="' . synth_nav_e($uiBase . ($item['href'] ?? ''))
                    . '" data-tab="' . synth_nav_e($item['key'] ?? '') . '"' . ($on ? ' aria-current="page"' : '')
                    . '><span class="tab-icon" aria-hidden="true">' . synth_nav_e($item['icon'] ?? '')
                    . '</span><span class="tab-label">' . synth_nav_e($item['label'] ?? '') . '</span></a>';
            }
            $html .= '</div></section>';
        }

        return $html . '</div></div>';
    }

    /**
     * The one page header bar (page-shell.css; the same markup as the page_head macro of components/ui.twig): the
     * page name in the title font, a one-line purpose beside it and optional actions at the right end.
     *
     * $title and $note are text (escaped here). $actions is markup the page has already built (buttons); it is
     * written as it is, so never pass request or database text in it. $titleId keeps an id a page script or an
     * aria-labelledby already points at.
     */
    function synth_page_head(string $title, ?string $note = null, string $actions = '', ?string $titleId = null): string
    {
        $html = '<div class="page-header chim-page-head synth-page-head">'
            . '<h1' . ($titleId !== null && $titleId !== '' ? ' id="' . synth_nav_e($titleId) . '"' : '')
            . ' class="api-title chim-page-head-title synth-page-head-title">' . synth_nav_e($title) . '</h1>';
        if ($note !== null && $note !== '') {
            $html .= '<p class="page-subtitle chim-page-head-note synth-page-head-note">' . synth_nav_e($note) . '</p>';
        }
        if ($actions !== '') {
            $html .= '<div class="chim-page-head-actions synth-page-head-actions">' . $actions . '</div>';
        }

        return $html . '</div>';
    }
}
