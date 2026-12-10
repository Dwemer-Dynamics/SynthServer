<?php
require_once __DIR__ . '/../../lib/autoload.php';
if (defined('SYNTH_SHARED_NAVBAR_RENDERED')) {
 return;
}
define('SYNTH_SHARED_NAVBAR_RENDERED', true);

// Define base paths if not already defined
if (!defined('BASE_PATH')) {
 define('BASE_PATH', dirname(dirname(__DIR__)));
}
if (!defined('UI_PATH')) {
 define('UI_PATH', dirname(__DIR__));
}

// Get the relative web path from document root to our application if not already defined
if (!isset($webRoot)) {
 $scriptPath = $_SERVER['SCRIPT_NAME'];
 $webRoot = dirname(dirname(dirname($scriptPath))); // Go up three levels from the script location
 if ($webRoot == '/') $webRoot = '';
 $webRoot = rtrim($webRoot, '/');
}

// Ensure runtime globals are available for UI chrome even when included directly.
if (defined('BASE_PATH') && (!\Synth\Bootstrap::has('DBDRIVER') || !\Synth\Bootstrap::has('db'))) {
 $enginePath = BASE_PATH . DIRECTORY_SEPARATOR;
 @require_once($enginePath . "lib" . DIRECTORY_SEPARATOR . "runtime_bootstrap.php");
 if (function_exists('synthRuntimeBootstrapIfNeeded')) {
 @synthRuntimeBootstrapIfNeeded($enginePath, [
 'load_general_settings' => true,
 'load_stt_connector' => false,
 'load_tts_connector' => false,
 'load_player_name' => false,
 'load_narrator' => false,
 ]);
 }
}

// Function to validate plugin version format - just check it's not too long
function isValidPluginVersion($version) {
 // Simple validation: version should be 10 characters or less
 return strlen($version) <= 10;
}

$pluginVersionDisplay = 'N/A'; // Default value

// Attempt to use the shared $db object if available and valid
if (\Synth\Bootstrap::has('db') && is_object(\Synth\Bootstrap::db())) {
 try {
 if (method_exists(\Synth\Bootstrap::db(), 'fetchOne')) {
 $pluginVersionRow = ['value' => \Synth\Managers\ConfigManager\ConfigManager::shared()->get('conf', 'plugin_dll_version')];
 if ($pluginVersionRow && isset($pluginVersionRow['value']) && trim($pluginVersionRow['value']) !== '') {
 $version = trim($pluginVersionRow['value']);
 // Validate that the version follows the expected format
 if (isValidPluginVersion($version)) {
 $pluginVersionDisplay = htmlspecialchars($version, ENT_QUOTES, 'UTF-8');
 }
 }
 } elseif (method_exists(\Synth\Bootstrap::db(), 'fetchAll')) {
 // Fallback to fetchAll on the shared $db if fetchOne not found
 $rows = (static function ($stored) { return $stored === null ? [] : [['value' => $stored]]; })(\Synth\Managers\ConfigManager\ConfigManager::shared()->get('conf', 'plugin_dll_version'));
 if ($rows && isset($rows[0]) && isset($rows[0]['value']) && trim($rows[0]['value']) !== '') {
 $version = trim($rows[0]['value']);
 // Validate that the version follows the expected format
 if (isValidPluginVersion($version)) {
 $pluginVersionDisplay = htmlspecialchars($version, ENT_QUOTES, 'UTF-8');
 }
 }
 }
 } catch (Exception $e) {
 // Just keep the default value and log the error
 \Synth\Lib\Logger::log(\Synth\Lib\Logger::ERROR, 'navbar', "Error fetching plugin version using global \$db: " . $e->getMessage());
 }
} else {
 // Only attempt to create a new DB connection if we don't already have a global one
 // and only if we have all the required components
 try {
 if (\Synth\Bootstrap::has('DBDRIVER') && !empty(\Synth\Bootstrap::config('DBDRIVER'))) {
 $dbDriverFile = BASE_PATH . DIRECTORY_SEPARATOR . "lib" . DIRECTORY_SEPARATOR . \Synth\Bootstrap::config("DBDRIVER") . ".class.php";

 // Only try to load the SQL class if it doesn't already exist
 if (!class_exists('sql') && file_exists($dbDriverFile)) {
 @require_once($dbDriverFile);
 }

 // Only create a new connection if the class was loaded successfully
 if (class_exists('sql')) {
 // Suppress warnings/errors in this section as it's purely for UI decoration
 @$localDb = new sql();

 if ($localDb && is_object($localDb)) {
 if (method_exists($localDb, 'fetchOne')) {
 $pluginVersionRow = @$localDb->fetchOne("SELECT config_value AS value FROM public.core_config_setting WHERE scope = 'conf' AND config_key='plugin_dll_version'");
 if ($pluginVersionRow && isset($pluginVersionRow['value']) && trim($pluginVersionRow['value']) !== '') {
 $version = trim($pluginVersionRow['value']);
 // Validate that the version follows the expected format
 if (isValidPluginVersion($version)) {
 $pluginVersionDisplay = htmlspecialchars($version, ENT_QUOTES, 'UTF-8');
 }
 }
 } elseif (method_exists($localDb, 'fetchAll')) {
 $rows = @$localDb->fetchAll("SELECT config_value AS value FROM public.core_config_setting WHERE scope = 'conf' AND config_key='plugin_dll_version' LIMIT 1");
 if ($rows && isset($rows[0]) && isset($rows[0]['value']) && trim($rows[0]['value']) !== '') {
 $version = trim($rows[0]['value']);
 // Validate that the version follows the expected format
 if (isValidPluginVersion($version)) {
 $pluginVersionDisplay = htmlspecialchars($version, ENT_QUOTES, 'UTF-8');
 }
 }
 }
 }
 }
 }
 } catch (Exception $e) {
 // Just continue with the default value
 \Synth\Lib\Logger::log(\Synth\Lib\Logger::ERROR, 'navbar', "Error in navbar fallback DB connection: " . $e->getMessage());
 }
}

