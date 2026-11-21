<?php
/** Small helpers: errors, input validation, dates, money, phone numbers. */

class ApiError extends Exception
{
    public $status;
    public $field;

    public function __construct(string $message, int $status = 400, ?string $field = null)
    {
        parent::__construct($message);
        $this->status = $status;
        $this->field = $field;
    }
}

/** Stop the request with a message the person can act on. */
function fail(string $message, int $status = 400, ?string $field = null): void
{
    throw new ApiError($message, $status, $field);
}

function post_only(string $method): void
{
    if ($method !== 'POST') {
        fail('Use POST for this action.', 405);
    }
}

function json_out(array $payload, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if (!function_exists('str_contains')) {
    function str_contains(string $haystack, string $needle): bool
    {
        return $needle === '' || strpos($haystack, $needle) !== false;
    }
}

if (!function_exists('str_starts_with')) {
    function str_starts_with(string $haystack, string $needle): bool
    {
        return strncmp($haystack, $needle, strlen($needle)) === 0;
    }
}

function today(): string
{
    return date('Y-m-d');
}

function now(): string
{
    return date('Y-m-d H:i:s');
}

function add_days(string $date, int $days): string
{
    return date('Y-m-d', strtotime($date . ' ' . ($days >= 0 ? '+' : '') . $days . ' days'));
}

function days_between(string $from, string $to): int
{
    return (int) round((strtotime($to . ' 12:00:00') - strtotime($from . ' 12:00:00')) / 86400);
}

/** ISO weekday, Monday = 1 ... Sunday = 7. */
function weekday(string $date): int
{
    return (int) date('N', strtotime($date));
}

function valid_date($value): bool
{
    if (!is_string($value) || !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m)) {
        return false;
    }
    return checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
}

function valid_time($value): bool
{
    return is_string($value) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $value) === 1;
}

/** Last day of a one-month period that starts on $start (1 Nov -> 30 Nov, 31 Jan -> 27 Feb). */
function month_period_end(string $start): string
{
    $d = new DateTime($start);
    $day = (int) $d->format('j');
    $d->modify('first day of next month');
    $d->setDate((int) $d->format('Y'), (int) $d->format('n'), min($day, (int) $d->format('t')));
    $d->modify('-1 day');
    return $d->format('Y-m-d');
}

function month_bounds(string $month): array
{
    if (!preg_match('/^\d{4}-\d{2}$/', $month)) {
        $month = date('Y-m');
    }
    $start = $month . '-01';
    return [$start, date('Y-m-t', strtotime($start))];
}

function money($amount): string
{
    return 'Rs ' . number_format((float) $amount, 0, '.', ',');
}

function nice_date(string $date): string
{
    return date('D j M Y', strtotime($date));
}

function nice_time(?string $dt): string
{
    if (!$dt) {
        return '';
    }
    return strtolower(date('g:i a', strtotime($dt)));
}

/** Pakistani mobile numbers are stored as 923XXXXXXXXX. Other countries keep their digits. */
function norm_phone($raw): string
{
    $digits = preg_replace('/\D+/', '', (string) $raw);
    if ($digits === '') {
        return '';
    }
    if (strlen($digits) === 11 && $digits[0] === '0') {
        return '92' . substr($digits, 1);
    }
    if (strlen($digits) === 10 && $digits[0] === '3') {
        return '92' . $digits;
    }
    if (str_starts_with($digits, '0092')) {
        return substr($digits, 2);
    }
    return $digits;
}

function phone_local(?string $phone): string
{
    if (!$phone) {
        return '';
    }
    if (strlen($phone) === 12 && str_starts_with($phone, '92')) {
        return '0' . substr($phone, 2, 3) . '-' . substr($phone, 5);
    }
    return '+' . $phone;
}

/* ---------- Input readers. Each one names the field so the form can point at it. ---------- */

function in_str(array $in, string $key, string $label, int $max = 200, bool $required = true): string
{
    $value = isset($in[$key]) ? trim((string) $in[$key]) : '';
    if ($value === '' && $required) {
        fail("Enter {$label}.", 422, $key);
    }
    if (mb_strlen($value) > $max) {
        fail(ucfirst($label) . " can be up to {$max} characters.", 422, $key);
    }
    return $value;
}

