<?php
/** Admin: live operations, attendance and requests. */

/** SQL pieces that limit a query to one area (site). Empty strings when showing all areas. */
function area_sql(?int $area): array
{
    if (!$area) {
        return ['visit' => '', 'emp' => '', 'cust' => '', 'p' => []];
    }
    return [
        'visit' => ' AND v.car_id IN (SELECT id FROM cars WHERE site_id = ' . $area . ')',
        'emp' => ' AND e.site_id = ' . $area,
        'cust' => ' AND EXISTS (SELECT 1 FROM cars cx WHERE cx.customer_id = cu.user_id AND cx.site_id = ' . $area . ' AND cx.active = 1)',
        'p' => [],
    ];
}

/** Today at a glance for every area: team, cars, progress, staff on shift. */
function areas_summary(string $today): array
{
    $out = [];
    foreach (all('SELECT id, name FROM sites WHERE active = 1 ORDER BY name') as $s) {
        $id = (int) $s['id'];
        $st = array_fill_keys(['scheduled', 'in_progress', 'done', 'absent', 'missed', 'cancelled'], 0);
        foreach (all('SELECT v.status, COUNT(*) AS n FROM visits v JOIN cars c ON c.id = v.car_id WHERE v.date = ? AND c.site_id = ? GROUP BY v.status', [$today, $id]) as $r) {
            $st[$r['status']] = (int) $r['n'];
        }
        $total = array_sum($st) - $st['cancelled'];
        $staff = all("SELECT u.name, a.in_at, a.out_at FROM employees e JOIN users u ON u.id = e.user_id AND u.status != 'disabled' LEFT JOIN attendance a ON a.employee_id = u.id AND a.date = ? WHERE e.site_id = ? ORDER BY u.name", [$today, $id]);
        $out[] = [
            'id' => $id,
            'name' => $s['name'],
            'team' => val('SELECT group_concat(name, \', \') FROM teams WHERE site_id = ? AND active = 1', [$id]),
            'cars' => (int) val('SELECT COUNT(*) FROM cars c JOIN customers cu ON cu.user_id = c.customer_id WHERE c.site_id = ? AND c.active = 1 AND cu.sub_end >= ?', [$id, $today]),
            'total' => $total,
            'done' => $st['done'],
            'in_progress' => $st['in_progress'],
            'absent' => $st['absent'] + $st['missed'],
            'interior' => (int) val('SELECT COUNT(*) FROM visits v JOIN cars c ON c.id = v.car_id WHERE v.date = ? AND c.site_id = ? AND v.interior_due = 1', [$today, $id]),
            'staff' => array_map(function ($m) {
                return ['name' => $m['name'], 'state' => !$m['in_at'] ? 'out' : ($m['out_at'] ? 'done' : 'in')];
            }, $staff),
            'rating' => ($r = val('SELECT AVG(v.rating) FROM visits v JOIN cars c ON c.id = v.car_id WHERE c.site_id = ? AND v.rating IS NOT NULL AND v.date >= ?', [$id, add_days($today, -30)])) === null ? null : round((float) $r, 2),
        ];
    }
    return $out;
}

