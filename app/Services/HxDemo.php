<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Shared fictional HEXAGON dataset.
 *
 * Until the database layer is wired up, every role (admin, customer,
 * employee, supervisor) is served one consistent fictional world so all
 * screens render exactly like the original app. All shapes mirror the
 * original api/routes/*.php responses.
 */
class HxDemo
{
    private ?array $ds = null;

    public function dataset(): array
    {
        if ($this->ds) {
            return $this->ds;
        }

        $today = now()->toDateString();
        $month = now()->format('Y-m');
        $settings = $this->settings();

        $sites = [
            ['id' => 1, 'name' => 'DHA Phase 8, Block B', 'address' => 'Main Boulevard, DHA Phase 8, Karachi', 'lat' => 24.8138, 'lng' => 67.0300, 'radius' => 150, 'active' => 1, 'paused' => 0, 'supervisor_id' => 5, 'supervisor' => 'Haris Siddiqui', 'staff' => 3, 'customers' => 4, 'cars' => 5],
            ['id' => 2, 'name' => 'Bahria Town, Phase 4', 'address' => 'Khayaban-e-Saadi, Phase 4, Karachi', 'lat' => 25.3966, 'lng' => 67.5249, 'radius' => 200, 'active' => 1, 'paused' => 0, 'supervisor_id' => null, 'supervisor' => null, 'staff' => 1, 'customers' => 2, 'cars' => 2],
            ['id' => 3, 'name' => 'Gulshan-e-Iqbal', 'address' => 'Main University Road, Karachi', 'lat' => 24.9063, 'lng' => 67.0820, 'radius' => 150, 'active' => 0, 'paused' => 2, 'supervisor_id' => null, 'supervisor' => null, 'staff' => 0, 'customers' => 0, 'cars' => 0],
        ];

        $teams = [
            ['id' => 1, 'name' => 'DHA team', 'site_id' => 1, 'site' => 'DHA Phase 8, Block B', 'active' => 1, 'members' => [['id' => 4, 'name' => 'Usman Ali'], ['id' => 6, 'name' => 'Ali Raza']], 'supervisor_id' => null, 'supervisor' => 'Haris Siddiqui', 'supervisor_from_area' => true, 'area_supervisor_id' => 5, 'cars' => 5],
            ['id' => 2, 'name' => 'Bahria team', 'site_id' => 2, 'site' => 'Bahria Town, Phase 4', 'active' => 1, 'members' => [['id' => 7, 'name' => 'Bilal Khan']], 'supervisor_id' => null, 'supervisor' => null, 'supervisor_from_area' => false, 'area_supervisor_id' => null, 'cars' => 2],
        ];

        $in = now()->setTime(8, 32)->toDateTimeString();
        $employees = [
            $this->emp(4, 'Usman Ali', 'HX-1004', 'worker', 1, 'DHA team', 1, 'DHA Phase 8, Block B', '0300-0000201', 'verified', 'KP-44120', '2025-03-14', '2025-06-01', $in, null, 4.8, 36, null),
            $this->emp(6, 'Ali Raza', 'HX-1006', 'worker', 1, 'DHA team', 1, 'DHA Phase 8, Block B', '0300-0000202', 'pending', null, null, '2025-08-15', now()->setTime(8, 4)->toDateTimeString(), null, 4.6, 21, null),
            $this->emp(7, 'Bilal Khan', 'HX-1007', 'worker', 2, 'Bahria team', 2, 'Bahria Town, Phase 4', '0300-0000203', 'verified', 'KP-90217', '2025-05-20', '2025-09-01', now()->setTime(8, 11)->toDateTimeString(), null, 4.9, 14, null),
            $this->emp(5, 'Haris Siddiqui', 'HX-1005', 'supervisor', null, null, null, null, '0300-0000209', 'verified', 'KP-33881', '2024-11-02', '2025-01-10', now()->setTime(8, 0)->toDateTimeString(), now()->setTime(17, 30)->toDateTimeString(), null, 0, 80000),
        ];

        $perfumes = [
            ['id' => 1, 'name' => 'Fresh Linen', 'note' => 'Clean cotton, light and airy', 'hue' => 150, 'sort' => 0, 'active' => 1, 'cars' => 3],
            ['id' => 2, 'name' => 'Ocean Mist', 'note' => 'Cool aquatic, subtle', 'hue' => 200, 'sort' => 1, 'active' => 1, 'cars' => 2],
            ['id' => 3, 'name' => 'Sandalwood', 'note' => 'Warm and woody', 'hue' => 30, 'sort' => 2, 'active' => 0, 'cars' => 1],
        ];

        $customers = [
            $this->customer(101, 'Rayyan Chaudhry', '0300-0000101', 'rayyan@example.com', 'DHA Phase 8', 'House 12, Street 4, DHA Phase 8', '2026-09-01', now()->addDays(40)->toDateString(), 0, 'active', 'RAYYAN20', null, true, now()->subHours(5)->toDateTimeString()),
            $this->customer(102, 'Ahmed Raza', '0300-0000102', 'ahmed.raza@example.com', 'DHA Phase 8', 'Flat 3B, Khayaban-e-Saadi', '2026-08-15', now()->addDays(5)->toDateString(), 0, 'active', null, null, true, now()->subDays(2)->toDateTimeString()),
            $this->customer(103, 'Fatima Khan', '0300-0000103', null, 'Bahria Town', 'House 88, Phase 4, Bahria Town', '2026-07-01', now()->addDays(20)->toDateString(), 0, 'active', null, null, true, now()->subDays(9)->toDateTimeString()),
            $this->customer(104, 'Bilal Ahmed', '0300-0000104', 'bilal.a@example.com', 'Bahria Town', 'House 21, Phase 4, Bahria Town', '2026-05-10', now()->subDays(12)->toDateString(), 0, 'suspended', null, null, true, now()->subDays(30)->toDateTimeString()),
            $this->customer(105, 'Sana Malik', '0300-0000105', null, 'DHA Phase 8', 'Apartment 7, Street 9, DHA', '2026-06-20', now()->subDays(3)->toDateString(), 0, 'active', null, null, false, null),
            $this->customer(106, 'Usman Tariq', '0300-0000106', 'usman.t@example.com', 'Gulshan-e-Iqbal', 'House 5, Block 13, Gulshan', null, null, 0, 'active', null, null, false, null),
        ];

        $cars = [
            $this->car(1, 101, 'BRT-482', 'Toyota', 'Fortuner', 'suv', 'White', 2022, 1, 'DHA team', 1, '07:50', 'Basement 2, bay 14', 1, true, null, 'Key in the driver door pocket.'),
            $this->car(2, 101, 'LEA-219', 'Honda', 'Civic', 'sedan', 'Silver', 2021, 1, 'DHA team', 1, '08:00', 'Basement 2, bay 15', 2, true, null, null),
            $this->car(3, 102, 'ISB-771', 'Toyota', 'Corolla', 'sedan', 'Black', 2020, 1, 'DHA team', 1, '08:10', 'Street parking, guard room', null, true, null, null),
            $this->car(4, 103, 'KHI-305', 'Suzuki', 'Cultus', 'hatchback', 'Grey', 2019, 2, 'Bahria team', 2, '08:20', 'Car porch', null, true, null, 'Please use the gentle setting on the rims.'),
            $this->car(5, 104, 'LHE-884', 'Toyota', 'Yaris', 'hatchback', 'Red', 2023, 2, 'Bahria team', 2, '08:30', 'Basement 1, bay 3', null, false, null, null),
            $this->car(6, 105, 'RWP-112', 'Honda', 'City', 'sedan', 'Blue', 2022, 2, 'Bahria team', 2, null, 'Street parking', null, false, null, null),
            $this->car(7, 106, 'GUJ-556', 'Toyota', 'Corolla', 'sedan', 'White', 2021, 3, 'DHA team', 1, '08:40', 'Basement 2, bay 22', null, false, null, null),
        ];

        // Visits for today, one per scheduled car.
        $visitDefs = [
            [1, 'done', '07:50', '08:02', '08:41', 5, 'Very happy, please keep the same team.', null, null, null, 5],
            [2, 'done', '08:00', '08:11', '08:39', 5, null, null, null, null, null],
            [3, 'in_progress', '08:10', '08:24', null, null, null, null, null, null, null],
            [4, 'scheduled', '08:20', null, null, null, null, null, null, null, null],
            [5, 'absent', '08:30', '08:47', null, null, null, null, null, null, null],
        ];
        $visits = [];
        $vid = 1;
        foreach ($visitDefs as $vd) {
            [$carId, $status, $slot, $started, $finished, $empId, $note, $before, $after, $absent, $rating] = $vd;
            $car = $cars[$carId - 1];
            $visits[] = [
                'id' => $vid++,
                'car_id' => $carId,
                'customer_id' => $car['customer_id'],
                'date' => $today,
                'slot' => $slot,
                'slot_label' => $this->slotLabel($slot),
                'status' => $status,
                'kind' => 'day',
                'interior_due' => $carId === 1,
                'interior_done' => $carId === 1 ? false : null,
                'interior_note' => null,
                'employee' => $status === 'scheduled' ? null : $this->empName($employees, $empId),
                'started_at' => $started ? $today . ' ' . $started . ':00' : null,
                'finished_at' => $finished ? $today . ' ' . $finished . ':00' : null,
                'arrived_at' => $status === 'absent' && $started ? $today . ' ' . $started . ':00' : null,
                'before' => $before, 'after' => $after, 'absent' => $absent,
                'rating' => $rating, 'rating_note' => $note,
                'note' => $note,
                'plate' => $car['plate'],
            ];
        }

        $invoices = [
            $this->invoice(1, 'HX-2026-0007', 101, 'paid', now()->subDays(20)->toDateString(), now()->subDays(6)->toDateString(), now()->subDays(21)->toDateString(), now()->subDays(50)->toDateString(), 9000, 0, 'JazzCash', now()->subDays(7)->toDateString() . ' 10:15:00', 'TXN-88231', true, now()->subDays(7)->toDateTimeString(), null, 0, $customers),
            $this->invoice(2, 'HX-2026-0008', 101, 'unpaid', $today, now()->addDays(20)->toDateString(), now()->subDays(1)->toDateString(), now()->addDays(29)->toDateString(), 9000, 0, null, null, null, false, null, null, 0, $customers),
            $this->invoice(3, 'HX-2026-0009', 102, 'unpaid', $today, now()->addDays(4)->toDateString(), now()->subDays(1)->toDateString(), now()->addDays(4)->toDateString(), 4500, 0, null, null, null, false, null, null, 0, $customers),
            $this->invoice(4, 'HX-2026-0010', 103, 'unpaid', now()->subDays(30)->toDateString(), now()->addDays(19)->toDateString(), now()->subDays(31)->toDateString(), now()->addDays(19)->toDateString(), 4500, 500, null, null, null, false, null, null, 1, $customers),
            $this->invoice(5, 'HX-2026-0011', 104, 'unpaid', now()->subDays(42)->toDateString(), now()->subDays(12)->toDateString(), now()->subDays(43)->toDateString(), now()->subDays(13)->toDateString(), 4500, 1000, null, null, null, true, now()->subDays(12)->toDateTimeString(), now()->subDays(12)->toDateString(), 2, $customers),
            $this->invoice(6, 'HX-2026-0012', 103, 'paid', now()->subDays(60)->toDateString(), now()->subDays(31)->toDateString(), now()->subDays(61)->toDateString(), now()->subDays(31)->toDateString(), 4500, 0, 'Bank transfer', now()->subDays(33)->toDateString() . ' 09:02:00', 'MBL-55210', true, now()->subDays(33)->toDateTimeString(), null, 0, $customers),
        ];

        $partners = [
            ['id' => 1, 'name' => 'AquaJet Pressure Wash', 'kind' => 'pressure', 'offer' => '20% off any pressure wash', 'area' => 'DHA Phase 8', 'details' => 'Valid Monday to Saturday. Show the HEXAGON app at the counter.', 'code' => 'HX20', 'phone' => '923001112233', 'map_url' => 'https://maps.google.com/?q=AquaJet+DHA', 'sort' => 0, 'active' => 1, 'uses' => 14, 'uses_month' => 6],
            ['id' => 2, 'name' => 'CityFix Auto Repair', 'kind' => 'mechanic', 'offer' => '15% off labour on any job', 'area' => 'Gulshan-e-Iqbal', 'details' => null, 'code' => null, 'phone' => '923009998877', 'map_url' => null, 'sort' => 1, 'active' => 1, 'uses' => 3, 'uses_month' => 1],
        ];

        return $this->ds = [
            'today' => $today,
            'month' => $month,
            'settings' => $settings,
            'sites' => $sites,
            'teams' => $teams,
            'employees' => $employees,
            'customers' => $customers,
            'cars' => $cars,
            'visits' => $visits,
            'invoices' => $invoices,
            'partners' => $partners,
            'perfumes' => $perfumes,
        ];
    }

