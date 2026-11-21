<?php
/**
 * Starting data for a new install.
 * - default_areas() and default_perfumes() run on every install: HEXAGON's real areas and a perfume list.
 * - seed_sample_data() is optional: teams, staff, customers, cars, history and invoices to try every screen.
 *   Everything it creates is listed in the 'sample_data' setting and removed by clear_sample_data().
 */

define('HX_SAMPLE_PASSWORD', 'hexagon-demo');

/** The areas HEXAGON works in. Pins are approximate: set the exact pin in Admin > Areas and teams. */
function default_areas(): array
{
    if ((int) val('SELECT COUNT(*) FROM sites') > 0) {
        return array_map('intval', array_column(all('SELECT id FROM sites ORDER BY id'), 'id'));
    }
    $areas = [
        ['Falcon AFOHS', 24.8754, 67.1380],
        ['Saima Apartments', 24.8925, 67.1585],
        ['Metropolis Apartments', 24.8968, 67.1622],
        ['Falaknaaz Dynasty Apartments', 24.8890, 67.1490],
    ];
    $ids = [];
    foreach ($areas as $a) {
        $ids[] = insert('sites', ['name' => $a[0], 'address' => 'Approximate pin. Stand at the entrance and use "Use my location" to set it exactly.', 'lat' => $a[1], 'lng' => $a[2], 'radius' => 250, 'active' => 1]);
    }
    return $ids;
}

function default_perfumes(): void
{
    if ((int) val('SELECT COUNT(*) FROM perfumes') > 0) {
        return;
    }
    $list = [
        ['Fresh Linen', 'Clean cotton, light and airy', 205],
        ['Oud', 'Warm, woody and rich', 28],
        ['Ocean Breeze', 'Cool sea air with a hint of citrus', 188],
        ['Green Apple', 'Crisp and bright', 96],
        ['Vanilla', 'Soft and sweet', 42],
        ['New Car', 'That showroom smell', 260],
    ];
    foreach ($list as $i => $p) {
        insert('perfumes', ['name' => $p[0], 'note' => $p[1], 'hue' => $p[2], 'active' => 1, 'sort' => $i]);
    }
}

function sample_photo(string $name, ?int $carId, int $userId, string $kind): ?int
{
    $src = HX_ROOT . '/images/demo/' . $name;
    if (!is_file($src)) {
        return null;
    }
    $rel = 'uploads/sample/' . $name;
    $dest = hx_data_dir() . '/' . $rel;
    if (!is_dir(dirname($dest))) {
        @mkdir(dirname($dest), 0700, true);
    }
    if (!is_file($dest)) {
        @copy($src, $dest);
    }
    return insert('files', ['user_id' => $userId, 'car_id' => $carId, 'kind' => $kind, 'path' => $rel, 'mime' => 'image/jpeg', 'size' => (int) @filesize($dest), 'created_at' => now()]);
}

function seed_sample_data(): array
{
    return tx(function () {
        return seed_sample_rows();
    });
}

