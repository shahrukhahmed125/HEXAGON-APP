<?php
/**
 * HEXAGON API. One entry point: api/?a=<action>.
 * GET reads, POST writes (JSON body, or multipart for photo uploads).
 * Actions are plain functions named api_<area>_<name>, grouped by role in api/routes/.
 */

require __DIR__ . '/lib/bootstrap.php';

header('X-Frame-Options: DENY');
header('Referrer-Policy: same-origin');

$action = isset($_GET['a']) ? (string) $_GET['a'] : '';

try {
    if (!hx_installed()) {
        fail('not_installed', 503);
    }
    if ((int) val('PRAGMA user_version') < 9) {
        migrate();
    }
    if (!preg_match('/^[a-z]+(\.[a-z_]+)*$/', $action)) {
        fail('Unknown action.', 404);
    }
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    $in = $_GET;
    if ($method === 'POST') {
        $type = $_SERVER['CONTENT_TYPE'] ?? '';
        if (str_contains($type, 'application/json')) {
            $body = json_decode((string) file_get_contents('php://input'), true);
            $in = array_merge($in, is_array($body) ? $body : []);
        } else {
            $in = array_merge($in, $_POST);
        }
    }

    $area = explode('.', $action)[0];
    $routeFiles = ['auth' => 'common', 'notif' => 'common', 'push' => 'common', 'file' => 'common', 'upload' => 'common', 'invoice' => 'common', 'c' => 'customer', 'e' => 'employee', 'a' => 'admin'];
    if (!isset($routeFiles[$area])) {
        fail('Unknown action.', 404);
    }
    require __DIR__ . '/routes/' . $routeFiles[$area] . '.php';
    $fn = 'api_' . str_replace('.', '_', $action);
    if (!function_exists($fn)) {
        fail('Unknown action.', 404);
    }

    // Writes must come from the app. Sign-in and first-time setup have no session token yet.
    // Handlers that change data call post_only(); reads accept GET.
    if ($method === 'POST') {
        check_csrf(!in_array($action, ['auth.login', 'auth.setup'], true));
    }

    // Role gates by prefix.
    if ($area === 'c') {
        require_role('customer');
    } elseif ($area === 'e') {
        require_role('employee');
    } elseif ($area === 'a') {
        require_role('admin');
    }

    // Keep schedules, invoices and reminders moving even if the cron job is not set up.
    if (cron_due() && $action !== 'file') {
        try {
            run_cron();
        } catch (Throwable $e) {
            error_log('HEXAGON cron: ' . $e->getMessage());
        }
    }

    $data = $fn($in, $method);
    json_out(['ok' => true, 'data' => $data]);
} catch (ApiError $e) {
    json_out(['ok' => false, 'error' => $e->getMessage(), 'field' => $e->field], $e->status);
} catch (Throwable $e) {
    error_log('HEXAGON API ' . $action . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
    json_out(['ok' => false, 'error' => 'Something went wrong on the server. Try again in a moment.'], 500);
}
