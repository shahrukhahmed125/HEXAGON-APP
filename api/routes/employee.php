<?php
/** Employee app: clock in and out at the allotted location, the day's car list, photos, leave. */

function me_employee(array $user): array
{
    $emp = employee_row((int) $user['id']);
    if (!$emp) {
        fail('Your staff profile is not set up yet. Ask your supervisor.', 404);
    }
    return $emp;
}

/** The visit must be on this employee's team. */
function team_visit(array $emp, $visitId): array
{
    $v = one('SELECT * FROM visits WHERE id = ?', [(int) $visitId]);
    if (!$v || !$emp['team_id'] || (int) $v['team_id'] !== (int) $emp['team_id']) {
        fail('This car is not on your list.', 404);
    }
    return $v;
}

function schedule_item(array $v): array
{
    $car = car_row((int) $v['car_id']);
    $cust = one('SELECT u.name, cu.address, cu.area FROM users u LEFT JOIN customers cu ON cu.user_id = u.id WHERE u.id = ?', [$car['customer_id']]);
    $openRec = val("SELECT COUNT(*) FROM pressure_recs WHERE car_id = ? AND status = 'open'", [$car['id']]);
    $quota = pressure_quota((int) $car['id']);
    $night = null;
    if ($v['kind'] === 'night') {
        $n = one('SELECT time_window, reason, note FROM night_requests WHERE visit_id = ?', [$v['id']]);
        if ($n) {
            $night = ['window' => window_label($n['time_window']), 'reason' => $n['reason'], 'note' => $n['note']];
        }
    }
    return [
        'visit' => visit_view($v),
        'car' => car_view($car, $v['date']),
        'customer' => ['first' => explode(' ', (string) $cust['name'])[0], 'area' => $cust['area'], 'address' => $cust['address']],
        'pressure_open' => (int) $openRec > 0,
        'pressure' => ['on' => pressure_enabled(), 'left' => $quota['left'], 'limit' => $quota['limit']],
        'night' => $night,
    ];
}

function api_e_home(array $in, string $method): array
{
    $user = require_role('employee');
    $emp = me_employee($user);
    $date = valid_date($in['date'] ?? '') ? $in['date'] : today();
    ensure_visits($date);
    $site = $emp['site_id'] ? one('SELECT id, name, address, lat, lng, radius FROM sites WHERE id = ?', [$emp['site_id']]) : null;
    $team = $emp['team_id'] ? val('SELECT name FROM teams WHERE id = ?', [$emp['team_id']]) : null;
    $mates = $emp['team_id'] ? all("SELECT u.name FROM employees e JOIN users u ON u.id = e.user_id WHERE e.team_id = ? AND u.id != ? AND u.status != 'disabled'", [$emp['team_id'], $user['id']]) : [];
    $visits = $emp['team_id'] ? all("SELECT * FROM visits WHERE team_id = ? AND date = ? ORDER BY CASE kind WHEN 'night' THEN 1 ELSE 0 END, slot, id", [$emp['team_id'], $date]) : [];
    $items = array_map('schedule_item', $visits);
    $counts = ['total' => 0, 'done' => 0, 'left' => 0, 'interior' => 0, 'absent' => 0];
    foreach ($visits as $v) {
        $counts['total']++;
        if ($v['status'] === 'done') {
            $counts['done']++;
        } elseif ($v['status'] === 'absent') {
            $counts['absent']++;
        } elseif (in_array($v['status'], ['scheduled', 'in_progress'], true)) {
            $counts['left']++;
        }
        if ((int) $v['interior_due'] === 1 && $v['status'] !== 'done' && $v['status'] !== 'absent') {
            $counts['interior']++;
        }
    }
    $att = attendance_today((int) $user['id']);
    $leave = one("SELECT status FROM leaves WHERE employee_id = ? AND date = ? AND status = 'approved'", [$user['id'], today()]);
    $mine = one("SELECT id FROM visits WHERE employee_id = ? AND status = 'in_progress' AND date = ?", [$user['id'], today()]);
    $isSup = ($emp['kind'] ?? 'worker') === 'supervisor';
    $areas = [];
    if ($isSup) {
        $areas = array_values(array_filter(array_map(function ($s) {
            return one('SELECT id, name, address, lat, lng, radius FROM sites WHERE id = ? AND active = 1', [$s]);
        }, clock_site_ids($emp))));
        $site = $site ?: ($areas[0] ?? null);
    }
    return [
        'user' => public_user($user),
        'date' => $date,
        'is_today' => $date === today(),
        'service_day' => is_service_day($date),
        'team' => $team,
        'kind' => $emp['kind'] ?? 'worker',
        'mates' => array_map(function ($m) {
            return explode(' ', $m['name'])[0];
        }, $mates),
        'site' => $site,
        'clock' => [
            'in_at' => $att['in_at'] ?? null,
            'out_at' => $att['out_at'] ?? null,
            'status' => !$att || !$att['in_at'] ? 'out' : ($att['out_at'] ? 'done' : 'in'),
        ],
        'on_leave' => (bool) $leave,
        'active_visit' => $mine ? (int) $mine['id'] : null,
        'counts' => $counts,
        'items' => $items,
        'unread' => (int) val('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND read_at IS NULL', [$user['id']]),
        'shift' => ['start' => SLOT_START, 'end' => SLOT_END],
        'areas' => array_map(function ($s) {
            return $s['name'];
        }, $areas),
        'sup' => $isSup ? supervisor_overview((int) $user['id'], $in, $date) : null,
    ];
}