function api_a_dashboard(array $in, string $method): array
{
    $today = today();
    ensure_visits($today);
    $month = date('Y-m');
    [$mStart, $mEnd] = month_bounds($month);
    $area = area_id($in);
    $f = area_sql($area);

    $status = array_fill_keys(['scheduled', 'in_progress', 'done', 'absent', 'missed'], 0);
    foreach (all('SELECT v.status, COUNT(*) AS n FROM visits v WHERE v.date = ?' . $f['visit'] . ' GROUP BY v.status', [$today]) as $r) {
        if (isset($status[$r['status']])) {
            $status[$r['status']] = (int) $r['n'];
        }
    }
    $staff = all(
        "SELECT u.id, u.name, e.code, t.name AS team, s.name AS site, a.in_at, a.out_at, a.in_dist
         FROM employees e JOIN users u ON u.id = e.user_id AND u.status != 'disabled'
         LEFT JOIN teams t ON t.id = e.team_id LEFT JOIN sites s ON s.id = e.site_id
         LEFT JOIN attendance a ON a.employee_id = u.id AND a.date = ?
         WHERE 1 = 1" . $f['emp'] . '
         ORDER BY a.in_at IS NULL, a.in_at, u.name',
        [$today]
    );
    $onLeave = array_map('intval', array_column(all("SELECT employee_id FROM leaves WHERE date = ? AND status = 'approved'", [$today]), 'employee_id'));
    foreach ($staff as &$s) {
        $s['on_leave'] = in_array((int) $s['id'], $onLeave, true);
    }
    unset($s);
    $ending = all(
        "SELECT u.id, u.name, cu.sub_end, cu.auto_renew FROM customers cu JOIN users u ON u.id = cu.user_id AND u.status != 'disabled'
         WHERE cu.sub_end BETWEEN ? AND ?" . $f['cust'] . ' ORDER BY cu.sub_end LIMIT 10',
        [$today, add_days($today, 7)]
    );
    foreach ($ending as &$e) {
        $e['paid_ahead'] = (bool) val("SELECT 1 FROM invoices WHERE customer_id = ? AND period_start = ? AND status = 'paid'", [$e['id'], add_days($e['sub_end'], 1)]);
    }
    unset($e);
    $lowRatings = all(
        'SELECT v.id, v.date, v.rating, v.rating_note, c.plate, u.name AS customer, eu.name AS employee
         FROM visits v JOIN cars c ON c.id = v.car_id JOIN users u ON u.id = c.customer_id LEFT JOIN users eu ON eu.id = v.employee_id
         WHERE v.rating IS NOT NULL AND v.rating <= 3 AND v.date >= ?' . $f['visit'] . ' ORDER BY v.rated_at DESC LIMIT 5',
        [add_days($today, -14)]
    );
    $week = [];
    for ($i = 6; $i >= 0; $i--) {
        $d = add_days($today, -$i);
        $week[] = [
            'date' => $d,
            'done' => (int) val("SELECT COUNT(*) FROM visits v WHERE v.date = ? AND v.status = 'done'" . $f['visit'], [$d]),
            'total' => (int) val("SELECT COUNT(*) FROM visits v WHERE v.date = ? AND v.status != 'cancelled'" . $f['visit'], [$d]),
        ];
    }
    $invWhere = $area ? ' AND i.customer_id IN (SELECT customer_id FROM cars WHERE site_id = ' . $area . ')' : '';
    $toSend = all("SELECT i.* FROM invoices i WHERE i.status = 'unpaid' AND i.wa_sent_at IS NULL" . $invWhere . ' ORDER BY i.issue_date DESC, i.id DESC LIMIT 12');
    return [
        'today' => $today,
        'area' => $area,
        'service_day' => is_service_day($today),
        'status' => $status,
        'areas' => areas_summary($today),
        'staff' => $staff,
        'night_enabled' => night_enabled(),
        'suspended' => (int) val('SELECT COUNT(*) FROM customers WHERE suspended_at IS NOT NULL'),
        'requests' => [
            'complaints' => (int) val("SELECT COUNT(*) FROM complaints k WHERE k.status = 'open'" . ($area ? ' AND k.car_id IN (SELECT id FROM cars WHERE site_id = ' . $area . ')' : '')),
            'leave' => (int) val("SELECT COUNT(*) FROM leaves l JOIN employees e ON e.user_id = l.employee_id WHERE l.status = 'pending'" . $f['emp']),
            'night' => (int) val("SELECT COUNT(*) FROM night_requests n WHERE n.status = 'pending'" . ($area ? ' AND n.car_id IN (SELECT id FROM cars WHERE site_id = ' . $area . ')' : '')),
            'pressure' => (int) val("SELECT COUNT(*) FROM pressure_recs p WHERE p.status = 'open'" . ($area ? ' AND p.car_id IN (SELECT id FROM cars WHERE site_id = ' . $area . ')' : '')),
        ],
        'money' => [
            'collected' => (int) val("SELECT COALESCE(SUM(total), 0) FROM invoices i WHERE i.status = 'paid' AND substr(i.paid_at, 1, 10) BETWEEN ? AND ?" . $invWhere, [$mStart, $mEnd]),
            'unpaid' => (int) val("SELECT COALESCE(SUM(total), 0) FROM invoices i WHERE i.status = 'unpaid'" . $invWhere),
            'unpaid_count' => (int) val("SELECT COUNT(*) FROM invoices i WHERE i.status = 'unpaid'" . $invWhere),
            'overdue_count' => (int) val("SELECT COUNT(*) FROM invoices i WHERE i.status = 'unpaid' AND i.due_date < ?" . $invWhere, [$today]),
        ],
        'counts' => [
            'customers' => (int) val("SELECT COUNT(*) FROM customers cu JOIN users u ON u.id = cu.user_id WHERE u.status != 'disabled' AND cu.sub_end >= ?" . $f['cust'], [$today]),
            'cars' => (int) val('SELECT COUNT(*) FROM cars c JOIN customers cu ON cu.user_id = c.customer_id WHERE c.active = 1 AND cu.sub_end >= ?' . ($area ? ' AND c.site_id = ' . $area : ''), [$today]),
            'employees' => (int) val("SELECT COUNT(*) FROM employees e JOIN users u ON u.id = e.user_id WHERE u.status != 'disabled'" . $f['emp']),
            'washes_month' => (int) val("SELECT COUNT(*) FROM visits v WHERE v.status = 'done' AND v.date BETWEEN ? AND ?" . $f['visit'], [$mStart, $mEnd]),
            'rating_month' => ($r = val('SELECT AVG(v.rating) FROM visits v WHERE v.rating IS NOT NULL AND v.date BETWEEN ? AND ?' . $f['visit'], [$mStart, $mEnd])) === null ? null : round((float) $r, 2),
        ],
        'ending' => $ending,
        'low_ratings' => $lowRatings,
        'week' => $week,
        'to_send' => array_map('invoice_view', $toSend),
        'lead_days' => (int) setting('invoice_lead_days', '3'),
    ];
}

