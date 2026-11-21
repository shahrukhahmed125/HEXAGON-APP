<?php
/**
 * Staff pay. Each month: a set amount for every car on the team's list and for every positive review,
 * less complaints, days off, late clock-ins and salary advances. The admin can waive any line,
 * add an extra deduction or extra pay, or set the final amount. Paid months keep a copy of their breakdown.
 */

function pay_rules(): array
{
    return [
        'per_car' => max(0, (int) setting('pay_per_car', '1000')),
        'per_review' => max(0, (int) setting('pay_per_review', '100')),
        'review_min' => max(1, min(5, (int) setting('pay_review_min', '4'))),
        'complaint' => max(0, (int) setting('deduct_complaint', '500')),
        'repeat_complaint' => max(0, (int) setting('deduct_repeat_complaint', '700')),
        'off' => max(0, (int) setting('deduct_off', '2000')),
        'late' => max(0, (int) setting('deduct_late', '100')),
        'late_grace' => max(0, (int) setting('late_grace_minutes', '15')),
    ];
}

/** Clocking in after this time (HH:MM) counts as late. */
function late_after(): string
{
    return date('H:i', strtotime('2000-01-01 ' . SLOT_START) + pay_rules()['late_grace'] * 60);
}

function ordinal(int $n): string
{
    $suffix = ($n % 100 >= 11 && $n % 100 <= 13) ? 'th' : (['th', 'st', 'nd', 'rd'][$n % 10] ?? 'th');
    return $n . $suffix;
}

function short_name(string $name): string
{
    $p = preg_split('/\s+/', trim($name));
    return $p[0] . (isset($p[1]) ? ' ' . mb_substr($p[1], 0, 1) . '.' : '');
}

/**
 * Complaints against an employee in a month, in order, with the amount each one costs.
 * The first from a customer costs the complaint rate; the second and later from the same customer cost the repeat rate.
 */
function complaints_for_pay(int $uid, int $teamId, string $month): array
{
    $r = pay_rules();
    $rows = all(
        "SELECT k.*, u.name AS customer, c.plate, v.date AS clean_date FROM complaints k
         JOIN users u ON u.id = k.customer_id JOIN cars c ON c.id = k.car_id LEFT JOIN visits v ON v.id = k.visit_id
         WHERE (k.employee_id = ? OR (k.employee_id IS NULL AND k.team_id = ?)) AND substr(k.created_at, 1, 7) = ?
         ORDER BY k.created_at, k.id",
        [$uid, $teamId ?: -1, $month]
    );
    foreach ($rows as &$k) {
        // Counted per customer for the month, whichever cleaner the earlier complaint was about.
        $k['nth'] = (int) val(
            'SELECT COUNT(*) FROM complaints WHERE customer_id = ? AND substr(created_at, 1, 7) = ? AND (created_at < ? OR (created_at = ? AND id <= ?))',
            [$k['customer_id'], $month, $k['created_at'], $k['created_at'], $k['id']]
        );
        $k['cost'] = $k['nth'] >= 2 ? $r['repeat_complaint'] : $r['complaint'];
    }
    unset($k);
    return $rows;
}

