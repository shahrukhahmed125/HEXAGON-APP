<?php
/** Customer app: today's clean, calendar, ratings, time changes, perfume, perks and billing. */

function own_car(array $user, $carId): array
{
    $car = car_row((int) $carId);
    if (!$car || (int) $car['customer_id'] !== (int) $user['id'] || (int) $car['active'] !== 1) {
        fail('That car is not on your account.', 404, 'car_id');
    }
    return $car;
}

function customer_row(int $id): array
{
    $c = one('SELECT u.id, u.name, u.phone, u.email, cu.* FROM users u JOIN customers cu ON cu.user_id = u.id WHERE u.id = ?', [$id]);
    if (!$c) {
        fail('Customer profile not found. Message HEXAGON support.', 404);
    }
    return $c;
}

function team_view(?int $teamId): array
{
    if (!$teamId) {
        return [];
    }
    $rows = all("SELECT u.id, u.name, e.job_title, e.police_status, e.photo, e.join_date FROM employees e JOIN users u ON u.id = e.user_id WHERE e.team_id = ? AND u.status != 'disabled' ORDER BY u.name", [$teamId]);
    return array_map(function ($r) {
        return [
            'id' => (int) $r['id'],
            'name' => $r['name'],
            'first' => explode(' ', $r['name'])[0],
            'title' => $r['job_title'],
            'verified' => $r['police_status'] === 'verified',
            'photo' => file_url($r['photo']),
            'since' => $r['join_date'],
        ];
    }, $rows);
}

function api_c_home(array $in, string $method): array
{
    $user = require_role('customer');
    $cust = customer_row((int) $user['id']);
    $today = today();
    ensure_visits($today);
    $cars = all('SELECT * FROM cars WHERE customer_id = ? AND active = 1 ORDER BY id', [$user['id']]);
    $sub = subscription_state($cust);
    $sub['price'] = monthly_price((int) $user['id']);
    $sub['plan'] = plan_name((int) $user['id']);
    $unpaid = one("SELECT * FROM invoices WHERE customer_id = ? AND status = 'unpaid' ORDER BY due_date LIMIT 1", [$user['id']]);
    $sub['unpaid'] = $unpaid ? invoice_view($unpaid) : null;
    $sub['overdue'] = overdue_info((int) $user['id']);

    $out = [
        'user' => public_user($user),
        'cars' => array_map('car_view', $cars),
        'subscription' => $sub,
        'unread' => (int) val('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND read_at IS NULL', [$user['id']]),
        'service_today' => is_service_day($today),
        'car' => null,
    ];
    if (!$cars) {
        return $out;
    }
    $car = $cars[0];
    if (!empty($in['car_id'])) {
        foreach ($cars as $c) {
            if ((int) $c['id'] === (int) $in['car_id']) {
                $car = $c;
            }
        }
    }
    $carId = (int) $car['id'];
    $visit = one("SELECT * FROM visits WHERE car_id = ? AND date = ? AND kind = 'daily'", [$carId, $today]);
    $night = one("SELECT * FROM visits WHERE car_id = ? AND date = ? AND kind = 'night'", [$carId, $today]);
    $nd = next_service_day(add_days($today, 1));
    $next = ['date' => $nd, 'slot' => effective_slot($car, $nd), 'slot_label' => slot_label(effective_slot($car, $nd)), 'interior' => interior_due_on($car, $nd)];
    $recent = all("SELECT * FROM visits WHERE car_id = ? AND date < ? ORDER BY date DESC, id DESC LIMIT 6", [$carId, $today]);
    // Open recommendations, plus ones the customer marked done in the last 3 days (so it can be undone).
    $pressure = pressure_enabled() ? all(
        "SELECT p.id, p.note, p.photo, p.status, p.done_at, p.created_at, u.name AS employee FROM pressure_recs p LEFT JOIN users u ON u.id = p.employee_id
         WHERE p.car_id = ? AND (p.status = 'open' OR (p.status = 'done' AND p.done_at >= ?)) ORDER BY p.id DESC LIMIT 2",
        [$carId, date('Y-m-d H:i:s', strtotime('-3 days'))]
    ) : [];
    $nights = all("SELECT * FROM night_requests WHERE car_id = ? AND date >= ? AND status IN ('pending', 'confirmed') ORDER BY date", [$carId, $today]);
    $rate = one("SELECT * FROM visits WHERE car_id = ? AND status = 'done' AND rating IS NULL AND date >= ? AND date < ? ORDER BY date DESC LIMIT 1", [$carId, add_days($today, -3), $today]);

    $out['car'] = car_view($car);
    $out['team'] = team_view($car['team_id'] ? (int) $car['team_id'] : null);
    $out['today'] = $visit ? visit_view($visit) : null;
    $out['night'] = $night ? visit_view($night) : null;
    $out['next'] = $next;
    $out['recent'] = array_map('visit_view', $recent);
    $out['to_rate'] = $rate ? visit_view($rate) : null;
    $out['pressure'] = array_map(function ($p) {
        return ['id' => (int) $p['id'], 'note' => $p['note'], 'photo' => file_url($p['photo']), 'created_at' => $p['created_at'], 'done' => $p['status'] === 'done', 'done_at' => $p['done_at'], 'by' => $p['employee'] ? explode(' ', $p['employee'])[0] : null];
    }, $pressure);
    $out['night_requests'] = array_map('night_view', $nights);
    $out['has_partners'] = qr_discounts_enabled() && (bool) val("SELECT 1 FROM partners WHERE active = 1 AND kind = 'pressure'");
    $out['night_enabled'] = night_enabled();
    $out['complaints'] = array_map('complaint_view', all("SELECT * FROM complaints WHERE customer_id = ? AND (status = 'open' OR resolved_at >= ?) ORDER BY id DESC LIMIT 5", [$user['id'], date('Y-m-d H:i:s', strtotime('-2 days'))]));
    return $out;
}