/** Every car on a date, grouped by team, with photos and who did it. */
function api_a_board(array $in, string $method): array
{
    $date = valid_date($in['date'] ?? '') ? $in['date'] : today();
    ensure_visits($date);
    $rows = all(
        "SELECT v.*, c.plate, c.make, c.model, c.color, c.parking, u.name AS customer, eu.name AS employee, t.name AS team
         FROM visits v JOIN cars c ON c.id = v.car_id JOIN users u ON u.id = c.customer_id
         LEFT JOIN users eu ON eu.id = v.employee_id LEFT JOIN teams t ON t.id = v.team_id
         WHERE v.date = ?" . area_sql(area_id($in))['visit'] . ' ORDER BY t.name, v.kind, v.slot, c.plate',
        [$date]
    );
    $teams = [];
    foreach ($rows as $r) {
        $key = $r['team'] ?: 'No team';
        $view = visit_view($r);
        $view['plate'] = $r['plate'];
        $view['car'] = trim($r['make'] . ' ' . $r['model']);
        $view['color'] = $r['color'];
        $view['parking'] = $r['parking'];
        $view['customer'] = $r['customer'];
        $teams[$key][] = $view;
    }
    $out = [];
    foreach ($teams as $name => $items) {
        $out[] = ['team' => $name, 'items' => $items];
    }
    $planned = [];
    if (!$rows && $date > today() && is_service_day($date)) {
        $planned = count(eligible_cars($date));
    }
    return ['date' => $date, 'service_day' => is_service_day($date), 'teams' => $out, 'planned' => $planned];
}

function api_a_visit(array $in, string $method): array
{
    $v = one('SELECT * FROM visits WHERE id = ?', [(int) ($in['id'] ?? 0)]);
    if (!$v) {
        fail('Visit not found.', 404);
    }
    $car = car_row((int) $v['car_id']);
    $cust = one('SELECT id, name, phone FROM users WHERE id = ?', [$car['customer_id']]);
    return ['visit' => visit_view($v), 'car' => car_view($car, $v['date']), 'customer' => ['id' => (int) $cust['id'], 'name' => $cust['name'], 'phone' => phone_local($cust['phone']), 'wa' => $cust['phone']]];
}

/** Admin correction: reopen a visit, cancel it, or mark it missed. */
function api_a_visit_status(array $in, string $method): array
{
    post_only($method);
    $v = one('SELECT * FROM visits WHERE id = ?', [(int) ($in['id'] ?? 0)]);
    if (!$v) {
        fail('Visit not found.', 404);
    }
    $status = in_enum($in, 'status', 'a status', ['scheduled', 'cancelled', 'missed']);
    $changes = ['status' => $status];
    if ($status === 'scheduled') {
        $changes += ['started_at' => null, 'finished_at' => null, 'employee_id' => null];
    }
    update_row('visits', $changes, 'id = ?', [$v['id']]);
    audit('visit.status', 'Visit ' . $v['id'] . ' set to ' . $status);
    return ['visit' => visit_view(one('SELECT * FROM visits WHERE id = ?', [$v['id']]))];
}

