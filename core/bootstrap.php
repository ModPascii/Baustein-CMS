<?php
/**
 * Baustein CMS – Startdatei: lädt Konfiguration, Datenbank, Kernfunktionen und Plugins
 */
define('CMS', true);
define('CMS_VERSION', '1.2.5');
define('CMS_ROOT', dirname(__DIR__));
// Offizielle Quelle für Updates (GitHub- oder Codeberg-Projekt). Leer = keine voreingestellte Quelle.
define('CMS_UPDATE_SOURCE', 'https://github.com/ModPascii/baustein-cms');
// Liste der Plugin-Updates und öffentlicher Schlüssel, mit dem die Unterschrift von Plugin-Updates
// (core/plugin-updates.php) und von offiziellen CMS-Updates (core/updates.php) geprüft wird
define('CMS_PLUGIN_SOURCE', 'https://github.com/ModPascii/baustein-cms/releases/download/plugins/plugins.json');
define('CMS_PLUGIN_KEY', 'Js+po68rDrwLpSer6/WR4gSSKHi1mXWqkQhrxC52DLo=');

error_reporting(E_ALL);
ini_set('display_errors', '0');
mb_internal_encoding_safe();

require_once __DIR__ . '/functions.php';

if (!is_file(CMS_ROOT . '/config.php')) {
    header('Location: ' . base_path() . '/install.php');
    exit;
}
require CMS_ROOT . '/config.php';

if (defined('DEBUG') && DEBUG) {
    ini_set('display_errors', '1');
}

$GLOBALS['DB_CFG'] = [
    'driver' => DB_DRIVER,
    'path' => defined('DB_PATH') ? DB_PATH : '',
    'host' => defined('DB_HOST') ? DB_HOST : '',
    'name' => defined('DB_NAME') ? DB_NAME : '',
    'user' => defined('DB_USER') ? DB_USER : '',
    'pass' => defined('DB_PASS') ? DB_PASS : '',
    'prefix' => defined('DB_PREFIX') ? DB_PREFIX : 'bs_',
];

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/migrate.php';
require_once __DIR__ . '/hooks.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/totp.php';
require_once __DIR__ . '/mail.php';
require_once __DIR__ . '/mail-design.php';
require_once __DIR__ . '/blocks.php';
require_once __DIR__ . '/blocks-core.php';
require_once __DIR__ . '/content.php';
require_once __DIR__ . '/terms.php';
require_once __DIR__ . '/revisions.php';
require_once __DIR__ . '/redirects.php';
require_once __DIR__ . '/forms.php';
require_once __DIR__ . '/media.php';
require_once __DIR__ . '/theme.php';
require_once __DIR__ . '/social.php';
require_once __DIR__ . '/cache.php';
require_once __DIR__ . '/stats.php';
require_once __DIR__ . '/plugins.php';

try {
    db();
    maybe_migrate();
} catch (Throwable $e) {
    http_response_code(503);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><meta charset="utf-8"><title>Datenbankfehler</title>'
        . '<div style="font-family:system-ui,sans-serif;max-width:560px;margin:80px auto;padding:0 20px">'
        . '<h1>Keine Verbindung zur Datenbank</h1><p>Bitte prüfe die Zugangsdaten in <code>config.php</code>.</p>'
        . ((defined('DEBUG') && DEBUG) ? '<pre>' . htmlspecialchars($e->getMessage()) . '</pre>' : '') . '</div>';
    exit;
}

$tz = (string) setting('timezone', 'Europe/Berlin');
if (!in_array($tz, timezone_identifiers_list(), true)) {
    $tz = 'Europe/Berlin';
}
date_default_timezone_set($tz);

// Theme-Funktionen laden (optional: themes/<theme>/functions.php)
foreach (array_reverse(theme_chain()) as $bs_theme) {
    if (is_file(CMS_ROOT . '/themes/' . $bs_theme . '/functions.php')) {
        include_once CMS_ROOT . '/themes/' . $bs_theme . '/functions.php';
    }
}
unset($bs_theme);

load_plugins();
do_action('init');

function mb_internal_encoding_safe(): void
{
    if (function_exists('mb_internal_encoding')) {
        mb_internal_encoding('UTF-8');
    }
}
