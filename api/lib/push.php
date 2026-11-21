<?php
/**
 * Phone notifications with the Web Push protocol and VAPID keys, using only PHP's OpenSSL.
 * Pushes carry no payload: the service worker wakes up, asks the API for the newest
 * notification and shows it. That avoids payload encryption and keeps this file small.
 */

function b64u_encode(string $bin): string
{
    return rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');
}

function vapid_generate(): ?array
{
    if (!function_exists('openssl_pkey_new')) {
        return null;
    }
    $opts = ['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC];
    $key = @openssl_pkey_new($opts);
    if (!$key) {
        // Windows builds of PHP need the path to openssl.cnf; Linux hosts normally don't.
        foreach ([getenv('OPENSSL_CONF'), dirname(PHP_BINARY) . '/extras/ssl/openssl.cnf'] as $cnf) {
            if ($cnf && is_file($cnf) && ($key = @openssl_pkey_new($opts + ['config' => $cnf]))) {
                $opts['config'] = $cnf;
                break;
            }
        }
    }
    if (!$key) {
        return null;
    }
    $pem = '';
    if (!@openssl_pkey_export($key, $pem, null, isset($opts['config']) ? ['config' => $opts['config']] : [])) {
        return null;
    }
    $details = openssl_pkey_get_details($key);
    if (empty($details['ec']['x']) || empty($details['ec']['y'])) {
        return null;
    }
    $x = str_pad($details['ec']['x'], 32, "\0", STR_PAD_LEFT);
    $y = str_pad($details['ec']['y'], 32, "\0", STR_PAD_LEFT);
    return ['public' => b64u_encode("\x04" . $x . $y), 'private' => $pem];
}

function ensure_vapid(): bool
{
    if (setting('vapid_public') && setting('vapid_private')) {
        return true;
    }
    $keys = vapid_generate();
    if (!$keys) {
        return false;
    }
    set_setting('vapid_public', $keys['public']);
    set_setting('vapid_private', $keys['private']);
    return true;
}

/** OpenSSL returns an ASN.1 DER signature; JWT wants the raw 64-byte r||s form. */
function der_to_raw_sig(string $der): ?string
{
    if (strlen($der) < 8 || ord($der[0]) !== 0x30 || ord($der[2]) !== 0x02) {
        return null;
    }
    $rLen = ord($der[3]);
    $r = substr($der, 4, $rLen);
    $pos = 4 + $rLen;
    if (ord($der[$pos]) !== 0x02) {
        return null;
    }
    $sLen = ord($der[$pos + 1]);
    $s = substr($der, $pos + 2, $sLen);
    $r = str_pad(ltrim($r, "\0"), 32, "\0", STR_PAD_LEFT);
    $s = str_pad(ltrim($s, "\0"), 32, "\0", STR_PAD_LEFT);
    return $r . $s;
}

function vapid_jwt(string $audience): ?string
{
    $pem = setting('vapid_private');
    if (!$pem) {
        return null;
    }
    $contact = setting('business_email') ?: mail_from();
    $header = b64u_encode(json_encode(['typ' => 'JWT', 'alg' => 'ES256']));
    $claims = b64u_encode(json_encode(['aud' => $audience, 'exp' => time() + 12 * 3600, 'sub' => 'mailto:' . $contact]));
    $data = $header . '.' . $claims;
    $der = '';
    if (!@openssl_sign($data, $der, $pem, OPENSSL_ALGO_SHA256)) {
        return null;
    }
    $raw = der_to_raw_sig($der);
    return $raw ? $data . '.' . b64u_encode($raw) : null;
}

/** Returns the push service's HTTP status, or 0 when the request could not be made. */
function push_ping(string $endpoint): int
{
    $parts = parse_url($endpoint);
    if (empty($parts['scheme']) || empty($parts['host']) || $parts['scheme'] !== 'https') {
        return 0;
    }
    $jwt = vapid_jwt($parts['scheme'] . '://' . $parts['host']);
    if (!$jwt) {
        return 0;
    }
    $headers = [
        'Authorization: vapid t=' . $jwt . ', k=' . setting('vapid_public'),
        'TTL: 86400',
        'Urgency: high',
        'Content-Length: 0',
    ];
    if (function_exists('curl_init')) {
        $ch = curl_init($endpoint);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => '',
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_TIMEOUT => 5,
        ]);
        curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return $status;
    }
    $ctx = stream_context_create(['http' => ['method' => 'POST', 'header' => implode("\r\n", $headers), 'content' => '', 'timeout' => 5, 'ignore_errors' => true]]);
    @file_get_contents($endpoint, false, $ctx);
    $status = 0;
    if (!empty($http_response_header[0]) && preg_match('/\s(\d{3})\s/', $http_response_header[0], $m)) {
        $status = (int) $m[1];
    }
    return $status;
}

function push_to_user(int $userId): void
{
    if (!setting('vapid_public')) {
        return;
    }
    foreach (all('SELECT id, endpoint FROM push_subs WHERE user_id = ?', [$userId]) as $sub) {
        $status = push_ping($sub['endpoint']);
        if ($status === 404 || $status === 410) {
            q('DELETE FROM push_subs WHERE id = ?', [$sub['id']]);
        }
    }
}
