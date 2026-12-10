<?php
$eventsMemoriesActiveTab = $eventsMemoriesActiveTab ?? ($activeTab ?? 'eventlog');
$eventsMemoriesWebRoot = rtrim((string)($webRoot ?? ''), '/');
$eventsMemoriesUiRoot = $eventsMemoriesWebRoot . '/ui';

// The Roleplay groups, tabs, labels and icons are ui/nav.php's `roleplay` list (also the Roleplay menu).
require_once __DIR__ . DIRECTORY_SEPARATOR . 'nav_bridge.php';
$eventsMemoriesGroups = [];
foreach (synth_nav()['roleplay'] ?? [] as $eventsMemoriesGroup) {
    $eventsMemoriesTabs = [];
    foreach ($eventsMemoriesGroup['items'] as $eventsMemoriesItem) {
        $eventsMemoriesTabs[] = [
            'key' => $eventsMemoriesItem['key'],
            'label' => $eventsMemoriesItem['label'],
            'icon' => htmlspecialchars((string) ($eventsMemoriesItem['icon'] ?? ''), ENT_QUOTES, 'UTF-8'),
            'href' => $eventsMemoriesUiRoot . $eventsMemoriesItem['href'],
            // A tab ported to the Slim pages (`route`) is a plain link too, never switched in place.
            'external' => !empty($eventsMemoriesItem['external']) || !empty($eventsMemoriesItem['route']),
        ];
    }
    $eventsMemoriesGroups[] = [
        'key' => $eventsMemoriesGroup['key'],
        'label' => $eventsMemoriesGroup['label'],
        'aria' => $eventsMemoriesGroup['aria'] ?? $eventsMemoriesGroup['label'],
        'tabs' => $eventsMemoriesTabs,
    ];
}
?>
<div class="config-navigation events-memories-navigation" aria-label="Roleplay sections">
    <div class="tab-groups">
        <?php foreach ($eventsMemoriesGroups as $group): ?>
            <?php $groupTabKeys = array_column($group['tabs'], 'key'); ?>
            <section class="tab-group <?php echo in_array($eventsMemoriesActiveTab, $groupTabKeys, true) ? 'active' : ''; ?>" data-category="<?php echo htmlspecialchars($group['key'], ENT_QUOTES, 'UTF-8'); ?>">
                <div class="tab-group-label"><?php echo htmlspecialchars($group['label'], ENT_QUOTES, 'UTF-8'); ?></div>
                <div class="tab-buttons" role="tablist" aria-label="<?php echo htmlspecialchars($group['aria'], ENT_QUOTES, 'UTF-8'); ?>">
                    <?php foreach ($group['tabs'] as $tab): ?>
                        <?php $isActive = $eventsMemoriesActiveTab === $tab['key']; ?>
                        <a class="tab-button <?php echo $isActive ? 'active' : ''; ?>" href="<?php echo htmlspecialchars($tab['href'], ENT_QUOTES, 'UTF-8'); ?>" data-tab="<?php echo htmlspecialchars($tab['key'], ENT_QUOTES, 'UTF-8'); ?>" <?php echo empty($tab['external']) ? 'data-local-tab="true"' : ''; ?> <?php echo $isActive ? 'aria-current="page"' : ''; ?>><span class="tab-icon" aria-hidden="true"><?php echo $tab['icon']; ?></span><span><?php echo htmlspecialchars($tab['label'], ENT_QUOTES, 'UTF-8'); ?></span></a>
                    <?php endforeach; ?>
                </div>
            </section>
        <?php endforeach; ?>
    </div>
</div>