function night_view(array $n): array
{
    return [
        'id' => (int) $n['id'],
        'car_id' => (int) $n['car_id'],
        'date' => $n['date'],
        'window' => $n['time_window'],
        'window_label' => window_label($n['time_window']),
        'reason' => $n['reason'],
        'note' => $n['note'],
        'status' => $n['status'],
        'price' => $n['price'] === null ? null : (int) $n['price'],
        'admin_note' => $n['admin_note'],
        'created_at' => $n['created_at'],
    ];
}

function window_label(string $w): string
{
    $p = explode('-', $w);
    if (count($p) !== 2) {
        return $w;
    }
    return slot_label($p[0]) . ' to ' . slot_label($p[1]);
}

function api_c_visit(array $in, string $method): array
{
    $user = require_role('customer');
    $v = one('SELECT * FROM visits WHERE id = ?', [(int) ($in['id'] ?? 0)]);
    if (!$v) {
        fail('Visit not found.', 404);
    }
    $car = own_car($user, $v['car_id']);
    $k = one('SELECT * FROM complaints WHERE visit_id = ? ORDER BY id DESC LIMIT 1', [$v['id']]);
    return ['visit' => visit_view($v), 'car' => car_view($car, $v['date']), 'complaint' => $k ? complaint_view($k) : null, 'can_complain' => !$k && complaint_window_ok($v)];
}

/** A complaint can be about a clean (or a missed one) from the last 7 days. */
function complaint_window_ok(array $v): bool
{
    return $v['date'] <= today() && $v['date'] >= add_days(today(), -7) && in_array($v['status'], ['done', 'absent', 'missed', 'in_progress'], true);
}

/** The customer tells HEXAGON something was wrong with a clean. The cleaner and admins are told straight away. */
function api_c_complaint_create(array $in, string $method): array
{
    post_only($method);
    $user = require_role('customer');
    $v = one('SELECT * FROM visits WHERE id = ?', [(int) ($in['visit_id'] ?? 0)]);
    if (!$v) {
        fail('Choose the clean this is about.', 404);
    }
    $car = own_car($user, $v['car_id']);
    if (!complaint_window_ok($v)) {
        fail('Complaints can be made about cleans from the last 7 days.', 422);
    }
    if (val('SELECT 1 FROM complaints WHERE visit_id = ?', [$v['id']])) {
        fail('You already made a complaint about this clean. Message us on WhatsApp to add to it.', 409);
    }
    $text = in_str($in, 'text', 'what went wrong', 500);
    $id = insert('complaints', ['customer_id' => $user['id'], 'car_id' => $car['id'], 'visit_id' => $v['id'], 'employee_id' => $v['employee_id'] ?: null, 'team_id' => $v['team_id'] ?: $car['team_id'], 'text' => $text, 'status' => 'open', 'created_at' => now()]);
    $title = 'Complaint about ' . $car['plate'] . ', clean on ' . nice_date($v['date']);
    if ($v['employee_id']) {
        notify((int) $v['employee_id'], 'complaint', $title, $text, 'today');
    } elseif ($car['team_id']) {
        notify_team((int) $car['team_id'], 'complaint', $title, $text, 'today');
    }
    notify_role('admin', 'complaint', $title . ' from ' . explode(' ', $user['name'])[0], $text, 'requests');
    notify_supervisor(($v['team_id'] ?: $car['team_id']) ? (int) ($v['team_id'] ?: $car['team_id']) : null, 'complaint', $title, $text, 'today');
    return ['complaint' => complaint_view(one('SELECT * FROM complaints WHERE id = ?', [$id])), 'message' => 'Your team and HEXAGON have been told. Mark it resolved here once it’s sorted.'];
}

