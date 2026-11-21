<?php
/**
 * Scheduled tasks: missed visits, next-month invoices, 2-day renewal reminders, morning briefings.
 *
 * cPanel > Cron Jobs, every 10 minutes:
 *   php /home/YOURUSER/public_html/app/api/cron.php
 * or, if your host only allows URLs:
 *   curl -s "https://YOUR-APP-ADDRESS/api/cron.php?key=YOUR_CRON_KEY"
 * The key is in api/config.php. The app also runs these tasks on normal traffic as a fallback.
 */

require __DIR__ . '/lib/bootstrap.php';

if (!hx_installed()) {
    echo "HEXAGON is not installed yet.\n";
    exit(1);
}

if (PHP_SAPI !== 'cli') {
    $key = (string) (hx_config()['cron_key'] ?? '');
    if ($key === '' || !hash_equals($key, (string) ($_GET['key'] ?? ''))) {
        http_response_code(403);
        exit('Forbidden');
    }
    header('Content-Type: text/plain; charset=utf-8');
}

$result = run_cron(true);
echo date('Y-m-d H:i:s') . "\n" . implode("\n", $result['log'] ?? []) . "\n";