function seed_sample_rows(): array
{
    $made = ['users' => [], 'sites' => [], 'teams' => [], 'partners' => []];
    $pass = password_hash(HX_SAMPLE_PASSWORD, PASSWORD_DEFAULT);
    $today = today();
    $monthStart = date('Y-m-01');
    $areaIds = default_areas();
    $areaNames = [];
    foreach ($areaIds as $aid) {
        $areaNames[$aid] = val('SELECT name FROM sites WHERE id = ?', [$aid]);
    }

    // One team of two per area.
    $staffNames = [['Usman Ali', 'Bilal Khan'], ['Imran Shah', 'Sajid Mehmood'], ['Kashif Raza', 'Naveed Akhtar'], ['Faisal Iqbal', 'Tariq Hussain']];
    $teamOf = [];
    $teamStaff = [];
    $n = 0;
    foreach ($areaIds as $i => $aid) {
        $short = explode(' ', $areaNames[$aid])[0];
        $tid = insert('teams', ['name' => $short . ' team', 'site_id' => $aid, 'active' => 1]);
        $made['teams'][] = $tid;
        $teamOf[$aid] = $tid;
        foreach ($staffNames[$i % 4] as $k => $name) {
            $n++;
            $uid = insert('users', ['role' => 'employee', 'name' => $name, 'phone' => '9230000002' . str_pad((string) $n, 2, '0', STR_PAD_LEFT), 'email' => null, 'pass_hash' => $pass, 'status' => 'active', 'created_at' => now()]);
            $made['users'][] = $uid;
            $teamStaff[$tid][] = $uid;
            $verified = !($i === 1 && $k === 1);
            $join = date('Y-m-d', strtotime('-' . (3 + $n * 2) . ' months'));
            insert('employees', [
                'user_id' => $uid, 'code' => sprintf('HX-%03d', $n), 'team_id' => $tid, 'site_id' => $aid, 'job_title' => $k === 0 ? 'Team lead, car care' : 'Car care specialist',
                'cnic' => '42101-' . str_pad((string) (1234500 + $n * 731), 7, '0', STR_PAD_LEFT) . '-' . ($n % 9 + 1), 'dob' => (1990 + $n) . '-0' . (1 + $n % 9) . '-1' . ($n % 9),
                'address' => 'Sample address, Karachi', 'emergency_name' => 'Sample contact', 'emergency_phone' => '9230000003' . str_pad((string) $n, 2, '0', STR_PAD_LEFT),
                'join_date' => $join, 'salary' => $k === 0 ? 40000 : 35000, 'police_status' => $verified ? 'verified' : 'pending',
                'police_ref' => $verified ? 'KHI-PV-' . (52310 + $n * 47) : null, 'police_date' => $verified ? date('Y-m-d', strtotime($join . ' -12 days')) : null,
            ]);
        }
    }
    // Two supervisors: not part of any team, paid a fixed monthly salary. Haris has the first two areas, Asad the others.
    $sups = [['Haris Siddiqui', '923000000209', 'HX-009', 60000], ['Asad Mirza', '923000000210', 'HX-010', 55000]];
    foreach ($sups as $si => $sp) {
        $sup = insert('users', ['role' => 'employee', 'name' => $sp[0], 'phone' => $sp[1], 'email' => null, 'pass_hash' => $pass, 'status' => 'active', 'created_at' => now()]);
        $made['users'][] = $sup;
        insert('employees', ['user_id' => $sup, 'code' => $sp[2], 'team_id' => null, 'site_id' => null, 'kind' => 'supervisor', 'job_title' => 'Supervisor', 'join_date' => date('Y-m-d', strtotime('-' . (14 - $si * 5) . ' months')), 'salary' => $sp[3],
            'police_status' => 'verified', 'police_ref' => 'KHI-PV-' . (51877 + $si * 233), 'police_date' => date('Y-m-d', strtotime('-' . (15 - $si * 5) . ' months')), 'address' => 'Sample address, Karachi']);
        foreach (array_slice($areaIds, $si * 2, 2) as $aid) {
            q('UPDATE sites SET supervisor_id = ? WHERE id = ?', [$sup, $aid]);
        }
    }

    $first = ['Rayyan', 'Hamza', 'Daniyal', 'Musab', 'Taha', 'Roshan', 'Shahzaib', 'Arham', 'Zayd', 'Hashir', 'Sameer', 'Ayan', 'Uzair', 'Saad', 'Shahveer', 'Maarij', 'Zohair', 'Haris', 'Ahmed', 'Ali',
        'Omar', 'Fahad', 'Adeel', 'Kamran', 'Asad', 'Bilal', 'Hassan', 'Junaid', 'Salman', 'Waqas', 'Ayesha', 'Fatima', 'Hira', 'Sana', 'Mahnoor', 'Zainab', 'Areeba', 'Iqra', 'Mariam', 'Noor'];
    $last = ['Chaudhry', 'Ahmed', 'Javed', 'Latif', 'Jamil', 'Baig', 'Abbasi', 'Qureshi', 'Siddiqui', 'Malik', 'Sheikh', 'Rizvi', 'Farooqui', 'Hashmi', 'Mirza', 'Kazmi', 'Zaidi', 'Khan', 'Memon', 'Ansari'];
    // Make, model and body type; a mix of the cars HEXAGON's buildings actually have.
    $models = [['Honda', 'Civic', 'sedan'], ['GWM', 'Haval H6', 'crossover'], ['Suzuki', 'Alto', 'hatchback'], ['Toyota', 'Land Cruiser', 'suv'], ['Toyota', 'Corolla', 'sedan'], ['Toyota', 'Fortuner', 'suv'], ['Suzuki', 'Swift', 'hatchback'], ['KIA', 'Sportage', 'crossover'], ['Hyundai', 'Tucson', 'crossover'],
        ['Honda', 'City', 'sedan'], ['Deepal', 'S05', 'crossover'], ['Toyota', 'Yaris', 'sedan'], ['BYD', 'Atto 2', 'hatchback'], ['KIA', 'Sorento', 'suv'], ['Suzuki', 'Cultus', 'hatchback'], ['Chery', 'Tiggo 8', 'suv'], ['Toyota', 'Prado', 'suv'], ['BYD', 'Atto 3', 'crossover'], ['MG', 'HS', 'crossover']];
    $colors = ['White', 'Grey', 'Black', 'Silver', 'Blue', 'White', 'Black', 'Pearl white', 'Grey', 'Green'];
    $photoFor = function ($color) {
        if (in_array($color, ['Black', 'Blue', 'Green'], true)) {
            return 'after-3.jpg';
        }
        return in_array($color, ['Grey', 'Silver'], true) ? 'after-2.jpg' : 'after-1.jpg';
    };
    $letters = ['BRT', 'BNP', 'AYK', 'BXL', 'BKR', 'AWS', 'BZM', 'BLA', 'BMK', 'AVR', 'BHT', 'AXP', 'BJD', 'BQS', 'BFE'];
    $perfumes = array_map('intval', array_column(all('SELECT id FROM perfumes ORDER BY sort'), 'id'));
    $slots = slot_list();
    $carsPerArea = [44, 46, 42, 40];
    $carPhoto = function ($name, $carId, $uid) {
        return sample_photo($name, $carId, $uid, 'car');
    };

    $special = [
        'rayyan' => ['Rayyan Chaudhry', '923000000101', 'rayyan.sample@example.com', 'full'],
        'hamza' => ['Hamza Ahmed', '923000000102', 'hamza.sample@example.com', 'ending'],
        'daniyal' => ['Daniyal Javed', '923000000103', 'daniyal.sample@example.com', 'full'],
        'musab' => ['Musab Latif', '923000000104', 'musab.sample@example.com', 'full'],
        'taha' => ['Taha Jamil', '923000000105', 'taha.sample@example.com', 'overdue'],
        'roshan' => ['Roshan Baig', '923000000106', 'roshan.sample@example.com', 'full'],
    ];
    $instructions = ['Please keep the mufflers extra clean.', 'Dark paint: microfibre only, light pressure please.', 'Clean the rims properly.', 'Wipe the door sills.', null, null, null, null, null, null, null];

    $allCars = [];
    $customerSeq = 0;
    $plateSeq = 100;
    $prev = date('Y-m-d', strtotime('-1 month', strtotime($monthStart)));
    foreach ($areaIds as $ai => $aid) {
        $tid = $teamOf[$aid];
        $want = $carsPerArea[$ai % 4];
        $carsHere = 0;
        while ($carsHere < $want) {
            $customerSeq++;
            $key = array_keys($special)[$customerSeq - 1] ?? null;
            if ($key) {
                [$name, $phone, $email, $kind] = $special[$key];
            } else {
                $name = $first[$customerSeq % count($first)] . ' ' . $last[($customerSeq * 7) % count($last)];
                $phone = '92300000' . str_pad((string) (1000 + $customerSeq), 4, '0', STR_PAD_LEFT);
                $email = null;
                $kind = $customerSeq % 23 === 0 ? 'overdue' : 'full';
            }
            $uid = insert('users', ['role' => 'customer', 'name' => $name, 'phone' => $phone, 'email' => $email, 'pass_hash' => $pass, 'status' => 'active', 'created_at' => now()]);
            $made['users'][] = $uid;
            $subEnd = date('Y-m-t');
            if ($kind === 'ending') {
                $subEnd = add_days($today, 3);
            } elseif ($kind === 'overdue') {
                // Taha is 9 days late (in the grace period, one fine); the others are 20 days late (suspended).
                $subEnd = add_days($today, $key === 'taha' ? -9 : -20);
            }
            insert('customers', [
                'user_id' => $uid, 'address' => 'Sample address, ' . $areaNames[$aid], 'area' => $areaNames[$aid],
                'sub_start' => date('Y-m-d', strtotime('-' . (2 + $customerSeq % 5) . ' months', strtotime($monthStart))), 'sub_end' => $subEnd,
                'referral_code' => strtoupper(substr(explode(' ', $name)[0], 0, 6)) . (20 + $customerSeq % 70), 'auto_renew' => 1,
            ]);
            $numCars = ($key === 'hamza' || $customerSeq % 9 === 0) ? 2 : 1;
            for ($k = 0; $k < $numCars && $carsHere < $want; $k++) {
                $m = $models[($customerSeq + $k * 5) % count($models)];
                if ($key === 'rayyan') {
                    $m = ['Honda', 'Civic', 'sedan'];
                }
                $color = $key === 'rayyan' ? 'White' : $colors[($customerSeq + $k) % count($colors)];
                $plateSeq += 37;
                $plate = $letters[($plateSeq / 37) % count($letters)] . '-' . str_pad((string) ($plateSeq % 900 + 100), 3, '0', STR_PAD_LEFT);
                // One car in each 10-minute slot, spread over the day so some times stay free.
                $slot = $slots[intdiv($carsHere * count($slots), $want)];
                $cid = insert('cars', [
                    'customer_id' => $uid, 'plate' => $plate, 'make' => $m[0], 'model' => $m[1], 'body_type' => $m[2], 'color' => $color, 'year' => 2022 + ($customerSeq % 5),
                    'site_id' => $aid, 'parking' => ['Basement 1', 'Basement 2', 'Ground floor', 'Level 1'][($customerSeq + $k) % 4] . ', bay ' . (($customerSeq * 3 + $k) % 60 + 1),
                    'team_id' => $tid, 'slot' => $slot, 'interior_days' => '',
                    'perfume_id' => $perfumes ? $perfumes[($customerSeq + $k) % count($perfumes)] : null, 'instructions' => $instructions[($customerSeq + $k) % count($instructions)],
                    'last_interior' => add_days($today, -(($customerSeq + $k) % 7) - 1) . ' 06:20:00', 'active' => 1, 'created_at' => now(),
                ]);
                q('UPDATE cars SET photo = ? WHERE id = ?', [$carPhoto($photoFor($color), $cid, $teamStaff[$tid][0]), $cid]);
                $allCars[] = ['id' => $cid, 'team' => $tid, 'customer' => $uid, 'key' => $key];
                $carsHere++;
            }
            // Last month paid; this month paid (or overdue).
            $inv = create_invoice($uid, ['period_start' => $prev, 'issue_date' => add_days($prev, -3), 'due_date' => add_days($prev, -1)]);
            q("UPDATE invoices SET status = 'paid', method = 'bank', paid_at = ? WHERE id = ?", [add_days($prev, -2) . ' 11:05:00', $inv['id']]);
            $inv2 = create_invoice($uid, ['period_start' => $monthStart, 'issue_date' => add_days($monthStart, -3), 'due_date' => add_days($monthStart, -1)]);
            if ($kind === 'overdue') {
                // The unpaid renewal starts the day after the paid month; the overdue notice went out the next day.
                $pStart = add_days($subEnd, 1);
                q('DELETE FROM invoices WHERE id = ?', [$inv2['id']]);
                $inv2 = create_invoice($uid, ['period_start' => $pStart, 'issue_date' => add_days($subEnd, -3), 'due_date' => $subEnd, 'auto' => true]);
                q('UPDATE invoices SET overdue_notified_at = ? WHERE id = ?', [$pStart . ' 09:00:00', $inv2['id']]);
            } else {
                q("UPDATE invoices SET status = 'paid', method = ?, paid_at = ?, wa_sent_at = ? WHERE id = ?", [['jazzcash', 'cash', 'easypaisa', 'bank'][$customerSeq % 4], add_days($monthStart, $customerSeq % 3) . ' 18:40:00', add_days($monthStart, -3) . ' 10:00:00', $inv2['id']]);
            }
        }
    }

    // Ten working days of history; photos on the last two days.
    $d = add_days($today, -1);
    $day = 0;
    while ($day < 10) {
        if (is_service_day($d)) {
            foreach ($allCars as $idx => $c) {
                $car = car_row($c['id']);
                $staff = $teamStaff[$c['team']];
                $emp = $staff[($idx + $day) % 2];
                // Ten minutes a car: a minute or two after the slot starts, about eight minutes of cleaning.
                $start = $d . ' ' . date('H:i:s', strtotime('2000-01-01 ' . $car['slot'] . ':00') + 60 * (($idx * 3 + $day) % 2));
                $end = date('Y-m-d H:i:s', strtotime($start) + 60 * (7 + ($idx + $day) % 3));
                // Interior cleans the customers booked: about one a week each, and one for Rayyan earlier this month.
                $interiorDue = (($idx + $day) % 6 === 0 || ($c['key'] === 'rayyan' && $day === 2)) ? 1 : 0;
                if ($interiorDue) {
                    insert('interior_requests', ['car_id' => $c['id'], 'date' => $d, 'created_at' => add_days($d, -2) . ' 20:00:00']);
                }
                $absent = ($idx * 7 + $day) % 53 === 0;
                $interiorDone = $interiorDue ? ((($idx + $day) % 29 === 0) ? 0 : 1) : null;
                $rating = (!$absent && ($idx + $day) % 3 !== 0) ? [5, 5, 4, 5, 5, 4, 5, 3, 5, 5][($idx + $day * 2) % 10] : null;
                $vid = insert('visits', [
                    'car_id' => $c['id'], 'date' => $d, 'kind' => 'daily', 'slot' => $car['slot'], 'team_id' => $c['team'], 'status' => $absent ? 'absent' : 'done',
                    'interior_due' => $interiorDue, 'interior_done' => $absent ? null : $interiorDone,
                    'interior_note' => $interiorDone === 0 ? 'Keys were not available' : null, 'employee_id' => $emp,
                    'arrived_at' => $start, 'started_at' => $absent ? null : $start, 'finished_at' => $absent ? null : $end,
                    'rating' => $rating, 'rating_note' => $rating === 3 ? 'Tyres could be glossier.' : null, 'rated_at' => $rating ? $end : null,
                ]);
                if ($day < 2 && $idx % 4 === 0) {
                    if ($absent) {
                        q('UPDATE visits SET absent_photo = ? WHERE id = ?', [sample_photo('absent.jpg', $c['id'], $emp, 'absent'), $vid]);
                    } else {
                        $col = (int) $car['photo'] ? (string) val('SELECT path FROM files WHERE id = ?', [$car['photo']]) : 'after-1.jpg';
                        $num = preg_match('/after-(\d)/', $col, $mm) ? $mm[1] : '1';
                        q('UPDATE visits SET before_photo = ?, after_photo = ? WHERE id = ?', [sample_photo('before-' . $num . '.jpg', $c['id'], $emp, 'before'), sample_photo('after-' . $num . '.jpg', $c['id'], $emp, 'after'), $vid]);
                    }
                }
                if ($interiorDone === 1) {
                    q('UPDATE cars SET last_interior = ? WHERE id = ? AND (last_interior IS NULL OR last_interior < ?)', [$end, $c['id'], $end]);
                }
            }
            foreach ($teamStaff as $tid => $staff) {
                $site = (int) val('SELECT site_id FROM teams WHERE id = ?', [$tid]);
                $s = one('SELECT lat, lng FROM sites WHERE id = ?', [$site]);
                foreach ($staff as $k => $eid) {
                    $mins = 46 + ($k * 5 + $day * 3) % 16;
                    $in = date('Y-m-d H:i:s', strtotime($d . ' 04:00:00') + $mins * 60);
                    insert('attendance', ['employee_id' => $eid, 'date' => $d, 'site_id' => $site, 'in_at' => $in, 'in_lat' => $s['lat'] + 0.0003, 'in_lng' => $s['lng'] - 0.0002, 'in_acc' => 12, 'in_dist' => 30 + $k * 11, 'out_at' => $d . ' 14:0' . (2 + $k * 3) . ':00', 'out_lat' => $s['lat'], 'out_lng' => $s['lng'], 'out_acc' => 15, 'out_dist' => 14 + $k * 6]);
                }
            }
            $day++;
        }
        $d = add_days($d, -1);
    }

    // Today: the first car is already done (Rayyan's Civic), so the customer home shows a finished clean.
    $rayyan = array_values(array_filter($allCars, function ($c) {
        return $c['key'] === 'rayyan';
    }))[0] ?? $allCars[0];
    // Upcoming interior cleans: some cars today, about a third later this week, and Rayyan in two working days.
    foreach ($allCars as $idx => $c) {
        $days = [];
        if ($idx % 8 === 3) {
            $days[] = $today;
        }
        if ($idx % 3 === 0) {
            $days[] = next_service_day(add_days($today, 1 + $idx % 5));
        }
        if ($c['key'] === 'rayyan') {
            $days = [next_service_day(add_days(next_service_day(add_days($today, 1)), 1))];
        }
        foreach ($days as $bd) {
            if (is_service_day($bd)) {
                q('INSERT OR IGNORE INTO interior_requests (car_id, date, created_at) VALUES (?, ?, ?)', [$c['id'], $bd, now()]);
            }
        }
    }
    if (is_service_day($today)) {
        ensure_visits($today, true);
        $v = one("SELECT * FROM visits WHERE car_id = ? AND date = ? AND kind = 'daily'", [$rayyan['id'], $today]);
        if ($v) {
            $emp = $teamStaff[$rayyan['team']][0];
            q("UPDATE visits SET status = 'done', employee_id = ?, arrived_at = ?, started_at = ?, finished_at = ?, before_photo = ?, after_photo = ?, interior_done = CASE WHEN interior_due = 1 THEN 1 ELSE NULL END WHERE id = ?", [$emp, $today . ' 05:01:00', $today . ' 05:01:00', $today . ' 05:09:00', sample_photo('before-1.jpg', $rayyan['id'], $emp, 'before'), sample_photo('after-1.jpg', $rayyan['id'], $emp, 'after'), $v['id']]);
        }
    }
    // Requests waiting for the admin.
    $firstTeam = $teamOf[$areaIds[0]];
    $secondTeam = $teamOf[$areaIds[1] ?? $areaIds[0]];
    insert('advances', ['employee_id' => $teamStaff[$firstTeam][0], 'amount' => 5000, 'date' => add_days($today, -6), 'month' => date('Y-m'), 'note' => 'Family expense', 'created_by' => null, 'created_at' => now()]);
    insert('advances', ['employee_id' => $teamStaff[$secondTeam][0], 'amount' => 3000, 'date' => add_days($today, -2), 'month' => date('Y-m'), 'note' => null, 'created_by' => null, 'created_at' => now()]);
    insert('leaves', ['employee_id' => $teamStaff[$firstTeam][1], 'date' => next_service_day(add_days($today, 10)), 'reason' => 'Cousin\'s wedding', 'status' => 'pending', 'created_at' => now()]);
    // A pressure wash recommended for Rayyan's car, so the customer sees it at the top of Today.
    $pCar = $rayyan;
    insert('pressure_recs', ['car_id' => $pCar['id'], 'visit_id' => null, 'employee_id' => $teamStaff[$pCar['team']][0], 'note' => 'Mud on the lower doors and wheel arches after the rain.', 'photo' => null, 'status' => 'open', 'created_at' => add_days($today, -1) . ' 09:20:00']);

    $partners = [
        ['pressure', 'Sample: Shine Point service station', 'Shahrah-e-Faisal', '20% off any car wash', 'Every visit, as many times as you like. Sample listing: replace it with a real partner in Admin > Perks.', null],
        ['mechanic', 'Sample: Torque Point workshop', 'Shahrah-e-Faisal', '30% off all mechanical work', 'Every visit, as many times as you like. Sample listing: replace it with a real partner in Admin > Perks.', null],
        ['pressure', 'Sample: Seaview wash station', 'Clifton', 'Underbody wash at half price', 'Sample listing: replace it with a real partner in Admin > Perks.', null],
        ['mechanic', 'Sample: Precision auto works', 'Tariq Road', '10% off parts and labour', 'Sample listing: replace it with a real partner in Admin > Perks.', null],
    ];
    foreach ($partners as $i => $p) {
        $made['partners'][] = insert('partners', ['kind' => $p[0], 'name' => $p[1], 'area' => $p[2], 'offer' => $p[3], 'details' => $p[4], 'phone' => '923000000' . (301 + $i), 'map_url' => null, 'code' => $p[5], 'active' => 1, 'sort' => $i]);
    }

    // Pay examples for the Falcon team this month: two complaints from Rayyan (the second costs the repeat rate),
    // one resolved; one complaint for the other cleaner; two late clock-ins, an approved day off and an absence.
    $monthStart = date('Y-m-01');
    $falconStaff = $teamStaff[$rayyan['team']];
    $done = all("SELECT * FROM visits WHERE car_id = ? AND status = 'done' AND date < ? AND date >= ? ORDER BY date DESC LIMIT 2", [$rayyan['id'], $today, max($monthStart, add_days($today, -7))]);
    $texts = ['The rims were still dusty and the side mirrors were not wiped.', 'Water marks on the rear window again.'];
    foreach (array_reverse($done) as $i => $v) {
        insert('complaints', ['customer_id' => $rayyan['customer'], 'car_id' => $rayyan['id'], 'visit_id' => $v['id'], 'employee_id' => $v['employee_id'], 'team_id' => $v['team_id'], 'text' => $texts[$i],
            'status' => $i === 0 ? 'resolved' : 'open', 'resolved_role' => $i === 0 ? 'customer' : null, 'resolved_by' => $i === 0 ? $rayyan['customer'] : null,
            'resolved_at' => $i === 0 ? add_days($v['date'], 1) . ' 10:20:00' : null, 'created_at' => $v['date'] . ' 09:1' . $i . ':00']);
    }
    $other = one("SELECT v.* FROM visits v WHERE v.team_id = ? AND v.status = 'done' AND v.employee_id = ? AND v.car_id != ? AND v.date < ? AND v.date >= ? ORDER BY v.date DESC LIMIT 1", [$rayyan['team'], $falconStaff[1], $rayyan['id'], $today, $monthStart]);
    if ($other) {
        $ocar = one('SELECT * FROM cars WHERE id = ?', [$other['car_id']]);
        insert('complaints', ['customer_id' => $ocar['customer_id'], 'car_id' => $ocar['id'], 'visit_id' => $other['id'], 'employee_id' => $other['employee_id'], 'team_id' => $other['team_id'], 'text' => 'Interior was skipped but my keys were with the guard.', 'status' => 'open', 'created_at' => $other['date'] . ' 11:05:00']);
    }
    $days = array_column(all('SELECT date FROM attendance WHERE employee_id = ? AND date >= ? AND date < ? ORDER BY date', [$falconStaff[0], $monthStart, $today]), 'date');
    if (count($days) >= 4) {
        q('UPDATE attendance SET in_at = ? WHERE employee_id = ? AND date = ?', [$days[0] . ' 05:32:00', $falconStaff[0], $days[0]]);
        q('UPDATE attendance SET in_at = ? WHERE employee_id = ? AND date = ?', [$days[2] . ' 05:41:00', $falconStaff[0], $days[2]]);
        q('DELETE FROM attendance WHERE employee_id = ? AND date = ?', [$falconStaff[0], $days[3]]);
        insert('leaves', ['employee_id' => $falconStaff[0], 'date' => $days[3], 'reason' => 'Family wedding', 'status' => 'approved', 'decided_at' => now(), 'created_at' => add_days($days[3], -9) . ' 08:00:00']);
    }
    $bdays = array_column(all('SELECT date FROM attendance WHERE employee_id = ? AND date >= ? AND date < ? ORDER BY date', [$falconStaff[1], $monthStart, $today]), 'date');
    if (count($bdays) >= 2) {
        q('DELETE FROM attendance WHERE employee_id = ? AND date = ?', [$falconStaff[1], $bdays[1]]);
    }

    set_setting('sample_data', json_encode($made));
    return $made;
}