/** Every line of one employee's pay for a month, worked out from the records. */
function pay_breakdown(array $emp, string $month): array
{
    $r = pay_rules();
    [$start, $end] = month_bounds($month);
    $uid = (int) $emp['user_id'];
    $team = $emp['team_id'] ? (int) $emp['team_id'] : 0;
    $today = today();
    $lines = [];

    // Earnings: a supervisor's monthly salary; for workers, cars on the team's list and positive reviews for cars they cleaned.
    $supervisor = ($emp['kind'] ?? 'worker') === 'supervisor';
    if ($supervisor) {
        $team = 0;
    }
    $plates = $team ? array_column(all("SELECT DISTINCT c.plate FROM visits v JOIN cars c ON c.id = v.car_id WHERE v.team_id = ? AND v.kind = 'daily' AND v.date BETWEEN ? AND ? ORDER BY c.plate", [$team, $start, $end]), 'plate') : [];
    if ($supervisor) {
        $lines[] = ['key' => 'cars', 'type' => 'earn', 'label' => 'Monthly salary, supervisor', 'items' => [], 'date' => null, 'amount' => (int) $emp['salary']];
    } else {
        $lines[] = ['key' => 'cars', 'type' => 'earn', 'label' => count($plates) . ' cars on the team list × ' . money($r['per_car']), 'items' => $plates, 'date' => null, 'amount' => count($plates) * $r['per_car']];
    }
    $reviews = all(
        'SELECT v.date, v.rating, c.plate, u.name AS customer FROM visits v JOIN cars c ON c.id = v.car_id JOIN users u ON u.id = c.customer_id
         WHERE v.employee_id = ? AND v.date BETWEEN ? AND ? AND v.rating >= ? ORDER BY v.date',
        [$uid, $start, $end, $r['review_min']]
    );
    if (!$supervisor || $reviews) {
        $lines[] = ['key' => 'reviews', 'type' => 'earn', 'label' => count($reviews) . ' positive reviews (' . $r['review_min'] . ' stars or more) × ' . money($r['per_review']), 'items' => array_map(function ($v) {
            return nice_date($v['date']) . ', ' . short_name($v['customer']) . ', ' . $v['plate'] . ', ' . $v['rating'] . ' stars';
        }, $reviews), 'date' => null, 'amount' => count($reviews) * $r['per_review']];
    }

    // Complaints.
    foreach (complaints_for_pay($uid, $team, $month) as $k) {
        $lines[] = [
            'key' => 'complaint:' . $k['id'], 'type' => 'deduct',
            'label' => 'Complaint from ' . $k['customer'] . ($k['nth'] >= 2 ? ' (' . ordinal($k['nth']) . ' from this customer this month)' : ''),
            'detail' => $k['plate'] . ($k['clean_date'] ? ', clean on ' . nice_date($k['clean_date']) : '') . ': “' . mb_substr($k['text'], 0, 160) . '”' . ($k['status'] === 'resolved' ? ' Resolved ' . nice_date(substr((string) $k['resolved_at'], 0, 10)) . '.' : ' Still open.'),
            'date' => substr($k['created_at'], 0, 10), 'amount' => -$k['cost'],
        ];
    }

    // Days off and late clock-ins, day by day from the start of the month (or the joining date) up to today.
    $from = max($start, (string) ($emp['join_date'] ?: $start));
    $to = min($end, $today);
    $att = [];
    foreach (all('SELECT date, in_at FROM attendance WHERE employee_id = ? AND date BETWEEN ? AND ?', [$uid, $from, $to]) as $a) {
        $att[$a['date']] = $a['in_at'];
    }
    $leave = [];
    foreach (all("SELECT date, reason FROM leaves WHERE employee_id = ? AND status = 'approved' AND date BETWEEN ? AND ?", [$uid, $from, $to]) as $l) {
        $leave[$l['date']] = $l['reason'];
    }
    $lateAfter = late_after();
    for ($d = $from; $d <= $to; $d = add_days($d, 1)) {
        if (!is_service_day($d)) {
            continue;
        }
        $in = $att[$d] ?? null;
        if (!$in && array_key_exists($d, $leave)) {
            $lines[] = ['key' => 'off:' . $d, 'type' => 'deduct', 'label' => 'Day off, ' . nice_date($d), 'detail' => 'Approved day off' . ($leave[$d] ? ': ' . $leave[$d] : '') . '.', 'date' => $d, 'amount' => -$r['off']];
        } elseif ($supervisor) {
            // Supervisors move between areas and don't clock in, so only approved days off count for them.
            continue;
        } elseif (!$in && $d < $today) {
            $lines[] = ['key' => 'off:' . $d, 'type' => 'deduct', 'label' => 'Absent, ' . nice_date($d), 'detail' => 'No clock-in on a working day.', 'date' => $d, 'amount' => -$r['off']];
        } elseif ($in && substr($in, 11, 5) > $lateAfter) {
            $lines[] = ['key' => 'late:' . $d, 'type' => 'deduct', 'label' => 'Late clock-in, ' . nice_date($d), 'detail' => 'Clocked in at ' . nice_time($in) . '; on time is by ' . nice_time('2000-01-01 ' . $lateAfter . ':00') . '.', 'date' => $d, 'amount' => -$r['late']];
        }
    }

    // Salary advances (money already paid).
    foreach (all('SELECT * FROM advances WHERE employee_id = ? AND month = ? ORDER BY date', [$uid, $month]) as $a) {
        $lines[] = ['key' => 'advance:' . $a['id'], 'type' => 'advance', 'label' => 'Salary advance, ' . nice_date($a['date']), 'detail' => $a['note'] ?: 'Paid early.', 'date' => $a['date'], 'amount' => -(int) $a['amount']];
    }

    // The admin's changes: waived lines, extra deductions or pay, and a final amount.
    $override = null;
    $waived = [];
    foreach (all('SELECT a.*, u.name AS by_name FROM pay_adjustments a LEFT JOIN users u ON u.id = a.created_by WHERE a.employee_id = ? AND a.month = ? ORDER BY a.id', [$uid, $month]) as $x) {
        $by = $x['by_name'] ? short_name($x['by_name']) : 'Admin';
        if ($x['kind'] === 'waive') {
            $waived[$x['ref']] = ['reason' => $x['reason'], 'by' => $by, 'at' => substr($x['created_at'], 0, 10), 'id' => (int) $x['id']];
        } elseif ($x['kind'] === 'deduct' || $x['kind'] === 'add') {
            $lines[] = ['key' => 'adj:' . $x['id'], 'type' => $x['kind'] === 'add' ? 'earn' : 'deduct', 'label' => ($x['kind'] === 'add' ? 'Extra pay' : 'Extra deduction') . ', ' . nice_date(substr($x['created_at'], 0, 10)), 'detail' => $x['reason'] . ' (by ' . $by . ')', 'date' => substr($x['created_at'], 0, 10), 'amount' => $x['kind'] === 'add' ? (int) $x['amount'] : -(int) $x['amount'], 'adjustment' => (int) $x['id']];
        } elseif ($x['kind'] === 'override') {
            $override = ['amount' => (int) $x['amount'], 'reason' => $x['reason'], 'by' => $by, 'at' => substr($x['created_at'], 0, 10), 'id' => (int) $x['id']];
        }
    }
    $earn = 0;
    $deduct = 0;
    $advances = 0;
    foreach ($lines as &$l) {
        $l['waived'] = isset($waived[$l['key']]) ? $waived[$l['key']] : null;
        $amount = $l['waived'] ? 0 : $l['amount'];
        if ($l['type'] === 'earn') {
            $earn += $amount;
        } elseif ($l['type'] === 'advance') {
            $advances += -$amount;
        } else {
            $deduct += -$amount;
        }
    }
    unset($l);
    $computed = $earn - $deduct - $advances;
    $count = function ($prefix) use ($lines) {
        return count(array_filter($lines, function ($l) use ($prefix) { return strpos($l['key'], $prefix) === 0 && !$l['waived']; }));
    };
    return [
        'lines' => $lines,
        'earn' => $earn,
        'deductions' => $deduct,
        'advances' => $advances,
        'computed' => $computed,
        'override' => $override,
        'net' => $override ? $override['amount'] : max(0, $computed),
        'counts' => ['cars' => count($plates), 'reviews' => count($reviews), 'complaints' => $count('complaint:'), 'offs' => $count('off:'), 'lates' => $count('late:')],
        'rules' => $r,
    ];
}