    public function settings(): array
    {
        $base = [
            'business_name' => 'HEXAGON Car Care',
            'business_tagline' => 'Drive clean.',
            'business_phone' => '0300-1112233',
            'whatsapp' => '923001112233',
            'business_email' => 'billing@hexagon.pk',
            'support_hours' => '9am to 9pm, every day',
            'business_address' => 'Office 12, Main Boulevard, DHA Phase 8, Karachi',
            'website' => 'https://hexagon.pk',
            'app_url' => rtrim(config('app.url'), '/') . '/',
            'plan_prices' => ['1' => 4500, '2' => 8000, '3' => 10500],
            'extra_car_price' => 3500,
            'invoice_prefix' => 'HX',
            'invoice_lead_days' => 3,
            'reminder_days' => 7,
            'late_fee' => 500,
            'late_fee_days' => 5,
            'suspend_after_days' => 12,
            'pay_bank' => "MCB Bank\nTitle: HEXAGON Car Care\nIBAN: PK36SCBL0000123456789012",
            'pay_jazzcash' => '0300-1112233, HEXAGON Car Care',
            'pay_easypaisa' => '0301-2223344, HEXAGON Car Care',
            'invoice_terms' => "Prices are monthly and include one exterior and one interior clean per week.\nLate Payment Penalty: A fine of Rs 500 applies every 5 days an invoice stays unpaid.\nService pauses if payment is more than 12 days overdue.",
            'interior_quota' => 4,
            'service_days' => '1,2,3,4,5,6',
            'holidays' => '',
            'night_service' => '0',
            'night_windows' => '20:00-21:00,21:00-22:00',
            'night_note' => 'Night service is by request only. Book from the app.',
            'interior_overdue_days' => 10,
            'pressure_recs_on' => '1',
            'pressure_monthly' => 4,
            'pay_per_car' => 400,
            'pay_per_review' => 50,
            'pay_review_min' => 4,
            'deduct_complaint' => 300,
            'deduct_repeat_complaint' => 600,
            'deduct_off' => 800,
            'deduct_late' => 200,
            'late_grace_minutes' => 15,
            'leave_notice_days' => 2,
            'geo_max_accuracy' => 80,
            'mail_mode' => 'log',
            'mail_from' => 'billing@hexagon.pk',
            'maintenance_mode' => '0',
            'qr_discounts' => Cache::get('hx_qr_discounts', 0),
        ];
        $merged = $base;
        $cached = Cache::get('hx_admin_settings');
        if (is_array($cached)) {
            $merged = array_merge($merged, $cached);
        }
        // Admin-saved overrides live in the settings table (JSON values).
        try {
            $rows = DB::table('settings')->pluck('value', 'key');
            $overrides = [];
            foreach ($rows as $k => $v) {
                $decoded = json_decode((string) $v, true);
                if ($decoded !== null || $v === 'null') {
                    $overrides[$k] = $decoded;
                }
            }
            if ($overrides) {
                $merged = array_merge($merged, $overrides);
            }
            // plan_prices keys are '1','2','3' — array_merge would renumber them,
            // so merge sub-keys with array_replace instead.
            $planOverride = $overrides['plan_prices'] ?? ($cached['plan_prices'] ?? null);
            if (is_array($planOverride)) {
                $merged['plan_prices'] = array_replace($base['plan_prices'], $planOverride);
            }
        } catch (\Throwable $e) {
            // settings table not migrated yet — fall back to defaults
        }
        // On/off flags are compared as '1'/'0' strings across the app; DB JSON
        // decodes them as ints, so normalise back to strings.
        foreach (['night_service', 'pressure_recs_on', 'qr_discounts', 'maintenance_mode'] as $flag) {
            if (isset($merged[$flag])) {
                $merged[$flag] = (string) $merged[$flag];
            }
        }
        return $merged;
    }

