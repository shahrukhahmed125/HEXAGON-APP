<?php
/**
 * Business rules: schedules, time slots, visits, interior days, notifications and payroll maths.
 * Times are Karachi local time, stored as 'Y-m-d H:i:s' text.
 */

/* ---------- Notifications ---------- */

function notify(int $userId, string $type, string $title, string $body = '', string $link = ''): void
{
    insert('notifications', [
        'user_id' => $userId,
        'type' => $type,
        'title' => mb_substr($title, 0, 160),
        'body' => mb_substr($body, 0, 600),
        'link' => $link,
        'created_at' => now(),
    ]);
    try {
        push_to_user($userId);
    } catch (Throwable $e) {
        // A failed phone ping must never break the action that caused it.
    }
}

function notify_role(string $role, string $type, string $title, string $body = '', string $link = ''): void
{
    foreach (all("SELECT id FROM users WHERE role = ? AND status != 'disabled'", [$role]) as $u) {
        notify((int) $u['id'], $type, $title, $body, $link);
    }
}

function notify_team(?int $teamId, string $type, string $title, string $body = '', string $link = ''): void
{
    if (!$teamId) {
        return;
    }
    $rows = all("SELECT e.user_id FROM employees e JOIN users u ON u.id = e.user_id WHERE e.team_id = ? AND u.status != 'disabled'", [$teamId]);
    foreach ($rows as $r) {
        notify((int) $r['user_id'], $type, $title, $body, $link);
    }
}

/* ---------- Calendar and slots ---------- */

function service_days(): array
{
    return array_map('intval', array_filter(explode(',', (string) setting('service_days', '1,2,3,4,5,6')), 'strlen'));
}

function holidays(): array
{
    $out = [];
    foreach (preg_split('/[\s,]+/', (string) setting('holidays', '')) as $d) {
        if (valid_date($d)) {
            $out[] = $d;
        }
    }
    return $out;
}

function is_service_day(string $date): bool
{
    return in_array(weekday($date), service_days(), true) && !in_array($date, holidays(), true);
}

function next_service_day(string $from): string
{
    $d = $from;
    for ($i = 0; $i < 14; $i++) {
        if (is_service_day($d)) {
            return $d;
        }
        $d = add_days($d, 1);
    }
    return $from;
}

/*
 * Working hours are 5:00 am to 2:00 pm. Each hour has six slots of 10 minutes,
 * and a team cleans one car in a slot, so 40 cars need 40 slots (54 a day).
 */
const SLOT_START = '05:00';
const SLOT_END = '14:00';
const SLOT_MINUTES = 10;
const SLOT_CAPACITY = 1;

function slot_list(): array
{
    $start = strtotime('2000-01-01 ' . SLOT_START);
    $end = strtotime('2000-01-01 ' . SLOT_END);
    $out = [];
    for ($t = $start; $t < $end; $t += SLOT_MINUTES * 60) {
        $out[] = date('H:i', $t);
    }
    return $out;
}

/** How many of a team's cars have each regular daily time (ignores one-day changes). */
function base_slot_load(?int $teamId, int $exceptCar = 0): array
{
    $load = array_fill_keys(slot_list(), 0);
    if (!$teamId) {
        return $load;
    }
    foreach (all('SELECT slot, COUNT(*) AS n FROM cars WHERE team_id = ? AND active = 1 AND id != ? GROUP BY slot', [$teamId, $exceptCar]) as $r) {
        if (isset($load[$r['slot']])) {
            $load[$r['slot']] = (int) $r['n'];
        }
    }
    return $load;
}

/** Refuses a daily time another car of the team already has: one car per slot. */
function check_slot_room(?int $teamId, string $slot, int $exceptCar = 0): void
{
    if (!$teamId) {
        return;
    }
    $used = base_slot_load($teamId, $exceptCar)[$slot] ?? 0;
    if ($used >= SLOT_CAPACITY) {
        $team = val('SELECT name FROM teams WHERE id = ?', [$teamId]) ?: 'This team';
        $who = val('SELECT plate FROM cars WHERE team_id = ? AND active = 1 AND slot = ? AND id != ? LIMIT 1', [$teamId, $slot, $exceptCar]);
        fail(slot_label($slot) . ' is taken for ' . $team . ($who ? ' by ' . $who : '') . '. One car fits in each 10-minute slot, so choose a free time.', 422, 'slot');
    }
}