function api_a_attendance(array $in, string $method): array
{
    $date = valid_date($in['date'] ?? '') ? $in['date'] : today();
    $rows = all(
        "SELECT u.id, u.name, e.code, e.site_id, s.name AS site, s.lat AS site_lat, s.lng AS site_lng, s.radius, t.name AS team,
                a.id AS att_id, a.in_at, a.out_at, a.in_lat, a.in_lng, a.in_acc, a.in_dist, a.out_lat, a.out_lng, a.out_dist, a.note
         FROM employees e JOIN users u ON u.id = e.user_id AND u.status != 'disabled'
         LEFT JOIN sites s ON s.id = e.site_id LEFT JOIN teams t ON t.id = e.team_id
         LEFT JOIN attendance a ON a.employee_id = u.id AND a.date = ?
         WHERE 1 = 1" . area_sql(area_id($in))['emp'] . '
         ORDER BY s.name, u.name',
        [$date]
    );
    $late = late_after();
    $leaves = array_map('intval', array_column(all("SELECT employee_id FROM leaves WHERE date = ? AND status = 'approved'", [$date]), 'employee_id'));
    foreach ($rows as &$r) {
        $r['on_leave'] = in_array((int) $r['id'], $leaves, true);
        $r['late'] = $r['in_at'] && substr($r['in_at'], 11, 5) > $late;
        $r['minutes'] = ($r['in_at'] && $r['out_at']) ? (int) round((strtotime($r['out_at']) - strtotime($r['in_at'])) / 60) : null;
    }
    unset($r);
    return ['date' => $date, 'service_day' => is_service_day($date), 'late_after' => $late, 'items' => $rows];
}

function api_a_attendance_month(array $in, string $method): array
{
    $emp = employee_row((int) ($in['employee_id'] ?? 0));
    if (!$emp) {
        fail('Employee not found.', 404);
    }
    $month = preg_match('/^\d{4}-\d{2}$/', (string) ($in['month'] ?? '')) ? $in['month'] : date('Y-m');
    [$start, $end] = month_bounds($month);
    $rows = all('SELECT a.*, s.name AS site FROM attendance a LEFT JOIN sites s ON s.id = a.site_id WHERE a.employee_id = ? AND a.date BETWEEN ? AND ? ORDER BY a.date', [$emp['user_id'], $start, $end]);
    return ['employee' => ['id' => (int) $emp['user_id'], 'name' => $emp['name']], 'month' => $month, 'items' => $rows];
}

/** Fix a missed clock-out or a wrong time. Location fields stay as recorded. */
function api_a_attendance_edit(array $in, string $method): array
{
    post_only($method);
    $empId = in_int($in, 'employee_id', 'an employee', 1);
    $date = in_date($in, 'date', 'a date');
    $inT = trim((string) ($in['in_time'] ?? ''));
    $outT = trim((string) ($in['out_time'] ?? ''));
    if ($inT !== '' && !valid_time($inT)) {
        fail('Use a time like 05:10.', 422, 'in_time');
    }
    if ($outT !== '' && !valid_time($outT)) {
        fail('Use a time like 11:45.', 422, 'out_time');
    }
    if ($inT !== '' && $outT !== '' && $outT <= $inT) {
        fail('Clock-out must be after clock-in.', 422, 'out_time');
    }
    $note = in_str($in, 'note', 'a note', 200, false);
    $att = one('SELECT * FROM attendance WHERE employee_id = ? AND date = ?', [$empId, $date]);
    $row = [
        'in_at' => $inT !== '' ? $date . ' ' . $inT . ':00' : null,
        'out_at' => $outT !== '' ? $date . ' ' . $outT . ':00' : null,
        'note' => trim(($note ?: '') . ' (edited by admin)'),
    ];
    if ($att) {
        update_row('attendance', $row, 'id = ?', [$att['id']]);
    } else {
        insert('attendance', $row + ['employee_id' => $empId, 'date' => $date, 'site_id' => val('SELECT site_id FROM employees WHERE user_id = ?', [$empId])]);
    }
    audit('attendance.edit', "Employee {$empId} on {$date}: {$inT} to {$outT}");
    return ['ok' => true];
}