function api_c_complaint_resolve(array $in, string $method): array
{
    post_only($method);
    $user = require_role('customer');
    $k = one('SELECT * FROM complaints WHERE id = ? AND customer_id = ?', [(int) ($in['id'] ?? 0), $user['id']]);
    if (!$k) {
        fail('Complaint not found.', 404);
    }
    return ['complaint' => resolve_complaint($k, 'customer', (int) $user['id'])];
}

/** A month of days for one car: what happened, what's planned, ratings. */
function api_c_calendar(array $in, string $method): array
{
    $user = require_role('customer');
    $car = own_car($user, $in['car_id'] ?? 0);
    $month = preg_match('/^\d{4}-\d{2}$/', (string) ($in['month'] ?? '')) ? $in['month'] : date('Y-m');
    [$start, $end] = month_bounds($month);
    $cust = customer_row((int) $user['id']);
    $rows = all('SELECT * FROM visits WHERE car_id = ? AND date BETWEEN ? AND ? ORDER BY date, kind', [$car['id'], $start, $end]);
    $byDate = [];
    foreach ($rows as $r) {
        $byDate[$r['date']][] = visit_view($r);
    }
    $days = [];
    $today = today();
    for ($d = $start; $d <= $end; $d = add_days($d, 1)) {
        $entry = ['date' => $d, 'visits' => $byDate[$d] ?? [], 'service' => is_service_day($d)];
        if (!$entry['visits'] && $d >= $today && is_service_day($d) && $cust['sub_end'] && $d <= $cust['sub_end']) {
            $entry['planned'] = ['slot' => effective_slot($car, $d), 'slot_label' => slot_label(effective_slot($car, $d)), 'interior' => interior_due_on($car, $d)];
        }
        $days[] = $entry;
    }
    $stats = one("SELECT COUNT(*) AS done, AVG(rating) AS avg FROM visits WHERE car_id = ? AND date BETWEEN ? AND ? AND status = 'done'", [$car['id'], $start, $end]);
    return [
        'month' => $month,
        'days' => $days,
        'sub_end' => $cust['sub_end'],
        'stats' => ['done' => (int) $stats['done'], 'avg' => $stats['avg'] === null ? null : round((float) $stats['avg'], 1)],
    ];
}

function api_c_rate(array $in, string $method): array
{
    post_only($method);
    $user = require_role('customer');
    $v = one('SELECT * FROM visits WHERE id = ?', [(int) ($in['visit_id'] ?? 0)]);
    if (!$v) {
        fail('Visit not found.', 404);
    }
    own_car($user, $v['car_id']);
    if ($v['status'] !== 'done') {
        fail('You can rate a wash once it is finished.', 422);
    }
    if (days_between($v['date'], today()) > 7) {
        fail('Ratings close 7 days after the wash.', 422);
    }
    $rating = in_int($in, 'rating', 'a rating', 1, 5);
    $note = in_str($in, 'note', 'your comment', 400, false);
    q('UPDATE visits SET rating = ?, rating_note = ?, rated_at = ? WHERE id = ?', [$rating, $note ?: null, now(), $v['id']]);
    if ($rating <= 2) {
        $car = car_row((int) $v['car_id']);
        notify_role('admin', 'low_rating', $rating . '-star rating for ' . $car['plate'], ($note ?: 'No comment.') . ' (' . $user['name'] . ')', 'board/' . $v['date']);
        notify_supervisor($v['team_id'] ? (int) $v['team_id'] : ($car['team_id'] ? (int) $car['team_id'] : null), 'low_rating', $rating . '-star rating for ' . $car['plate'], $note ?: 'No comment.', 'today');
    }
    return ['visit' => visit_view(one('SELECT * FROM visits WHERE id = ?', [$v['id']]))];
}