function slot_label(string $slot): string
{
    return strtolower(date('g:i a', strtotime('2000-01-01 ' . $slot)));
}

function effective_slot(array $car, string $date): string
{
    $o = val('SELECT slot FROM slot_overrides WHERE car_id = ? AND date = ?', [$car['id'], $date]);
    return $o ?: $car['slot'];
}

/*
 * Interior cleaning: there is no weekly interior day any more. The customer books each
 * interior clean in the app, up to interior_quota() for each car in every billing month.
 * Bookings live in interior_requests; the car's daily visit on that day carries interior_due.
 */

function interior_quota(): int
{
    return max(1, (int) setting('interior_quota', '4'));
}

function interior_requested(int $carId, string $date): bool
{
    return (bool) val('SELECT 1 FROM interior_requests WHERE car_id = ? AND date = ?', [$carId, $date]);
}

function interior_due_on(array $car, string $date): bool
{
    return interior_requested((int) $car['id'], $date);
}

/** Bookings still to come: from today on, not yet visited (a booking for a finished visit is history). */
const INTERIOR_OPEN_SQL = "NOT EXISTS (SELECT 1 FROM visits v WHERE v.car_id = r.car_id AND v.date = r.date AND v.kind = 'daily' AND v.status IN ('done', 'absent', 'missed'))";

function next_interior_day(array $car, string $from): ?string
{
    $d = val('SELECT r.date FROM interior_requests r WHERE r.car_id = ? AND r.date >= ? AND ' . INTERIOR_OPEN_SQL . ' ORDER BY r.date LIMIT 1', [$car['id'], $from]);
    return $d ?: null;
}

/** The car's booked interior cleans from today on, with whether each can still be cancelled. */
function interior_bookings(int $carId): array
{
    $out = [];
    foreach (all('SELECT r.date FROM interior_requests r WHERE r.car_id = ? AND r.date >= ? AND ' . INTERIOR_OPEN_SQL . ' ORDER BY r.date LIMIT 12', [$carId, today()]) as $r) {
        $st = val("SELECT status FROM visits WHERE car_id = ? AND date = ? AND kind = 'daily'", [$carId, $r['date']]);
        $out[] = ['date' => $r['date'], 'cancellable' => !$st || $st === 'scheduled'];
    }
    return $out;
}

/**
 * The customer's billing month that contains $date, as [first day, last day].
 * Taken from the invoice for that period when there is one, otherwise worked out
 * from the paid-until date (each month runs to the day before the next one starts).
 */
function cycle_bounds(int $customerId, string $date): array
{
    static $cache = [];
    $key = $customerId . '|' . $date;
    if (isset($cache[$key])) {
        return $cache[$key];
    }
    $inv = one("SELECT period_start, period_end FROM invoices WHERE customer_id = ? AND status != 'void' AND period_start IS NOT NULL AND period_end IS NOT NULL AND period_start <= ? AND period_end >= ? ORDER BY id DESC LIMIT 1", [$customerId, $date, $date]);
    if ($inv) {
        return $cache[$key] = [$inv['period_start'], $inv['period_end']];
    }
    $c = one('SELECT sub_start, sub_end FROM customers WHERE user_id = ?', [$customerId]);
    $end = $c && valid_date((string) $c['sub_end']) ? $c['sub_end'] : null;
    $first = $c && valid_date(substr((string) $c['sub_start'], 0, 10)) ? substr((string) $c['sub_start'], 0, 10) : null;
    if (!$end) {
        return $cache[$key] = month_bounds(substr($date, 0, 7));
    }
    if ($date > $end) {
        // Months after the paid one: each starts the day after the last one ends.
        $s = add_days($end, 1);
        for ($i = 0; $i < 60; $i++) {
            $e = month_period_end($s);
            if ($date <= $e) {
                break;
            }
            $s = add_days($e, 1);
        }
        return $cache[$key] = [$s, $e];
    }
    // The paid month ends on sub_end; step back a month at a time.
    $e = $end;
    for ($i = 0; $i < 60; $i++) {
        $s = month_before(add_days($e, 1));
        if ($first && $s < $first && $date >= $first) {
            $s = $first;
        }
        if ($date >= $s) {
            break;
        }
        $e = add_days($s, -1);
    }
    return $cache[$key] = [$s, $e];
}