/** Where an employee may clock in: their own area, and for a supervisor every area they look after. */
function clock_site_ids(array $emp): array
{
    $ids = $emp['site_id'] ? [(int) $emp['site_id']] : [];
    if (($emp['kind'] ?? 'worker') === 'supervisor') {
        $ids = array_merge($ids, supervisor_site_ids((int) $emp['user_id']));
    }
    return array_values(array_unique($ids));
}

/**
 * A supervisor's Teams screen: every team the admin put under them (directly or through an area),
 * and for the chosen team its two workers, the day's cars, all its cars, reviews and complaints.
 */
function supervisor_overview(int $uid, array $in, string $date): array
{
    $ids = supervisor_team_ids($uid);
    $since = add_days(today(), -30);
    $teams = [];
    foreach ($ids as $tid) {
        $t = one('SELECT t.id, t.name, s.name AS site FROM teams t LEFT JOIN sites s ON s.id = t.site_id WHERE t.id = ?', [$tid]);
        $c = one("SELECT COUNT(*) AS total, SUM(status = 'done') AS done, SUM(status = 'absent') AS absent, SUM(status IN ('scheduled', 'in_progress')) AS todo, SUM(interior_due = 1) AS interior FROM visits WHERE team_id = ? AND date = ?", [$tid, $date]);
        $r = one('SELECT AVG(rating) AS avg, COUNT(rating) AS n FROM visits WHERE team_id = ? AND rating IS NOT NULL AND date >= ?', [$tid, $since]);
        $teams[] = [
            'id' => (int) $t['id'],
            'name' => $t['name'],
            'site' => $t['site'],
            'cars' => team_car_count($tid),
            'day' => ['total' => (int) $c['total'], 'done' => (int) $c['done'], 'absent' => (int) $c['absent'], 'left' => (int) $c['todo'], 'interior' => (int) $c['interior']],
            'rating' => $r['avg'] === null ? null : round((float) $r['avg'], 1),
            'ratings' => (int) $r['n'],
            'open_complaints' => (int) val("SELECT COUNT(*) FROM complaints WHERE team_id = ? AND status = 'open'", [$tid]),
        ];
    }
    $pick = (int) ($in['team_id'] ?? 0);
    if (!in_array($pick, $ids, true)) {
        $pick = $ids[0] ?? 0;
    }
    $out = ['teams' => $teams, 'team_id' => $pick ?: null, 'max_cars' => TEAM_MAX_CARS, 'members' => [], 'items' => [], 'cars' => [], 'reviews' => [], 'complaints' => []];
    if (!$pick) {
        return $out;
    }
    foreach (all("SELECT u.id, u.name, u.phone, e.photo, e.police_status FROM employees e JOIN users u ON u.id = e.user_id AND u.status != 'disabled' WHERE e.team_id = ? AND e.kind = 'worker' ORDER BY u.name", [$pick]) as $m) {
        $a = one('SELECT in_at, out_at FROM attendance WHERE employee_id = ? AND date = ?', [$m['id'], today()]);
        $out['members'][] = [
            'id' => (int) $m['id'],
            'name' => $m['name'],
            'phone' => $m['phone'],
            'photo' => file_url($m['photo']),
            'verified' => $m['police_status'] === 'verified',
            'in_at' => $a['in_at'] ?? null,
            'out_at' => $a['out_at'] ?? null,
            'on_leave' => (bool) val("SELECT 1 FROM leaves WHERE employee_id = ? AND date = ? AND status = 'approved'", [$m['id'], today()]),
            'busy' => val("SELECT c.plate FROM visits v JOIN cars c ON c.id = v.car_id WHERE v.employee_id = ? AND v.status = 'in_progress' AND v.date = ?", [$m['id'], today()]) ?: null,
        ];
    }
    $out['items'] = array_map('schedule_item', all("SELECT * FROM visits WHERE team_id = ? AND date = ? ORDER BY CASE kind WHEN 'night' THEN 1 ELSE 0 END, slot, id", [$pick, $date]));
    foreach (all('SELECT c.*, u.name AS customer FROM cars c JOIN users u ON u.id = c.customer_id WHERE c.team_id = ? AND c.active = 1 ORDER BY c.slot, c.plate', [$pick]) as $c) {
        $q = interior_quota_state($c, today());
        $out['cars'][] = [
            'id' => (int) $c['id'],
            'plate' => $c['plate'],
            'name' => trim(($c['make'] ?? '') . ' ' . ($c['model'] ?? '')),
            'details' => implode(', ', array_filter([body_label($c['body_type'] ?? null), $c['color']])),
            'slot_label' => slot_label($c['slot']),
            'parking' => $c['parking'],
            'customer' => explode(' ', (string) $c['customer'])[0],
            'photo' => file_url(car_photo_id($c)),
            'interior_next' => next_interior_day($c, today()),
            'interior_used' => $q['used'],
            'interior_quota' => $q['quota'],
        ];
    }
    foreach (all('SELECT v.id, v.date, v.rating, v.rating_note, v.rated_at, v.employee_id, c.plate FROM visits v JOIN cars c ON c.id = v.car_id WHERE v.team_id = ? AND v.rating IS NOT NULL AND v.date >= ? ORDER BY v.date DESC, v.rated_at DESC LIMIT 40', [$pick, $since]) as $r) {
        $out['reviews'][] = [
            'id' => (int) $r['id'],
            'date' => $r['date'],
            'plate' => $r['plate'],
            'rating' => (int) $r['rating'],
            'note' => $r['rating_note'],
            'by' => $r['employee_id'] ? explode(' ', (string) val('SELECT name FROM users WHERE id = ?', [$r['employee_id']]))[0] : null,
        ];
    }
    $out['complaints'] = array_map(function ($k) {
        $v = complaint_view($k);
        $v['customer'] = explode(' ', (string) $v['customer'])[0];
        return $v;
    }, all("SELECT * FROM complaints WHERE team_id = ? AND (status = 'open' OR created_at >= ?) ORDER BY status = 'open' DESC, id DESC LIMIT 30", [$pick, add_days(today(), -60) . ' 00:00:00']));
    return $out;
}

