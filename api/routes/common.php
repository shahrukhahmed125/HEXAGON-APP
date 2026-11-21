<?php
/** Sign-in, notifications, push subscriptions and files: shared by all three roles. */

function api_auth_me(array $in, string $method): array
{
    $user = current_user();
    return [
        'user' => $user ? public_user($user) : null,
        'csrf' => csrf_token(),
        'business' => [
            'name' => setting('business_name'),
            'phone' => setting('business_phone'),
            'whatsapp' => setting('whatsapp'),
            'support_hours' => setting('support_hours'),
            'website' => setting('website'),
        ],
        'push_key' => setting('vapid_public') ?: null,
        'today' => today(),
        'now' => now(),
    ];
}

function api_auth_login(array $in, string $method): array
{
    post_only($method);
    throttle_login();
    $login = in_str($in, 'login', 'your mobile number or email', 160);
    $password = (string) ($in['password'] ?? '');
    if ($password === '') {
        fail('Enter your password.', 422, 'password');
    }
    $user = find_user_by_login($login);
    if (!$user || !$user['pass_hash'] || !password_verify($password, $user['pass_hash'])) {
        note_failed_login();
        if ($user && !$user['pass_hash']) {
            fail('This account has no password yet. Use "First time here?" with the setup code HEXAGON sent you.', 422, 'login');
        }
        fail('That mobile number or password is not right. Check both and try again.', 422, 'password');
    }
    if ($user['status'] === 'disabled') {
        fail('This account is switched off. Message HEXAGON support to turn it back on.', 403, 'login');
    }
    if (password_needs_rehash($user['pass_hash'], PASSWORD_DEFAULT)) {
        q('UPDATE users SET pass_hash = ? WHERE id = ?', [password_hash($password, PASSWORD_DEFAULT), $user['id']]);
    }
    sign_in($user);
    return ['user' => public_user($user), 'csrf' => csrf_token(), 'home' => $user['role'] . '.html'];
}

/** First-time setup: mobile number + 6-digit code + a new password. Also used for password resets. */
function api_auth_setup(array $in, string $method): array
{
    post_only($method);
    throttle_login();
    $phone = in_phone($in, 'phone');
    $code = preg_replace('/\D/', '', (string) ($in['code'] ?? ''));
    $password = (string) ($in['password'] ?? '');
    if (strlen($code) !== 6) {
        fail('Enter the 6-digit setup code.', 422, 'code');
    }
    if (mb_strlen($password) < 8) {
        fail('Use at least 8 characters for your password.', 422, 'password');
    }
    $user = one('SELECT * FROM users WHERE phone = ?', [$phone]);
    if (!$user || !$user['setup_code'] || !password_verify($code, $user['setup_code'])) {
        note_failed_login();
        fail('That code doesn\'t match this mobile number. Check the message from HEXAGON and try again.', 422, 'code');
    }
    if ($user['setup_expires'] && $user['setup_expires'] < now()) {
        fail('This setup code has expired. Ask HEXAGON for a new one.', 422, 'code');
    }
    if ($user['status'] === 'disabled') {
        fail('This account is switched off. Message HEXAGON support to turn it back on.', 403, 'phone');
    }
    q("UPDATE users SET pass_hash = ?, setup_code = NULL, setup_expires = NULL, status = 'active' WHERE id = ?", [password_hash($password, PASSWORD_DEFAULT), $user['id']]);
    $user = one('SELECT * FROM users WHERE id = ?', [$user['id']]);
    sign_in($user);
    return ['user' => public_user($user), 'csrf' => csrf_token(), 'home' => $user['role'] . '.html'];
}

function api_auth_logout(array $in, string $method): array
{
    post_only($method);
    $user = current_user();
    if ($user && !empty($in['endpoint'])) {
        q('DELETE FROM push_subs WHERE endpoint = ? AND user_id = ?', [(string) $in['endpoint'], $user['id']]);
    }
    sign_out();
    return ['signed_out' => true];
}

function api_auth_password(array $in, string $method): array
{
    post_only($method);
    $user = require_role();
    $row = one('SELECT pass_hash FROM users WHERE id = ?', [$user['id']]);
    if (!password_verify((string) ($in['current'] ?? ''), (string) $row['pass_hash'])) {
        fail('Your current password is not right.', 422, 'current');
    }
    $new = (string) ($in['password'] ?? '');
    if (mb_strlen($new) < 8) {
        fail('Use at least 8 characters for your new password.', 422, 'password');
    }
    q('UPDATE users SET pass_hash = ? WHERE id = ?', [password_hash($new, PASSWORD_DEFAULT), $user['id']]);
    return ['changed' => true];
}

function api_auth_profile(array $in, string $method): array
{
    post_only($method);
    $user = require_role();
    $name = in_str($in, 'name', 'your name', 80);
    $email = in_email($in, 'email', $user['role'] === 'customer');
    if ($email && val('SELECT 1 FROM users WHERE lower(email) = ? AND id != ?', [$email, $user['id']])) {
        fail('Another account already uses this email.', 422, 'email');
    }
    q('UPDATE users SET name = ?, email = ? WHERE id = ?', [$name, $email ?: null, $user['id']]);
    unset($GLOBALS['HX_USER']);
    return ['user' => public_user(current_user())];
}

/* ---------- Notifications ---------- */

