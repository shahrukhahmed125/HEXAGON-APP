<?php
/** SQLite access, the schema and app settings. */

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }
    $file = hx_data_dir() . '/hexagon.sqlite';
    $pdo = new PDO('sqlite:' . $file);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->exec('PRAGMA busy_timeout = 8000');
    $pdo->exec('PRAGMA foreign_keys = ON');
    try {
        $pdo->exec('PRAGMA journal_mode = WAL');
    } catch (Throwable $e) {
        // Some network file systems refuse WAL; the default journal still works.
    }
    return $pdo;
}

function q(string $sql, array $params = []): PDOStatement
{
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st;
}

function one(string $sql, array $params = []): ?array
{
    $row = q($sql, $params)->fetch();
    return $row === false ? null : $row;
}

function all(string $sql, array $params = []): array
{
    return q($sql, $params)->fetchAll();
}

function val(string $sql, array $params = [])
{
    $v = q($sql, $params)->fetchColumn();
    return $v === false ? null : $v;
}

function insert(string $table, array $row): int
{
    $cols = array_keys($row);
    $sql = 'INSERT INTO ' . $table . ' (' . implode(', ', $cols) . ') VALUES (' . implode(', ', array_fill(0, count($cols), '?')) . ')';
    q($sql, array_values($row));
    return (int) db()->lastInsertId();
}

function update_row(string $table, array $row, string $where, array $params = []): int
{
    if (!$row) {
        return 0;
    }
    $sets = [];
    foreach (array_keys($row) as $col) {
        $sets[] = $col . ' = ?';
    }
    $st = q('UPDATE ' . $table . ' SET ' . implode(', ', $sets) . ' WHERE ' . $where, array_merge(array_values($row), $params));
    return $st->rowCount();
}