/** One employee's pay for a month (YYYY-MM): live while open, the saved copy once paid. */
function payroll_line(array $emp, string $month): array
{
    [$start, $end] = month_bounds($month);
    $uid = (int) $emp['user_id'];
    $r = one('SELECT AVG(rating) AS avg, COUNT(rating) AS n FROM visits WHERE employee_id = ? AND date BETWEEN ? AND ? AND rating IS NOT NULL', [$uid, $start, $end]);
    $saved = one('SELECT * FROM payroll WHERE employee_id = ? AND month = ?', [$uid, $month]);
    $paid = $saved && $saved['status'] === 'paid';
    $b = $paid && !empty($saved['breakdown']) ? json_decode($saved['breakdown'], true) : null;
    if (!$b && !$paid) {
        $b = pay_breakdown($emp, $month);
    }
    $line = [
        'employee_id' => $uid,
        'name' => $emp['name'],
        'code' => $emp['code'],
        'month' => $month,
        'rating_avg' => $r && $r['avg'] !== null ? round((float) $r['avg'], 2) : null,
        'rating_count' => (int) ($r['n'] ?? 0),
        'washes' => (int) val("SELECT COUNT(*) FROM visits WHERE employee_id = ? AND date BETWEEN ? AND ? AND status = 'done'", [$uid, $start, $end]),
        'days_worked' => (int) val('SELECT COUNT(*) FROM attendance WHERE employee_id = ? AND date BETWEEN ? AND ? AND in_at IS NOT NULL', [$uid, $start, $end]),
        'status' => $saved ? $saved['status'] : 'open',
        'paid_at' => $saved['paid_at'] ?? null,
        'method' => $saved['method'] ?? null,
        'note' => $saved['note'] ?? null,
    ];
    if ($b) {
        return $line + ['breakdown' => $b, 'earn' => $b['earn'], 'deductions' => $b['deductions'], 'advances' => $b['advances'], 'net' => $b['net'], 'counts' => $b['counts']];
    }
    // A month paid before this pay system: show what was saved.
    return $line + ['breakdown' => null, 'earn' => (int) $saved['salary'] + (int) $saved['bonus'], 'deductions' => (int) $saved['deductions'], 'advances' => (int) $saved['advances'], 'net' => (int) $saved['net'], 'counts' => null];
}