function api_notif_list(array $in, string $method): array
{
    $user = require_role();
    $rows = all('SELECT id, type, title, body, link, read_at, created_at FROM notifications WHERE user_id = ? ORDER BY id DESC LIMIT 60', [$user['id']]);
    $unread = (int) val('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND read_at IS NULL', [$user['id']]);
    return ['items' => $rows, 'unread' => $unread];
}

function api_notif_count(array $in, string $method): array
{
    $user = require_role();
    $latest = one('SELECT id, type, title, body, link, created_at FROM notifications WHERE user_id = ? ORDER BY id DESC LIMIT 1', [$user['id']]);
    return [
        'unread' => (int) val('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND read_at IS NULL', [$user['id']]),
        'latest' => $latest,
    ];
}

function api_notif_read(array $in, string $method): array
{
    post_only($method);
    $user = require_role();
    if (!empty($in['all'])) {
        q('UPDATE notifications SET read_at = ? WHERE user_id = ? AND read_at IS NULL', [now(), $user['id']]);
    } else {
        q('UPDATE notifications SET read_at = ? WHERE user_id = ? AND id = ? AND read_at IS NULL', [now(), $user['id'], (int) ($in['id'] ?? 0)]);
    }
    return ['unread' => (int) val('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND read_at IS NULL', [$user['id']])];
}

/** The service worker calls this when a push arrives, to know what to show. */
function api_notif_latest(array $in, string $method): array
{
    $user = current_user();
    if (!$user) {
        return ['title' => setting('business_name', 'HEXAGON'), 'body' => 'You have a new update. Open the app to see it.', 'link' => ''];
    }
    $n = one('SELECT id, title, body, link FROM notifications WHERE user_id = ? ORDER BY id DESC LIMIT 1', [$user['id']]);
    return $n ? ['id' => (int) $n['id'], 'title' => $n['title'], 'body' => $n['body'], 'link' => $user['role'] . '.html#' . $n['link']] : ['title' => setting('business_name', 'HEXAGON'), 'body' => 'You have a new update.', 'link' => $user['role'] . '.html'];
}

/* ---------- Push ---------- */

function api_push_key(array $in, string $method): array
{
    ensure_vapid();
    return ['key' => setting('vapid_public') ?: null];
}

function api_push_subscribe(array $in, string $method): array
{
    post_only($method);
    $user = require_role();
    $endpoint = (string) ($in['endpoint'] ?? '');
    if (!preg_match('#^https://#', $endpoint) || strlen($endpoint) > 800) {
        fail('This browser gave an invalid push address.', 422);
    }
    q('INSERT INTO push_subs (user_id, endpoint, created_at) VALUES (?, ?, ?) ON CONFLICT(endpoint) DO UPDATE SET user_id = excluded.user_id', [$user['id'], $endpoint, now()]);
    return ['subscribed' => true];
}

function api_push_unsubscribe(array $in, string $method): array
{
    post_only($method);
    $user = require_role();
    q('DELETE FROM push_subs WHERE endpoint = ? AND user_id = ?', [(string) ($in['endpoint'] ?? ''), $user['id']]);
    return ['subscribed' => false];
}

/* ---------- Files ---------- */

function api_file(array $in, string $method): array
{
    $user = require_role();
    $file = one('SELECT * FROM files WHERE id = ?', [(int) ($in['id'] ?? 0)]);
    if (!$file || !can_view_file($user, $file)) {
        fail('File not found.', 404);
    }
    $path = hx_data_dir() . '/' . $file['path'];
    if (!is_file($path)) {
        fail('File not found.', 404);
    }
    session_write_close();
    header('Content-Type: ' . $file['mime']);
    header('Content-Length: ' . filesize($path));
    header('Cache-Control: private, max-age=31536000, immutable');
    header('X-Content-Type-Options: nosniff');
    if ($file['mime'] === 'application/pdf') {
        header('Content-Disposition: inline; filename="document-' . (int) $file['id'] . '.pdf"');
    }
    readfile($path);
    exit;
}

function api_upload(array $in, string $method): array
{
    post_only($method);
    $user = require_role();
    $kind = in_enum($in, 'kind', 'a file type', ['before', 'after', 'absent', 'pressure', 'document', 'avatar', 'car']);
    if (($kind === 'document' || $kind === 'car') && $user['role'] !== 'admin') {
        fail('Only HEXAGON admins can upload documents.', 403);
    }
    return store_upload($kind, null, (int) $user['id']);
}

/* ---------- Public invoice link (shared on WhatsApp) ---------- */

/** No sign-in: the number plus a secret token from invoice_public_url() opens one invoice, read-only. */
function api_invoice_view(array $in, string $method): array
{
    $inv = one('SELECT * FROM invoices WHERE number = ?', [(string) ($in['n'] ?? '')]);
    if (!$inv || $inv['status'] === 'void' || !hash_equals(invoice_token($inv), (string) ($in['t'] ?? ''))) {
        fail('This invoice link is not valid. Ask HEXAGON to send it again.', 404);
    }
    $v = invoice_view($inv);
    unset($v['wa'], $v['wa_text'], $v['wa_sent_at'], $v['public_url'], $v['note']);
    return ['invoice' => $v, 'business' => business_block(), 'methods' => payment_methods()];
}