/** Clock in or out. The phone's location must be inside the allotted site's radius. */
function api_e_clock(array $in, string $method): array
{
    post_only($method);
    $user = require_role('employee');
    $emp = me_employee($user);
    $type = in_enum($in, 'type', 'in or out', ['in', 'out']);
    // Workers clock in at their own area; a supervisor at any area they look after.
    $sites = array_values(array_filter(array_map(function ($id) {
        return one('SELECT * FROM sites WHERE id = ? AND active = 1 AND lat IS NOT NULL AND lng IS NOT NULL', [$id]);
    }, clock_site_ids($emp))));
    if (!$sites) {
        fail(($emp['kind'] ?? 'worker') === 'supervisor' ? 'No area is under you yet. Ask HEXAGON to put your areas or teams under you.' : 'No location is allotted to you yet. Ask your supervisor to set it.', 422);
    }
    if (!isset($in['lat'], $in['lng']) || !is_numeric($in['lat']) || !is_numeric($in['lng'])) {
        fail('Your location is needed to clock ' . $type . '. Allow location access and try again.', 422, 'location');
    }
    $lat = (float) $in['lat'];
    $lng = (float) $in['lng'];
    $acc = isset($in['acc']) && is_numeric($in['acc']) ? (float) $in['acc'] : 9999.0;
    $maxAcc = (float) setting('geo_max_accuracy', '100');
    if ($acc > $maxAcc) {
        fail('Your location is not precise enough (about ' . round($acc) . ' m). Turn on precise location, step into the open and try again.', 422, 'location');
    }
    // The allowed area the phone is closest to (measured from the edge of its radius).
    $site = $sites[0];
    $best = PHP_FLOAT_MAX;
    foreach ($sites as $s) {
        $gap = distance_m($lat, $lng, (float) $s['lat'], (float) $s['lng']) - (float) $s['radius'];
        if ($gap < $best) {
            $best = $gap;
            $site = $s;
        }
    }
    $dist = distance_m($lat, $lng, (float) $site['lat'], (float) $site['lng']);
    $allowed = (float) $site['radius'] + min($acc, 30.0);
    if ($dist > $allowed) {
        fail('You are ' . (int) round($dist) . ' m from ' . $site['name'] . (count($sites) > 1 ? ', the nearest of your areas. Clock ' . $type . ' at one of them.' : '. Clock ' . $type . ' from your allotted location.'), 422, 'location');
    }
    $att = attendance_today((int) $user['id']);
    if ($type === 'in') {
        if ($att && $att['in_at']) {
            fail('You already clocked in at ' . nice_time($att['in_at']) . '.', 409);
        }
        if ($att) {
            update_row('attendance', ['in_at' => now(), 'in_lat' => $lat, 'in_lng' => $lng, 'in_acc' => $acc, 'in_dist' => $dist, 'site_id' => $site['id']], 'id = ?', [$att['id']]);
        } else {
            insert('attendance', ['employee_id' => $user['id'], 'date' => today(), 'site_id' => $site['id'], 'in_at' => now(), 'in_lat' => $lat, 'in_lng' => $lng, 'in_acc' => $acc, 'in_dist' => $dist]);
        }
        $msg = 'Clocked in at ' . nice_time(now()) . ', ' . $site['name'] . '.';
    } else {
        if (!$att || !$att['in_at']) {
            fail('You have not clocked in today.', 409);
        }
        if ($att['out_at']) {
            fail('You already clocked out at ' . nice_time($att['out_at']) . '.', 409);
        }
        update_row('attendance', ['out_at' => now(), 'out_lat' => $lat, 'out_lng' => $lng, 'out_acc' => $acc, 'out_dist' => $dist], 'id = ?', [$att['id']]);
        $mins = (int) round((time() - strtotime($att['in_at'])) / 60);
        $msg = 'Clocked out at ' . nice_time(now()) . '. ' . intdiv($mins, 60) . ' h ' . ($mins % 60) . ' min today.';
    }
    return ['message' => $msg, 'distance' => (int) round($dist), 'site' => $site['name']];
}

