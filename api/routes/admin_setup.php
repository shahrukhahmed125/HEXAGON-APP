<?php
/** Admin: partner discounts, perfumes, settings, announcements, exports and maintenance. */

function api_a_partners(array $in, string $method): array
{
    $rows = all(
        'SELECT p.*, (SELECT COUNT(*) FROM perk_uses x WHERE x.partner_id = p.id) AS uses,
                (SELECT COUNT(*) FROM perk_uses x WHERE x.partner_id = p.id AND substr(x.created_at, 1, 7) = ?) AS uses_month
         FROM partners p ORDER BY p.active DESC, p.sort, p.name',
        [date('Y-m')]
    );
    return ['items' => $rows, 'qr_enabled' => qr_discounts_enabled(), 'app_url' => app_url()];
}

function api_a_partner_save(array $in, string $method): array
{
    post_only($method);
    $id = (int) ($in['id'] ?? 0);
    $map = in_str($in, 'map_url', 'the map link', 400, false);
    if ($map && !preg_match('#^https://#', $map)) {
        fail('Paste a map link that starts with https://', 422, 'map_url');
    }
    $row = [
        'kind' => in_enum($in, 'kind', 'a partner type', ['pressure', 'mechanic', 'other']),
        'name' => in_str($in, 'name', 'the business name', 80),
        'area' => in_str($in, 'area', 'the area', 80, false) ?: null,
        'offer' => in_str($in, 'offer', 'the offer', 80),
        'details' => in_str($in, 'details', 'the details', 400, false) ?: null,
        'phone' => in_phone($in, 'phone', false) ?: null,
        'map_url' => $map ?: null,
        'code' => strtoupper(in_str($in, 'code', 'the discount code', 30, false)) ?: null,
        'sort' => in_int($in, 'sort', 'the order', 0, 999, false) ?? 0,
        'active' => in_bool($in, 'active') || !array_key_exists('active', $in) ? 1 : 0,
    ];
    if ($id) {
        update_row('partners', $row, 'id = ?', [$id]);
    } else {
        $id = insert('partners', $row);
    }
    audit('partner.save', $row['name']);
    return ['id' => $id];
}

function api_a_partner_delete(array $in, string $method): array
{
    post_only($method);
    q('DELETE FROM partners WHERE id = ?', [(int) ($in['id'] ?? 0)]);
    return ['ok' => true];
}

function api_a_perfumes(array $in, string $method): array
{
    $rows = all('SELECT p.*, (SELECT COUNT(*) FROM cars c WHERE c.perfume_id = p.id AND c.active = 1) AS cars FROM perfumes p ORDER BY p.active DESC, p.sort, p.name');
    return ['items' => $rows];
}

function api_a_perfume_save(array $in, string $method): array
{
    post_only($method);
    $id = (int) ($in['id'] ?? 0);
    $row = [
        'name' => in_str($in, 'name', 'the perfume name', 60),
        'note' => in_str($in, 'note', 'the scent description', 120, false) ?: null,
        'hue' => in_int($in, 'hue', 'the colour', 0, 360, false) ?? 150,
        'sort' => in_int($in, 'sort', 'the order', 0, 999, false) ?? 0,
        'active' => in_bool($in, 'active') || !array_key_exists('active', $in) ? 1 : 0,
    ];
    if ($id) {
        update_row('perfumes', $row, 'id = ?', [$id]);
    } else {
        $id = insert('perfumes', $row);
    }
    return ['id' => $id];
}