    public function business(): array
    {
        $s = $this->settings();
        return [
            'name' => $s['business_name'], 'tagline' => $s['business_tagline'],
            'phone' => $s['business_phone'], 'whatsapp' => $s['whatsapp'],
            'email' => $s['business_email'], 'support_hours' => $s['support_hours'],
            'address' => $s['business_address'], 'website' => $s['website'],
            'pay_bank' => $s['pay_bank'], 'pay_jazzcash' => $s['pay_jazzcash'], 'pay_easypaisa' => $s['pay_easypaisa'],
            'terms' => array_values(array_filter(array_map('trim', explode("\n", (string) $s['invoice_terms'])))),
        ];
    }

    public function methods(): array
    {
        return ['cash' => 'Cash', 'bank' => 'Bank transfer', 'jazzcash' => 'JazzCash', 'easypaisa' => 'Easypaisa'];
    }

    public function slotLabel(string $slot): string
    {
        [$h, $m] = array_map('intval', explode(':', $slot));
        $ap = $h < 12 ? 'am' : 'pm';
        $h12 = $h % 12 ?: 12;
        return $h12 . ':' . str_pad((string) $m, 2, '0', STR_PAD_LEFT) . ' ' . $ap;
    }

    public function shortDate(string $date): string
    {
        return date('j M Y', strtotime($date));
    }

