<?php
/** Sessions, sign-in, roles and request protection. */

function session_boot(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    $dir = hx_data_dir() . '/sessions';
    if (!is_dir($dir)) {
        @mkdir($dir, 0700, true);
    }
    if (is_dir($dir) && is_writable($dir)) {
        session_save_path($dir);
    }
    $lifetime = 60 * 60 * 24 * 60; // Stay signed in for 60 days, like a phone app.
    ini_set('session.gc_maxlifetime', (string) $lifetime);
    ini_set('session.use_strict_mode', '1');
    $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    session_name('hxsid');
    session_set_cookie_params([
        'lifetime' => $lifetime,
        'path' => '/',
        'secure' => $secure,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

function current_user(): ?array
{
    if (array_key_exists('HX_USER', $GLOBALS)) {
        return $GLOBALS['HX_USER'];
    }
    session_boot();
    $user = null;
    if (!empty($_SESSION['uid'])) {
        $user = one('SELECT id, role, name, phone, email, status, created_at FROM users WHERE id = ?', [(int) $_SESSION['uid']]);
        if (!$user || $user['status'] !== 'active') {
            $user = null;
            $_SESSION = [];
        }
    }
    $GLOBALS['HX_USER'] = $user;
    return $user;
}

function require_role(string ...$roles): array
{
    $user = current_user();
    if (!$user) {
        fail('Your session has ended. Sign in again.', 401);
    }
    if ($roles && !in_array($user['role'], $roles, true)) {
        fail('This part of the app is not available for your account.', 403);
    }
    return $user;
}

function csrf_token(): string
{
    session_boot();
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(16));
    }
    return $_SESSION['csrf'];
}

/** Every write must come from the app itself: same-site cookie plus a header a plain form can't send. */
function check_csrf(bool $needToken): void
{
    $header = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    $requested = $_SERVER['HTTP_X_REQUESTED_WITH'] ?? '';
    if ($requested !== 'HexagonApp') {
        fail('This request did not come from the HEXAGON app.', 403);
    }
    if ($needToken && (!$header || !hash_equals(csrf_token(), $header))) {
        fail('Your session expired. Refresh the page and try again.', 419);
    }
}

function sign_in(array $user): void
{
    session_boot();
    session_regenerate_id(true);
    $_SESSION['uid'] = (int) $user['id'];
    $_SESSION['csrf'] = bin2hex(random_bytes(16));
    q('UPDATE users SET last_login = ? WHERE id = ?', [now(), $user['id']]);
    unset($GLOBALS['HX_USER']);
}

function sign_out(): void
{
    session_boot();
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 3600, $p['path'], $p['domain'] ?? '', $p['secure'], $p['httponly']);
    }
    session_destroy();
    $GLOBALS['HX_USER'] = null;
}

function throttle_login(): void
{
    $ip = client_ip();
    $since = time() - 15 * 60;
    q('DELETE FROM login_attempts WHERE at < ?', [$since]);
    $count = (int) val('SELECT COUNT(*) FROM login_attempts WHERE ip = ? AND at >= ?', [$ip, $since]);
    if ($count >= 10) {
        fail('Too many attempts. Wait 15 minutes, then try again.', 429);
    }
}

function note_failed_login(): void
{
    insert('login_attempts', ['ip' => client_ip(), 'at' => time()]);
}

/** One-time setup codes let new people choose their own password. Valid for 7 days. */
function issue_setup_code(int $userId): string
{
    $code = random_code(6);
    q('UPDATE users SET setup_code = ?, setup_expires = ? WHERE id = ?', [password_hash($code, PASSWORD_DEFAULT), date('Y-m-d H:i:s', time() + 7 * 86400), $userId]);
    return $code;
}

function find_user_by_login(string $login): ?array
{
    $login = trim($login);
    if ($login === '') {
        return null;
    }
    if (str_contains($login, '@')) {
        return one('SELECT * FROM users WHERE lower(email) = ? ORDER BY id LIMIT 1', [strtolower($login)]);
    }
    $phone = norm_phone($login);
    return $phone === '' ? null : one('SELECT * FROM users WHERE phone = ?', [$phone]);
}

function public_user(array $user): array
{
    return [
        'id' => (int) $user['id'],
        'role' => $user['role'],
        'name' => $user['name'],
        'first' => explode(' ', trim($user['name']))[0],
        'phone' => $user['phone'],
        'phone_local' => phone_local($user['phone']),
        'email' => $user['email'],
    ];
}
