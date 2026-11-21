<?php
/** Admin: user management for customers, employees and admins, plus cars, locations and teams. */

/** New accounts get a setup code; the admin shares it on WhatsApp so the person picks a password. */
function invite_payload(array $user, string $code): array
{
    $url = app_url() . 'index.html#setup';
    $first = explode(' ', $user['name'])[0];
    $text = "Hi {$first}, welcome to the HEXAGON app.\n\n1. Open {$url}\n2. Tap \"First time here?\"\n3. Enter your mobile number and this code: {$code}\n\nThe code works for 7 days.";
    return ['code' => $code, 'phone' => $user['phone'], 'message' => $text, 'wa' => 'https://wa.me/' . $user['phone'] . '?text=' . rawurlencode($text)];
}

function unique_phone(string $phone, int $exceptId = 0): void
{
    if (val('SELECT 1 FROM users WHERE phone = ? AND id != ?', [$phone, $exceptId])) {
        fail('Another account already uses this mobile number.', 422, 'phone');
    }
}

function unique_email(string $email, int $exceptId = 0): void
{
    if ($email && val('SELECT 1 FROM users WHERE lower(email) = ? AND id != ?', [$email, $exceptId])) {
        fail('Another account already uses this email.', 422, 'email');
    }
}

function api_a_user_invite(array $in, string $method): array
{
    post_only($method);
    $u = one('SELECT * FROM users WHERE id = ?', [(int) ($in['id'] ?? 0)]);
    if (!$u) {
        fail('Account not found.', 404);
    }
    if ($u['status'] === 'disabled') {
        fail('Turn this account on before sending a new code.', 422);
    }
    $code = issue_setup_code((int) $u['id']);
    audit('user.invite', 'New setup code for user ' . $u['id']);
    return invite_payload($u, $code);
}

function api_a_user_status(array $in, string $method): array
{
    post_only($method);
    $u = one('SELECT * FROM users WHERE id = ?', [(int) ($in['id'] ?? 0)]);
    if (!$u) {
        fail('Account not found.', 404);
    }
    if ((int) $u['id'] === (int) current_user()['id']) {
        fail('You can\'t switch off your own account.', 422);
    }
    $status = in_enum($in, 'status', 'on or off', ['active', 'disabled']);
    if ($status === 'active' && !$u['pass_hash']) {
        $status = 'invited';
    }
    q('UPDATE users SET status = ? WHERE id = ?', [$status, $u['id']]);
    if ($status === 'disabled') {
        q('DELETE FROM push_subs WHERE user_id = ?', [$u['id']]);
    }
    audit('user.status', 'User ' . $u['id'] . ' set to ' . $status);
    if ($u['role'] === 'customer') {
        ensure_visits(today(), true);
        ensure_visits(add_days(today(), 1), true);
    }
    return ['status' => $status];
}

/* ---------- Employees ---------- */

function api_a_employees(array $in, string $method): array
{
    $rows = all(
        "SELECT u.id, u.name, u.phone, u.email, u.status, u.last_login, e.code, e.job_title, e.kind, e.team_id, e.site_id, e.police_status, e.salary, e.join_date, e.photo,
                t.name AS team, s.name AS site, a.in_at, a.out_at
         FROM users u JOIN employees e ON e.user_id = u.id
         LEFT JOIN teams t ON t.id = e.team_id LEFT JOIN sites s ON s.id = e.site_id
         LEFT JOIN attendance a ON a.employee_id = u.id AND a.date = ?
         WHERE 1 = 1" . (($area = area_id($in)) ? ' AND e.site_id = ' . $area : '') . "
         ORDER BY u.status = 'disabled', s.name, u.name",
        [today()]
    );
    [$s, $e] = month_bounds(date('Y-m'));
    foreach ($rows as &$r) {
        $r['phone_local'] = phone_local($r['phone']);
        $r['photo'] = file_url($r['photo']);
        $rt = one('SELECT AVG(rating) AS avg, COUNT(rating) AS n FROM visits WHERE employee_id = ? AND date BETWEEN ? AND ? AND rating IS NOT NULL', [$r['id'], $s, $e]);
        $r['rating_avg'] = $rt['avg'] === null ? null : round((float) $rt['avg'], 2);
        $r['rating_count'] = (int) $rt['n'];
        $r['supervises'] = $r['kind'] === 'supervisor' ? count(supervisor_team_ids((int) $r['id'])) : 0;
    }
    unset($r);
    return ['items' => $rows, 'teams' => all("SELECT t.id, t.name, t.site_id, (SELECT COUNT(*) FROM employees e JOIN users u ON u.id = e.user_id AND u.status != 'disabled' WHERE e.team_id = t.id AND e.kind = 'worker') AS workers FROM teams t WHERE t.active = 1 ORDER BY t.name"), 'sites' => all('SELECT id, name FROM sites WHERE active = 1 ORDER BY name')];
}