function api_e_attendance(array $in, string $method): array
{
    $user = require_role('employee');
    $month = preg_match('/^\d{4}-\d{2}$/', (string) ($in['month'] ?? '')) ? $in['month'] : date('Y-m');
    [$start, $end] = month_bounds($month);
    $rows = all('SELECT a.*, s.name AS site FROM attendance a LEFT JOIN sites s ON s.id = a.site_id WHERE a.employee_id = ? AND a.date BETWEEN ? AND ? ORDER BY a.date DESC', [$user['id'], $start, $end]);
    $total = 0;
    $items = [];
    foreach ($rows as $r) {
        $mins = ($r['in_at'] && $r['out_at']) ? (int) round((strtotime($r['out_at']) - strtotime($r['in_at'])) / 60) : null;
        if ($mins) {
            $total += $mins;
        }
        $items[] = ['date' => $r['date'], 'in_at' => $r['in_at'], 'out_at' => $r['out_at'], 'minutes' => $mins, 'site' => $r['site'], 'late' => $r['in_at'] && substr($r['in_at'], 11, 5) > late_after()];
    }
    $washes = (int) val("SELECT COUNT(*) FROM visits WHERE employee_id = ? AND date BETWEEN ? AND ? AND status = 'done'", [$user['id'], $start, $end]);
    $rating = one('SELECT AVG(rating) AS avg, COUNT(rating) AS n FROM visits WHERE employee_id = ? AND date BETWEEN ? AND ? AND rating IS NOT NULL', [$user['id'], $start, $end]);
    return [
        'month' => $month,
        'items' => $items,
        'days' => count(array_filter($items, function ($i) {
            return (bool) $i['in_at'];
        })),
        'minutes' => $total,
        'washes' => $washes,
        'rating_avg' => $rating['avg'] === null ? null : round((float) $rating['avg'], 2),
        'rating_count' => (int) $rating['n'],
    ];
}