/** Free and full times for one car on one date, plus the next 14 service days to choose from. */
function api_c_slots(array $in, string $method): array
{
    $user = require_role('customer');
    $car = own_car($user, $in['car_id'] ?? 0);
    $cust = customer_row((int) $user['id']);
    $dates = [];
    $d = today();
    for ($i = 0; $i < 21 && count($dates) < 14; $i++) {
        if (is_service_day($d) && (!$cust['sub_end'] || $d <= $cust['sub_end'])) {
            $dates[] = $d;
        }
        $d = add_days($d, 1);
    }
    $date = valid_date($in['date'] ?? '') ? $in['date'] : null;
    if (!$date) {
        // Open on the first day that can still change (today's clean may already be done).
        foreach ($dates as $dd) {
            $st = val("SELECT status FROM visits WHERE car_id = ? AND date = ? AND kind = 'daily'", [$car['id'], $dd]);
            if (!$st || $st === 'scheduled') {
                $date = $dd;
                break;
            }
        }
        $date = $date ?: ($dates[0] ?? today());
    }
    $visit = one("SELECT status FROM visits WHERE car_id = ? AND date = ? AND kind = 'daily'", [$car['id'], $date]);
    return [
        'dates' => $dates,
        'date' => $date,
        'slots' => slot_availability($car, $date),
        'regular' => $car['slot'],
        'regular_label' => slot_label($car['slot']),
        'locked' => $visit && $visit['status'] !== 'scheduled',
    ];
}

function api_c_slot_change(array $in, string $method): array
{
    post_only($method);
    $user = require_role('customer');
    $car = own_car($user, $in['car_id'] ?? 0);
    $date = in_date($in, 'date', 'a date');
    $slot = (string) ($in['slot'] ?? '');
    $scope = in_enum($in, 'scope', 'whether this is for one day or every day', ['day', 'always']);
    if (!in_array($slot, slot_list(), true)) {
        fail('Choose one of the listed times.', 422, 'slot');
    }
    if ($date < today() || !is_service_day($date)) {
        fail('Choose a working day from today onwards.', 422, 'date');
    }
    $visit = one("SELECT status FROM visits WHERE car_id = ? AND date = ? AND kind = 'daily'", [$car['id'], $date]);
    if ($visit && $visit['status'] !== 'scheduled') {
        fail('Your team has already been to this car today. Choose another day.', 422, 'date');
    }
    $avail = slot_availability($car, $date);
    foreach ($avail as $a) {
        if ($a['slot'] === $slot && ($a['full'] || $a['past']) && !$a['current']) {
            fail('That time was just taken. Pick another free time.', 409, 'slot');
        }
    }
    $old = effective_slot($car, $date);
    tx(function () use ($car, $date, $slot, $scope, $old) {
        if ($scope === 'always') {
            q('UPDATE cars SET slot = ? WHERE id = ?', [$slot, $car['id']]);
            q('DELETE FROM slot_overrides WHERE car_id = ? AND date >= ?', [$car['id'], $date]);
        } else {
            q('INSERT INTO slot_overrides (car_id, date, slot, created_at) VALUES (?, ?, ?, ?) ON CONFLICT(car_id, date) DO UPDATE SET slot = excluded.slot', [$car['id'], $date, $slot, now()]);
        }
        insert('slot_changes', ['car_id' => $car['id'], 'scope' => $scope, 'date' => $date, 'old_slot' => $old, 'new_slot' => $slot, 'created_at' => now()]);
    });
    sync_car_visits((int) $car['id']);
    if ($date <= add_days(today(), 1)) {
        $when = $date === today() ? 'today' : 'tomorrow';
        notify_team($car['team_id'] ? (int) $car['team_id'] : null, 'schedule', $car['plate'] . ' moved to ' . slot_label($slot) . ' ' . $when, 'Was ' . slot_label($old) . '. Your list is updated.', 'today');
    }
    $label = slot_label($slot);
    $msg = $scope === 'always' ? 'Your daily time is now ' . $label . '.' : 'On ' . nice_date($date) . ' your team comes at ' . $label . '.';
    notify((int) $user['id'], 'schedule', 'Time changed to ' . $label, $msg, 'today');
    return ['message' => $msg, 'car' => car_view(car_row((int) $car['id']))];
}

/**
 * Days an interior clean can be booked on: working days in the next four weeks that fall in a paid
 * (or already invoiced) month. Today counts while the car's clean is at least 30 minutes away.
 */