/** Settings the admin may edit, with how each one is checked. */
function editable_settings(): array
{
    return [
        'business_name' => 'text', 'business_tagline' => 'text', 'business_phone' => 'text', 'whatsapp' => 'phone',
        'business_email' => 'email', 'business_address' => 'text', 'website' => 'url', 'app_url' => 'url', 'support_hours' => 'text',
        'pay_bank' => 'longtext', 'pay_jazzcash' => 'text', 'pay_easypaisa' => 'text',
        'invoice_prefix' => 'text', 'invoice_lead_days' => 'int', 'reminder_days' => 'int', 'invoice_terms' => 'longtext',
        'interior_quota' => 'int',
        'service_days' => 'days', 'holidays' => 'longtext', 'night_service' => 'bool', 'qr_discounts' => 'bool', 'pressure_recs_on' => 'bool', 'pressure_monthly' => 'int', 'night_windows' => 'text', 'night_note' => 'longtext',
        'interior_overdue_days' => 'int', 'bonus_tiers' => 'text', 'bonus_min_ratings' => 'int', 'leave_notice_days' => 'int',
        'geo_max_accuracy' => 'int', 'mail_mode' => 'mailmode', 'mail_from' => 'email', 'extra_car_price' => 'int', 'late_fee' => 'int', 'pay_per_car' => 'int', 'pay_per_review' => 'int', 'pay_review_min' => 'int', 'deduct_complaint' => 'int', 'deduct_repeat_complaint' => 'int', 'deduct_off' => 'int', 'deduct_late' => 'int', 'late_grace_minutes' => 'int', 'late_fee_days' => 'int', 'suspend_after_days' => 'int',
    ];
}

function api_a_settings(array $in, string $method): array
{
    $out = [];
    foreach (array_keys(editable_settings()) as $k) {
        $out[$k] = setting($k, '');
    }
    $out['plan_prices'] = plan_prices();
    return [
        'settings' => $out,
        'push_ready' => (bool) setting('vapid_public'),
        'has_sample' => (bool) setting('sample_data'),
        'cron_last' => (int) setting('last_cron', '0') ? date('Y-m-d H:i:s', (int) setting('last_cron')) : null,
        'php' => PHP_VERSION,
        'version' => HX_VERSION,
        'cron_path' => HX_ROOT . '/api/cron.php',
        // Fixed working hours, shown read-only under Schedule.
        'hours' => ['start' => slot_label(SLOT_START), 'end' => slot_label(SLOT_END), 'minutes' => SLOT_MINUTES, 'per_hour' => intdiv(60, SLOT_MINUTES), 'slots' => count(slot_list()), 'team_max_cars' => TEAM_MAX_CARS],
    ];
}

function api_a_settings_save(array $in, string $method): array
{
    post_only($method);
    $rules = editable_settings();
    $values = (array) ($in['settings'] ?? []);
    foreach ($values as $key => $value) {
        if (!isset($rules[$key])) {
            continue;
        }
        $value = is_string($value) ? trim($value) : $value;
        switch ($rules[$key]) {
            case 'int':
                if (!is_numeric($value) || (int) $value < 0) {
                    fail('Use a whole number.', 422, $key);
                }
                $value = (string) (int) $value;
                break;
            case 'time':
                if (!valid_time((string) $value)) {
                    fail('Use a 24-hour time like 05:00.', 422, $key);
                }
                break;
            case 'email':
                if ($value !== '' && !filter_var($value, FILTER_VALIDATE_EMAIL)) {
                    fail('Enter an email address like billing@hexagoncarcare.pk.', 422, $key);
                }
                break;
            case 'url':
                if ($value !== '' && !preg_match('#^https?://#', (string) $value)) {
                    fail('Enter a web address that starts with https://', 422, $key);
                }
                break;
            case 'phone':
                $value = norm_phone($value);
                break;
            case 'bool':
                $value = in_array($value, [1, '1', true, 'true', 'on'], true) ? '1' : '0';
                break;
            case 'days':
                $days = array_values(array_unique(array_filter(array_map('intval', is_array($value) ? $value : explode(',', (string) $value)), function ($d) {
                    return $d >= 1 && $d <= 7;
                })));
                sort($days);
                if (!$days) {
                    fail('Choose at least one working day.', 422, $key);
                }
                $value = implode(',', $days);
                break;
            case 'mailmode':
                if (!in_array($value, ['mail', 'log'], true)) {
                    fail('Choose how emails are delivered.', 422, $key);
                }
                break;
            case 'longtext':
                $value = mb_substr((string) $value, 0, 2000);
                break;
            default:
                $value = mb_substr((string) $value, 0, 300);
        }
        set_setting($key, (string) $value);
    }
    if (isset($in['plan_prices']) && is_array($in['plan_prices'])) {
        $prices = [];
        foreach (['1', '2', '3'] as $n) {
            $p = $in['plan_prices'][$n] ?? null;
            if (!is_numeric($p) || (int) $p <= 0) {
                fail('Enter a price for the ' . $n . ' car plan.', 422, 'plan_' . $n);
            }
            $prices[$n] = (int) $p;
        }
        set_setting('plan_prices', json_encode($prices));
    }
    if ((int) setting('interior_quota', '4') < 1) {
        set_setting('interior_quota', '1');
        fail('Each car needs at least 1 interior clean a month.', 422, 'interior_quota');
    }
    audit('settings.save', implode(', ', array_keys($values)));
    ensure_visits(today(), true);
    return ['saved' => true];
}