function api_e_leave_list(array $in, string $method): array
{
    $user = require_role('employee');
    $rows = all('SELECT id, date, reason, status, admin_note, created_at FROM leaves WHERE employee_id = ? ORDER BY date DESC LIMIT 40', [$user['id']]);
    $notice = (int) setting('leave_notice_days', '7');
    return ['items' => $rows, 'notice_days' => $notice, 'earliest' => add_days(today(), $notice)];
}

function api_e_leave_create(array $in, string $method): array
{
    post_only($method);
    $user = require_role('employee');
    $date = in_date($in, 'date', 'the day off');
    $reason = in_str($in, 'reason', 'a reason', 300, false);
    $notice = (int) setting('leave_notice_days', '7');
    if ($date < add_days(today(), $notice)) {
        fail('Day-off requests need ' . $notice . ' days\' notice. The earliest date is ' . nice_date(add_days(today(), $notice)) . '.', 422, 'date');
    }
    if (!is_service_day($date)) {
        fail('That day is already off. Choose a working day.', 422, 'date');
    }
    if (val("SELECT 1 FROM leaves WHERE employee_id = ? AND date = ? AND status IN ('pending', 'approved')", [$user['id'], $date])) {
        fail('You already asked for this day.', 409, 'date');
    }
    insert('leaves', ['employee_id' => $user['id'], 'date' => $date, 'reason' => $reason ?: null, 'status' => 'pending', 'created_at' => now()]);
    notify_role('admin', 'leave', 'Day-off request: ' . $user['name'], nice_date($date) . ($reason ? '. ' . $reason : ''), 'requests');
    return ['message' => 'Request sent for ' . nice_date($date) . '. You will be notified when it is approved.'];
}

function api_e_leave_cancel(array $in, string $method): array
{
    post_only($method);
    $user = require_role('employee');
    $l = one("SELECT * FROM leaves WHERE id = ? AND employee_id = ? AND status = 'pending'", [(int) ($in['id'] ?? 0), $user['id']]);
    if (!$l) {
        fail('Only pending requests can be withdrawn.', 422);
    }
    q("UPDATE leaves SET status = 'withdrawn' WHERE id = ?", [$l['id']]);
    return ['ok' => true];
}

/** Start: before photo, mark in progress, tell the customer. */
function api_e_visit_start(array $in, string $method): array
{
    post_only($method);
    $user = require_role('employee');
    $emp = me_employee($user);
    $v = team_visit($emp, $in['visit_id'] ?? 0);
    if ($v['date'] !== today()) {
        fail('You can only start today\'s cars.', 422);
    }
    if ($v['status'] !== 'scheduled') {
        fail('This car has already been started.', 409);
    }
    if ($v['kind'] === 'daily') {
        $att = attendance_today((int) $user['id']);
        if (!$att || !$att['in_at'] || $att['out_at']) {
            fail('Clock in at your location before you start a car.', 422);
        }
    }
    $busy = one("SELECT v.id, c.plate FROM visits v JOIN cars c ON c.id = v.car_id WHERE v.employee_id = ? AND v.status = 'in_progress' AND v.date = ?", [$user['id'], today()]);
    if ($busy) {
        fail('Finish ' . $busy['plate'] . ' first. You can work on one car at a time.', 409);
    }
    $photo = in_int($in, 'photo_id', 'a before photo', 1);
    $photo = attach_file_to_car($photo, (int) $v['car_id'], (int) $user['id'], 'before');
    q("UPDATE visits SET status = 'in_progress', employee_id = ?, started_at = ?, arrived_at = COALESCE(arrived_at, ?), before_photo = ? WHERE id = ?", [$user['id'], now(), now(), $photo, $v['id']]);
    $car = car_row((int) $v['car_id']);
    notify((int) $car['customer_id'], 'started', 'Your team has started cleaning ' . $car['plate'], ($v['kind'] === 'night' ? 'Night service is under way. ' : '') . 'Started at ' . nice_time(now()) . '. You will see before and after photos when they finish.', 'today');
    return ['item' => schedule_item(one('SELECT * FROM visits WHERE id = ?', [$v['id']]))];
}

