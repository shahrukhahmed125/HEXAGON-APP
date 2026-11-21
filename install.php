<?php
/**
 * HEXAGON app installer. Open this page once, right after uploading the files.
 * It checks the server, creates the database and the first admin account,
 * and then locks itself (it refuses to run again once api/config.php exists).
 */

require __DIR__ . '/api/lib/bootstrap.php';
require __DIR__ . '/api/lib/sample.php';

header('X-Frame-Options: DENY');
header('Referrer-Policy: same-origin');
header('Cache-Control: no-store');

$done = null;
$errors = [];
$old = ['business' => 'HEXAGON', 'name' => '', 'phone' => '', 'email' => '', 'sample' => '1'];

if (hx_installed()) {
    $done = 'already';
}

$checks = [
    ['PHP 7.4 or newer', version_compare(PHP_VERSION, '7.4.0', '>='), 'You have PHP ' . PHP_VERSION . '. In cPanel, open "Select PHP Version" and choose 8.1 or newer.', true],
    ['SQLite database support', extension_loaded('pdo_sqlite'), 'Turn on the "pdo_sqlite" extension in cPanel > Select PHP Version > Extensions.', true],
    ['App folder can be written to', is_writable(HX_ROOT) && is_writable(HX_ROOT . '/api'), 'Set the app folder and its api folder to permission 755 in File Manager.', true],
    ['Phone notifications (OpenSSL)', extension_loaded('openssl'), 'Turn on "openssl" to send phone notifications. The app works without it.', false],
    ['Phone notifications (cURL)', function_exists('curl_init'), 'Turn on "curl" for faster phone notifications. The app works without it.', false],
    ['Email (PHP mail)', function_exists('mail'), 'Invoices can\'t be emailed until your host enables PHP mail.', false],
    ['Secure connection (HTTPS)', (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https') || in_array($_SERVER['HTTP_HOST'] ?? '', ['localhost', '127.0.0.1'], true) || preg_match('/^localhost:\d+$/', $_SERVER['HTTP_HOST'] ?? ''), 'Turn on SSL in cPanel (AutoSSL is free). Location, camera and notifications need HTTPS.', false],
];
$blocking = array_filter($checks, function ($c) {
    return $c[3] && !$c[1];
});

if (!$done && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $old = [
        'business' => trim((string) ($_POST['business'] ?? 'HEXAGON')),
        'name' => trim((string) ($_POST['name'] ?? '')),
        'phone' => trim((string) ($_POST['phone'] ?? '')),
        'email' => trim((string) ($_POST['email'] ?? '')),
        'sample' => !empty($_POST['sample']) ? '1' : '',
    ];
    $password = (string) ($_POST['password'] ?? '');
    $phone = norm_phone($old['phone']);
    if ($blocking) {
        $errors['form'] = 'Fix the items marked "Needed" above first, then try again.';
    }
    if ($old['name'] === '') {
        $errors['name'] = 'Enter your full name.';
    }
    if (strlen($phone) < 10 || strlen($phone) > 15) {
        $errors['phone'] = 'Enter your mobile number like 0339-9111297.';
    }
    if ($old['email'] !== '' && !filter_var($old['email'], FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = 'Enter an email like name@example.com, or leave it empty.';
    }
    if (mb_strlen($password) < 8) {
        $errors['password'] = 'Use at least 8 characters.';
    }
    if (!$errors) {
        try {
            $data = HX_ROOT . '/data';
            if (!is_dir($data) && !@mkdir($data, 0755, true)) {
                throw new RuntimeException('Could not create the data folder. Check folder permissions.');
            }
            @file_put_contents($data . '/.htaccess', "# Private app data: never served to browsers.\n<IfModule mod_authz_core.c>\n  Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n  Order allow,deny\n  Deny from all\n</IfModule>\n");
            @file_put_contents($data . '/index.html', '');
            foreach (['uploads', 'sessions', 'outbox'] as $sub) {
                if (!is_dir($data . '/' . $sub)) {
                    @mkdir($data . '/' . $sub, 0700, true);
                }
            }
            $config = [
                'installed' => true,
                'data_dir' => $data,
                'cron_key' => bin2hex(random_bytes(16)),
                'installed_at' => date('Y-m-d H:i:s'),
            ];
            $php = "<?php\n// Written by install.php. Keep this file private; it is not readable from the web.\nreturn " . var_export($config, true) . ";\n";
            if (@file_put_contents(HX_CONFIG_FILE, $php) === false) {
                throw new RuntimeException('Could not write api/config.php. Check that the api folder is writable.');
            }
            hx_config(true);
            setting('__reset');
            migrate();
            if ($old['business'] !== '' && $old['business'] !== 'HEXAGON') {
                set_setting('business_name', mb_substr($old['business'], 0, 80));
            }
            set_setting('app_url', app_url());
            ensure_vapid();
            default_perfumes();
            default_areas();
            $adminId = insert('users', [
                'role' => 'admin',
                'name' => mb_substr($old['name'], 0, 80),
                'phone' => $phone,
                'email' => $old['email'] ?: null,
                'pass_hash' => password_hash($password, PASSWORD_DEFAULT),
                'status' => 'active',
                'created_at' => now(),
            ]);
            if ($old['sample']) {
                seed_sample_data();
            }
            sign_in(one('SELECT * FROM users WHERE id = ?', [$adminId]));
            audit('install', 'App installed');
            $done = 'installed';
        } catch (Throwable $e) {
            @unlink(HX_CONFIG_FILE);
            $errors['form'] = 'Setup stopped: ' . $e->getMessage();
        }
    }
}

function err_html(array $errors, string $key): string
{
    return isset($errors[$key]) ? '<p class="field__error">' . h($errors[$key]) . '</p>' : '';
}
?><!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Set up | HEXAGON app</title>
  <meta name="robots" content="noindex">
  <meta name="theme-color" content="#07080a">
  <link rel="icon" href="images/favicon.svg" type="image/svg+xml">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Instrument+Sans:wdth,wght@75..100,400..700&display=swap">
  <link rel="stylesheet" href="css/app.css?v=1.9.0">
  <style>
    body { background: var(--stage-0); }
    .setup { max-width: 640px; margin: 0 auto; padding: 40px 16px 60px; }
    .setup__brand { display: flex; align-items: center; gap: 12px; color: var(--on-stage); margin-bottom: 28px; }
    .setup__brand .logo-word { height: 15px; }
    .setup h1 { color: var(--on-stage); font-size: 2.2rem; letter-spacing: -0.03em; }
    .setup__lead { color: var(--on-stage-2); margin: 8px 0 24px; }
    .check { display: flex; gap: 12px; align-items: flex-start; padding: 10px 0; }
    .check + .check { border-top: 1px solid var(--line); }
    .check .led { margin-top: 7px; }
    .tick { display: flex; gap: 12px; align-items: flex-start; padding: 14px; border-radius: var(--r-field); background: var(--surface-2); box-shadow: inset 0 0 0 1px var(--line); cursor: pointer; }
    .tick input { width: 20px; height: 20px; margin-top: 2px; accent-color: #0a0b0d; }
  </style>
</head>
<body>
  <main class="setup">
    <div class="setup__brand"><span class="logo-mark" aria-hidden="true"></span><span class="logo-word" role="img" aria-label="HEXAGON"></span></div>
<?php if ($done === 'already'): ?>
    <h1>Already set up</h1>
    <p class="setup__lead">The HEXAGON app is installed. To start again from scratch, delete api/config.php and the data folder in File Manager, then reload this page.</p>
    <a class="btn btn--light btn--lg" href="index.html">Go to sign in</a>
<?php elseif ($done === 'installed'): ?>
    <h1>You’re all set</h1>
    <p class="setup__lead">The app is installed and you are signed in as the first admin.</p>
    <div class="card stack">
      <p class="t-strong">Next steps</p>
      <ol class="t-2" style="margin:0;padding-left:20px;line-height:1.7">
        <li>Add your bank, JazzCash and Easypaisa details in Settings, so invoices show how to pay.</li>
        <li>Add your locations with their pins, then teams, employees and customers.</li>
        <li>In cPanel > Cron Jobs, add: <code style="word-break:break-all">*/10 * * * * php <?= h(HX_ROOT) ?>/api/cron.php</code></li>
        <li>Set an email address on your domain as the sender, then send yourself a test email.</li>
      </ol>
<?php if ($old['sample']): ?>
      <hr class="divider">
      <p class="t-strong">Sample accounts to try</p>
      <p class="t-2 t-sm">Password for all of them: <strong><?= h(HX_SAMPLE_PASSWORD) ?></strong></p>
      <dl class="kv"><dt>Customer</dt><dd>0300-0000101 (Rayyan)</dd><dt>Customer, plan ending</dt><dd>0300-0000102 (Hamza)</dd><dt>Employee</dt><dd>0300-0000201 (Usman)</dd><dt>Supervisor</dt><dd>0300-0000209 (Haris), 0300-0000210 (Asad)</dd></dl>
      <p class="t-sm t-amber">Remove the sample data in Settings > Maintenance before you launch.</p>
<?php endif; ?>
    </div>
    <p style="margin-top:20px"><a class="btn btn--light btn--lg" href="admin.html">Open the admin console</a></p>
<?php else: ?>
    <h1>Set up the HEXAGON app</h1>
    <p class="setup__lead">This takes a minute. It creates the database and your admin account.</p>

    <section class="card" style="margin-bottom:20px" aria-labelledby="checks-t">
      <h2 class="card__title" id="checks-t" style="margin-bottom:6px">Server check</h2>
<?php foreach ($checks as $c): ?>
      <div class="check"><span class="led <?= $c[1] ? '' : ($c[3] ? 'led--stop' : 'led--amber') ?>"></span><div><p class="t-strong"><?= h($c[0]) ?><?= !$c[1] && $c[3] ? ' <span class="pill pill--stop">Needed</span>' : '' ?></p><?php if (!$c[1]): ?><p class="t-sm t-muted"><?= h($c[2]) ?></p><?php endif; ?></div></div>
<?php endforeach; ?>
    </section>

    <form class="card" method="post" novalidate>
<?php if (isset($errors['form'])): ?>
      <div class="form-error" role="alert" style="margin-bottom:16px"><?= h($errors['form']) ?></div>
<?php endif; ?>
      <h2 class="card__title" style="margin-bottom:16px">Your admin account</h2>
      <div class="field<?= isset($errors['name']) ? ' has-error' : '' ?>"><label class="label" for="name">Full name</label><input class="input" id="name" name="name" autocomplete="name" value="<?= h($old['name']) ?>" required><?= err_html($errors, 'name') ?></div>
      <div class="field<?= isset($errors['phone']) ? ' has-error' : '' ?>"><label class="label" for="phone">Mobile number</label><input class="input" id="phone" name="phone" type="tel" autocomplete="username" value="<?= h($old['phone']) ?>" placeholder="0339-9111297" required><p class="field__hint">You sign in with this number.</p><?= err_html($errors, 'phone') ?></div>
      <div class="field<?= isset($errors['email']) ? ' has-error' : '' ?>"><label class="label" for="email">Email <span class="t-muted">(optional)</span></label><input class="input" id="email" name="email" type="email" autocomplete="email" value="<?= h($old['email']) ?>"><?= err_html($errors, 'email') ?></div>
      <div class="field<?= isset($errors['password']) ? ' has-error' : '' ?>"><label class="label" for="password">Password</label><input class="input" id="password" name="password" type="password" autocomplete="new-password" minlength="8" required><p class="field__hint">At least 8 characters.</p><?= err_html($errors, 'password') ?></div>
      <div class="field"><label class="label" for="business">Business name</label><input class="input" id="business" name="business" value="<?= h($old['business']) ?>"></div>
      <label class="tick" style="margin-top:18px"><input type="checkbox" name="sample" value="1" <?= $old['sample'] ? 'checked' : '' ?>><span><span class="t-strong" style="display:block">Add sample data to try the app</span><span class="t-sm t-muted">Sample customers, cars, staff, photos and invoices. Remove them in one click before launch.</span></span></label>
      <button class="btn btn--lg btn--block" type="submit" style="margin-top:22px" <?= $blocking ? 'disabled' : '' ?>>Install</button>
    </form>
<?php endif; ?>
    <p class="credit" style="color:var(--on-stage-3)">Designed &amp; Developed with <svg viewBox="0 0 256 256" aria-hidden="true" focusable="false"><path d="M178 40c-20.6 0-38.5 9.5-50 25.3C116.5 49.5 98.6 40 78 40a62 62 0 0 0-62 62c0 70 103.6 126.9 108 129.3a8 8 0 0 0 8 0C136.4 228.9 240 172 240 102a62 62 0 0 0-62-62Z"/></svg><span class="sr-only">love</span> by Fast Webs</p>
  </main>
</body>
</html>