function api_a_broadcast(array $in, string $method): array
{
    post_only($method);
    $audience = in_enum($in, 'audience', 'who receives it', ['customers', 'employees', 'everyone']);
    $title = in_str($in, 'title', 'a title', 80);
    $body = in_str($in, 'body', 'the message', 400);
    $roles = $audience === 'everyone' ? ['customer', 'employee'] : [$audience === 'customers' ? 'customer' : 'employee'];
    $n = 0;
    foreach ($roles as $r) {
        foreach (all("SELECT id FROM users WHERE role = ? AND status != 'disabled'", [$r]) as $u) {
            notify((int) $u['id'], 'announcement', $title, $body, '');
            $n++;
        }
    }
    audit('broadcast', $audience . ': ' . $title);
    return ['sent' => $n];
}

function api_a_cron_run(array $in, string $method): array
{
    post_only($method);
    return run_cron(true);
}

function api_a_test_email(array $in, string $method): array
{
    post_only($method);
    $to = in_email($in, 'to', true);
    $inner = '<h1 style="margin:0 0 8px;font-size:24px">Email is working</h1><p style="margin:0;font-size:16px;line-height:1.55;color:#24272c">This test came from the HEXAGON app on ' . h(nice_date(today())) . ' at ' . h(nice_time(now())) . '. Invoices, receipts and reminders will arrive like this.</p>';
    if (!send_mail($to, 'HEXAGON app: test email', mail_layout('Test email', $inner))) {
        fail('The server did not accept the email. Ask your host whether PHP mail is enabled, or set a sender address on your domain.', 500);
    }
    return ['message' => setting('mail_mode') === 'log' ? 'Saved to the outbox folder (testing mode).' : 'Sent to ' . $to . '. Check the inbox and the spam folder.'];
}