/** Finish: after photo, interior outcome, tell the customer. */
function api_e_visit_finish(array $in, string $method): array
{
    post_only($method);
    $user = require_role('employee');
    $emp = me_employee($user);
    $v = team_visit($emp, $in['visit_id'] ?? 0);
    if ($v['status'] !== 'in_progress') {
        fail('Start this car before you finish it.', 409);
    }
    $photo = in_int($in, 'photo_id', 'an after photo', 1);
    $interiorDone = null;
    $interiorNote = null;
    if ((int) $v['interior_due'] === 1) {
        $interior = in_enum($in, 'interior', 'whether the interior was cleaned', ['done', 'skipped']);
        $interiorDone = $interior === 'done' ? 1 : 0;
        if ($interior === 'skipped') {
            $interiorNote = in_str($in, 'interior_note', 'why the interior was not cleaned', 200);
        }
    } elseif (in_bool($in, 'interior_extra')) {
        $interiorDone = 1;
    }
    $photo = attach_file_to_car($photo, (int) $v['car_id'], (int) $user['id'], 'after');
    $note = in_str($in, 'note', 'a note', 300, false);
    q("UPDATE visits SET status = 'done', finished_at = ?, after_photo = ?, interior_done = ?, interior_note = ?, note = ?, employee_id = COALESCE(employee_id, ?) WHERE id = ?", [now(), $photo, $interiorDone, $interiorNote, $note ?: null, $user['id'], $v['id']]);
    $car = car_row((int) $v['car_id']);
    if ($interiorDone === 1) {
        q('UPDATE cars SET last_interior = ? WHERE id = ?', [now(), $car['id']]);
    }
    $body = 'Finished at ' . nice_time(now()) . ($interiorDone === 1 ? ', inside and out' : '') . '. Tap to see before and after, and rate the wash.';
    notify((int) $car['customer_id'], 'done', $car['plate'] . ' is clean', $body, 'today');
    if ((int) $v['interior_due'] === 1 && $interiorDone === 0) {
        notify((int) $car['customer_id'], 'interior_skipped', 'Interior not cleaned today', 'Your team visited, but the interior of ' . $car['plate'] . ' was not cleaned: ' . $interiorNote . '. It doesn’t count toward your interior cleans this month. Tap to book another day.', 'today');
    }
    if ($v['kind'] === 'night') {
        q("UPDATE night_requests SET status = 'done' WHERE visit_id = ?", [$v['id']]);
    }
    return ['item' => schedule_item(one('SELECT * FROM visits WHERE id = ?', [$v['id']]))];
}

/** The car was not there: a photo of the empty spot, and the customer is told. */
function api_e_visit_absent(array $in, string $method): array
{
    post_only($method);
    $user = require_role('employee');
    $emp = me_employee($user);
    $v = team_visit($emp, $in['visit_id'] ?? 0);
    if ($v['date'] !== today() || !in_array($v['status'], ['scheduled', 'in_progress'], true)) {
        fail('This car can no longer be marked as not present.', 409);
    }
    $photo = in_int($in, 'photo_id', 'a photo of the parking spot', 1);
    $photo = attach_file_to_car($photo, (int) $v['car_id'], (int) $user['id'], 'absent');
    $note = in_str($in, 'note', 'a note', 300, false);
    q("UPDATE visits SET status = 'absent', employee_id = ?, arrived_at = ?, absent_photo = ?, note = ? WHERE id = ?", [$user['id'], now(), $photo, $note ?: null, $v['id']]);
    $car = car_row((int) $v['car_id']);
    $next = next_service_day(add_days(today(), 1));
    notify((int) $car['customer_id'], 'absent', 'We came at ' . nice_time(now()) . ', but your car wasn\'t there', 'Your team visited ' . ($car['parking'] ?: 'the usual spot') . ' and could not find ' . $car['plate'] . '. Next visit: ' . date('l', strtotime($next)) . ' at ' . slot_label(effective_slot($car, $next)) . '.', 'today');
    return ['item' => schedule_item(one('SELECT * FROM visits WHERE id = ?', [$v['id']]))];
}