    private function emp(int $id, string $name, string $code, string $kind, ?int $teamId, ?string $team, ?int $siteId, ?string $site, string $phoneLocal, string $police, ?string $policeRef, ?string $policeDate, string $join, ?string $inAt, ?string $outAt, ?float $rating, int $ratingCount, ?int $salary): array
    {
        return [
            'id' => $id, 'user_id' => $id, 'name' => $name, 'code' => $code, 'kind' => $kind,
            'team_id' => $teamId, 'team' => $team, 'site_id' => $siteId, 'site' => $site,
            'phone' => '92' . substr($phoneLocal, 1), 'phone_local' => $phoneLocal, 'email' => null,
            'status' => 'active', 'has_password' => true,
            'police_status' => $police, 'police_ref' => $policeRef, 'police_date' => $policeDate, 'police_doc_url' => null,
            'photo' => null, 'photo_url' => null,
            'in_at' => $inAt, 'out_at' => $outAt, 'on_leave' => false,
            'job_title' => $kind === 'supervisor' ? 'Supervisor' : 'Car care specialist',
            'salary' => $salary, 'cnic' => null, 'dob' => null, 'address' => null,
            'emergency_name' => null, 'emergency_phone_local' => null, 'notes' => null,
            'last_login' => now()->subHours(6)->toDateTimeString(), 'join_date' => $join,
            'rating_avg' => $rating, 'rating_count' => $ratingCount,
            'supervises' => $id === 5 ? 2 : 0,
        ];
    }