/** CSV exports. The browser saves the text as a file. */
function api_a_export(array $in, string $method): array
{
    $kind = in_enum($in, 'kind', 'what to export', ['customers', 'invoices', 'attendance', 'payroll', 'visits']);
    $month = preg_match('/^\d{4}-\d{2}$/', (string) ($in['month'] ?? '')) ? $in['month'] : date('Y-m');
    [$s, $e] = month_bounds($month);
    switch ($kind) {
        case 'customers':
            $head = ['Name', 'Mobile', 'Email', 'Area', 'Cars', 'Plates', 'Monthly price', 'Paid until', 'Status'];
            $rows = [];
            foreach (all("SELECT u.id, u.name, u.phone, u.email, u.status, cu.area, cu.sub_end FROM users u JOIN customers cu ON cu.user_id = u.id ORDER BY u.name") as $r) {
                $plates = val("SELECT group_concat(plate, ' ') FROM cars WHERE customer_id = ? AND active = 1", [$r['id']]);
                $rows[] = [$r['name'], phone_local($r['phone']), $r['email'], $r['area'], active_car_count((int) $r['id']), $plates, monthly_price((int) $r['id']), $r['sub_end'], $r['status']];
            }
            break;
        case 'invoices':
            $head = ['Number', 'Customer', 'Issued', 'Due', 'Period start', 'Period end', 'Total', 'Status', 'Paid on', 'Method', 'Reference'];
            $rows = array_map(function ($r) {
                return [$r['number'], $r['customer'], $r['issue_date'], $r['due_date'], $r['period_start'], $r['period_end'], $r['total'], $r['status'], substr((string) $r['paid_at'], 0, 10), $r['method'], $r['pay_ref']];
            }, all('SELECT i.*, u.name AS customer FROM invoices i JOIN users u ON u.id = i.customer_id WHERE i.issue_date BETWEEN ? AND ? ORDER BY i.id', [$s, $e]));
            break;
        case 'attendance':
            $head = ['Date', 'Employee', 'Staff ID', 'Location', 'In', 'Out', 'Minutes', 'Distance in (m)', 'Distance out (m)', 'Note'];
            $rows = array_map(function ($r) {
                $mins = ($r['in_at'] && $r['out_at']) ? (int) round((strtotime($r['out_at']) - strtotime($r['in_at'])) / 60) : '';
                return [$r['date'], $r['name'], $r['code'], $r['site'], substr((string) $r['in_at'], 11, 5), substr((string) $r['out_at'], 11, 5), $mins, $r['in_dist'] !== null ? round((float) $r['in_dist']) : '', $r['out_dist'] !== null ? round((float) $r['out_dist']) : '', $r['note']];
            }, all('SELECT a.*, u.name, e.code, s.name AS site FROM attendance a JOIN users u ON u.id = a.employee_id LEFT JOIN employees e ON e.user_id = a.employee_id LEFT JOIN sites s ON s.id = a.site_id WHERE a.date BETWEEN ? AND ? ORDER BY a.date, u.name', [$s, $e]));
            break;
        case 'payroll':
            $head = ['Employee', 'Staff ID', 'Days worked', 'Washes', 'Cars on list', 'Positive reviews', 'Complaints', 'Days off', 'Late clock-ins', 'Earned', 'Deductions', 'Advances', 'Net', 'Status'];
            $rows = array_map(function ($emp) use ($month) {
                $l = payroll_line($emp, $month);
                $n = $l['counts'] ?: ['cars' => '', 'reviews' => '', 'complaints' => '', 'offs' => '', 'lates' => ''];
                return [$l['name'], $l['code'], $l['days_worked'], $l['washes'], $n['cars'], $n['reviews'], $n['complaints'], $n['offs'], $n['lates'], $l['earn'], $l['deductions'], $l['advances'], $l['net'], $l['status']];
            }, active_employees());
            break;
        default:
            $head = ['Date', 'Time', 'Plate', 'Customer', 'Team', 'Status', 'Started', 'Finished', 'Interior', 'Rating', 'Comment'];
            $rows = array_map(function ($r) {
                return [$r['date'], $r['slot'], $r['plate'], $r['customer'], $r['team'], $r['status'], substr((string) $r['started_at'], 11, 5), substr((string) $r['finished_at'], 11, 5), $r['interior_due'] ? ($r['interior_done'] === null ? '' : ($r['interior_done'] ? 'done' : 'skipped')) : '', $r['rating'], $r['rating_note']];
            }, all('SELECT v.*, c.plate, u.name AS customer, t.name AS team FROM visits v JOIN cars c ON c.id = v.car_id JOIN users u ON u.id = c.customer_id LEFT JOIN teams t ON t.id = v.team_id WHERE v.date BETWEEN ? AND ? ORDER BY v.date, v.slot', [$s, $e]));
    }
    $fh = fopen('php://temp', 'r+');
    fputcsv($fh, $head);
    foreach ($rows as $r) {
        fputcsv($fh, $r);
    }
    rewind($fh);
    $csv = stream_get_contents($fh);
    fclose($fh);
    return ['filename' => 'hexagon-' . $kind . ($kind === 'customers' ? '' : '-' . $month) . '.csv', 'csv' => "\xEF\xBB\xBF" . $csv];
}

function api_a_sample_clear(array $in, string $method): array
{
    post_only($method);
    require_once HX_ROOT . '/api/lib/sample.php';
    clear_sample_data();
    audit('sample.clear', 'Sample data removed');
    return ['message' => 'Sample data removed. Your own records are untouched.'];
}

function api_a_audit(array $in, string $method): array
{
    return ['items' => all('SELECT a.*, u.name FROM audit a LEFT JOIN users u ON u.id = a.user_id ORDER BY a.id DESC LIMIT 150')];
}

/** A full copy of the database file for safekeeping. */
function api_a_backup(array $in, string $method): array
{
    $file = hx_data_dir() . '/hexagon.sqlite';
    try {
        db()->exec('PRAGMA wal_checkpoint(TRUNCATE)');
    } catch (Throwable $e) {
        // Not in WAL mode; the file is already complete.
    }
    session_write_close();
    header('Content-Type: application/octet-stream');
    header('Content-Disposition: attachment; filename="hexagon-backup-' . date('Y-m-d') . '.sqlite"');
    header('Content-Length: ' . filesize($file));
    header('Cache-Control: no-store');
    readfile($file);
    exit;
}