function tx(callable $fn)
{
    $pdo = db();
    if ($pdo->inTransaction()) {
        return $fn();
    }
    $pdo->beginTransaction();
    try {
        $out = $fn();
        $pdo->commit();
        return $out;
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

/* ---------- Settings ---------- */

/** Terms printed on every invoice and receipt (editable in Settings > Prices and billing). */
function default_invoice_terms(): array
{
    return [
        'Payment screenshot must be shared once done.',
        'The company won’t be responsible for the loss of documents or personal effects.',
        'The company assumes no liability for vehicle body damage, scratches, or mechanical issues. Please inspect your vehicle immediately following service.',
        'Company’s personnel are strictly prohibited from operating, driving, or moving customer vehicles.',
        'Late Payment Penalty: A fine of Rs 500 will apply for every 7 days of a notified payment delay.',
        'Service Discontinuation: Service will be automatically suspended after 15 days of overdue payment.',
        'Reinstatement: Overdue monthly fees and accrued penalties must be settled in full to reactivate daily service.',
    ];
}

function settings_defaults(): array
{
    return [
        'business_name' => 'HEXAGON',
        'business_tagline' => 'Showroom shine. Six days a week.',
        'business_phone' => '033-99-111-297',
        'whatsapp' => '923399111297',
        'business_email' => '',
        'business_address' => 'Karachi, Pakistan',
        'website' => 'https://www.hexagoncarcare.pk',
        'app_url' => '',
        'support_hours' => '6:00 am to 6:00 pm',
        'plan_prices' => '{"1":4000,"2":7000,"3":10000}',
        'extra_car_price' => '3300',
        'late_fee' => '500',
        'late_fee_days' => '7',
        'suspend_after_days' => '15',
        'pay_bank' => '',
        'pay_jazzcash' => '',
        'pay_easypaisa' => '',
        'invoice_prefix' => 'HX',
        'invoice_lead_days' => '3',
        'reminder_days' => '3',
        'invoice_terms' => implode("\n", default_invoice_terms()),
        'service_days' => '1,2,3,4,5,6',
        'holidays' => '',
        'night_windows' => '20:00-21:00,21:00-22:00,22:00-23:00',
        'night_note' => 'Free when today’s clean wasn’t right. For events, we confirm the price before we come.',
        'interior_overdue_days' => '8',
        'interior_quota' => '4',
        'night_service' => '0',
        'qr_discounts' => '0',
        'pressure_recs_on' => '1',
        'pressure_monthly' => '2',
        'share_secret' => '',
        'bonus_tiers' => '4.8:3000,4.5:1500',
        'pay_per_car' => '1000',
        'pay_per_review' => '100',
        'pay_review_min' => '4',
        'deduct_complaint' => '500',
        'deduct_repeat_complaint' => '700',
        'deduct_off' => '2000',
        'deduct_late' => '100',
        'late_grace_minutes' => '15',
        'bonus_min_ratings' => '20',
        'leave_notice_days' => '7',
        'geo_max_accuracy' => '100',
        'mail_mode' => 'mail',
        'mail_from' => '',
        'vapid_public' => '',
        'vapid_private' => '',
        'last_cron' => '',
        'last_briefing' => '',
    ];
}

function setting(string $key, $default = null)
{
    static $cache = null;
    if ($key === '__reset') {
        $cache = null;
        return null;
    }
    if ($cache === null) {
        $cache = settings_defaults();
        if (hx_installed()) {
            try {
                foreach (all('SELECT key, value FROM settings') as $row) {
                    $cache[$row['key']] = $row['value'];
                }
            } catch (Throwable $e) {
                // Table missing during install; defaults are enough.
            }
        }
    }
    if (array_key_exists($key, $cache) && $cache[$key] !== null) {
        return $cache[$key];
    }
    return $default;
}

function set_setting(string $key, $value): void
{
    q('INSERT INTO settings (key, value) VALUES (?, ?) ON CONFLICT(key) DO UPDATE SET value = excluded.value', [$key, (string) $value]);
    setting('__reset');
}

/* ---------- Schema ---------- */

function schema_sql(): array
{
    return [
        "CREATE TABLE IF NOT EXISTS settings (
            key TEXT PRIMARY KEY,
            value TEXT
        )",
        "CREATE TABLE IF NOT EXISTS users (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            role TEXT NOT NULL CHECK (role IN ('admin', 'employee', 'customer')),
            name TEXT NOT NULL,
            phone TEXT UNIQUE,
            email TEXT,
            pass_hash TEXT,
            status TEXT NOT NULL DEFAULT 'invited',
            setup_code TEXT,
            setup_expires TEXT,
            last_login TEXT,
            created_at TEXT NOT NULL
        )",
        "CREATE TABLE IF NOT EXISTS sites (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            name TEXT NOT NULL,
            address TEXT,
            lat REAL,
            lng REAL,
            radius INTEGER NOT NULL DEFAULT 150,
            active INTEGER NOT NULL DEFAULT 1,
            supervisor_id INTEGER
        )",
        "CREATE TABLE IF NOT EXISTS teams (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            name TEXT NOT NULL,
            site_id INTEGER REFERENCES sites(id),
            active INTEGER NOT NULL DEFAULT 1,
            supervisor_id INTEGER
        )",
        "CREATE TABLE IF NOT EXISTS employees (
            user_id INTEGER PRIMARY KEY REFERENCES users(id) ON DELETE CASCADE,
            code TEXT,
            team_id INTEGER REFERENCES teams(id),
            site_id INTEGER REFERENCES sites(id),
            job_title TEXT NOT NULL DEFAULT 'Car care specialist',
            kind TEXT NOT NULL DEFAULT 'worker',
            cnic TEXT,
            dob TEXT,
            address TEXT,
            emergency_name TEXT,
            emergency_phone TEXT,
            join_date TEXT,
            salary INTEGER NOT NULL DEFAULT 0,
            police_status TEXT NOT NULL DEFAULT 'pending',
            police_ref TEXT,
            police_date TEXT,
            police_doc INTEGER,
            photo INTEGER,
            notes TEXT
        )",
        "CREATE TABLE IF NOT EXISTS customers (
            user_id INTEGER PRIMARY KEY REFERENCES users(id) ON DELETE CASCADE,
            address TEXT,
            area TEXT,
            monthly_fee INTEGER,
            paused_site INTEGER,
            sub_start TEXT,
            sub_end TEXT,
            referral_code TEXT,
            referred_by INTEGER,
            reminded_for TEXT,
            auto_renew INTEGER NOT NULL DEFAULT 1,
            suspended_at TEXT,
            notes TEXT
        )",
        "CREATE TABLE IF NOT EXISTS perfumes (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            name TEXT NOT NULL,
            note TEXT,
            hue INTEGER NOT NULL DEFAULT 150,
            active INTEGER NOT NULL DEFAULT 1,
            sort INTEGER NOT NULL DEFAULT 0
        )",
        "CREATE TABLE IF NOT EXISTS cars (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            customer_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
            plate TEXT NOT NULL,
            make TEXT,
            model TEXT,
            color TEXT,
            year INTEGER,
            body_type TEXT,
            site_id INTEGER REFERENCES sites(id),
            parking TEXT,
            team_id INTEGER REFERENCES teams(id),
            slot TEXT NOT NULL DEFAULT '06:00',
            interior_days TEXT NOT NULL DEFAULT '',
            perfume_id INTEGER REFERENCES perfumes(id),
            instructions TEXT,
            photo INTEGER,
            last_interior TEXT,
            active INTEGER NOT NULL DEFAULT 1,
            created_at TEXT NOT NULL
        )",
        "CREATE TABLE IF NOT EXISTS slot_overrides (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            car_id INTEGER NOT NULL REFERENCES cars(id) ON DELETE CASCADE,
            date TEXT NOT NULL,
            slot TEXT NOT NULL,
            created_at TEXT NOT NULL,
            UNIQUE (car_id, date)
        )",
        "CREATE TABLE IF NOT EXISTS slot_changes (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            car_id INTEGER NOT NULL REFERENCES cars(id) ON DELETE CASCADE,
            scope TEXT NOT NULL,
            date TEXT,
            old_slot TEXT,
            new_slot TEXT NOT NULL,
            created_at TEXT NOT NULL
        )",
        "CREATE TABLE IF NOT EXISTS interior_requests (
            car_id INTEGER NOT NULL REFERENCES cars(id) ON DELETE CASCADE,
            date TEXT NOT NULL,
            created_at TEXT NOT NULL,
            PRIMARY KEY (car_id, date)
        )",
        "CREATE TABLE IF NOT EXISTS files (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER,
            car_id INTEGER,
            kind TEXT NOT NULL,
            path TEXT NOT NULL,
            mime TEXT NOT NULL,
            size INTEGER NOT NULL DEFAULT 0,
            created_at TEXT NOT NULL
        )",
        "CREATE TABLE IF NOT EXISTS visits (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            car_id INTEGER NOT NULL REFERENCES cars(id) ON DELETE CASCADE,
            date TEXT NOT NULL,
            kind TEXT NOT NULL DEFAULT 'daily',
            slot TEXT NOT NULL,
            team_id INTEGER,
            status TEXT NOT NULL DEFAULT 'scheduled',
            interior_due INTEGER NOT NULL DEFAULT 0,
            interior_done INTEGER,
            interior_note TEXT,
            employee_id INTEGER,
            arrived_at TEXT,
            started_at TEXT,
            finished_at TEXT,
            before_photo INTEGER,
            after_photo INTEGER,
            absent_photo INTEGER,
            note TEXT,
            rating INTEGER,
            rating_note TEXT,
            rated_at TEXT,
            UNIQUE (car_id, date, kind)
        )",
        "CREATE INDEX IF NOT EXISTS visits_date ON visits (date, team_id)",
        "CREATE TABLE IF NOT EXISTS notifications (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
            type TEXT NOT NULL,
            title TEXT NOT NULL,
            body TEXT,
            link TEXT,
            read_at TEXT,
            created_at TEXT NOT NULL
        )",
        "CREATE INDEX IF NOT EXISTS notifications_user ON notifications (user_id, id)",
        "CREATE TABLE IF NOT EXISTS push_subs (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
            endpoint TEXT NOT NULL UNIQUE,
            created_at TEXT NOT NULL
        )",
        "CREATE TABLE IF NOT EXISTS attendance (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            employee_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
            date TEXT NOT NULL,
            site_id INTEGER,
            in_at TEXT,
            in_lat REAL,
            in_lng REAL,
            in_acc REAL,
            in_dist REAL,
            out_at TEXT,
            out_lat REAL,
            out_lng REAL,
            out_acc REAL,
            out_dist REAL,
            note TEXT,
            UNIQUE (employee_id, date)
        )",
        "CREATE TABLE IF NOT EXISTS leaves (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            employee_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
            date TEXT NOT NULL,
            reason TEXT,
            status TEXT NOT NULL DEFAULT 'pending',
            admin_note TEXT,
            decided_by INTEGER,
            decided_at TEXT,
            created_at TEXT NOT NULL
        )",
        "CREATE TABLE IF NOT EXISTS advances (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            employee_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
            amount INTEGER NOT NULL,
            date TEXT NOT NULL,
            month TEXT NOT NULL,
            note TEXT,
            created_by INTEGER,
            created_at TEXT NOT NULL
        )",
        "CREATE TABLE IF NOT EXISTS payroll (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            employee_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
            month TEXT NOT NULL,
            salary INTEGER NOT NULL DEFAULT 0,
            bonus INTEGER NOT NULL DEFAULT 0,
            advances INTEGER NOT NULL DEFAULT 0,
            deductions INTEGER NOT NULL DEFAULT 0,
            net INTEGER NOT NULL DEFAULT 0,
            rating_avg REAL,
            rating_count INTEGER NOT NULL DEFAULT 0,
            days_worked INTEGER NOT NULL DEFAULT 0,
            status TEXT NOT NULL DEFAULT 'paid',
            method TEXT,
            note TEXT,
            paid_at TEXT,
            breakdown TEXT,
            UNIQUE (employee_id, month)
        )",
        "CREATE TABLE IF NOT EXISTS invoices (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            number TEXT NOT NULL UNIQUE,
            customer_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
            issue_date TEXT NOT NULL,
            due_date TEXT NOT NULL,
            period_start TEXT,
            period_end TEXT,
            items TEXT NOT NULL,
            subtotal INTEGER NOT NULL DEFAULT 0,
            discount INTEGER NOT NULL DEFAULT 0,
            discount_note TEXT,
            total INTEGER NOT NULL DEFAULT 0,
            status TEXT NOT NULL DEFAULT 'unpaid',
            paid_at TEXT,
            method TEXT,
            pay_ref TEXT,
            emailed_at TEXT,
            receipt_emailed_at TEXT,
            note TEXT,
            auto INTEGER NOT NULL DEFAULT 0,
            wa_sent_at TEXT,
            overdue_notified_at TEXT,
            penalties INTEGER NOT NULL DEFAULT 0,
            fees_waived INTEGER NOT NULL DEFAULT 0,
            created_at TEXT NOT NULL
        )",
        "CREATE TABLE IF NOT EXISTS partners (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            kind TEXT NOT NULL DEFAULT 'pressure',
            name TEXT NOT NULL,
            area TEXT,
            offer TEXT NOT NULL,
            details TEXT,
            phone TEXT,
            map_url TEXT,
            code TEXT,
            active INTEGER NOT NULL DEFAULT 1,
            sort INTEGER NOT NULL DEFAULT 0
        )",
        "CREATE TABLE IF NOT EXISTS pressure_recs (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            car_id INTEGER NOT NULL REFERENCES cars(id) ON DELETE CASCADE,
            visit_id INTEGER,
            employee_id INTEGER,
            note TEXT,
            photo INTEGER,
            status TEXT NOT NULL DEFAULT 'open',
            done_at TEXT,
            created_at TEXT NOT NULL
        )",
        "CREATE TABLE IF NOT EXISTS complaints (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            customer_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
            car_id INTEGER NOT NULL REFERENCES cars(id) ON DELETE CASCADE,
            visit_id INTEGER,
            employee_id INTEGER,
            team_id INTEGER,
            text TEXT NOT NULL,
            status TEXT NOT NULL DEFAULT 'open',
            resolved_role TEXT,
            resolved_by INTEGER,
            resolved_at TEXT,
            resolution_note TEXT,
            created_at TEXT NOT NULL
        )",
        "CREATE TABLE IF NOT EXISTS pay_adjustments (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            employee_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
            month TEXT NOT NULL,
            kind TEXT NOT NULL,
            ref TEXT,
            amount INTEGER NOT NULL DEFAULT 0,
            reason TEXT NOT NULL,
            created_by INTEGER,
            created_at TEXT NOT NULL
        )",
        "CREATE TABLE IF NOT EXISTS perk_uses (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            partner_id INTEGER NOT NULL REFERENCES partners(id) ON DELETE CASCADE,
            customer_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
            created_at TEXT NOT NULL
        )",
        "CREATE TABLE IF NOT EXISTS night_requests (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            car_id INTEGER NOT NULL REFERENCES cars(id) ON DELETE CASCADE,
            customer_id INTEGER NOT NULL,
            date TEXT NOT NULL,
            time_window TEXT NOT NULL,
            reason TEXT NOT NULL,
            note TEXT,
            status TEXT NOT NULL DEFAULT 'pending',
            price INTEGER,
            team_id INTEGER,
            admin_note TEXT,
            visit_id INTEGER,
            decided_at TEXT,
            created_at TEXT NOT NULL
        )",
        "CREATE TABLE IF NOT EXISTS login_attempts (
            ip TEXT NOT NULL,
            at INTEGER NOT NULL
        )",
        "CREATE TABLE IF NOT EXISTS audit (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER,
            action TEXT NOT NULL,
            detail TEXT,
            created_at TEXT NOT NULL
        )",
    ];
}