function clear_sample_data(): void
{
    $made = json_decode((string) setting('sample_data', ''), true);
    if (!is_array($made)) {
        return;
    }
    tx(function () use ($made) {
        foreach ($made['users'] ?? [] as $uid) {
            q('DELETE FROM invoices WHERE customer_id = ?', [$uid]);
            q('DELETE FROM night_requests WHERE customer_id = ?', [$uid]);
            q('DELETE FROM payroll WHERE employee_id = ?', [$uid]);
            q('DELETE FROM advances WHERE employee_id = ?', [$uid]);
            q('DELETE FROM leaves WHERE employee_id = ?', [$uid]);
            q('DELETE FROM attendance WHERE employee_id = ?', [$uid]);
            q('DELETE FROM visits WHERE employee_id = ? OR car_id IN (SELECT id FROM cars WHERE customer_id = ?)', [$uid, $uid]);
            q('DELETE FROM pressure_recs WHERE car_id IN (SELECT id FROM cars WHERE customer_id = ?)', [$uid]);
            q('DELETE FROM complaints WHERE customer_id = ? OR employee_id = ?', [$uid, $uid]);
            q('DELETE FROM pay_adjustments WHERE employee_id = ?', [$uid]);
            q('DELETE FROM interior_requests WHERE car_id IN (SELECT id FROM cars WHERE customer_id = ?)', [$uid]);
            q('DELETE FROM files WHERE user_id = ? OR car_id IN (SELECT id FROM cars WHERE customer_id = ?)', [$uid, $uid]);
            q('DELETE FROM users WHERE id = ?', [$uid]);
        }
        foreach ($made['partners'] ?? [] as $id) {
            q('DELETE FROM partners WHERE id = ?', [$id]);
        }
        foreach ($made['teams'] ?? [] as $id) {
            q('UPDATE employees SET team_id = NULL WHERE team_id = ?', [$id]);
            q('UPDATE cars SET team_id = NULL WHERE team_id = ?', [$id]);
            q('DELETE FROM teams WHERE id = ?', [$id]);
        }
        // The four areas are real and stay.
        q("DELETE FROM settings WHERE key = 'sample_data'");
    });
    setting('__reset');
    $dir = hx_data_dir() . '/uploads/sample';
    if (is_dir($dir)) {
        foreach (glob($dir . '/*') ?: [] as $f) {
            @unlink($f);
        }
        @rmdir($dir);
    }
}