function api_a_employee(array $in, string $method): array
{
    $emp = employee_row((int) ($in['id'] ?? 0));
    if (!$emp) {
        fail('Employee not found.', 404);
    }
    $month = date('Y-m');
    $line = payroll_line($emp, $month);
    $emp['phone_local'] = phone_local($emp['phone']);
    $emp['emergency_phone_local'] = phone_local($emp['emergency_phone']);
    $emp['photo_url'] = file_url($emp['photo']);
    $emp['police_doc_url'] = file_url($emp['police_doc']);
    $emp['has_password'] = (bool) val('SELECT pass_hash IS NOT NULL FROM users WHERE id = ?', [$emp['user_id']]);
    $emp['last_login'] = val('SELECT last_login FROM users WHERE id = ?', [$emp['user_id']]);
    $supervises = null;
    if ($emp['kind'] === 'supervisor') {
        $supervises = [
            'areas' => all('SELECT id, name FROM sites WHERE supervisor_id = ? ORDER BY name', [$emp['user_id']]),
            'teams' => array_map(function ($tid) {
                $t = one('SELECT t.id, t.name, t.supervisor_id, s.name AS site FROM teams t LEFT JOIN sites s ON s.id = t.site_id WHERE t.id = ?', [$tid]);
                $t['cars'] = team_car_count($tid);
                $t['direct'] = (bool) $t['supervisor_id'];
                unset($t['supervisor_id']);
                return $t;
            }, supervisor_team_ids((int) $emp['user_id'])),
        ];
    }
    return [
        'employee' => $emp,
        'supervises' => $supervises,
        'month' => $line,
        'advances' => all('SELECT * FROM advances WHERE employee_id = ? ORDER BY date DESC LIMIT 24', [$emp['user_id']]),
        'leaves' => all('SELECT * FROM leaves WHERE employee_id = ? ORDER BY date DESC LIMIT 12', [$emp['user_id']]),
        'recent' => all("SELECT v.id, v.date, v.status, v.rating, v.rating_note, c.plate FROM visits v JOIN cars c ON c.id = v.car_id WHERE v.employee_id = ? ORDER BY v.date DESC, v.finished_at DESC LIMIT 15", [$emp['user_id']]),
        'teams' => all("SELECT t.id, t.name, t.site_id, (SELECT COUNT(*) FROM employees e JOIN users u ON u.id = e.user_id AND u.status != 'disabled' WHERE e.team_id = t.id AND e.kind = 'worker') AS workers FROM teams t WHERE t.active = 1 ORDER BY t.name"),
        'sites' => all('SELECT id, name FROM sites WHERE active = 1 ORDER BY name'),
    ];
}

function api_a_employee_save(array $in, string $method): array
{
    post_only($method);
    $id = (int) ($in['id'] ?? 0);
    $name = in_str($in, 'name', 'the full name', 80);
    $phone = in_phone($in, 'phone');
    $email = in_email($in, 'email');
    unique_phone($phone, $id);
    unique_email($email, $id);
    $kind = in_enum($in, 'kind', 'worker or supervisor', ['worker', 'supervisor'], 'worker');
    $teamId = $kind === 'supervisor' ? null : in_int($in, 'team_id', 'a team', 1, null, false);
    if ($teamId) {
        $mates = all("SELECT u.name FROM employees e JOIN users u ON u.id = e.user_id AND u.status != 'disabled' WHERE e.team_id = ? AND e.user_id != ? AND e.kind = 'worker'", [$teamId, $id]);
        if (count($mates) >= TEAM_SIZE) {
            fail(val('SELECT name FROM teams WHERE id = ?', [$teamId]) . ' already has two workers (' . implode(' and ', array_column($mates, 'name')) . '). Move one of them out first.', 422, 'team_id');
        }
    }
    $siteId = in_int($in, 'site_id', 'a location', 1, null, false);
    if ($teamId && !$siteId) {
        $siteId = ($t = val('SELECT site_id FROM teams WHERE id = ?', [$teamId])) ? (int) $t : null;
    }
    $policeStatus = in_enum($in, 'police_status', 'the police verification status', ['pending', 'verified', 'expired'], 'pending');
    $cnic = preg_replace('/[^0-9]/', '', (string) ($in['cnic'] ?? ''));
    if ($cnic !== '' && strlen($cnic) !== 13) {
        fail('A CNIC has 13 digits, like 42101-1234567-1.', 422, 'cnic');
    }
    $emp = [
        'team_id' => $teamId,
        'site_id' => $siteId,
        'kind' => $kind,
        'job_title' => in_str($in, 'job_title', 'the job title', 60, false) ?: ($kind === 'supervisor' ? 'Supervisor' : 'Car care specialist'),
        'cnic' => $cnic ? substr($cnic, 0, 5) . '-' . substr($cnic, 5, 7) . '-' . substr($cnic, 12) : null,
        'dob' => in_date($in, 'dob', 'the date of birth', false),
        'address' => in_str($in, 'address', 'the address', 200, false) ?: null,
        'emergency_name' => in_str($in, 'emergency_name', 'the emergency contact name', 80, false) ?: null,
        'emergency_phone' => in_phone($in, 'emergency_phone', false) ?: null,
        'join_date' => in_date($in, 'join_date', 'the joining date', false),
        'police_status' => $policeStatus,
        'police_ref' => in_str($in, 'police_ref', 'the certificate number', 60, false) ?: null,
        'police_date' => in_date($in, 'police_date', 'the verification date', false),
        'notes' => in_str($in, 'notes', 'notes', 600, false) ?: null,
    ];
    if (array_key_exists('salary', $in)) {
        // Only supervisors are paid a fixed monthly salary; workers are paid per car and review.
        $emp['salary'] = in_int($in, 'salary', 'the monthly salary', 0, 10000000, false) ?? 0;
    }
    foreach (['police_doc', 'photo'] as $f) {
        if (array_key_exists($f, $in)) {
            $emp[$f] = $in[$f] ? (int) $in[$f] : null;
        }
    }
    $invite = null;
    $id = tx(function () use ($id, $name, $phone, $email, $emp, $in, &$invite) {
        if ($id) {
            if (!employee_row($id)) {
                fail('Employee not found.', 404);
            }
            q('UPDATE users SET name = ?, phone = ?, email = ? WHERE id = ?', [$name, $phone, $email ?: null, $id]);
            $code = in_str($in, 'code', 'the staff ID', 20, false);
            if ($code) {
                $emp['code'] = $code;
            }
            update_row('employees', $emp, 'user_id = ?', [$id]);
            if ($emp['kind'] !== 'supervisor') {
                // No longer a supervisor: their areas and teams go back to having none.
                q('UPDATE sites SET supervisor_id = NULL WHERE supervisor_id = ?', [$id]);
                q('UPDATE teams SET supervisor_id = NULL WHERE supervisor_id = ?', [$id]);
            }
            audit('employee.update', 'Employee ' . $id);
            return $id;
        }
        $id = insert('users', ['role' => 'employee', 'name' => $name, 'phone' => $phone, 'email' => $email ?: null, 'status' => 'invited', 'created_at' => now()]);
        $code = in_str($in, 'code', 'the staff ID', 20, false);
        if (!$code) {
            $n = (int) val('SELECT COUNT(*) FROM employees') + 1;
            $code = sprintf('HX-%03d', $n);
        }
        insert('employees', $emp + ['user_id' => $id, 'code' => $code]);
        $user = one('SELECT * FROM users WHERE id = ?', [$id]);
        $invite = invite_payload($user, issue_setup_code($id));
        audit('employee.create', 'Employee ' . $id);
        return $id;
    });
    return ['id' => $id, 'invite' => $invite];
}