/** The same day one month earlier (31 Mar -> 28 Feb). */
function month_before(string $date): string
{
    $d = new DateTime($date);
    $day = (int) $d->format('j');
    $d->modify('first day of last month');
    $d->setDate((int) $d->format('Y'), (int) $d->format('n'), min($day, (int) $d->format('t')));
    return $d->format('Y-m-d');
}

/**
 * Interior cleans that count against the car's allowance in a period: the ones done, and the
 * bookings still to come. A booking that wasn't done (no keys, car not there, a missed visit) is given back.
 */
function interior_used(int $carId, string $start, string $end): int
{
    return (int) val(
        "SELECT COUNT(*) FROM interior_requests r WHERE r.car_id = ? AND r.date BETWEEN ? AND ?
         AND (EXISTS (SELECT 1 FROM visits v WHERE v.car_id = r.car_id AND v.date = r.date AND v.interior_done = 1)
              OR (r.date >= ? AND " . INTERIOR_OPEN_SQL . '))',
        [$carId, $start, $end, today()]
    );
}

/** The allowance for the billing month that contains $date: how many are used and left, and when it resets. */
function interior_quota_state(array $car, string $date): array
{
    [$s, $e] = cycle_bounds((int) $car['customer_id'], $date);
    $quota = interior_quota();
    $used = interior_used((int) $car['id'], $s, $e);
    return ['quota' => $quota, 'used' => $used, 'left' => max(0, $quota - $used), 'start' => $s, 'end' => $e, 'resets' => add_days($e, 1)];
}

/** Interior details used on the cleaner's card and the customer's home screen. */
function interior_state(array $car, string $date): array
{
    $last = $car['last_interior'] ? substr($car['last_interior'], 0, 10) : null;
    $since = $last ? days_between($last, $date) : null;
    $limit = (int) setting('interior_overdue_days', '8');
    return [
        'due_today' => is_service_day($date) && interior_due_on($car, $date),
        'requested' => interior_requested((int) $car['id'], $date),
        'last' => $last,
        'days_since' => $since,
        'overdue' => $since === null ? false : $since >= $limit,
        'next' => next_interior_day($car, $date),
        'booked' => interior_bookings((int) $car['id']),
        'quota' => interior_quota_state($car, $date),
    ];
}

/** Optional area filter for admin lists: the site id from ?area=, or null for all areas. */
function area_id(array $in): ?int
{
    $id = isset($in['area']) ? (int) $in['area'] : 0;
    return $id > 0 ? $id : null;
}

/** The car's own photo, or the newest after-clean photo if none was uploaded. */
function car_photo_id(array $c): ?int
{
    if (!empty($c['photo'])) {
        return (int) $c['photo'];
    }
    $p = val("SELECT after_photo FROM visits WHERE car_id = ? AND after_photo IS NOT NULL ORDER BY date DESC, id DESC LIMIT 1", [$c['id']]);
    return $p ? (int) $p : null;
}

/* ---------- Subscriptions ---------- */

function plan_prices(): array
{
    $p = json_decode((string) setting('plan_prices', '{}'), true);
    return is_array($p) ? $p : ['1' => 4000, '2' => 7000, '3' => 10000];
}

function active_car_count(int $customerId): int
{
    return (int) val('SELECT COUNT(*) FROM cars WHERE customer_id = ? AND active = 1', [$customerId]);
}

function monthly_price(int $customerId): int
{
    $fee = val('SELECT monthly_fee FROM customers WHERE user_id = ?', [$customerId]);
    if ($fee !== null && $fee !== '' && (int) $fee > 0) {
        return (int) $fee;
    }
    $n = max(1, active_car_count($customerId));
    $prices = plan_prices();
    if (isset($prices[(string) $n])) {
        return (int) $prices[(string) $n];
    }
    $top = (int) ($prices['3'] ?? 10000);
    return $top + ($n - 3) * (int) setting('extra_car_price', '3300');
}

function plan_name(int $customerId): string
{
    $n = max(1, active_car_count($customerId));
    return 'Premium Subscription, ' . ($n === 1 ? '1 car' : $n . ' cars');
}

function subscription_state(array $customer): array
{
    $end = $customer['sub_end'] ?? null;
    $today = today();
    if (!$end) {
        return ['status' => 'none', 'sub_start' => $customer['sub_start'] ?? null, 'sub_end' => null, 'days_left' => null];
    }
    $left = days_between($today, $end);
    $status = $left < 0 ? 'expired' : ($left <= (int) setting('reminder_days', '2') ? 'ending' : 'active');
    if (!empty($customer['sub_start']) && $customer['sub_start'] > $today) {
        $status = 'upcoming';
    }
    $uid = (int) ($customer['user_id'] ?? $customer['id'] ?? 0);
    if ($status === 'expired' && $uid && (int) ($customer['auto_renew'] ?? 1) === 1 && val("SELECT 1 FROM invoices WHERE customer_id = ? AND status = 'unpaid' AND period_start IS NOT NULL AND period_start <= ? AND period_end >= ?", [$uid, $today, $today])) {
        // Renewal billed but not paid yet: service carries on until the grace period ends.
        $status = 'overdue';
    }
    if (!empty($customer['suspended_at'])) {
        $status = 'suspended';
    }
    return ['status' => $status, 'sub_start' => $customer['sub_start'] ?? null, 'sub_end' => $end, 'days_left' => $left, 'suspended_at' => $customer['suspended_at'] ?? null];
}

/* ---------- Visits ---------- */

function eligible_cars(string $date): array
{
    return all(
        "SELECT c.* FROM cars c
         JOIN users u ON u.id = c.customer_id AND u.status != 'disabled'
         JOIN customers cu ON cu.user_id = c.customer_id
         WHERE c.active = 1 AND cu.suspended_at IS NULL
           AND (c.site_id IS NULL OR EXISTS (SELECT 1 FROM sites s WHERE s.id = c.site_id AND s.active = 1))
           AND (cu.sub_start IS NULL OR cu.sub_start <= ?)
           AND (
             (cu.sub_end IS NOT NULL AND cu.sub_end >= ?)
             -- Renewal billed but unpaid: cleaning carries on through the grace period.
             OR (cu.auto_renew = 1 AND EXISTS (SELECT 1 FROM invoices i WHERE i.customer_id = cu.user_id AND i.status = 'unpaid'
                 AND i.period_start IS NOT NULL AND i.period_start <= ? AND i.period_end >= ? AND date(i.due_date, '+' || ? || ' days') >= ?))
           )",
        [$date, $date, $date, $date, late_rules()['suspend'], $date]
    );
}

/**
 * Make sure every car due on $date has a visit row, and keep untouched rows in step with
 * slot, team and interior changes. Only today and later dates are generated.
 */
function ensure_visits(string $date, bool $force = false): void
{
    static $done = [];
    if ($date < today() || (!$force && isset($done[$date]))) {
        return;
    }
    $done[$date] = true;
    tx(function () use ($date) {
        $ids = [];
        if (is_service_day($date)) {
            foreach (eligible_cars($date) as $car) {
                $ids[] = (int) $car['id'];
                q(
                    "INSERT INTO visits (car_id, date, kind, slot, team_id, status, interior_due)
                     VALUES (?, ?, 'daily', ?, ?, 'scheduled', ?)
                     ON CONFLICT (car_id, date, kind) DO UPDATE SET
                        slot = excluded.slot, team_id = excluded.team_id, interior_due = excluded.interior_due
                     WHERE visits.status = 'scheduled'",
                    [$car['id'], $date, effective_slot($car, $date), $car['team_id'], interior_due_on($car, $date) ? 1 : 0]
                );
            }
        }
        // Cars that stopped being due (paused, cancelled, moved to a holiday) lose untouched visits.
        $rows = all("SELECT id, car_id FROM visits WHERE date = ? AND kind = 'daily' AND status = 'scheduled'", [$date]);
        foreach ($rows as $r) {
            if (!in_array((int) $r['car_id'], $ids, true)) {
                q('DELETE FROM visits WHERE id = ?', [$r['id']]);
            }
        }
    });
}

function sync_car_visits(int $carId): void
{
    foreach ([today(), add_days(today(), 1)] as $d) {
        ensure_visits($d, true);
    }
}

/** Past visits nobody touched become "missed" so the record is honest. */
function mark_missed(): void
{
    q("UPDATE visits SET status = 'missed' WHERE date < ? AND status IN ('scheduled', 'in_progress')", [today()]);
}

function file_url($id): ?string
{
    return $id ? 'api/?a=file&id=' . (int) $id : null;
}

function visit_view(array $v): array
{
    $emp = $v['employee_id'] ? val('SELECT name FROM users WHERE id = ?', [$v['employee_id']]) : null;
    return [
        'id' => (int) $v['id'],
        'car_id' => (int) $v['car_id'],
        'date' => $v['date'],
        'kind' => $v['kind'],
        'slot' => $v['slot'],
        'slot_label' => slot_label($v['slot']),
        'status' => $v['status'],
        'interior_due' => (int) $v['interior_due'] === 1,
        'interior_done' => $v['interior_done'] === null ? null : ((int) $v['interior_done'] === 1),
        'interior_note' => $v['interior_note'],
        'employee' => $emp,
        'arrived_at' => $v['arrived_at'],
        'started_at' => $v['started_at'],
        'finished_at' => $v['finished_at'],
        'before' => file_url($v['before_photo']),
        'after' => file_url($v['after_photo']),
        'absent' => file_url($v['absent_photo']),
        'note' => $v['note'],
        'rating' => $v['rating'] === null ? null : (int) $v['rating'],
        'rating_note' => $v['rating_note'],
        'rateable' => $v['status'] === 'done' && $v['rating'] === null && days_between($v['date'], today()) <= 7,
    ];
}

function car_row(int $carId): ?array
{
    return one('SELECT * FROM cars WHERE id = ?', [$carId]);
}

/** The four car body types HEXAGON cleans, as stored => as shown. */
function body_types(): array
{
    return ['hatchback' => 'Hatchback', 'sedan' => 'Sedan', 'crossover' => 'Crossover', 'suv' => 'SUV'];
}

function body_label(?string $type): ?string
{
    return body_types()[$type ?? ''] ?? null;
}

/** Reads the required body_type field from a form. */
function in_body_type(array $in): string
{
    $type = (string) ($in['body_type'] ?? '');
    if (!isset(body_types()[$type])) {
        fail('Choose the body type: Hatchback, Sedan, Crossover or SUV.', 422, 'body_type');
    }
    return $type;
}

/** QR partner discounts are "coming soon" until the admin turns them on under Perks and perfumes. */
function qr_discounts_enabled(): bool
{
    return setting('qr_discounts', '0') === '1';
}

function pressure_enabled(): bool
{
    return setting('pressure_recs_on', '1') === '1';
}

/** Pressure wash recommendations for a car this calendar month, and how many the team has left. */
function pressure_quota(int $carId): array
{
    $limit = max(1, (int) setting('pressure_monthly', '2'));
    $used = (int) val("SELECT COUNT(*) FROM pressure_recs WHERE car_id = ? AND status != 'off' AND substr(created_at, 1, 7) = ?", [$carId, date('Y-m')]);
    return ['limit' => $limit, 'used' => $used, 'left' => max(0, $limit - $used)];
}

/** Night service is switched off ("coming soon") until the admin turns it on in Settings. */
function night_enabled(): bool
{
    return setting('night_service', '0') === '1';
}

/** A best guess from the make and model, used once for cars added before body types existed. */
function body_type_guess(string $make, string $model): ?string
{
    $name = strtolower($make . ' ' . $model);
    $map = [
        'hatchback' => ['alto', 'cultus', 'swift', 'wagon r', 'mehran', 'vitz', 'mira', 'picanto', 'dayz', 'atto 2', 'yaris hatch', 'ora', 'seagull'],
        'suv' => ['land cruiser', 'prado', 'fortuner', 'sorento', 'tank', 'tiggo 8', 'santa fe', 'shark', 'revo', 'hilux', 't9', 'jolion pro', 'h9'],
        'crossover' => ['haval', 'h6', 'jolion', 'sportage', 'tucson', 'atto 3', 'deepal', 'stonic', 'hs', 'tiggo 4', 'corolla cross', 'kicks', 'x70', 't2'],
        'sedan' => ['civic', 'city', 'corolla', 'yaris', 'elantra', 'sonata', 'camry', 'accord', 'seal', 'ciaz', 'sunny'],
    ];
    foreach ($map as $type => $words) {
        foreach ($words as $w) {
            if (preg_match('/\b' . preg_quote($w, '/') . '\b/', $name)) {
                return $type;
            }
        }
    }
    return null;
}

/* ---------- Teams: two workers, at most 50 cars ---------- */

const TEAM_SIZE = 2;
const TEAM_MAX_CARS = 50;

function team_car_count(int $teamId, int $exceptCar = 0): int
{
    return (int) val('SELECT COUNT(*) FROM cars WHERE team_id = ? AND active = 1 AND id != ?', [$teamId, $exceptCar]);
}

/** Refuses a car for a team that already has the most cars a team can look after. */
function check_team_room(int $teamId, int $exceptCar = 0): void
{
    $n = team_car_count($teamId, $exceptCar);
    if ($n >= TEAM_MAX_CARS) {
        $name = val('SELECT name FROM teams WHERE id = ?', [$teamId]) ?: 'This team';
        fail($name . ' already looks after ' . $n . ' cars, the most one team can have. Choose another team, or add a team of two to this area.', 422, 'team_id');
    }
}

/**
 * The area's team for a new car: the one with the fewest cars that still has room.
 * With a time given, a team that has that 10-minute slot free comes first.
 */
function area_team_with_room(int $siteId, int $exceptCar = 0, ?string $slot = null): ?int
{
    $teams = all('SELECT id FROM teams WHERE site_id = ? AND active = 1 ORDER BY id', [$siteId]);
    if (!$teams) {
        return null;
    }
    $best = null;
    $bestN = PHP_INT_MAX;
    foreach ($teams as $t) {
        $n = team_car_count((int) $t['id'], $exceptCar);
        if ($n >= TEAM_MAX_CARS) {
            continue;
        }
        if ($slot !== null && (base_slot_load((int) $t['id'], $exceptCar)[$slot] ?? 0) >= SLOT_CAPACITY) {
            // That time is taken in this team: it is only chosen when no team with room has it free.
            $n += TEAM_MAX_CARS;
        }
        if ($n < $bestN) {
            $best = (int) $t['id'];
            $bestN = $n;
        }
    }
    if ($best === null) {
        $site = val('SELECT name FROM sites WHERE id = ?', [$siteId]);
        fail('Every team in ' . $site . ' already has ' . TEAM_MAX_CARS . ' cars. Add a team of two to this area first.', 422, 'site_id');
    }
    return $best;
}

/** Refuses a third worker in a team, and supervisors in any team. */
function check_team_members(int $teamId, array $memberIds): void
{
    $memberIds = array_values(array_unique(array_map('intval', $memberIds)));
    if (count($memberIds) > TEAM_SIZE) {
        fail('A team is two workers. Tick two people.', 422, 'members');
    }
    foreach ($memberIds as $m) {
        if (val("SELECT 1 FROM employees WHERE user_id = ? AND kind = 'supervisor'", [$m])) {
            fail(val('SELECT name FROM users WHERE id = ?', [$m]) . ' is a supervisor. Supervisors are not part of a team.', 422, 'members');
        }
    }
}

/* ---------- Supervisors: the admin puts areas and teams under them ---------- */

/**
 * A team's supervisor: the one the admin gave the team, or else the supervisor of the team's area.
 * So an area's supervisor looks after all its teams, unless a team is given to someone else.
 */
function team_supervisor_id(int $teamId): ?int
{
    $r = one('SELECT t.supervisor_id AS own, s.supervisor_id AS area FROM teams t LEFT JOIN sites s ON s.id = t.site_id WHERE t.id = ?', [$teamId]);
    $id = $r ? ($r['own'] ?: $r['area']) : null;
    return $id ? (int) $id : null;
}

/** The active teams a supervisor looks after. */
function supervisor_team_ids(int $userId): array
{
    static $cache = [];
    if (!isset($cache[$userId])) {
        $cache[$userId] = array_map('intval', array_column(all(
            'SELECT t.id FROM teams t LEFT JOIN sites s ON s.id = t.site_id
             WHERE t.active = 1 AND (t.supervisor_id = ? OR (t.supervisor_id IS NULL AND s.supervisor_id = ?)) ORDER BY t.name',
            [$userId, $userId]
        ), 'id'));
    }
    return $cache[$userId];
}

/** The areas a supervisor works in: the ones put under them and the areas of their teams. */
function supervisor_site_ids(int $userId): array
{
    $ids = array_map('intval', array_column(all('SELECT id FROM sites WHERE supervisor_id = ? AND active = 1', [$userId]), 'id'));
    foreach (supervisor_team_ids($userId) as $t) {
        $s = val('SELECT site_id FROM teams WHERE id = ?', [$t]);
        if ($s) {
            $ids[] = (int) $s;
        }
    }
    return array_values(array_unique($ids));
}

/** Tells a team's supervisor (complaints, low ratings). */
function notify_supervisor(?int $teamId, string $type, string $title, string $body = '', string $link = ''): void
{
    if (!$teamId) {
        return;
    }
    $sid = team_supervisor_id($teamId);
    if ($sid && val("SELECT 1 FROM employees e JOIN users u ON u.id = e.user_id WHERE e.user_id = ? AND e.kind = 'supervisor' AND u.status != 'disabled'", [$sid])) {
        notify($sid, $type, $title, $body, $link);
    }
}

/** Reads an optional supervisor field: empty, or an active supervisor's id. */
function in_supervisor(array $in, string $key): ?int
{
    $id = in_int($in, $key, 'a supervisor', 1, null, false);
    if ($id && !val("SELECT 1 FROM employees e JOIN users u ON u.id = e.user_id WHERE e.user_id = ? AND e.kind = 'supervisor' AND u.status != 'disabled'", [$id])) {
        fail('Choose one of the supervisors in the list.', 422, $key);
    }
    return $id;
}

/** Active supervisors, for the admin's pickers. */
function supervisor_list(): array
{
    return array_map(function ($r) {
        return ['id' => (int) $r['id'], 'name' => $r['name']];
    }, all("SELECT u.id, u.name FROM employees e JOIN users u ON u.id = e.user_id WHERE e.kind = 'supervisor' AND u.status != 'disabled' ORDER BY u.name"));
}

function car_view(array $c, ?string $date = null): array
{
    $date = $date ?: today();
    $perfume = $c['perfume_id'] ? one('SELECT id, name, note, hue FROM perfumes WHERE id = ?', [$c['perfume_id']]) : null;
    $team = $c['team_id'] ? val('SELECT name FROM teams WHERE id = ?', [$c['team_id']]) : null;
    $site = $c['site_id'] ? one('SELECT id, name, address FROM sites WHERE id = ?', [$c['site_id']]) : null;
    return [
        'id' => (int) $c['id'],
        'customer_id' => (int) $c['customer_id'],
        'plate' => $c['plate'],
        'make' => $c['make'],
        'model' => $c['model'],
        'name' => trim(($c['make'] ?? '') . ' ' . ($c['model'] ?? '')),
        'color' => $c['color'],
        'year' => $c['year'] ? (int) $c['year'] : null,
        'body_type' => $c['body_type'] ?? null,
        'body_label' => body_label($c['body_type'] ?? null),
        'parking' => $c['parking'],
        'site' => $site,
        'team_id' => $c['team_id'] ? (int) $c['team_id'] : null,
        'team' => $team,
        'slot' => $c['slot'],
        'slot_label' => slot_label($c['slot']),
        'today_slot' => effective_slot($c, $date),
        'perfume' => $perfume,
        'instructions' => $c['instructions'],
        'photo' => file_url(car_photo_id($c)),
        'interior' => interior_state($c, $date),
        'active' => (int) $c['active'] === 1,
    ];
}

/** How many cars a team already has in each slot on a date (other than $exceptCar). */
function slot_load(?int $teamId, string $date, int $exceptCar = 0): array
{
    $load = array_fill_keys(slot_list(), 0);
    if (!$teamId) {
        return $load;
    }
    $cars = all('SELECT * FROM cars WHERE team_id = ? AND active = 1 AND id != ?', [$teamId, $exceptCar]);
    foreach ($cars as $car) {
        $s = effective_slot($car, $date);
        if (isset($load[$s])) {
            $load[$s]++;
        }
    }
    return $load;
}

function slot_availability(array $car, string $date): array
{
    $cap = SLOT_CAPACITY;
    $load = slot_load($car['team_id'] ? (int) $car['team_id'] : null, $date, (int) $car['id']);
    $current = effective_slot($car, $date);
    $cutoff = $date === today() ? date('H:i', time() + 45 * 60) : '00:00';
    $out = [];
    foreach ($load as $slot => $count) {
        $past = $slot < $cutoff;
        $out[] = [
            'slot' => $slot,
            'label' => slot_label($slot),
            'left' => max(0, $cap - $count),
            'full' => $count >= $cap,
            'past' => $past,
            'current' => $slot === $current,
        ];
    }
    return $out;
}

/* ---------- Employees ---------- */

function employee_row(int $userId): ?array
{
    return one('SELECT u.id, u.name, u.phone, u.email, u.status, e.* FROM users u JOIN employees e ON e.user_id = u.id WHERE u.id = ?', [$userId]);
}

function attendance_today(int $employeeId): ?array
{
    return one('SELECT * FROM attendance WHERE employee_id = ? AND date = ?', [$employeeId, today()]);
}

/* ---------- Files ---------- */

/** Accept a JPEG, PNG or WebP photo, or a PDF document, from $_FILES['file']. */
function store_upload(string $kind, ?int $carId, int $userId): array
{
    if (empty($_FILES['file']) || !is_array($_FILES['file'])) {
        fail('Choose a photo to upload.', 422, 'file');
    }
    $f = $_FILES['file'];
    if ((int) $f['error'] !== UPLOAD_ERR_OK) {
        fail($f['error'] == UPLOAD_ERR_INI_SIZE || $f['error'] == UPLOAD_ERR_FORM_SIZE ? 'That file is too large. Use one under 8 MB.' : 'The upload did not finish. Try again.', 422, 'file');
    }
    if ((int) $f['size'] > 8 * 1024 * 1024) {
        fail('That file is too large. Use one under 8 MB.', 422, 'file');
    }
    $tmp = $f['tmp_name'];
    $head = (string) file_get_contents($tmp, false, null, 0, 16);
    $mime = null;
    $ext = null;
    $info = @getimagesize($tmp);
    if ($info && in_array($info['mime'], ['image/jpeg', 'image/png', 'image/webp'], true)) {
        $mime = $info['mime'];
        $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$mime];
    } elseif (substr($head, 0, 5) === '%PDF-' && $kind === 'document') {
        $mime = 'application/pdf';
        $ext = 'pdf';
    }
    if (!$mime) {
        fail($kind === 'document' ? 'Upload a photo (JPG, PNG, WebP) or a PDF.' : 'Upload a photo in JPG, PNG or WebP format.', 422, 'file');
    }
    $rel = 'uploads/' . date('Y/m') . '/' . bin2hex(random_bytes(12)) . '.' . $ext;
    $dest = hx_data_dir() . '/' . $rel;
    if (!is_dir(dirname($dest))) {
        @mkdir(dirname($dest), 0700, true);
    }
    if (!@move_uploaded_file($tmp, $dest) && !@rename($tmp, $dest) && !@copy($tmp, $dest)) {
        fail('The server could not save the file. Check that the data folder is writable.', 500);
    }
    $id = insert('files', [
        'user_id' => $userId,
        'car_id' => $carId,
        'kind' => $kind,
        'path' => $rel,
        'mime' => $mime,
        'size' => (int) filesize($dest),
        'created_at' => now(),
    ]);
    return ['id' => $id, 'url' => file_url($id)];
}

function can_view_file(array $user, array $file): bool
{
    if ($user['role'] === 'admin' || (int) $file['user_id'] === (int) $user['id']) {
        return true;
    }
    // Staff portraits are shown to customers on "Your team".
    if ($file['kind'] === 'avatar') {
        return true;
    }
    // Customers may open the profile photo and police certificate of the team that cleans their car.
    if ($user['role'] === 'customer' && val('SELECT 1 FROM employees e JOIN cars c ON c.team_id = e.team_id AND c.active = 1 WHERE c.customer_id = ? AND (e.police_doc = ? OR e.photo = ?)', [$user['id'], $file['id'], $file['id']])) {
        return true;
    }
    if ($user['role'] === 'employee' && val('SELECT 1 FROM employees WHERE user_id = ? AND (police_doc = ? OR photo = ?)', [$user['id'], $file['id'], $file['id']])) {
        return true;
    }
    if ($file['car_id']) {
        $car = car_row((int) $file['car_id']);
        if (!$car) {
            return false;
        }
        if ($user['role'] === 'customer') {
            return (int) $car['customer_id'] === (int) $user['id'];
        }
        if ($user['role'] === 'employee') {
            $team = val('SELECT team_id FROM employees WHERE user_id = ?', [$user['id']]);
            if ($team && (int) $team === (int) $car['team_id']) {
                return true;
            }
            // A supervisor sees the photos of the cars their teams clean.
            return $car['team_id'] && in_array((int) $car['team_id'], supervisor_team_ids((int) $user['id']), true);
        }
    }
    return false;
}

function attach_file_to_car(?int $fileId, int $carId, int $userId, string $kind): ?int
{
    if (!$fileId) {
        return null;
    }
    $f = one('SELECT * FROM files WHERE id = ? AND user_id = ?', [$fileId, $userId]);
    if (!$f) {
        fail('That photo was not found. Take it again.', 422, 'photo');
    }
    q('UPDATE files SET car_id = ?, kind = ? WHERE id = ?', [$carId, $kind, $fileId]);
    return (int) $fileId;
}