function interior_dates(array $car, array $cust): array
{
    $until = $cust['sub_end'] ?: null;
    $billed = val("SELECT MAX(period_end) FROM invoices WHERE customer_id = ? AND status != 'void' AND period_end IS NOT NULL", [$cust['user_id']]);
    if ($billed && (!$until || $billed > $until)) {
        $until = $billed;
    }
    $out = [];
    $d = today();
    for ($i = 0; $i < 28; $i++, $d = add_days($d, 1)) {
        if (!$until || $d > $until || !is_service_day($d)) {
            continue;
        }
        if ($d === today()) {
            $st = val("SELECT status FROM visits WHERE car_id = ? AND date = ? AND kind = 'daily'", [$car['id'], $d]);
            if (($st && $st !== 'scheduled') || effective_slot($car, $d) < date('H:i', time() + 30 * 60)) {
                continue;
            }
        }
        $out[] = $d;
    }
    return $out;
}

/** What the booking sheet needs: each bookable day with its billing month and how many are left in it. */
function api_c_interior_options(array $in, string $method): array
{
    $user = require_role('customer');
    $car = own_car($user, $in['car_id'] ?? 0);
    $cust = customer_row((int) $user['id']);
    $quota = interior_quota();
    $left = [];
    $dates = [];
    foreach (interior_dates($car, $cust) as $d) {
        [$s, $e] = cycle_bounds((int) $user['id'], $d);
        if (!isset($left[$s])) {
            $left[$s] = max(0, $quota - interior_used((int) $car['id'], $s, $e));
        }
        $dates[] = ['date' => $d, 'booked' => interior_requested((int) $car['id'], $d), 'start' => $s, 'end' => $e, 'left' => $left[$s]];
    }
    return [
        'quota' => $quota,
        'dates' => $dates,
        'bookings' => interior_bookings((int) $car['id']),
        'now' => interior_quota_state($car, today()),
        'suspended' => subscription_state($cust)['status'] === 'suspended',
    ];
}

/** The customer books an interior clean for one car on a day they choose. */
function api_c_interior_request(array $in, string $method): array
{
    post_only($method);
    $user = require_role('customer');
    $car = own_car($user, $in['car_id'] ?? 0);
    $cust = customer_row((int) $user['id']);
    $date = in_date($in, 'date', 'a date');
    if (subscription_state($cust)['status'] === 'suspended') {
        fail('Your service is paused until the overdue invoice is paid, so interior cleans can’t be booked yet.', 422, 'date');
    }
    if (!in_array($date, interior_dates($car, $cust), true)) {
        fail($date === today() ? 'It’s too late to add an interior clean today. Choose another day.' : 'Choose one of the listed days: a working day in the next four weeks of your paid plan.', 422, 'date');
    }
    if (interior_requested((int) $car['id'], $date)) {
        fail('An interior clean is already booked for that day.', 409, 'date');
    }
    $q = interior_quota_state($car, $date);
    if ($q['left'] <= 0) {
        fail('You have booked all ' . $q['quota'] . ' interior cleans for ' . nice_date($q['start']) . ' to ' . nice_date($q['end']) . '. Your count starts again on ' . nice_date($q['resets']) . '.', 422, 'date');
    }
    q('INSERT OR IGNORE INTO interior_requests (car_id, date, created_at) VALUES (?, ?, ?)', [$car['id'], $date, now()]);
    sync_car_visits((int) $car['id']);
    if ($date <= add_days(today(), 1)) {
        notify_team($car['team_id'] ? (int) $car['team_id'] : null, 'interior', 'Interior booked: ' . $car['plate'], ($date === today() ? 'Today' : 'Tomorrow') . ' at ' . slot_label(effective_slot($car, $date)) . '. Keys will be needed.', 'today');
    }
    $left = $q['left'] - 1;
    return [
        'message' => 'Interior clean booked for ' . nice_date($date) . ' at ' . slot_label(effective_slot($car, $date)) . '. Please keep your keys available. ' . ($left ? $left . ' of ' . $q['quota'] . ' left' : 'That was the last one') . ' until ' . nice_date($q['resets']) . '.',
        'car' => car_view(car_row((int) $car['id'])),
    ];
}