function in_int(array $in, string $key, string $label, ?int $min = null, ?int $max = null, bool $required = true): ?int
{
    if (!isset($in[$key]) || $in[$key] === '' || $in[$key] === null) {
        if ($required) {
            fail("Enter {$label}.", 422, $key);
        }
        return null;
    }
    if (!is_numeric($in[$key])) {
        fail(ucfirst($label) . ' must be a number.', 422, $key);
    }
    $value = (int) $in[$key];
    if ($min !== null && $value < $min) {
        fail(ucfirst($label) . " must be at least {$min}.", 422, $key);
    }
    if ($max !== null && $value > $max) {
        fail(ucfirst($label) . " can be at most {$max}.", 422, $key);
    }
    return $value;
}

function in_date(array $in, string $key, string $label, bool $required = true): ?string
{
    $value = isset($in[$key]) ? trim((string) $in[$key]) : '';
    if ($value === '') {
        if ($required) {
            fail("Choose {$label}.", 422, $key);
        }
        return null;
    }
    if (!valid_date($value)) {
        fail(ucfirst($label) . ' is not a valid date.', 422, $key);
    }
    return $value;
}

function in_enum(array $in, string $key, string $label, array $allowed, ?string $default = null): string
{
    $value = isset($in[$key]) ? (string) $in[$key] : '';
    if ($value === '' && $default !== null) {
        return $default;
    }
    if (!in_array($value, $allowed, true)) {
        fail("Choose {$label}.", 422, $key);
    }
    return $value;
}

function in_bool(array $in, string $key): bool
{
    $v = $in[$key] ?? false;
    return $v === true || $v === 1 || $v === '1' || $v === 'true' || $v === 'on';
}

function in_phone(array $in, string $key, bool $required = true): string
{
    $phone = norm_phone($in[$key] ?? '');
    if ($phone === '') {
        if ($required) {
            fail('Enter a mobile number.', 422, $key);
        }
        return '';
    }
    if (strlen($phone) < 10 || strlen($phone) > 15) {
        fail('Enter the mobile number like 0339-9111297.', 422, $key);
    }
    return $phone;
}

function in_email(array $in, string $key, bool $required = false): string
{
    $email = isset($in[$key]) ? trim((string) $in[$key]) : '';
    if ($email === '') {
        if ($required) {
            fail('Enter an email address.', 422, $key);
        }
        return '';
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 160) {
        fail('Enter an email address like name@example.com.', 422, $key);
    }
    return strtolower($email);
}

function client_ip(): string
{
    return substr((string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'), 0, 45);
}

function random_code(int $length = 6): string
{
    $out = '';
    for ($i = 0; $i < $length; $i++) {
        $out .= (string) random_int(0, 9);
    }
    return $out;
}

/** Great-circle distance in metres. */
function distance_m(float $lat1, float $lng1, float $lat2, float $lng2): float
{
    $r = 6371000.0;
    $p1 = deg2rad($lat1);
    $p2 = deg2rad($lat2);
    $dp = deg2rad($lat2 - $lat1);
    $dl = deg2rad($lng2 - $lng1);
    $a = sin($dp / 2) ** 2 + cos($p1) * cos($p2) * sin($dl / 2) ** 2;
    return 2 * $r * asin(min(1.0, sqrt($a)));
}

/** Base URL of the app folder, e.g. https://app.hexagoncarcare.pk/ */
function app_url(): string
{
    $saved = setting('app_url', '');
    if ($saved) {
        return rtrim($saved, '/') . '/';
    }
    if (PHP_SAPI === 'cli') {
        return '';
    }
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $dir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
    if (substr($dir, -4) === '/api') {
        $dir = substr($dir, 0, -4);
    }
    return ($https ? 'https' : 'http') . '://' . $host . $dir . '/';
}

function h($s): string
{
    return htmlspecialchars((string) $s, ENT_QUOTES | ENT_HTML5, 'UTF-8');
}