function api_a_requests(array $in, string $method): array
{
    $today = today();
    $area = area_id($in);
    $carIn = $area ? ' AND c.site_id = ' . $area : '';
    $leaves = all(
        "SELECT l.*, u.name, e.code FROM leaves l JOIN users u ON u.id = l.employee_id LEFT JOIN employees e ON e.user_id = l.employee_id
         WHERE (l.status = 'pending' OR (l.date >= ? AND l.status = 'approved'))" . ($area ? ' AND e.site_id = ' . $area : '') . " ORDER BY l.status = 'approved', l.date",
        [$today]
    );
    foreach ($leaves as &$l) {
        $l['others_off'] = all("SELECT u.name FROM leaves x JOIN users u ON u.id = x.employee_id WHERE x.date = ? AND x.status = 'approved' AND x.employee_id != ?", [$l['date'], $l['employee_id']]);
    }
    unset($l);
    $nights = all(
        "SELECT n.*, c.plate, c.make, c.model, c.team_id AS car_team, c.parking, u.name AS customer, u.phone
         FROM night_requests n JOIN cars c ON c.id = n.car_id JOIN users u ON u.id = n.customer_id
         WHERE (n.status = 'pending' OR (n.status = 'confirmed' AND n.date >= ?))" . $carIn . " ORDER BY n.status = 'confirmed', n.date",
        [$today]
    );
    $nights = array_map(function ($n) {
        $view = night_view($n);
        $view += ['plate' => $n['plate'], 'car' => trim($n['make'] . ' ' . $n['model']), 'parking' => $n['parking'], 'customer' => $n['customer'], 'phone' => phone_local($n['phone']), 'wa' => $n['phone'], 'team_id' => $n['team_id'] ? (int) $n['team_id'] : ($n['car_team'] ? (int) $n['car_team'] : null)];
        return $view;
    }, $nights);
    $pressure = all(
        "SELECT p.*, c.plate, u.name AS customer, eu.name AS employee FROM pressure_recs p
         JOIN cars c ON c.id = p.car_id JOIN users u ON u.id = c.customer_id LEFT JOIN users eu ON eu.id = p.employee_id
         WHERE (p.status = 'open' OR p.created_at >= ?)" . $carIn . ' ORDER BY p.id DESC LIMIT 40',
        [date('Y-m-d H:i:s', strtotime('-30 days'))]
    );
    foreach ($pressure as &$p) {
        $p['photo'] = file_url($p['photo']);
    }
    unset($p);
    $changes = all(
        "SELECT sc.*, c.plate, u.name AS customer FROM slot_changes sc JOIN cars c ON c.id = sc.car_id JOIN users u ON u.id = c.customer_id
         WHERE sc.created_at >= ?" . $carIn . ' ORDER BY sc.id DESC LIMIT 30',
        [date('Y-m-d H:i:s', strtotime('-7 days'))]
    );
    foreach ($changes as &$c) {
        $c['old_label'] = $c['old_slot'] ? slot_label($c['old_slot']) : '';
        $c['new_label'] = slot_label($c['new_slot']);
    }
    unset($c);
    return [
        'leaves' => $leaves,
        'nights' => $nights,
        'complaints' => array_map('complaint_view', all("SELECT k.* FROM complaints k JOIN cars c ON c.id = k.car_id WHERE (k.status = 'open' OR k.created_at >= ?)" . $carIn . ' ORDER BY k.status = \'open\' DESC, k.id DESC LIMIT 40', [date('Y-m-d H:i:s', strtotime('-30 days'))])),
        'night_enabled' => night_enabled(),
        'pressure' => $pressure,
        'pressure_enabled' => pressure_enabled(),
        'pressure_limit' => max(1, (int) setting('pressure_monthly', '2')),
        'changes' => $changes,
        'teams' => all('SELECT id, name FROM teams WHERE active = 1 ORDER BY name'),
    ];
}

function api_a_leave_decide(array $in, string $method): array
{
    post_only($method);
    $l = one('SELECT * FROM leaves WHERE id = ?', [(int) ($in['id'] ?? 0)]);
    if (!$l) {
        fail('Request not found.', 404);
    }
    $status = in_enum($in, 'status', 'approve or decline', ['approved', 'declined']);
    $note = in_str($in, 'note', 'a note', 200, false);
    q('UPDATE leaves SET status = ?, admin_note = ?, decided_by = ?, decided_at = ? WHERE id = ?', [$status, $note ?: null, current_user()['id'], now(), $l['id']]);
    $title = $status === 'approved' ? 'Day off approved: ' . date('D j M', strtotime($l['date'])) : 'Day off not approved: ' . date('D j M', strtotime($l['date']));
    notify((int) $l['employee_id'], 'leave', $title, $note ?: ($status === 'approved' ? 'Enjoy your day.' : 'Talk to your supervisor if you need this day.'), 'leave');
    return ['ok' => true];
}