/** Stops changes to a month that is already paid. */
function pay_month_open(int $uid, string $month): void
{
    if (!preg_match('/^\d{4}-\d{2}$/', $month)) {
        fail('Choose a month.', 422, 'month');
    }
    if (val("SELECT 1 FROM payroll WHERE employee_id = ? AND month = ? AND status = 'paid'", [$uid, $month])) {
        fail('This month is already paid. Reopen it on the payroll page to change it.', 409);
    }
}

/* ---------- Complaints ---------- */

function complaint_view(array $k): array
{
    $cost = null;
    $who = null;
    if ($k['employee_id']) {
        $who = val('SELECT name FROM users WHERE id = ?', [$k['employee_id']]);
        foreach (complaints_for_pay((int) $k['employee_id'], (int) $k['team_id'], substr($k['created_at'], 0, 7)) as $x) {
            if ((int) $x['id'] === (int) $k['id']) {
                $cost = $x['cost'];
            }
        }
    } elseif ($k['team_id']) {
        $who = val('SELECT name FROM teams WHERE id = ?', [$k['team_id']]);
    }
    $car = one('SELECT plate FROM cars WHERE id = ?', [$k['car_id']]);
    $visit = $k['visit_id'] ? one('SELECT date, status FROM visits WHERE id = ?', [$k['visit_id']]) : null;
    return [
        'id' => (int) $k['id'],
        'visit_id' => $k['visit_id'] ? (int) $k['visit_id'] : null,
        'customer_id' => (int) $k['customer_id'],
        'customer' => val('SELECT name FROM users WHERE id = ?', [$k['customer_id']]),
        'plate' => $car['plate'] ?? '',
        'clean_date' => $visit['date'] ?? null,
        'visit_status' => $visit['status'] ?? null,
        'text' => $k['text'],
        'status' => $k['status'],
        'employee' => $who,
        'cost' => $cost,
        'created_at' => $k['created_at'],
        'resolved_at' => $k['resolved_at'],
        'resolved_by' => $k['resolved_role'],
        'resolution_note' => $k['resolution_note'],
    ];
}

/** Marks a complaint resolved and tells the other side. $role is 'customer' or 'admin'. */
function resolve_complaint(array $k, string $role, int $byUser, string $note = ''): array
{
    if ($k['status'] === 'resolved') {
        fail('This complaint is already resolved.', 409);
    }
    q("UPDATE complaints SET status = 'resolved', resolved_role = ?, resolved_by = ?, resolved_at = ?, resolution_note = ? WHERE id = ?", [$role, $byUser, now(), $note ?: null, $k['id']]);
    $plate = (string) val('SELECT plate FROM cars WHERE id = ?', [$k['car_id']]);
    if ($role === 'admin') {
        notify((int) $k['customer_id'], 'complaint', 'Complaint resolved: ' . $plate, $note ?: 'HEXAGON marked your complaint as resolved. Thank you for telling us.', 'today');
    } else {
        notify_role('admin', 'complaint', 'Complaint resolved by the customer: ' . $plate, mb_substr($k['text'], 0, 120), 'requests');
    }
    if ($k['employee_id']) {
        notify((int) $k['employee_id'], 'complaint', 'Complaint resolved: ' . $plate, $role === 'customer' ? 'The customer marked it as resolved.' : 'HEXAGON marked it as resolved.', 'today');
    }
    audit('complaint.resolve', 'Complaint ' . $k['id'] . ' by ' . $role);
    return complaint_view(one('SELECT * FROM complaints WHERE id = ?', [$k['id']]));
}