    private function customer(int $id, string $name, string $phoneLocal, ?string $email, string $area, string $address, ?string $subStart, ?string $subEnd, int $monthlyFee, string $status, ?string $refCode, ?string $referrer, bool $hasPw, ?string $lastLogin): array
    {
        $phones = [101 => 2, 102 => 1, 103 => 1, 104 => 1, 105 => 1, 106 => 1];
        $n = $phones[$id] ?? 1;
        $price = $n === 1 ? 4500 : 8000;

        return [
            'id' => $id, 'name' => $name, 'phone' => '92' . substr($phoneLocal, 1), 'phone_local' => $phoneLocal,
            'email' => $email, 'area' => $area, 'address' => $address, 'notes' => null,
            'status' => $status, 'has_password' => $hasPw, 'last_login' => $lastLogin,
            'created_at' => $subStart ?: now()->subYear()->toDateString(),
            'sub_start' => $subStart, 'sub_end' => $subEnd, 'auto_renew' => 1,
            'monthly_fee' => $monthlyFee ?: null, 'price' => $monthlyFee ?: $price,
            'plan' => $n . '-car plan', 'referral_code' => $refCode, 'referrer' => $referrer,
            'unpaid' => $id === 103 ? 1 : ($id === 104 ? 1 : 0),
            'sub' => $this->subStatus($subStart, $subEnd, $status),
        ];
    }

    private function subStatus(?string $start, ?string $end, string $status): array
    {
        $today = now()->toDateString();
        $s = ['sub_start' => $start, 'sub_end' => $end];
        if ($status === 'suspended') {
            $s['status'] = 'suspended';
        } elseif (!$end) {
            $s['status'] = 'none';
        } elseif ($end < $today) {
            $s['status'] = 'expired';
        } elseif (strtotime($end) - strtotime($today) <= 7 * 86400) {
            $s['status'] = 'ending';
        } elseif ($start && $start > $today) {
            $s['status'] = 'upcoming';
        } else {
            $s['status'] = 'active';
        }
        return $s;
    }