/** The customer cancels a booked interior clean that hasn't started; it goes back into their allowance. */
function api_c_interior_cancel(array $in, string $method): array
{
    post_only($method);
    $user = require_role('customer');
    $car = own_car($user, $in['car_id'] ?? 0);
    $date = in_date($in, 'date', 'a date');
    if (!interior_requested((int) $car['id'], $date) || $date < today()) {
        fail('There is no interior clean booked for that day.', 404, 'date');
    }
    $st = val("SELECT status FROM visits WHERE car_id = ? AND date = ? AND kind = 'daily'", [$car['id'], $date]);
    if ($st && $st !== 'scheduled') {
        fail('Your team has already been to the car that day, so it can’t be cancelled.', 422, 'date');
    }
    q('DELETE FROM interior_requests WHERE car_id = ? AND date = ?', [$car['id'], $date]);
    sync_car_visits((int) $car['id']);
    if ($date <= add_days(today(), 1)) {
        notify_team($car['team_id'] ? (int) $car['team_id'] : null, 'interior', 'Interior cancelled: ' . $car['plate'], ($date === today() ? 'Today' : 'Tomorrow') . ': outside clean only.', 'today');
    }
    $q = interior_quota_state(car_row((int) $car['id']), $date);
    return [
        'message' => 'Cancelled. ' . $q['left'] . ' of ' . $q['quota'] . ' left until ' . nice_date($q['resets']) . '.',
        'car' => car_view(car_row((int) $car['id'])),
    ];
}

/** Full profile of a team member who cleans one of this customer's cars, for peace of mind. */
function api_c_team_member(array $in, string $method): array
{
    $user = require_role('customer');
    $id = (int) ($in['id'] ?? 0);
    $e = one(
        "SELECT u.id, u.name, e.* FROM employees e JOIN users u ON u.id = e.user_id AND u.status != 'disabled'
         WHERE e.user_id = ? AND e.team_id IN (SELECT team_id FROM cars WHERE customer_id = ? AND active = 1)",
        [$id, $user['id']]
    );
    if (!$e) {
        fail('This person is not on your team.', 404);
    }
    $r = one('SELECT AVG(rating) AS avg, COUNT(rating) AS n FROM visits WHERE employee_id = ? AND rating IS NOT NULL AND date >= ?', [$id, add_days(today(), -90)]);
    return [
        'name' => $e['name'],
        'code' => $e['code'],
        'title' => $e['job_title'],
        'photo' => file_url($e['photo']),
        'joined' => $e['join_date'],
        'team' => $e['team_id'] ? val('SELECT name FROM teams WHERE id = ?', [$e['team_id']]) : null,
        'area' => $e['site_id'] ? val('SELECT name FROM sites WHERE id = ?', [$e['site_id']]) : null,
        'cnic' => $e['cnic'] ? substr($e['cnic'], 0, 5) . '-•••••••-' . substr($e['cnic'], -1) : null,
        'police' => [
            'status' => $e['police_status'],
            'ref' => $e['police_ref'],
            'date' => $e['police_date'],
            'doc' => file_url($e['police_doc']),
        ],
        'washes' => (int) val("SELECT COUNT(*) FROM visits WHERE employee_id = ? AND status = 'done'", [$id]),
        'rating' => $r['avg'] === null ? null : round((float) $r['avg'], 1),
        'ratings' => (int) $r['n'],
    ];
}

function api_c_perfumes(array $in, string $method): array
{
    require_role('customer');
    return ['items' => all('SELECT id, name, note, hue FROM perfumes WHERE active = 1 ORDER BY sort, name')];
}

function api_c_car_update(array $in, string $method): array
{
    post_only($method);
    $user = require_role('customer');
    $car = own_car($user, $in['car_id'] ?? 0);
    $changes = [];
    if (array_key_exists('perfume_id', $in)) {
        $pid = $in['perfume_id'] ? (int) $in['perfume_id'] : null;
        if ($pid && !val('SELECT 1 FROM perfumes WHERE id = ? AND active = 1', [$pid])) {
            fail('Choose one of the listed perfumes.', 422, 'perfume_id');
        }
        $changes['perfume_id'] = $pid;
    }
    if (array_key_exists('instructions', $in)) {
        $changes['instructions'] = in_str($in, 'instructions', 'your instructions', 400, false) ?: null;
    }
    if ($changes) {
        update_row('cars', $changes, 'id = ?', [$car['id']]);
    }
    if (isset($changes['instructions']) && $changes['instructions'] !== $car['instructions']) {
        notify_team($car['team_id'] ? (int) $car['team_id'] : null, 'instructions', 'New instructions for ' . $car['plate'], (string) ($changes['instructions'] ?: 'Instructions removed.'), 'today');
    }
    return ['car' => car_view(car_row((int) $car['id']))];
}