// Add link to navbar CSS
echo '<link rel="stylesheet" href="' . $webRoot . '/ui/css/navbar.css">';
// The shared bar's menus (head.html links its styles, ui/assets/top-nav.css; the Slim/Twig shell loads the same files).
echo '<script src="' . $webRoot . '/ui/assets/top-nav.js" defer></script>';
$themeCssPath = __DIR__ . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . 'css' . DIRECTORY_SEPARATOR . 'synth-theme.css';
$themeCssVersion = file_exists($themeCssPath) ? strval(filemtime($themeCssPath)) : strval(time());
echo '<link rel="stylesheet" href="' . $webRoot . '/ui/css/synth-theme.css?v=' . rawurlencode($themeCssVersion) . '">';

// Server version and dev-build detection
// Read version from .version_number.txt
$versionFile = dirname(__DIR__, 2) . '/.version_number.txt';
$serverVersionRaw = '0.7.2'; // fallback
if (file_exists($versionFile)) {
 $versionContent = trim(file_get_contents($versionFile));
 if ($versionContent !== '') {
 $serverVersionRaw = $versionContent;
 }
}
$isDevBuild = (stripos($serverVersionRaw, 'dev') !== false);
$serverVersionDisplay = trim(str_ireplace('dev', '', $serverVersionRaw));

?>
<?php
// The shared bar and the row of the page's own menu (ui/tmpl/nav_bridge.php, from ui/nav.php). A page that draws its
// own tab row from the same lists (the Configuration hub, Control Panel and Roleplay) sets $SYNTH_NAV_OWN_ROW.
require_once __DIR__ . DIRECTORY_SEPARATOR . 'nav_bridge.php';
$synthNavState = synth_nav_resolve();
echo synth_nav_render_bar($webRoot, $synthNavState, $isDevBuild);
if (empty($SYNTH_NAV_OWN_ROW)) {
 echo synth_nav_render_row($webRoot, $synthNavState);
}
?>
<div id="toast-notification" class="toast-notification"><span class="message"></span></div>
<script>
function showToast(message, duration = 3000) {
 const toast = document.getElementById('toast-notification');
 if (!toast) return;
 toast.querySelector('.message').textContent = message;
 toast.classList.add('show');
 setTimeout(() => { toast.classList.remove('show'); }, duration);
}
</script>