/** The admin marks a complaint resolved, with an optional note for the customer. */
function api_a_complaint_resolve(array $in, string $method): array
{
    post_only($method);
    $k = one('SELECT * FROM complaints WHERE id = ?', [(int) ($in['id'] ?? 0)]);
    if (!$k) {
        fail('Complaint not found.', 404);
    }
    return ['complaint' => resolve_complaint($k, 'admin', (int) current_user()['id'], in_str($in, 'note', 'a note', 300, false))];
}

/** Confirming a night request books a night visit for the chosen team. */
function api_a_night_decide(array $in, string $method): array
{
    post_only($method);
    $n = one('SELECT * FROM night_requests WHERE id = ?', [(int) ($in['id'] ?? 0)]);
    if (!$n) {
        fail('Request not found.', 404);
    }
    $status = in_enum($in, 'status', 'confirm or decline', ['confirmed', 'declined']);
    $note = in_str($in, 'admin_note', 'a note', 300, false);
    $car = car_row((int) $n['car_id']);
    if ($status === 'confirmed') {
        $team = in_int($in, 'team_id', 'a team', 1);
        $price = in_int($in, 'price', 'the price', 0, 1000000, false) ?? 0;
        $slot = explode('-', $n['time_window'])[0];
        $visitId = tx(function () use ($n, $team, $slot, $car) {
            q(
                "INSERT INTO visits (car_id, date, kind, slot, team_id, status, interior_due) VALUES (?, ?, 'night', ?, ?, 'scheduled', 1)
                 ON CONFLICT (car_id, date, kind) DO UPDATE SET slot = excluded.slot, team_id = excluded.team_id",
                [$car['id'], $n['date'], $slot, $team]
            );
            return (int) val("SELECT id FROM visits WHERE car_id = ? AND date = ? AND kind = 'night'", [$car['id'], $n['date']]);
        });
        q("UPDATE night_requests SET status = 'confirmed', price = ?, team_id = ?, admin_note = ?, visit_id = ?, decided_at = ? WHERE id = ?", [$price, $team, $note ?: null, $visitId, now(), $n['id']]);
        $priceText = ' No charge.';
        if ($price > 0) {
            $inv = create_invoice((int) $n['customer_id'], ['items' => [['label' => 'Night service, ' . $car['plate'] . ', ' . nice_date($n['date']) . ', ' . window_label($n['time_window']), 'amount' => $price]], 'due_date' => $n['date']]);
            email_invoice($inv, false);
            $priceText = ' Price: ' . money($price) . '. The invoice is in Billing.';
        }
        notify((int) $n['customer_id'], 'night', 'Night service confirmed for ' . date('D j M', strtotime($n['date'])), 'Your team comes ' . window_label($n['time_window']) . '.' . $priceText . ($note ? ' ' . $note : ''), 'today');
        notify_team($team, 'night', 'Night job: ' . $car['plate'] . ', ' . date('D j M', strtotime($n['date'])), window_label($n['time_window']) . ' at ' . ($car['parking'] ?: 'the usual spot') . '.', 'today');
    } else {
        q("UPDATE night_requests SET status = 'declined', admin_note = ?, decided_at = ? WHERE id = ?", [$note ?: null, now(), $n['id']]);
        if ($n['visit_id']) {
            q("DELETE FROM visits WHERE id = ? AND status = 'scheduled'", [$n['visit_id']]);
        }
        notify((int) $n['customer_id'], 'night', 'Night service not available', ($note ?: 'We can\'t make that window. Message us on WhatsApp and we will find another time.'), 'today');
    }
    return ['ok' => true];
}

function api_a_pressure_update(array $in, string $method): array
{
    post_only($method);
    // The admin switches a recommendation off (the customer stops seeing it) or back on.
    $status = in_enum($in, 'status', 'a status', ['open', 'off']);
    $p = one('SELECT * FROM pressure_recs WHERE id = ?', [(int) ($in['id'] ?? 0)]);
    if (!$p) {
        fail('Recommendation not found.', 404);
    }
    q('UPDATE pressure_recs SET status = ?, done_at = NULL WHERE id = ?', [$status, $p['id']]);
    audit('pressure.' . $status, 'Recommendation ' . $p['id']);
    return ['status' => $status];
}