function migrate(): void
{
    $from = (int) val('PRAGMA user_version');
    foreach (schema_sql() as $sql) {
        db()->exec($sql);
    }
    // Version 2 (28 Oct 2026): areas, car photos, recurring billing switch, WhatsApp invoice tracking.
    $add = [
        ['customers', 'auto_renew', 'INTEGER NOT NULL DEFAULT 1'],
        ['cars', 'photo', 'INTEGER'],
        ['invoices', 'wa_sent_at', 'TEXT'],
        // Version 3 (9 Nov 2026): body type on every car.
        ['cars', 'body_type', 'TEXT'],
        // Version 4 (10 Nov 2026): customers switched off with their area, pressure wash marked done by the customer.
        ['customers', 'paused_site', 'INTEGER'],
        ['pressure_recs', 'done_at', 'TEXT'],
        // Version 6 (12 Nov 2026): late payment notice, fines and suspension.
        ['invoices', 'overdue_notified_at', 'TEXT'],
        ['invoices', 'penalties', 'INTEGER NOT NULL DEFAULT 0'],
        ['invoices', 'fees_waived', 'INTEGER NOT NULL DEFAULT 0'],
        ['customers', 'suspended_at', 'TEXT'],
        // Version 7 (13 Nov 2026): pay worked out per car and review; paid months keep their breakdown.
        ['payroll', 'breakdown', 'TEXT'],
        // Version 8 (14 Nov 2026): workers in teams of two, supervisors outside teams.
        ['employees', 'kind', "TEXT NOT NULL DEFAULT 'worker'"],
        // Version 9 (15 Nov 2026): the admin puts areas and teams under supervisors.
        ['sites', 'supervisor_id', 'INTEGER'],
        ['teams', 'supervisor_id', 'INTEGER'],
    ];
    foreach ($add as [$table, $col, $type]) {
        $cols = array_column(all('PRAGMA table_info(' . $table . ')'), 'name');
        if (!in_array($col, $cols, true)) {
            db()->exec('ALTER TABLE ' . $table . ' ADD COLUMN ' . $col . ' ' . $type);
        }
    }
    // Version 3: guess the body type of existing cars from the model, and let interior days run Monday to Saturday.
    foreach (all('SELECT id, make, model FROM cars WHERE body_type IS NULL') as $c) {
        if ($guess = body_type_guess((string) $c['make'], (string) $c['model'])) {
            q('UPDATE cars SET body_type = ? WHERE id = ?', [$guess, $c['id']]);
        }
    }
    q("UPDATE settings SET value = '1,2,3,4,5,6' WHERE key = 'interior_days_spread' AND value = '1,2,3,4'");
    // Version 4: the customer now marks a pressure wash done; old "seen" ones count as still open.
    q("UPDATE pressure_recs SET status = 'open' WHERE status = 'seen'");
    q("UPDATE pressure_recs SET status = 'off' WHERE status = 'dismissed'");
    // Version 5 (11 Nov 2026): the plan is called "Premium Subscription", and invoices carry three more terms.
    foreach (all("SELECT id, items FROM invoices WHERE items LIKE '%Daily car care%'") as $r) {
        $items = json_decode($r['items'], true) ?: [];
        foreach ($items as &$it) {
            $it['label'] = preg_replace_callback('/^Daily car care, (\d+) car plan/', function ($m) {
                return 'Premium Subscription, ' . $m[1] . ((int) $m[1] === 1 ? ' car' : ' cars');
            }, (string) ($it['label'] ?? ''));
        }
        unset($it);
        q('UPDATE invoices SET items = ? WHERE id = ?', [json_encode($items, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $r['id']]);
    }
    $saved = val("SELECT value FROM settings WHERE key = 'invoice_terms'");
    if (is_string($saved) && trim($saved) !== '' && stripos($saved, 'Late Payment Penalty') === false) {
        // Keep the admin's own wording and add the three new terms after it.
        q("UPDATE settings SET value = ? WHERE key = 'invoice_terms'", [rtrim($saved) . "\n" . implode("\n", array_slice(default_invoice_terms(), 4))]);
    }
    if ($from < 9) {
        migrate_v9($from > 0);
    }
    q('PRAGMA user_version = 9');
}

/**
 * Version 9, once: working hours 5:00 am to 2:00 pm in 10-minute slots with one car per slot for each team,
 * and interior cleans booked by the customer (4 a month for each car) instead of a weekly interior day.
 * $upgrade is false on a new install, where there are no cars to move yet.
 */
function migrate_v9(bool $upgrade): void
{
    $oldStep = max(10, (int) (val("SELECT value FROM settings WHERE key = 'slot_minutes'") ?: 30));
    q("DELETE FROM settings WHERE key IN ('slot_start', 'slot_end', 'slot_minutes', 'slot_capacity', 'extra_interior_quota', 'interior_days_spread')");
    q("INSERT OR IGNORE INTO settings (key, value) VALUES ('interior_quota', '4')");
    q("UPDATE cars SET interior_days = ''");
    setting('__reset');
    if (!$upgrade) {
        return;
    }
    $today = today();
    $slots = slot_list();
    $index = array_flip($slots);
    $window = max(1, intdiv($oldStep, SLOT_MINUTES));
    $changed = [];
    // Each team's cars get their own 10-minute slot, as close as possible to the old time:
    // first inside the old slot (5:30, 5:40, 5:50 for an old 5:30), then earlier, then later.
    foreach (all('SELECT DISTINCT team_id FROM cars WHERE active = 1 AND team_id IS NOT NULL') as $t) {
        $taken = [];
        foreach (all('SELECT id, customer_id, plate, slot FROM cars WHERE team_id = ? AND active = 1 ORDER BY slot, id', [$t['team_id']]) as $c) {
            $want = $index[$c['slot']] ?? nearest_slot_index($c['slot'], $slots);
            $best = null;
            $bestD = PHP_INT_MAX;
            foreach ($slots as $i => $sl) {
                if (isset($taken[$sl])) {
                    continue;
                }
                if ($i >= $want && $i < $want + $window) {
                    $d = $i - $want;
                } elseif ($i < $want) {
                    $d = $window + 2 * ($want - $i) - 1;
                } else {
                    $d = $window + 2 * ($i - $want - $window + 1);
                }
                if ($d < $bestD) {
                    $bestD = $d;
                    $best = $sl;
                }
            }
            $best = $best ?? $slots[$want];
            $taken[$best] = true;
            if ($best !== $c['slot']) {
                q('UPDATE cars SET slot = ? WHERE id = ?', [$best, $c['id']]);
                $changed[] = ['customer_id' => (int) $c['customer_id'], 'plate' => $c['plate'], 'old' => $c['slot'], 'new' => $best];
            }
        }
    }
    foreach (all('SELECT id, slot FROM cars WHERE team_id IS NULL AND active = 1') as $c) {
        if (!isset($index[$c['slot']])) {
            q('UPDATE cars SET slot = ? WHERE id = ?', [$slots[nearest_slot_index($c['slot'], $slots)], $c['id']]);
        }
    }
    // One-day time changes from today on are kept only where the slot is still free that day.
    foreach (all('SELECT o.id, o.car_id, o.date, o.slot, c.team_id FROM slot_overrides o JOIN cars c ON c.id = o.car_id WHERE o.date >= ? ORDER BY o.id', [$today]) as $o) {
        $clash = !isset($index[$o['slot']]) || ($o['team_id'] && val(
            'SELECT 1 FROM cars c WHERE c.team_id = ? AND c.active = 1 AND c.id != ?
               AND COALESCE((SELECT slot FROM slot_overrides x WHERE x.car_id = c.id AND x.date = ?), c.slot) = ?',
            [$o['team_id'], $o['car_id'], $o['date'], $o['slot']]
        ));
        if ($clash) {
            q('DELETE FROM slot_overrides WHERE id = ?', [$o['id']]);
        }
    }
    // Visits not started yet follow the new times, and carry an interior only when one is booked.
    q("UPDATE visits SET slot = COALESCE((SELECT slot FROM slot_overrides o WHERE o.car_id = visits.car_id AND o.date = visits.date), (SELECT slot FROM cars c WHERE c.id = visits.car_id), slot) WHERE date >= ? AND status = 'scheduled' AND kind = 'daily'", [$today]);
    q("UPDATE visits SET interior_due = CASE WHEN EXISTS (SELECT 1 FROM interior_requests r WHERE r.car_id = visits.car_id AND r.date = visits.date) THEN 1 ELSE 0 END WHERE date >= ? AND status = 'scheduled' AND kind = 'daily'", [$today]);
    // Customers are told in the app (a migration sends no phone pings).
    $made = now();
    foreach ($changed as $c) {
        insert('notifications', ['user_id' => $c['customer_id'], 'type' => 'schedule', 'title' => 'Your daily cleaning time is now ' . slot_label($c['new']),
            'body' => 'HEXAGON now gives every car its own 10-minute time between 5 am and 2 pm. ' . $c['plate'] . ' moves from ' . slot_label($c['old']) . ' to ' . slot_label($c['new']) . '. You can change it under Change time.', 'link' => 'today', 'created_at' => $made]);
    }
    foreach (all("SELECT DISTINCT c.customer_id FROM cars c JOIN users u ON u.id = c.customer_id AND u.status != 'disabled' WHERE c.active = 1") as $r) {
        insert('notifications', ['user_id' => (int) $r['customer_id'], 'type' => 'interior', 'title' => 'Book your interior cleans when you want them',
            'body' => 'Your plan now includes ' . interior_quota() . ' interior cleans for each car every billing month, on days you choose. There is no fixed weekly interior day any more. Tap Book interior on the Today screen.', 'link' => 'today', 'created_at' => $made]);
    }
}

/** Index of the slot nearest to a time that isn't on the 10-minute grid. */
function nearest_slot_index(string $time, array $slots): int
{
    $t = strtotime('2000-01-01 ' . (valid_time($time) ? $time : SLOT_START));
    $best = 0;
    foreach ($slots as $i => $sl) {
        if (abs(strtotime('2000-01-01 ' . $sl) - $t) < abs(strtotime('2000-01-01 ' . $slots[$best]) - $t)) {
            $best = $i;
        }
    }
    return $best;
}

function audit(string $action, string $detail = ''): void
{
    $uid = $GLOBALS['HX_USER']['id'] ?? null;
    insert('audit', ['user_id' => $uid, 'action' => $action, 'detail' => mb_substr($detail, 0, 500), 'created_at' => now()]);
}