function api_c_partners(array $in, string $method): array
{
    require_role('customer');
    $rows = all('SELECT id, kind, name, area, offer, details, phone, map_url FROM partners WHERE active = 1 ORDER BY sort, name');
    foreach ($rows as &$r) {
        $r['phone_local'] = $r['phone'] ? phone_local($r['phone']) : '';
    }
    unset($r);
    return ['items' => $rows, 'enabled' => qr_discounts_enabled()];
}

/**
 * The member pass a customer shows at a partner after scanning HEXAGON's QR code there.
 * It can be used on every visit; each opening is counted for the partner report.
 */
function api_c_pass(array $in, string $method): array
{
    $user = require_role('customer');
    if (!qr_discounts_enabled()) {
        fail('Partner discounts are coming soon.', 409);
    }
    $p = one('SELECT id, kind, name, area, offer, details, phone, map_url FROM partners WHERE id = ? AND active = 1', [(int) ($in['id'] ?? 0)]);
    if (!$p) {
        fail('This partner offer is no longer available.', 404);
    }
    $cust = customer_row((int) $user['id']);
    $sub = subscription_state($cust);
    $valid = in_array($sub['status'], ['active', 'ending'], true);
    if ($valid && !val('SELECT 1 FROM perk_uses WHERE partner_id = ? AND customer_id = ? AND created_at >= ?', [$p['id'], $user['id'], date('Y-m-d H:i:s', strtotime('-30 minutes'))])) {
        insert('perk_uses', ['partner_id' => $p['id'], 'customer_id' => $user['id'], 'created_at' => now()]);
    }
    $plates = array_column(all('SELECT plate FROM cars WHERE customer_id = ? AND active = 1 ORDER BY id', [$user['id']]), 'plate');
    return [
        'partner' => $p,
        'member' => ['name' => $user['name'], 'plates' => $plates, 'valid' => $valid, 'sub_end' => $cust['sub_end'], 'since' => substr((string) $cust['sub_start'], 0, 10)],
        'uses' => (int) val('SELECT COUNT(*) FROM perk_uses WHERE partner_id = ? AND customer_id = ?', [$p['id'], $user['id']]),
    ];
}

/** The customer marks a recommended pressure wash as done, or undoes it. */
function api_c_pressure_done(array $in, string $method): array
{
    post_only($method);
    $user = require_role('customer');
    $p = one('SELECT * FROM pressure_recs WHERE id = ?', [(int) ($in['id'] ?? 0)]);
    if (!$p || !in_array($p['status'], ['open', 'done'], true)) {
        fail('This recommendation is no longer open.', 404);
    }
    $car = own_car($user, $p['car_id']);
    $done = in_bool($in, 'done');
    q('UPDATE pressure_recs SET status = ?, done_at = ? WHERE id = ?', [$done ? 'done' : 'open', $done ? now() : null, $p['id']]);
    if ($done && $car['team_id']) {
        notify_team((int) $car['team_id'], 'pressure', 'Pressure wash done: ' . $car['plate'], explode(' ', $user['name'])[0] . ' marked the recommended pressure wash as done.', 'today');
    }
    return ['done' => $done, 'done_at' => $done ? now() : null];
}

function api_c_billing(array $in, string $method): array
{
    $user = require_role('customer');
    $cust = customer_row((int) $user['id']);
    if (!$cust['referral_code']) {
        $base = strtoupper(preg_replace('/[^A-Za-z]/', '', explode(' ', $cust['name'])[0])) ?: 'HEX';
        $code = substr($base, 0, 6) . random_int(10, 99);
        q('UPDATE customers SET referral_code = ? WHERE user_id = ?', [$code, $user['id']]);
        $cust['referral_code'] = $code;
    }
    $sub = subscription_state($cust);
    $sub['price'] = monthly_price((int) $user['id']);
    $sub['plan'] = plan_name((int) $user['id']);
    $sub['cars'] = active_car_count((int) $user['id']);
    $sub['auto_renew'] = (int) ($cust['auto_renew'] ?? 1) === 1;
    $invoices = all("SELECT * FROM invoices WHERE customer_id = ? AND status != 'void' ORDER BY issue_date DESC, id DESC LIMIT 36", [$user['id']]);
    return [
        'subscription' => $sub,
        'invoices' => array_map('invoice_view', $invoices),
        'business' => business_block(),
        'methods' => payment_methods(),
        'referral_code' => $cust['referral_code'],
        'referrals' => (int) val('SELECT COUNT(*) FROM customers WHERE referred_by = ?', [$user['id']]),
    ];
}