    private function car(int $id, int $customerId, string $plate, string $make, string $model, string $body, string $color, int $year, int $teamId, string $team, ?int $siteId, ?string $slot, ?string $parking, ?int $perfumeId, bool $active, ?string $photo, ?string $instructions): array
    {
        $bodies = ['hatchback' => 'Hatchback', 'sedan' => 'Sedan', 'crossover' => 'Crossover', 'suv' => 'SUV'];
        $perfumes = [1 => 'Fresh Linen', 2 => 'Ocean Mist', 3 => 'Sandalwood'];
        $siteNames = [1 => 'DHA Phase 8, Block B', 2 => 'Bahria Town, Phase 4', 3 => 'Gulshan-e-Iqbal'];

        return [
            'id' => $id, 'customer_id' => $customerId, 'plate' => $plate,
            'name' => trim($make . ' ' . $model), 'make' => $make, 'model' => $model,
            'body_type' => $body, 'body_label' => $bodies[$body] ?? $body,
            'color' => $color, 'year' => $year, 'active' => $active ? 1 : 0,
            'team_id' => $teamId, 'team' => $team, 'site_id' => $siteId,
            'site' => $siteId ? ['id' => $siteId, 'name' => $siteNames[$siteId] ?? ''] : null,
            'slot' => $slot, 'slot_label' => $slot ? $this->slotLabel($slot) : null,
            'parking' => $parking, 'instructions' => $instructions,
            'photo' => $photo, 'photo_url' => $photo,
            'perfume' => $perfumeId ? ['id' => $perfumeId, 'name' => $perfumes[$perfumeId] ?? ''] : null,
            'perfume_id' => $perfumeId,
        ];
    }

    private function invoice(int $id, string $number, int $customerId, string $status, string $issue, string $due, string $periodStart, string $periodEnd, int $total, int $discount, ?string $method, ?string $paidAt, ?string $payRef, bool $waSent, ?string $waSentAt, ?string $suspendedAt, int $penalties, array $customers): array
    {
        $today = now()->toDateString();
        $c = collect($customers)->firstWhere('id', $customerId);
        $overdue = $status === 'unpaid' && $due < $today;

        return [
            'id' => $id, 'number' => $number, 'customer_id' => $customerId,
            'customer' => [
                'id' => $c['id'], 'name' => $c['name'], 'phone' => $c['phone'], 'phone_local' => $c['phone_local'],
                'email' => $c['email'], 'address' => $c['address'], 'wa' => $c['phone'],
            ],
            'items' => [['label' => $c['plan'] . ', ' . $this->shortDate($periodStart) . ' to ' . $this->shortDate($periodEnd), 'amount' => $total + $discount]],
            'subtotal' => $total + $discount, 'discount' => $discount,
            'discount_note' => $discount ? 'Referral reward, 50% off' : null,
            'note' => null, 'total' => $total, 'status' => $status,
            'overdue' => $overdue, 'overdue_days' => $overdue ? (int) ((strtotime($today) - strtotime($due)) / 86400) : 0,
            'issue_date' => $issue, 'due_date' => $due,
            'period_start' => $periodStart, 'period_end' => $periodEnd,
            'auto' => 1, 'method' => $method, 'paid_at' => $paidAt, 'pay_ref' => $payRef,
            'penalties' => $penalties, 'fees_waived' => false,
            'emailed_at' => $status === 'paid' ? $paidAt : null,
            'receipt_emailed_at' => $status === 'paid' ? $paidAt : null,
            'wa' => $c['phone'], 'wa_sent_at' => $waSentAt, 'wa_text' => $this->waText($c, $number, $total, $due),
            'public_url' => '#',
            'suspended_at' => $suspendedAt,
        ];
    }

    private function waText(array $c, string $number, int $total, string $due): string
    {
        return "Hi {$c['name']},\n\nYour HEXAGON invoice {$number} for Rs " . number_format($total) . " is ready. Due {$this->shortDate($due)}.\n\nPay by bank transfer, JazzCash or Easypaisa — details are on the invoice in the app.\n\n— HEXAGON Car Care";
    }

    private function empName(array $employees, ?int $id): ?string
    {
        $e = collect($employees)->firstWhere('id', $id);
        return $e['name'] ?? null;
    }
}
