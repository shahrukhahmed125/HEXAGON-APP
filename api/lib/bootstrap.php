<?php
/**
 * HEXAGON app: shared bootstrap for the API, the cron runner and the installer.
 * Plain PHP 7.4+ with PDO SQLite. No Composer, no framework.
 */

define('HX_VERSION', '1.9.0');
define('HX_ROOT', dirname(__DIR__, 2));
define('HX_CONFIG_FILE', HX_ROOT . '/api/config.php');

date_default_timezone_set('Asia/Karachi');
mb_internal_encoding('UTF-8');

require __DIR__ . '/util.php';
require __DIR__ . '/db.php';
require __DIR__ . '/auth.php';
require __DIR__ . '/mailer.php';
require __DIR__ . '/push.php';
require __DIR__ . '/domain.php';
require __DIR__ . '/billing.php';
require __DIR__ . '/payroll.php';
require __DIR__ . '/cron.php';

/** The installer writes api/config.php. Until then the app is "not installed". */
function hx_config(bool $reload = false): array
{
    static $cfg = null;
    if ($cfg === null || $reload) {
        $cfg = is_file(HX_CONFIG_FILE) ? (require HX_CONFIG_FILE) : [];
        if (!is_array($cfg)) {
            $cfg = [];
        }
    }
    return $cfg;
}

function hx_installed(): bool
{
    $cfg = hx_config();
    return !empty($cfg['installed']) && !empty($cfg['data_dir']);
}

function hx_data_dir(): string
{
    $cfg = hx_config();
    return rtrim($cfg['data_dir'] ?? (HX_ROOT . '/data'), '/\\');
}