function api_e_pressure(array $in, string $method): array
{
    post_only($method);
    $user = require_role('employee');
    $emp = me_employee($user);
    $v = team_visit($emp, $in['visit_id'] ?? 0);
    $note = in_str($in, 'note', 'what you noticed', 300);
    $photo = in_int($in, 'photo_id', 'a photo', 1, null, false);
    $photo = $photo ? attach_file_to_car($photo, (int) $v['car_id'], (int) $user['id'], 'pressure') : null;
    if (!pressure_enabled()) {
        fail('Pressure wash recommendations are switched off by HEXAGON.', 409);
    }
    if (val("SELECT 1 FROM pressure_recs WHERE car_id = ? AND status = 'open'", [$v['car_id']])) {
        fail('A pressure wash is already recommended for this car. The customer marks it done in their app.', 409);
    }
    $quota = pressure_quota((int) $v['car_id']);
    if (!$quota['left']) {
        fail('This car already had ' . $quota['limit'] . ' pressure wash recommendations this month. You can recommend it again from the 1st.', 409);
    }
    insert('pressure_recs', ['car_id' => $v['car_id'], 'visit_id' => $v['id'], 'employee_id' => $user['id'], 'note' => $note, 'photo' => $photo, 'status' => 'open', 'created_at' => now()]);
    $car = car_row((int) $v['car_id']);
    notify((int) $car['customer_id'], 'pressure', 'Pressure wash recommended for ' . $car['plate'], $note . ' Mark it done in the app once the car has been pressure washed.', 'today');
    $left = pressure_quota((int) $v['car_id'])['left'];
    return ['message' => 'Sent to the customer. ' . ($left ? $left . ' more this month for this car.' : 'That was the last one for this car this month.')];
}

function api_e_profile(array $in, string $method): array
{
    $user = require_role('employee');
    $emp = me_employee($user);
    $site = $emp['site_id'] ? val('SELECT name FROM sites WHERE id = ?', [$emp['site_id']]) : null;
    $team = $emp['team_id'] ? val('SELECT name FROM teams WHERE id = ?', [$emp['team_id']]) : null;
    if (($emp['kind'] ?? 'worker') === 'supervisor') {
        $names = array_map(function ($id) {
            return val('SELECT name FROM sites WHERE id = ?', [$id]);
        }, clock_site_ids($emp));
        $site = $names ? implode(', ', array_filter($names)) : $site;
        $team = implode(', ', array_map(function ($id) {
            return (string) val('SELECT name FROM teams WHERE id = ?', [$id]);
        }, supervisor_team_ids((int) $user['id']))) ?: null;
    }
    $month = date('Y-m');
    $advances = all('SELECT amount, date, note FROM advances WHERE employee_id = ? AND month = ? ORDER BY date DESC', [$user['id'], $month]);
    $pay = payroll_line($emp + ['name' => $user['name']], $month);
    $slips = all("SELECT month, salary, bonus, advances, deductions, net, paid_at FROM payroll WHERE employee_id = ? AND status = 'paid' ORDER BY month DESC LIMIT 6", [$user['id']]);
    return [
        'user' => public_user($user),
        'code' => $emp['code'],
        'kind' => $emp['kind'] ?? 'worker',
        'title' => $emp['job_title'],
        'photo' => file_url($emp['photo']),
        'cnic' => $emp['cnic'] ? substr($emp['cnic'], 0, 5) . '-•••••••-' . substr($emp['cnic'], -1) : null,
        'dob' => $emp['dob'],
        'address' => $emp['address'],
        'emergency' => ['name' => $emp['emergency_name'], 'phone' => phone_local($emp['emergency_phone'])],
        'join_date' => $emp['join_date'],
        'team' => $team,
        'site' => $site,
        'police' => ['status' => $emp['police_status'], 'ref' => $emp['police_ref'], 'date' => $emp['police_date'], 'doc' => file_url($emp['police_doc'])],
        'advances' => $advances,
        'advances_total' => array_sum(array_map(function ($a) {
            return (int) $a['amount'];
        }, $advances)),
        'payslips' => $slips,
        'pay' => $pay,
        'business' => business_block(),
    ];
}