/* ---------- Customers and cars ---------- */

function api_a_customers(array $in, string $method): array
{
    $qtxt = trim((string) ($in['q'] ?? ''));
    $filter = (string) ($in['filter'] ?? 'all');
    $where = ["u.role = 'customer'"];
    if ($area = area_id($in)) {
        $where[] = 'EXISTS (SELECT 1 FROM cars ca WHERE ca.customer_id = u.id AND ca.site_id = ' . $area . ')';
    }
    $params = [];
    if ($qtxt !== '') {
        $where[] = '(u.name LIKE ? OR u.phone LIKE ? OR u.email LIKE ? OR EXISTS (SELECT 1 FROM cars c WHERE c.customer_id = u.id AND replace(c.plate, \'-\', \'\') LIKE ?))';
        $like = '%' . $qtxt . '%';
        // A search without digits must not match every phone number.
        $phoneLike = norm_phone($qtxt) !== '' ? '%' . norm_phone($qtxt) . '%' : '';
        $params = [$like, $phoneLike, $like, '%' . str_replace(['-', ' '], '', $qtxt) . '%'];
    }
    $today = today();
    if ($filter === 'active') {
        $where[] = "u.status != 'disabled' AND cu.sub_end >= '{$today}'";
    } elseif ($filter === 'ending') {
        $where[] = "cu.sub_end BETWEEN '{$today}' AND '" . add_days($today, 7) . "'";
    } elseif ($filter === 'expired') {
        $where[] = "(cu.sub_end IS NULL OR cu.sub_end < '{$today}')";
    } elseif ($filter === 'suspended') {
        $where[] = 'cu.suspended_at IS NOT NULL';
    } elseif ($filter === 'unpaid') {
        $where[] = "EXISTS (SELECT 1 FROM invoices i WHERE i.customer_id = u.id AND i.status = 'unpaid')";
    }
    $rows = all(
        'SELECT u.id, u.name, u.phone, u.email, u.status, u.last_login, cu.area, cu.sub_start, cu.sub_end, cu.monthly_fee, cu.auto_renew, cu.suspended_at,
                (SELECT COUNT(*) FROM cars c WHERE c.customer_id = u.id AND c.active = 1) AS cars,
                (SELECT group_concat(c.plate, \', \') FROM cars c WHERE c.customer_id = u.id AND c.active = 1) AS plates,
                (SELECT COUNT(*) FROM invoices i WHERE i.customer_id = u.id AND i.status = \'unpaid\') AS unpaid
         FROM users u JOIN customers cu ON cu.user_id = u.id WHERE ' . implode(' AND ', $where) . ' ORDER BY u.name LIMIT 500',
        $params
    );
    foreach ($rows as &$r) {
        $r['phone_local'] = phone_local($r['phone']);
        $r['sub'] = subscription_state($r);
        $r['price'] = monthly_price((int) $r['id']);
    }
    unset($r);
    return ['items' => $rows];
}

function api_a_customer(array $in, string $method): array
{
    $c = one('SELECT u.id, u.name, u.phone, u.email, u.status, u.last_login, u.created_at, cu.* FROM users u JOIN customers cu ON cu.user_id = u.id WHERE u.id = ?', [(int) ($in['id'] ?? 0)]);
    if (!$c) {
        fail('Customer not found.', 404);
    }
    $c['phone_local'] = phone_local($c['phone']);
    $c['has_password'] = (bool) val('SELECT pass_hash IS NOT NULL FROM users WHERE id = ?', [$c['id']]);
    $c['sub'] = subscription_state($c);
    $c['price'] = monthly_price((int) $c['id']);
    $c['plan'] = plan_name((int) $c['id']);
    $c['referrer'] = $c['referred_by'] ? val('SELECT name FROM users WHERE id = ?', [$c['referred_by']]) : null;
    $c['overdue'] = overdue_info((int) $c['id']);
    $cars = array_map('car_view', all('SELECT * FROM cars WHERE customer_id = ? ORDER BY active DESC, id', [$c['id']]));
    $visits = all("SELECT v.*, c.plate FROM visits v JOIN cars c ON c.id = v.car_id WHERE c.customer_id = ? ORDER BY v.date DESC, v.id DESC LIMIT 20", [$c['id']]);
    return [
        'customer' => $c,
        'cars' => $cars,
        'invoices' => array_map('invoice_view', all('SELECT * FROM invoices WHERE customer_id = ? ORDER BY id DESC LIMIT 24', [$c['id']])),
        'visits' => array_map(function ($v) {
            $out = visit_view($v);
            $out['plate'] = $v['plate'];
            return $out;
        }, $visits),
        'teams' => array_map(function ($t) {
            $t['cars'] = team_car_count((int) $t['id']);
            $t['slots'] = base_slot_load((int) $t['id']);
            return $t;
        }, all("SELECT t.id, t.name, t.site_id, (SELECT COUNT(*) FROM employees e JOIN users u ON u.id = e.user_id AND u.status != 'disabled' WHERE e.team_id = t.id AND e.kind = 'worker') AS workers FROM teams t WHERE t.active = 1 ORDER BY t.name")),
        'sites' => all('SELECT id, name FROM sites WHERE active = 1 ORDER BY name'),
        'perfumes' => all('SELECT id, name FROM perfumes WHERE active = 1 ORDER BY sort, name'),
        'body_types' => body_types(),
        'slots' => array_map(function ($s) {
            return ['value' => $s, 'label' => slot_label($s)];
        }, slot_list()),
        'capacity' => SLOT_CAPACITY,
        'team_max_cars' => TEAM_MAX_CARS,
    ];
}

function api_a_customer_save(array $in, string $method): array
{
    post_only($method);
    $id = (int) ($in['id'] ?? 0);
    $name = in_str($in, 'name', 'the customer\'s name', 80);
    $phone = in_phone($in, 'phone');
    $email = in_email($in, 'email');
    unique_phone($phone, $id);
    unique_email($email, $id);
    $fee = in_int($in, 'monthly_fee', 'the custom monthly price', 0, 10000000, false);
    $start = in_date($in, 'sub_start', 'the start date', false);
    $end = in_date($in, 'sub_end', 'the paid-until date', false);
    if ($start && $end && $end < $start) {
        fail('The paid-until date must be after the start date.', 422, 'sub_end');
    }
    $refBy = null;
    $refCode = strtoupper(trim((string) ($in['referral'] ?? '')));
    if ($refCode !== '') {
        $refBy = val('SELECT user_id FROM customers WHERE upper(referral_code) = ?', [$refCode]);
        if (!$refBy) {
            fail('No customer has the referral code ' . $refCode . '.', 422, 'referral');
        }
    }
    $cust = [
        'address' => in_str($in, 'address', 'the address', 200, false) ?: null,
        'area' => in_str($in, 'area', 'the area', 80, false) ?: null,
        'monthly_fee' => $fee ?: null,
        'sub_start' => $start,
        'sub_end' => $end,
        'notes' => in_str($in, 'notes', 'notes', 600, false) ?: null,
    ];
    $invite = null;
    $id = tx(function () use ($id, $name, $phone, $email, $cust, $refBy, &$invite) {
        if ($id) {
            if (!val("SELECT 1 FROM users WHERE id = ? AND role = 'customer'", [$id])) {
                fail('Customer not found.', 404);
            }
            q('UPDATE users SET name = ?, phone = ?, email = ? WHERE id = ?', [$name, $phone, $email ?: null, $id]);
            if ($refBy && (int) $refBy !== $id) {
                $cust['referred_by'] = $refBy;
            }
            update_row('customers', $cust, 'user_id = ?', [$id]);
            audit('customer.update', 'Customer ' . $id);
            return $id;
        }
        $id = insert('users', ['role' => 'customer', 'name' => $name, 'phone' => $phone, 'email' => $email ?: null, 'status' => 'invited', 'created_at' => now()]);
        insert('customers', $cust + ['user_id' => $id, 'referred_by' => $refBy]);
        $invite = invite_payload(one('SELECT * FROM users WHERE id = ?', [$id]), issue_setup_code($id));
        if ($refBy) {
            notify((int) $refBy, 'referral', 'Your referral joined HEXAGON', explode(' ', $name)[0] . ' signed up with your code. You get 50% off one month, applied to your next invoice.', 'billing');
        }
        audit('customer.create', 'Customer ' . $id);
        return $id;
    });
    ensure_visits(today(), true);
    ensure_visits(add_days(today(), 1), true);
    return ['id' => $id, 'invite' => $invite];
}

function api_a_car_save(array $in, string $method): array
{
    post_only($method);
    $id = (int) ($in['id'] ?? 0);
    $customerId = in_int($in, 'customer_id', 'a customer', 1);
    if (!val("SELECT 1 FROM users WHERE id = ? AND role = 'customer'", [$customerId])) {
        fail('Customer not found.', 404);
    }
    $plate = strtoupper(preg_replace('/\s+/', '-', in_str($in, 'plate', 'the number plate', 16)));
    $slot = (string) ($in['slot'] ?? '');
    if (!in_array($slot, slot_list(), true)) {
        fail('Choose a cleaning time from the list.', 422, 'slot');
    }
    $siteId = in_int($in, 'site_id', 'an area', 1, null, false);
    $teamId = in_int($in, 'team_id', 'a team', 1, null, false);
    if (!$teamId && $siteId) {
        // The area's team looks after the cars parked there; with more than one team, the one with room.
        $prevCar = $id ? car_row($id) : null;
        $teamId = $prevCar && $prevCar['team_id'] && (int) $prevCar['site_id'] === $siteId ? (int) $prevCar['team_id'] : area_team_with_room($siteId, $id, $slot);
    }
    $wasCar = $id ? car_row($id) : null;
    $willBeActive = in_bool($in, 'active') || !array_key_exists('active', $in);
    if ($teamId && $willBeActive && (!$wasCar || (int) $wasCar['team_id'] !== $teamId || !(int) $wasCar['active'])) {
        check_team_room($teamId, $id);
    }
    $prev = $id ? car_row($id) : null;
    if (!$prev || $prev['slot'] !== $slot || (int) $prev['team_id'] !== (int) $teamId) {
        check_slot_room($teamId, $slot, $id);
    }
    if (val('SELECT 1 FROM cars WHERE upper(plate) = ? AND active = 1 AND id != ?', [$plate, $id])) {
        fail('Another active car already has this number plate.', 422, 'plate');
    }
    $row = [
        'customer_id' => $customerId,
        'plate' => $plate,
        'make' => in_str($in, 'make', 'the make', 40, false) ?: null,
        'model' => in_str($in, 'model', 'the model', 60),
        'color' => in_str($in, 'color', 'the colour', 30, false) ?: null,
        'year' => in_int($in, 'year', 'the year', 1960, (int) date('Y') + 1, false),
        'body_type' => in_body_type($in),
        'site_id' => $siteId,
        'parking' => in_str($in, 'parking', 'where it is parked', 160, false) ?: null,
        'team_id' => $teamId,
        'slot' => $slot,
        'perfume_id' => in_int($in, 'perfume_id', 'a perfume', 1, null, false),
        'instructions' => in_str($in, 'instructions', 'special instructions', 400, false) ?: null,
        'active' => in_bool($in, 'active') || !array_key_exists('active', $in) ? 1 : 0,
    ];
    if ($id) {
        $old = car_row($id);
        if (!$old) {
            fail('Car not found.', 404);
        }
        update_row('cars', $row, 'id = ?', [$id]);
        if ($old['team_id'] != $row['team_id'] && $row['team_id']) {
            notify_team((int) $row['team_id'], 'schedule', 'New car on your list: ' . $plate, slot_label($slot) . ', ' . ($row['parking'] ?: 'parking not set') . '.', 'today');
        }
    } else {
        $id = insert('cars', $row + ['created_at' => now()]);
        if ($row['team_id']) {
            notify_team((int) $row['team_id'], 'schedule', 'New car on your list: ' . $plate, slot_label($slot) . ', ' . ($row['parking'] ?: 'parking not set') . '.', 'today');
        }
    }
    if (!empty($in['photo'])) {
        $fid = attach_file_to_car((int) $in['photo'], $id, (int) current_user()['id'], 'car');
        q('UPDATE cars SET photo = ? WHERE id = ?', [$fid, $id]);
    }
    sync_car_visits($id);
    audit('car.save', 'Car ' . $id . ' ' . $plate);
    return ['car' => car_view(car_row($id))];
}

/* ---------- Admin accounts ---------- */

function api_a_admins(array $in, string $method): array
{
    $rows = all("SELECT id, name, phone, email, status, last_login FROM users WHERE role = 'admin' ORDER BY name");
    foreach ($rows as &$r) {
        $r['phone_local'] = phone_local($r['phone']);
        $r['me'] = (int) $r['id'] === (int) current_user()['id'];
    }
    unset($r);
    return ['items' => $rows];
}

function api_a_admin_save(array $in, string $method): array
{
    post_only($method);
    $id = (int) ($in['id'] ?? 0);
    $name = in_str($in, 'name', 'the name', 80);
    $phone = in_phone($in, 'phone');
    $email = in_email($in, 'email');
    unique_phone($phone, $id);
    unique_email($email, $id);
    if ($id) {
        q("UPDATE users SET name = ?, phone = ?, email = ? WHERE id = ? AND role = 'admin'", [$name, $phone, $email ?: null, $id]);
        return ['id' => $id, 'invite' => null];
    }
    $id = insert('users', ['role' => 'admin', 'name' => $name, 'phone' => $phone, 'email' => $email ?: null, 'status' => 'invited', 'created_at' => now()]);
    audit('admin.create', 'Admin ' . $id);
    return ['id' => $id, 'invite' => invite_payload(one('SELECT * FROM users WHERE id = ?', [$id]), issue_setup_code($id))];
}

/* ---------- Locations and teams ---------- */

/**
 * Switches off the customers of an area that was switched off: everyone with an active car there
 * and no active car in another working area. They are remembered, so switching the area back on restores them.
 */
function pause_area_customers(int $siteId): int
{
    $ids = array_column(all(
        "SELECT DISTINCT c.customer_id FROM cars c JOIN users u ON u.id = c.customer_id
         WHERE c.site_id = ? AND c.active = 1 AND u.status != 'disabled'
           AND NOT EXISTS (SELECT 1 FROM cars c2 JOIN sites s2 ON s2.id = c2.site_id
                           WHERE c2.customer_id = c.customer_id AND c2.active = 1 AND c2.site_id != ? AND s2.active = 1)",
        [$siteId, $siteId]
    ), 'customer_id');
    foreach ($ids as $uid) {
        q("UPDATE users SET status = 'disabled' WHERE id = ?", [$uid]);
        q('UPDATE customers SET paused_site = ? WHERE user_id = ?', [$siteId, $uid]);
        q('DELETE FROM push_subs WHERE user_id = ?', [$uid]);
    }
    return count($ids);
}

/** Turns back on the customers who were switched off together with this area. */
function resume_area_customers(int $siteId): int
{
    $rows = all('SELECT u.id, u.pass_hash FROM customers cu JOIN users u ON u.id = cu.user_id WHERE cu.paused_site = ?', [$siteId]);
    foreach ($rows as $r) {
        q('UPDATE users SET status = ? WHERE id = ?', [$r['pass_hash'] ? 'active' : 'invited', $r['id']]);
        q('UPDATE customers SET paused_site = NULL WHERE user_id = ?', [$r['id']]);
    }
    return count($rows);
}

/**
 * Deletes an area. Its customers are switched off, its cars and team lose the area (history is kept),
 * and its staff need a new clock-in area.
 */
function api_a_site_delete(array $in, string $method): array
{
    post_only($method);
    $site = one('SELECT * FROM sites WHERE id = ?', [(int) ($in['id'] ?? 0)]);
    if (!$site) {
        fail('Area not found.', 404);
    }
    $id = (int) $site['id'];
    $res = tx(function () use ($site, $id) {
        $paused = (int) $site['active'] === 1 ? pause_area_customers($id) : 0;
        // Customers switched off with this area earlier stay off: the area they would come back with is gone.
        q('UPDATE customers SET paused_site = NULL WHERE paused_site = ?', [$id]);
        $teamIds = array_column(all('SELECT id FROM teams WHERE site_id = ?', [$id]), 'id');
        $cars = (int) val('SELECT COUNT(*) FROM cars WHERE site_id = ?', [$id]);
        q('UPDATE cars SET site_id = NULL, team_id = NULL WHERE site_id = ?', [$id]);
        if ($teamIds) {
            q('UPDATE cars SET team_id = NULL WHERE team_id IN (' . implode(',', array_map('intval', $teamIds)) . ')');
        }
        q('UPDATE teams SET site_id = NULL, active = 0 WHERE site_id = ?', [$id]);
        $staff = (int) val('SELECT COUNT(*) FROM employees WHERE site_id = ?', [$id]);
        q('UPDATE employees SET site_id = NULL WHERE site_id = ?', [$id]);
        q('DELETE FROM sites WHERE id = ?', [$id]);
        return ['paused' => $paused, 'cars' => $cars, 'teams' => count($teamIds), 'staff' => $staff];
    });
    ensure_visits(today(), true);
    ensure_visits(add_days(today(), 1), true);
    audit('site.delete', $site['name'] . ': ' . $res['paused'] . ' customers switched off, ' . $res['cars'] . ' cars and ' . $res['teams'] . ' teams without an area');
    return $res;
}

function api_a_sites(array $in, string $method): array
{
    $rows = all('SELECT s.*, (SELECT COUNT(DISTINCT c.customer_id) FROM cars c WHERE c.site_id = s.id AND c.active = 1) AS customers, (SELECT COUNT(*) FROM customers cu WHERE cu.paused_site = s.id) AS paused, (SELECT COUNT(*) FROM employees e JOIN users u ON u.id = e.user_id AND u.status != \'disabled\' WHERE e.site_id = s.id) AS staff, (SELECT COUNT(*) FROM cars c WHERE c.site_id = s.id AND c.active = 1) AS cars FROM sites s ORDER BY s.active DESC, s.name');
    $names = [];
    foreach (all("SELECT id, name FROM users WHERE role = 'employee'") as $u) {
        $names[(int) $u['id']] = $u['name'];
    }
    foreach ($rows as &$s) {
        $s['supervisor'] = $s['supervisor_id'] ? ($names[(int) $s['supervisor_id']] ?? null) : null;
    }
    unset($s);
    $teams = all('SELECT t.*, s.name AS site, s.supervisor_id AS area_supervisor_id, (SELECT COUNT(*) FROM cars c WHERE c.team_id = t.id AND c.active = 1) AS cars FROM teams t LEFT JOIN sites s ON s.id = t.site_id ORDER BY t.active DESC, t.name');
    foreach ($teams as &$t) {
        $t['members'] = all("SELECT u.id, u.name FROM employees e JOIN users u ON u.id = e.user_id AND u.status != 'disabled' WHERE e.team_id = ? AND e.kind = 'worker' ORDER BY u.name", [$t['id']]);
        // Who looks after the team: its own supervisor, or else its area's.
        $sid = $t['supervisor_id'] ?: $t['area_supervisor_id'];
        $t['supervisor'] = $sid ? ($names[(int) $sid] ?? null) : null;
        $t['supervisor_from_area'] = !$t['supervisor_id'] && $t['area_supervisor_id'];
    }
    unset($t);
    return [
        'sites' => $rows,
        'teams' => $teams,
        'supervisors' => supervisor_list(),
        'capacity' => SLOT_CAPACITY,
        'slot_minutes' => SLOT_MINUTES,
        'slots_per_day' => count(slot_list()),
        'hours' => ['start' => slot_label(SLOT_START), 'end' => slot_label(SLOT_END)],
        'team_size' => TEAM_SIZE,
        'team_max_cars' => TEAM_MAX_CARS,
    ];
}

function api_a_site_save(array $in, string $method): array
{
    post_only($method);
    $id = (int) ($in['id'] ?? 0);
    $lat = $in['lat'] ?? '';
    $lng = $in['lng'] ?? '';
    if (!is_numeric($lat) || $lat < 23 || $lat > 37.5) {
        fail('Enter the latitude, like 24.8138. Tip: use "Use my location" while standing at the site.', 422, 'lat');
    }
    if (!is_numeric($lng) || $lng < 60 || $lng > 78) {
        fail('Enter the longitude, like 67.0300.', 422, 'lng');
    }
    $row = [
        'name' => in_str($in, 'name', 'the location name', 80),
        'address' => in_str($in, 'address', 'the address', 200, false) ?: null,
        'lat' => round((float) $lat, 6),
        'lng' => round((float) $lng, 6),
        'radius' => in_int($in, 'radius', 'the radius', 30, 2000),
        'active' => in_bool($in, 'active') || !array_key_exists('active', $in) ? 1 : 0,
    ];
    if (array_key_exists('supervisor_id', $in)) {
        $row['supervisor_id'] = in_supervisor($in, 'supervisor_id');
    }
    $before = $id ? one('SELECT active, supervisor_id FROM sites WHERE id = ?', [$id]) : null;
    $result = tx(function () use (&$id, $row, $before) {
        if ($id) {
            update_row('sites', $row, 'id = ?', [$id]);
        } else {
            $id = insert('sites', $row);
        }
        $paused = $before && (int) $before['active'] === 1 && !$row['active'] ? pause_area_customers($id) : 0;
        $resumed = $before && (int) $before['active'] === 0 && $row['active'] ? resume_area_customers($id) : 0;
        return ['paused' => $paused, 'resumed' => $resumed];
    });
    if ($before && (int) $before['active'] !== $row['active']) {
        ensure_visits(today(), true);
        ensure_visits(add_days(today(), 1), true);
    }
    if (!empty($row['supervisor_id']) && (!$before || (int) $before['supervisor_id'] !== (int) $row['supervisor_id'])) {
        notify((int) $row['supervisor_id'], 'supervisor', $row['name'] . ' is now under you', 'Its teams appear on your Teams screen, with their cars, reviews and complaints.', 'today');
    }
    audit('site.save', 'Site ' . $id . ($result['paused'] ? ', ' . $result['paused'] . ' customers switched off' : '') . ($result['resumed'] ? ', ' . $result['resumed'] . ' customers back on' : ''));
    return ['id' => $id] + $result;
}

function api_a_team_save(array $in, string $method): array
{
    post_only($method);
    $id = (int) ($in['id'] ?? 0);
    $row = [
        'name' => in_str($in, 'name', 'the team name', 60),
        'site_id' => in_int($in, 'site_id', 'a location', 1, null, false),
        'active' => in_bool($in, 'active') || !array_key_exists('active', $in) ? 1 : 0,
    ];
    if (array_key_exists('supervisor_id', $in)) {
        // Empty means the team follows its area's supervisor.
        $row['supervisor_id'] = in_supervisor($in, 'supervisor_id');
    }
    if (isset($in['members']) && is_array($in['members'])) {
        check_team_members($id, $in['members']);
    }
    $beforeSup = $id ? team_supervisor_id($id) : null;
    if ($id) {
        update_row('teams', $row, 'id = ?', [$id]);
    } else {
        $id = insert('teams', $row);
    }
    $nowSup = team_supervisor_id($id);
    if ($nowSup && $nowSup !== $beforeSup) {
        notify($nowSup, 'supervisor', $row['name'] . ' is now under you', 'You can see its cars, reviews and complaints on your Teams screen.', 'today');
    }
    if (isset($in['members']) && is_array($in['members'])) {
        $members = array_map('intval', $in['members']);
        q('UPDATE employees SET team_id = NULL WHERE team_id = ?', [$id]);
        foreach ($members as $m) {
            q('UPDATE employees SET team_id = ?, site_id = COALESCE(?, site_id) WHERE user_id = ?', [$id, $row['site_id'], $m]);
        }
    }
    audit('team.save', 'Team ' . $id);
    return ['id' => $id];
}

/** Monthly billing continues until the subscription is stopped. Stopping ends service at the paid-until date. */
/** Admin override: turn a suspended customer's service back on before everything is paid. */
function api_a_customer_unsuspend(array $in, string $method): array
{
    post_only($method);
    $id = (int) ($in['id'] ?? 0);
    if (!reinstate_if_settled($id, 'admin')) {
        fail('This customer is not suspended.', 409);
    }
    return ['ok' => true];
}

function api_a_customer_renew(array $in, string $method): array
{
    post_only($method);
    $id = in_int($in, 'id', 'a customer', 1);
    $on = in_bool($in, 'auto_renew') ? 1 : 0;
    $c = one('SELECT sub_end FROM customers WHERE user_id = ?', [$id]);
    if (!$c) {
        fail('Customer not found.', 404);
    }
    q('UPDATE customers SET auto_renew = ? WHERE user_id = ?', [$on, $id]);
    if (!$on) {
        // A renewal invoice already sent for the next month is withdrawn.
        q("UPDATE invoices SET status = 'void' WHERE customer_id = ? AND status = 'unpaid' AND auto = 1 AND period_start > ?", [$id, (string) $c['sub_end']]);
    }
    $when = $c['sub_end'] ? nice_date($c['sub_end']) : 'the end of the paid period';
    notify($id, 'renewal', $on ? 'Monthly subscription resumed' : 'Monthly subscription stopped', $on ? 'Your plan renews every month again. Invoices arrive 3 days before each month ends.' : 'Your daily clean continues until ' . $when . ' and will not renew. Message us any time to restart.', 'billing');
    audit('customer.renew', 'Customer ' . $id . ($on ? ' resumed' : ' stopped'));
    return ['auto_renew' => $on];
}

/** Areas for the admin area switcher. */
function api_a_areas(array $in, string $method): array
{
    return ['items' => all('SELECT s.id, s.name, (SELECT COUNT(*) FROM cars c WHERE c.site_id = s.id AND c.active = 1) AS cars FROM sites s WHERE s.active = 1 ORDER BY s.name')];
}

/* ---------- Slots per area ---------- */

/** One area's daily timetable: every time slot, the cars in it and the free places left. */
function api_a_site_slots(array $in, string $method): array
{
    $site = one('SELECT * FROM sites WHERE id = ?', [(int) ($in['id'] ?? 0)]);
    if (!$site) {
        fail('Area not found.', 404);
    }
    $cap = SLOT_CAPACITY;
    $teams = all('SELECT id, name FROM teams WHERE site_id = ? AND active = 1 ORDER BY id', [$site['id']]);
    foreach ($teams as &$t) {
        $t['cars'] = team_car_count((int) $t['id']);
        $sid = team_supervisor_id((int) $t['id']);
        $t['supervisor'] = $sid ? val('SELECT name FROM users WHERE id = ?', [$sid]) : null;
        $t['members'] = all("SELECT u.id, u.name, e.photo, e.police_status FROM employees e JOIN users u ON u.id = e.user_id AND u.status != 'disabled' WHERE e.team_id = ? AND e.kind = 'worker' ORDER BY u.name", [$t['id']]);
        foreach ($t['members'] as &$m) {
            $m['photo'] = file_url($m['photo']);
        }
        unset($m);
    }
    unset($t);
    $teamIds = array_map(function ($t) { return (int) $t['id']; }, $teams);
    $cars = all(
        'SELECT c.*, u.name AS customer FROM cars c JOIN users u ON u.id = c.customer_id
         WHERE c.active = 1 AND (c.site_id = ?' . ($teamIds ? ' OR c.team_id IN (' . implode(',', $teamIds) . ')' : '') . ') ORDER BY c.slot, c.plate',
        [$site['id']]
    );
    $places = $cap * max(1, count($teams));
    $slots = [];
    foreach (slot_list() as $s) {
        $slots[$s] = ['slot' => $s, 'label' => slot_label($s), 'cars' => [], 'capacity' => $places];
    }
    $other = [];
    foreach ($cars as $c) {
        $row = [
            'id' => (int) $c['id'], 'plate' => $c['plate'], 'model' => trim(($c['make'] ?? '') . ' ' . $c['model']),
            'customer' => $c['customer'], 'customer_id' => (int) $c['customer_id'], 'slot' => $c['slot'],
            'team_id' => $c['team_id'] ? (int) $c['team_id'] : null, 'photo' => file_url(car_photo_id($c)), 'parking' => $c['parking'],
            'body_label' => body_label($c['body_type'] ?? null),
        ];
        if (isset($slots[$c['slot']])) {
            $slots[$c['slot']]['cars'][] = $row;
        } else {
            $other[] = $row;
        }
    }
    foreach ($slots as &$s) {
        $s['used'] = count($s['cars']);
        $s['left'] = max(0, $s['capacity'] - $s['used']);
    }
    unset($s);
    return [
        'site' => $site,
        'teams' => $teams,
        'capacity' => $cap,
        'slots' => array_values($slots),
        'unslotted' => $other,
        'totals' => ['cars' => count($cars), 'places' => $places * count($slots), 'free' => array_sum(array_column($slots, 'left'))],
        'perfumes' => all('SELECT id, name FROM perfumes WHERE active = 1 ORDER BY sort, name'),
        'team_max_cars' => TEAM_MAX_CARS,
        'slot_minutes' => SLOT_MINUTES,
        'supervisor' => $site['supervisor_id'] ? val('SELECT name FROM users WHERE id = ?', [$site['supervisor_id']]) : null,
        'body_types' => body_types(),
    ];
}

/** Gives a car a new regular daily time; the customer and the team are told. */
function api_a_car_slot(array $in, string $method): array
{
    post_only($method);
    $car = car_row((int) ($in['car_id'] ?? 0));
    if (!$car) {
        fail('Car not found.', 404);
    }
    $slot = (string) ($in['slot'] ?? '');
    if (!in_array($slot, slot_list(), true)) {
        fail('Choose a time from the list.', 422, 'slot');
    }
    if ($slot === $car['slot']) {
        return ['car' => car_view($car)];
    }
    check_slot_room($car['team_id'] ? (int) $car['team_id'] : null, $slot, (int) $car['id']);
    tx(function () use ($car, $slot) {
        q('UPDATE cars SET slot = ? WHERE id = ?', [$slot, $car['id']]);
        q('DELETE FROM slot_overrides WHERE car_id = ? AND date >= ?', [$car['id'], today()]);
        q("UPDATE visits SET slot = ? WHERE car_id = ? AND date >= ? AND status = 'scheduled' AND kind = 'daily'", [$slot, $car['id'], today()]);
    });
    notify((int) $car['customer_id'], 'schedule', 'Your daily cleaning time is now ' . slot_label($slot), $car['plate'] . ' will be cleaned at ' . slot_label($slot) . ' every service day, starting ' . (date('H:i') < $slot ? 'today' : 'tomorrow') . '.', 'today');
    if ($car['team_id']) {
        notify_team((int) $car['team_id'], 'schedule', $car['plate'] . ' moved to ' . slot_label($slot), 'It was at ' . slot_label($car['slot']) . '. Your car list is updated.', 'today');
    }
    sync_car_visits((int) $car['id']);
    audit('car.slot', 'Car ' . $car['id'] . ' ' . $car['slot'] . ' to ' . $slot);
    return ['car' => car_view(car_row((int) $car['id']))];
}

/** Adds a new customer and their first car in an area, at a chosen daily time, in one step. */
function api_a_customer_quick(array $in, string $method): array
{
    post_only($method);
    $siteId = in_int($in, 'site_id', 'an area', 1);
    $site = one('SELECT * FROM sites WHERE id = ?', [$siteId]);
    if (!$site) {
        fail('Area not found.', 404);
    }
    $plate = strtoupper(preg_replace('/\s+/', '-', in_str($in, 'plate', 'the number plate', 16)));
    in_str($in, 'model', 'the model', 60);
    in_body_type($in);
    if (val('SELECT 1 FROM cars WHERE upper(plate) = ? AND active = 1', [$plate])) {
        fail('Another active car already has this number plate.', 422, 'plate');
    }
    $slot = (string) ($in['slot'] ?? '');
    if (!in_array($slot, slot_list(), true)) {
        fail('Choose a cleaning time.', 422, 'slot');
    }
    $teamId = area_team_with_room($siteId, 0, $slot);
    check_slot_room($teamId, $slot);
    $in['area'] = $site['name'];
    return tx(function () use ($in, $siteId) {
        $cust = api_a_customer_save($in, 'POST');
        $car = api_a_car_save(array_merge($in, ['customer_id' => $cust['id'], 'site_id' => $siteId, 'team_id' => '']), 'POST');
        return ['id' => $cust['id'], 'invite' => $cust['invite'], 'car' => $car['car']];
    });
}