function api_c_invoice(array $in, string $method): array
{
    $user = require_role('customer');
    $inv = one('SELECT * FROM invoices WHERE id = ? AND customer_id = ?', [(int) ($in['id'] ?? 0), $user['id']]);
    if (!$inv || $inv['status'] === 'void') {
        fail('Invoice not found.', 404);
    }
    return ['invoice' => invoice_view($inv), 'business' => business_block(), 'methods' => payment_methods()];
}

function night_windows(): array
{
    return array_values(array_filter(array_map('trim', explode(',', (string) setting('night_windows', ''))), function ($w) {
        return preg_match('/^\d{2}:\d{2}-\d{2}:\d{2}$/', $w) === 1;
    }));
}

function api_c_night_options(array $in, string $method): array
{
    require_role('customer');
    if (!night_enabled()) {
        fail('Night service is coming soon.', 409);
    }
    $windows = [];
    foreach (night_windows() as $w) {
        $windows[] = ['value' => $w, 'label' => window_label($w), 'past_today' => explode('-', $w)[0] <= date('H:i', time() + 60 * 60)];
    }
    return ['windows' => $windows, 'note' => setting('night_note', ''), 'dates' => [today(), add_days(today(), 1), add_days(today(), 2)]];
}

function api_c_night_create(array $in, string $method): array
{
    post_only($method);
    $user = require_role('customer');
    if (!night_enabled()) {
        fail('Night service is coming soon.', 409);
    }
    $car = own_car($user, $in['car_id'] ?? 0);
    $date = in_date($in, 'date', 'a date');
    $window = (string) ($in['window'] ?? '');
    $reason = in_enum($in, 'reason', 'a reason', ['unsatisfied', 'event']);
    $note = in_str($in, 'note', 'a note', 400, false);
    if (!in_array($window, night_windows(), true)) {
        fail('Choose one of the listed time windows.', 422, 'window');
    }
    if ($date < today() || $date > add_days(today(), 2)) {
        fail('Night service can be booked for today or the next 2 days.', 422, 'date');
    }
    if ($date === today() && explode('-', $window)[0] <= date('H:i', time() + 60 * 60)) {
        fail('That window starts too soon. Choose a later one.', 422, 'window');
    }
    if (val("SELECT 1 FROM night_requests WHERE car_id = ? AND date = ? AND status IN ('pending', 'confirmed')", [$car['id'], $date])) {
        fail('You already have a night request for this car on that date.', 409, 'date');
    }
    $id = insert('night_requests', [
        'car_id' => $car['id'],
        'customer_id' => $user['id'],
        'date' => $date,
        'time_window' => $window,
        'reason' => $reason,
        'note' => $note ?: null,
        'status' => 'pending',
        'created_at' => now(),
    ]);
    $why = $reason === 'unsatisfied' ? 'Not happy with the clean' : 'Event, needs a fresh clean';
    notify_role('admin', 'night_request', 'Night service request: ' . $car['plate'], $why . '. ' . nice_date($date) . ', ' . window_label($window) . '. ' . $user['name'] . '.', 'requests');
    return ['request' => night_view(one('SELECT * FROM night_requests WHERE id = ?', [$id])), 'message' => 'Request sent. We will confirm on WhatsApp and in the app shortly.'];
}

function api_c_night_cancel(array $in, string $method): array
{
    post_only($method);
    $user = require_role('customer');
    $n = one('SELECT * FROM night_requests WHERE id = ? AND customer_id = ?', [(int) ($in['id'] ?? 0), $user['id']]);
    if (!$n || !in_array($n['status'], ['pending', 'confirmed'], true)) {
        fail('This request can no longer be cancelled.', 422);
    }
    q("UPDATE night_requests SET status = 'cancelled' WHERE id = ?", [$n['id']]);
    if ($n['visit_id']) {
        q("DELETE FROM visits WHERE id = ? AND status = 'scheduled'", [$n['visit_id']]);
    }
    notify_role('admin', 'night_request', 'Night request cancelled', $user['name'] . ' cancelled the ' . nice_date($n['date']) . ' night service.', 'requests');
    return ['ok' => true];
}

function api_c_profile(array $in, string $method): array
{
    $user = require_role('customer');
    $cust = customer_row((int) $user['id']);
    return [
        'user' => public_user($user),
        'address' => $cust['address'],
        'area' => $cust['area'],
        'member_since' => $cust['sub_start'],
        'business' => business_block(),
    ];
}
