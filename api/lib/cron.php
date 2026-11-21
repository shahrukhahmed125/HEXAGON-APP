<?php
/**
 * Scheduled work. Runs from a cPanel cron job (api/cron.php) and, as a safety net,
 * piggybacks on normal app traffic at most once every 10 minutes.
 */

function cron_due(): bool
{
    $last = (int) setting('last_cron', '0');
    return time() - $last >= 600;
}

function run_cron(bool $force = false): array
{
    if (!$force && !cron_due()) {
        return ['skipped' => true];
    }
    set_setting('last_cron', (string) time());
    $log = [];
    $today = today();

    mark_missed();
    ensure_visits($today, true);
    ensure_visits(add_days($today, 1), true);
    $log[] = 'visits ready';

    $log[] = 'invoices issued: ' . cron_invoices();
    $log[] = 'reminders sent: ' . cron_reminders();
    $late = cron_overdue();
    $log[] = 'late payments: ' . $late['notices'] . ' notices, ' . $late['fines'] . ' fines, ' . $late['suspended'] . ' suspended';
    $log[] = 'briefings: ' . cron_briefing();
    q('DELETE FROM notifications WHERE created_at < ?', [date('Y-m-d H:i:s', strtotime('-120 days'))]);
    return ['ok' => true, 'log' => $log];
}

/** Next month's invoice goes out a few days before the paid period ends. */
function cron_invoices(): int
{
    $lead = (int) setting('invoice_lead_days', '3');
    $limit = add_days(today(), $lead);
    $rows = all(
        "SELECT cu.user_id, cu.sub_end FROM customers cu
         JOIN users u ON u.id = cu.user_id AND u.status != 'disabled'
         WHERE cu.auto_renew = 1 AND cu.sub_end IS NOT NULL AND cu.sub_end >= ? AND cu.sub_end <= ?",
        [today(), $limit]
    );
    $count = 0;
    foreach ($rows as $r) {
        if (active_car_count((int) $r['user_id']) === 0) {
            continue;
        }
        $start = add_days($r['sub_end'], 1);
        $exists = val("SELECT 1 FROM invoices WHERE customer_id = ? AND period_start = ? AND status != 'void'", [$r['user_id'], $start]);
        if ($exists) {
            continue;
        }
        issue_invoice((int) $r['user_id'], ['period_start' => $start, 'due_date' => $r['sub_end'], 'auto' => true]);
        $count++;
    }
    return $count;
}

/** Two days before the period ends: a reminder in the app, on the phone and by email. */
function cron_reminders(): int
{
    $days = (int) setting('reminder_days', '3');
    $target = add_days(today(), $days);
    $rows = all(
        "SELECT u.id, u.name, u.email, cu.sub_end, cu.auto_renew FROM customers cu
         JOIN users u ON u.id = cu.user_id AND u.status != 'disabled'
         WHERE cu.sub_end >= ? AND cu.sub_end <= ? AND (cu.reminded_for IS NULL OR cu.reminded_for != cu.sub_end)",
        [today(), $target]
    );
    $count = 0;
    foreach ($rows as $r) {
        $paidAhead = val("SELECT 1 FROM invoices WHERE customer_id = ? AND period_start = ? AND status = 'paid'", [$r['id'], add_days($r['sub_end'], 1)]);
        q('UPDATE customers SET reminded_for = ? WHERE user_id = ?', [$r['sub_end'], $r['id']]);
        if ($paidAhead) {
            continue;
        }
        $when = date('l j M', strtotime($r['sub_end']));
        $left = max(0, days_between(today(), $r['sub_end']));
        $stopped = (int) $r['auto_renew'] !== 1;
        notify((int) $r['id'], 'renewal', 'Your subscription ends ' . ($left === 0 ? 'today' : 'in ' . $left . ' day' . ($left === 1 ? '' : 's')), $stopped ? 'Your last day of service is ' . $when . '. Want to keep your daily clean? Message us on WhatsApp and we will restart it.' : 'Your last paid day is ' . $when . '. Pay in advance and your daily clean carries on without a gap.', 'billing');
        if ($r['email']) {
            $first = h(explode(' ', $r['name'])[0]);
            $inner = '<h1 style="margin:0 0 8px;font-size:24px">Your subscription ends ' . h($when) . '</h1>'
                . '<p style="margin:0 0 6px;font-size:16px;line-height:1.55;color:#24272c">Hi ' . $first . ', your current HEXAGON month ends in ' . $left . ' days. ' . ($stopped ? 'Your subscription is set to stop then. Message us on WhatsApp if you would like to keep your daily clean.' : 'Pay in advance and your car stays on the schedule, with the same team and the same time.') . '</p>'
                . mail_button('See invoice and payment details', app_url() . 'customer.html#billing');
            send_mail($r['email'], 'Your HEXAGON subscription ends ' . $when, mail_layout('Subscription ending', $inner));
        }
        $count++;
    }
    return $count;
}

/** From 4:30 am each service day, each cleaner gets the day's car count and interior jobs. */
function cron_briefing(): int
{
    $today = today();
    if (setting('last_briefing') === $today || date('H:i') < '04:30' || !is_service_day($today)) {
        return 0;
    }
    set_setting('last_briefing', $today);
    $count = 0;
    $emps = all("SELECT e.user_id, e.team_id FROM employees e JOIN users u ON u.id = e.user_id WHERE u.status != 'disabled' AND e.team_id IS NOT NULL");
    foreach ($emps as $e) {
        $onLeave = val("SELECT 1 FROM leaves WHERE employee_id = ? AND date = ? AND status = 'approved'", [$e['user_id'], $today]);
        if ($onLeave) {
            continue;
        }
        $cars = (int) val("SELECT COUNT(*) FROM visits WHERE team_id = ? AND date = ? AND status = 'scheduled'", [$e['team_id'], $today]);
        if ($cars === 0) {
            continue;
        }
        $interior = (int) val("SELECT COUNT(*) FROM visits WHERE team_id = ? AND date = ? AND interior_due = 1", [$e['team_id'], $today]);
        $body = $interior > 0 ? $interior . ' of them need interior cleaning today. Clock in at your location to start.' : 'Clock in at your location to start.';
        notify((int) $e['user_id'], 'briefing', 'Good morning. ' . $cars . ' cars on today\'s list', $body, 'today');
        $count++;
    }
    // Supervisors: each of their teams' cars and interior cleans for the day.
    foreach (all("SELECT e.user_id FROM employees e JOIN users u ON u.id = e.user_id WHERE u.status != 'disabled' AND e.kind = 'supervisor'") as $s) {
        if (val("SELECT 1 FROM leaves WHERE employee_id = ? AND date = ? AND status = 'approved'", [$s['user_id'], $today])) {
            continue;
        }
        $parts = [];
        $total = 0;
        foreach (supervisor_team_ids((int) $s['user_id']) as $tid) {
            $n = (int) val('SELECT COUNT(*) FROM visits WHERE team_id = ? AND date = ?', [$tid, $today]);
            $in = (int) val('SELECT COUNT(*) FROM visits WHERE team_id = ? AND date = ? AND interior_due = 1', [$tid, $today]);
            $total += $n;
            $parts[] = val('SELECT name FROM teams WHERE id = ?', [$tid]) . ': ' . $n . ' cars' . ($in ? ', ' . $in . ' interior' : '');
        }
        if ($total > 0) {
            notify((int) $s['user_id'], 'briefing', 'Good morning. Your teams have ' . $total . ' cars today', implode('. ', $parts) . '.', 'today');
            $count++;
        }
    }
    return $count;
}
