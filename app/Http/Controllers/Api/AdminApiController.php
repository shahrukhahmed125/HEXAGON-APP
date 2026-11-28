<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;

class AdminApiController extends Controller
{
    private ?array $ds = null;

    private function ok(array $data): \Illuminate\Http\JsonResponse
    {
        return response()->json(['ok' => true, 'data' => $data]);
    }

    private function fail(string $message, int $status = 422, ?string $field = null): \Illuminate\Http\JsonResponse
    {
        return response()->json(['ok' => false, 'error' => $message, 'field' => $field], $status);
    }

    private function invalid(\Illuminate\Validation\Validator $v): \Illuminate\Http\JsonResponse
    {
        return response()->json([
            'ok' => false,
            'error' => $v->errors()->first() ?: 'Please check the form and try again.',
            'field' => $v->errors()->keys()[0] ?? null,
            'errors' => $v->errors(),
        ], 422);
    }

    /* ============================== DEMO DATASET ============================== */
    /* Until the database layer is wired up, the admin console is served a   */
    /* consistent fictional dataset so every screen renders exactly like the */
    /* original app. All shapes mirror api/routes/admin_*.php.               */

    private function d(): array
    {
        if ($this->ds) {
            return $this->ds;
        }

        $today = now()->toDateString();
        $month = now()->format('Y-m');
        $settings = $this->settingsData();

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

    private function slotLabel(string $slot): string
    {
        [$h, $m] = array_map('intval', explode(':', $slot));
        $ap = $h < 12 ? 'am' : 'pm';
        $h12 = $h % 12 ?: 12;
        return $h12 . ':' . str_pad((string) $m, 2, '0', STR_PAD_LEFT) . ' ' . $ap;
    }

    private function shortDate(string $date): string
    {
        return date('j M Y', strtotime($date));
    }

    private function slots(): array
    {
        $out = [];
        for ($min = 8 * 60; $min <= 17 * 60 + 50; $min += 10) {
            $slot = sprintf('%02d:%02d', intdiv($min, 60), $min % 60);
            $out[] = ['value' => $slot, 'label' => $this->slotLabel($slot)];
        }
        return $out;
    }

    private function settingsData(): array
    {
        $cached = Cache::get('hx_admin_settings');
        $base = [
            'business_name' => 'HEXAGON Car Care',
            'business_tagline' => 'Drive clean.',
            'business_phone' => '0300-1112233',
            'whatsapp' => '923001112233',
            'business_email' => 'billing@hexagoncarcare.pk',
            'support_hours' => '9am to 9pm, every day',
            'business_address' => 'Office 12, Main Boulevard, DHA Phase 8, Karachi',
            'website' => 'https://hexagoncarcare.pk',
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
            'mail_from' => 'billing@hexagoncarcare.pk',
            'qr_discounts' => Cache::get('hx_qr_discounts', 0),
        ];
        return is_array($cached) ? array_merge($base, $cached) : $base;
    }

    private function inviteFor(string $name, string $phoneLocal): array
    {
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $first = explode(' ', trim($name))[0];
        $url = rtrim(config('app.url'), '/') . '/';
        $text = "Hi {$first}, welcome to the HEXAGON app.\n\n1. Open {$url}\n2. Tap \"First time here?\"\n3. Enter your mobile number and this code: {$code}\n\nThe code works for 7 days.";
        $waPhone = preg_replace('/\D/', '', $phoneLocal);
        if (str_starts_with($waPhone, '0')) {
            $waPhone = '92' . substr($waPhone, 1);
        }
        return ['code' => $code, 'phone' => $phoneLocal, 'message' => $text, 'wa' => 'https://wa.me/' . $waPhone . '?text=' . rawurlencode($text)];
    }

    /* ============================== OVERVIEW / DASHBOARD ============================== */

    public function dashboard(Request $request)
    {
        $d = $this->d();
        $today = $d['today'];

        $visitsToday = array_values(array_filter($d['visits'], fn ($v) => $v['date'] === $today));
        $status = ['scheduled' => 0, 'in_progress' => 0, 'done' => 0, 'absent' => 0, 'missed' => 0];
        foreach ($visitsToday as $v) {
            if (isset($status[$v['status']])) {
                $status[$v['status']]++;
            }
        }

        $staff = array_map(function ($x) {
            return [
                'id' => $x['id'], 'name' => $x['name'], 'team' => $x['team'], 'site' => $x['site'],
                'in_at' => $x['in_at'], 'out_at' => $x['out_at'], 'on_leave' => $x['on_leave'],
            ];
        }, array_values(array_filter($d['employees'], fn ($x) => $x['kind'] === 'worker')));

        $unpaid = array_values(array_filter($d['invoices'], fn ($i) => $i['status'] === 'unpaid'));
        $overdueInv = array_values(array_filter($unpaid, fn ($i) => $i['overdue']));
        $collected = array_sum(array_map(fn ($i) => $i['status'] === 'paid' && strtotime($i['paid_at'] ?? '') >= strtotime(now()->startOfMonth()) ? $i['total'] : 0, $d['invoices']));

        // Last 7 days bars.
        $week = [];
        for ($i = 6; $i >= 0; $i--) {
            $date = now()->subDays($i)->toDateString();
            $done = min(3 + ($i % 3), 7);
            $week[] = ['date' => $date, 'done' => $done, 'total' => 7 + ($i % 2)];
        }

        // Per-area cards.
        $areas = array_map(function ($s) use ($d, $today) {
            $siteCars = array_values(array_filter($d['cars'], fn ($c) => $c['site_id'] === $s['id'] && $c['active']));
            $siteVisits = array_values(array_filter($d['visits'], fn ($v) => $v['date'] === $today && in_array($v['car_id'], array_column($siteCars, 'id'))));
            $done = count(array_filter($siteVisits, fn ($v) => $v['status'] === 'done'));
            $staffList = array_values(array_filter($d['employees'], fn ($x) => $x['site_id'] === $s['id'] && $x['kind'] === 'worker'));
            return [
                'id' => $s['id'], 'name' => $s['name'],
                'cars' => count($siteCars), 'done' => $done, 'total' => count($siteVisits),
                'in_progress' => count(array_filter($siteVisits, fn ($v) => $v['status'] === 'in_progress')),
                'interior' => count(array_filter($siteVisits, fn ($v) => $v['interior_due'] && !$v['interior_done'])),
                'absent' => count(array_filter($siteVisits, fn ($v) => $v['status'] === 'absent')),
                'staff' => array_map(fn ($x) => ['name' => $x['name'], 'state' => !$x['in_at'] ? 'off' : ($x['out_at'] ? 'done' : 'in')], $staffList),
                'rating' => 4.6,
            ];
        }, array_values(array_filter($d['sites'], fn ($s) => $s['active'])));

        $toSend = array_values(array_filter($unpaid, fn ($i) => !$i['wa_sent_at']));
        $ending = array_values(array_filter($d['customers'], function ($c) {
            $sub = $c['sub'];
            return in_array($sub['status'], ['ending', 'upcoming'], true) && $c['status'] !== 'suspended';
        }));

        return $this->ok([
            'status' => $status,
            'staff' => $staff,
            'requests' => ['complaints' => 2, 'leave' => 1, 'night' => 1, 'pressure' => 2],
            'money' => [
                'collected' => $collected,
                'unpaid' => array_sum(array_column($unpaid, 'total')),
                'unpaid_count' => count($unpaid),
                'overdue_count' => count($overdueInv),
            ],
            'counts' => [
                'customers' => count($d['customers']),
                'cars' => count(array_filter($d['cars'], fn ($c) => $c['active'])),
                'employees' => count($d['employees']),
                'washes_month' => 214,
                'rating_month' => 4.6,
            ],
            'ending' => array_map(fn ($c) => ['id' => $c['id'], 'name' => $c['name'], 'sub_end' => $c['sub_end'], 'auto_renew' => $c['auto_renew'], 'paid_ahead' => 0], $ending),
            'low_ratings' => [
                ['id' => 1, 'rating' => 2, 'rating_note' => 'Seats were not vacuumed properly.', 'customer' => 'Ahmed Raza', 'plate' => 'ISB-771', 'date' => now()->subDays(3)->toDateString(), 'employee' => 'Ali Raza'],
            ],
            'week' => $week,
            'to_send' => array_map(fn ($i) => $i + ['customer' => $i['customer']], $toSend),
            'lead_days' => (int) ($d['settings']['invoice_lead_days'] ?? 3),
            'areas' => $areas,
            'service_day' => true,
            'night_enabled' => ($d['settings']['night_service'] ?? '0') === '1',
            'suspended' => count(array_filter($d['customers'], fn ($c) => $c['status'] === 'suspended')),
        ]);
    }

    public function areas(Request $request)
    {
        $d = $this->d();
        return $this->ok([
            'items' => array_map(fn ($s) => ['id' => $s['id'], 'name' => $s['name'], 'cars' => $s['cars']], array_values(array_filter($d['sites'], fn ($s) => $s['active']))),
        ]);
    }

    /* ============================== BOARD / ATTENDANCE ============================== */

    public function board(Request $request)
    {
        $d = $this->d();
        $date = $request->query('date', $d['today']);

        $teamsOut = array_map(function ($t) use ($d, $date) {
            $teamCars = array_column(array_filter($d['cars'], fn ($c) => $c['team'] === $t['name'] && $c['active']), 'id');
            $items = array_values(array_filter($d['visits'], fn ($v) => $v['date'] === $date && in_array($v['car_id'], $teamCars)));
            usort($items, fn ($a, $b) => strcmp($a['slot'], $b['slot']));
            return [
                'team' => $t['name'],
                'items' => array_map(function ($v) use ($d) {
                    $car = collect($d['cars'])->firstWhere('id', $v['car_id']);
                    $cust = collect($d['customers'])->firstWhere('id', $v['customer_id']);
                    return [
                        'id' => $v['id'], 'date' => $v['date'], 'slot' => $v['slot'], 'slot_label' => $v['slot_label'],
                        'plate' => $v['plate'], 'car' => $car['name'] ?? '', 'customer' => $cust['name'] ?? '',
                        'customer_id' => $v['customer_id'], 'kind' => $v['kind'],
                        'interior_due' => $v['interior_due'], 'employee' => $v['employee'],
                        'started_at' => $v['started_at'], 'finished_at' => $v['finished_at'],
                        'parking' => $car['parking'] ?? null,
                        'before' => $v['before'], 'after' => $v['after'], 'absent' => $v['absent'],
                        'rating' => $v['rating'], 'status' => $v['status'],
                    ];
                }, $items),
            ];
        }, array_values(array_filter($d['teams'], fn ($t) => $t['active'])));

        return $this->ok([
            'teams' => $teamsOut,
            'service_day' => true,
            'planned' => count($d['cars']),
        ]);
    }

    public function attendance(Request $request)
    {
        $d = $this->d();
        $date = $request->query('date', $d['today']);
        $isToday = $date === $d['today'];

        $items = array_map(function ($x) {
            $in = $x['in_at'] ? substr($x['in_at'], 11, 5) : null;
            $late = $in && $in > '08:10' && !$x['out_at'];
            $minutes = ($x['in_at'] && $x['out_at']) ? 240 : null;
            return [
                'id' => $x['id'], 'name' => $x['name'], 'code' => $x['code'],
                'team' => $x['team'], 'site' => $x['site'], 'note' => null,
                'in_at' => $x['in_at'], 'out_at' => $x['out_at'],
                'in_lat' => $x['in_at'] ? 24.8138 : null, 'in_lng' => $x['in_at'] ? 67.0300 : null,
                'in_dist' => $x['in_at'] ? 18 : null,
                'out_lat' => $x['out_at'] ? 24.8138 : null, 'out_lng' => $x['out_at'] ? 67.0300 : null,
                'out_dist' => $x['out_at'] ? 22 : null,
                'minutes' => $minutes, 'late' => $late, 'on_leave' => $x['on_leave'],
            ];
        }, array_values(array_filter($d['employees'], fn ($x) => $x['kind'] === 'worker')));

        return $this->ok([
            'items' => $items,
            'service_day' => true,
            'late_after' => '08:10',
        ]);
    }

    public function attendanceMonth(Request $request)
    {
        $d = $this->d();
        $empId = (int) $request->query('employee_id', 0);
        $month = $request->query('month', $d['month']);
        $emp = collect($d['employees'])->firstWhere('id', $empId) ?: $d['employees'][0];

        $items = [];
        $daysInMonth = (int) date('t', strtotime($month . '-01'));
        for ($day = 1; $day <= min($daysInMonth, 21); $day++) {
            $date = $month . '-' . str_pad((string) $day, 2, '0', STR_PAD_LEFT);
            if (date('N', strtotime($date)) === 7) {
                continue; // Sunday off
            }
            $items[] = [
                'date' => $date,
                'in_at' => $date . ' ' . sprintf('%02d:0%d:00', 8, $day % 10),
                'out_at' => $date . ' ' . sprintf('%02d:3%d:00', 17, $day % 10),
                'site' => $emp['site'], 'note' => null,
                'in_lat' => 24.8138, 'in_lng' => 67.0300, 'in_dist' => 15 + ($day % 20),
            ];
        }

        return $this->ok([
            'employee' => ['name' => $emp['name']],
            'month' => $month,
            'items' => $items,
        ]);
    }

    public function attendanceEdit(Request $request)
    {
        return $this->ok(['updated' => true]);
    }

    /* ============================== REQUESTS ============================== */

    public function requests(Request $request)
    {
        $d = $this->d();
        return $this->ok([
            'complaints' => [
                ['id' => 1, 'plate' => 'ISB-771', 'customer' => 'Ahmed Raza', 'clean_date' => now()->subDays(3)->toDateString(), 'text' => 'The seats were not vacuumed properly and there is still dust on the dashboard.', 'created_at' => now()->subDays(2)->subHours(4)->toDateTimeString(), 'status' => 'open', 'resolved_by' => null, 'employee' => 'Ali Raza', 'cost' => 300, 'resolution_note' => null],
                ['id' => 2, 'plate' => 'BRT-482', 'customer' => 'Rayyan Chaudhry', 'clean_date' => now()->subDays(6)->toDateString(), 'text' => 'Water spots left on the windshield after the wash.', 'created_at' => now()->subDays(5)->toDateTimeString(), 'status' => 'resolved', 'resolved_by' => 'customer', 'employee' => 'Usman Ali', 'cost' => 0, 'resolution_note' => 'Re-cleaned the glass on Saturday, customer confirmed.'],
            ],
            'nights' => [
                ['id' => 1, 'plate' => 'LEA-219', 'customer' => 'Rayyan Chaudhry', 'date' => now()->addDay()->toDateString(), 'window_label' => '8:00 pm to 9:00 pm', 'status' => 'pending', 'reason' => 'event', 'note' => 'Family guests coming over.', 'car' => 'Honda Civic', 'parking' => 'Basement 2, bay 15', 'team_id' => 1, 'price' => null, 'wa' => '923000000101'],
                ['id' => 2, 'plate' => 'KHI-305', 'customer' => 'Fatima Khan', 'date' => now()->addDays(2)->toDateString(), 'window_label' => '9:00 pm to 10:00 pm', 'status' => 'confirmed', 'reason' => 'unsatisfied', 'note' => null, 'car' => 'Suzuki Cultus', 'parking' => 'Car porch', 'team_id' => 2, 'price' => 0, 'wa' => '923000000103'],
            ],
            'leaves' => [
                ['id' => 1, 'name' => 'Ali Raza', 'date' => now()->addDays(3)->toDateString(), 'reason' => 'Family function out of town.', 'status' => 'pending', 'others_off' => []],
                ['id' => 2, 'name' => 'Bilal Khan', 'date' => now()->subDays(4)->toDateString(), 'reason' => 'Medical appointment.', 'status' => 'approved', 'others_off' => []],
            ],
            'pressure' => [
                ['id' => 1, 'plate' => 'BRT-482', 'customer' => 'Rayyan Chaudhry', 'note' => 'Heavy dust after the construction next door.', 'employee' => 'Usman Ali', 'created_at' => now()->subHours(20)->toDateTimeString(), 'photo' => null, 'status' => 'open', 'done_at' => null],
                ['id' => 2, 'plate' => 'LEA-219', 'customer' => 'Rayyan Chaudhry', 'note' => 'Mud on the wheels after rain.', 'employee' => 'Usman Ali', 'created_at' => now()->subDays(2)->toDateTimeString(), 'photo' => null, 'status' => 'done', 'done_at' => now()->subDay()->toDateString()],
            ],
            'changes' => [
                ['customer' => 'Ahmed Raza', 'plate' => 'ISB-771', 'old_label' => '8:00 am', 'new_label' => '8:30 am', 'date' => now()->subDays(1)->toDateString(), 'scope' => 'once'],
            ],
            'teams' => array_map(fn ($t) => ['id' => $t['id'], 'name' => $t['name']], $d['teams']),
            'night_enabled' => ($d['settings']['night_service'] ?? '0') === '1',
            'pressure_enabled' => ($d['settings']['pressure_recs_on'] ?? '1') !== '0',
            'pressure_limit' => (int) ($d['settings']['pressure_monthly'] ?? 4),
        ]);
    }

    public function leaveDecide(Request $request)
    {
        return $this->ok(['decided' => true]);
    }

    public function nightDecide(Request $request)
    {
        return $this->ok(['decided' => true]);
    }

    public function complaintResolve(Request $request)
    {
        return $this->ok(['resolved' => true]);
    }

    public function pressureUpdate(Request $request, $id)
    {
        return $this->ok(['updated' => true]);
    }

    /* ============================== CUSTOMERS ============================== */

    public function customersIndex(Request $request)
    {
        $d = $this->d();
        $filter = $request->query('filter', 'all');
        $q = mb_strtolower((string) $request->query('q', ''));

        $items = array_map(function ($c) use ($d) {
            $cars = array_values(array_filter($d['cars'], fn ($car) => $car['customer_id'] === $c['id'] && $car['active']));
            $unpaidCount = count(array_filter($d['invoices'], fn ($i) => $i['customer_id'] === $c['id'] && $i['status'] === 'unpaid'));
            return [
                'id' => $c['id'], 'name' => $c['name'], 'phone' => $c['phone'], 'phone_local' => $c['phone_local'],
                'email' => $c['email'], 'area' => $c['area'], 'address' => $c['address'],
                'plates' => implode(', ', array_column($cars, 'plate')),
                'price' => $c['price'], 'monthly_fee' => $c['monthly_fee'],
                'sub' => $c['sub'], 'unpaid' => $unpaidCount ?: ($c['unpaid'] ?? 0),
                'status' => $c['status'], 'last_login' => $c['last_login'],
                'has_password' => $c['has_password'],
                'sub_start' => $c['sub_start'], 'sub_end' => $c['sub_end'],
                'notes' => $c['notes'], 'plan' => $c['plan'],
            ];
        }, $d['customers']);

        if ($q !== '') {
            $items = array_values(array_filter($items, function ($c) use ($q) {
                return str_contains(mb_strtolower($c['name'] . ' ' . $c['phone_local'] . ' ' . $c['plates']), $q);
            }));
        }

        $subStatus = fn ($c) => $c['sub']['status'];
        if ($filter === 'active') {
            $items = array_values(array_filter($items, fn ($c) => $subStatus($c) === 'active'));
        } elseif ($filter === 'ending') {
            $items = array_values(array_filter($items, fn ($c) => $subStatus($c) === 'ending'));
        } elseif ($filter === 'unpaid') {
            $items = array_values(array_filter($items, fn ($c) => $c['unpaid'] > 0));
        } elseif ($filter === 'suspended') {
            $items = array_values(array_filter($items, fn ($c) => $subStatus($c) === 'suspended' || $c['status'] === 'suspended'));
        } elseif ($filter === 'expired') {
            $items = array_values(array_filter($items, fn ($c) => in_array($subStatus($c), ['expired', 'none', 'upcoming'], true)));
        }

        return $this->ok(['items' => array_values($items)]);
    }

    public function customersShow(Request $request, $id)
    {
        $d = $this->d();
        $c = collect($d['customers'])->firstWhere('id', (int) $id);
        if (!$c) {
            return $this->fail('Customer not found.', 404);
        }

        $cars = array_values(array_filter($d['cars'], fn ($car) => $car['customer_id'] === $c['id']));
        $monthStart = now()->startOfMonth()->toDateString();
        $monthEnd = now()->endOfMonth()->toDateString();
        $carsOut = array_map(function ($car) use ($d, $monthStart, $monthEnd) {
            $carVisits = array_values(array_filter($d['visits'], fn ($v) => $v['car_id'] === $car['id']));
            $lastInterior = collect($carVisits)->sortByDesc('date')->firstWhere('interior_done', true);
            $nextInterior = collect($carVisits)->sortBy('date')->first(fn ($v) => $v['interior_due'] && !$v['interior_done']);
            $interiorUsed = count(array_filter($carVisits, fn ($v) => $v['interior_done'] && $v['date'] >= $monthStart && $v['date'] <= $monthEnd));
            return $car + [
                'year' => $car['year'],
                'interior' => [
                    'quota' => ['used' => $interiorUsed, 'quota' => (int) ($d['settings']['interior_quota'] ?? 4), 'resets' => $monthEnd],
                    'next' => $nextInterior['date'] ?? null,
                    'days_since' => $lastInterior ? (int) ((strtotime($d['today']) - strtotime($lastInterior['date'])) / 86400) : null,
                ],
            ];
        }, $cars);

        $visitsOut = array_values(array_map(function ($v) {
            return ['id' => $v['id'], 'date' => $v['date'], 'plate' => $v['plate'], 'status' => $v['status'], 'finished_at' => $v['finished_at'], 'slot_label' => $v['slot_label'], 'employee' => $v['employee'], 'rating' => $v['rating']];
        }, array_filter($d['visits'], fn ($v) => in_array($v['car_id'], array_column($cars, 'id')))));
        usort($visitsOut, fn ($a, $b) => strcmp($b['date'], $a['date']));

        $invoicesOut = array_values(array_map(fn ($i) => $i, array_filter($d['invoices'], fn ($i) => $i['customer_id'] === $c['id'])));
        usort($invoicesOut, fn ($a, $b) => strcmp($b['issue_date'], $a['issue_date']));

        // Overdue banner data: oldest unpaid overdue invoice.
        $overdueInv = collect($invoicesOut)->first(fn ($i) => $i['overdue']);
        $overdue = $overdueInv ? [
            'invoice_id' => $overdueInv['id'], 'number' => $overdueInv['number'],
            'total' => $overdueInv['total'], 'due_date' => $overdueInv['due_date'],
            'days' => $overdueInv['overdue_days'], 'fines' => $overdueInv['penalties'] * 500,
            'suspended_at' => $overdueInv['suspended_at'],
            'suspend_on' => now()->addDays(max(0, 12 - $overdueInv['overdue_days']))->toDateString(),
        ] : null;

        return $this->ok([
            'customer' => $c + ['overdue' => $overdue],
            'cars' => $carsOut,
            'visits' => array_slice($visitsOut, 0, 10),
            'invoices' => $invoicesOut,
            'sites' => array_map(fn ($s) => ['id' => $s['id'], 'name' => $s['name'], 'active' => $s['active']], $d['sites']),
            'teams' => array_map(fn ($t) => ['id' => $t['id'], 'name' => $t['name'], 'site_id' => $t['site_id'], 'cars' => $t['cars'], 'slots' => $this->teamSlots($d, $t['id'])], $d['teams']),
            'slots' => $this->slots(),
            'capacity' => 1,
            'team_max_cars' => 10,
            'perfumes' => array_map(fn ($p) => ['id' => $p['id'], 'name' => $p['name'], 'active' => $p['active']], $d['perfumes']),
        ]);
    }

    private function teamSlots(array $d, int $teamId): array
    {
        $team = collect($d['teams'])->firstWhere('id', $teamId);
        $slots = [];
        foreach ($this->slots() as $s) {
            $slots[$s['value']] = count(array_filter($d['cars'], fn ($c) => $c['team'] === ($team['name'] ?? '') && $c['slot'] === $s['value'] && $c['active']));
        }
        return $slots;
    }

    public function customersStore(Request $request)
    {
        $v = Validator::make($request->all(), [
            'name' => 'required|string|max:120',
            'phone' => 'required|string|max:20',
        ]);
        if ($v->fails()) {
            return $this->invalid($v);
        }
        $d = $this->d();
        $maxId = max(array_column($d['customers'], 'id'));
        return $this->ok([
            'id' => $maxId + 1,
            'invite' => $this->inviteFor($request->input('name'), $request->input('phone', '0300-0000000')),
        ]);
    }

    public function customersQuick(Request $request)
    {
        $v = Validator::make($request->all(), [
            'name' => 'required|string|max:120',
            'phone' => 'required|string|max:20',
            'plate' => 'required|string|max:20',
        ]);
        if ($v->fails()) {
            return $this->invalid($v);
        }
        $d = $this->d();
        $maxId = max(array_column($d['customers'], 'id'));
        $slot = $request->input('slot') ?: '08:00';
        return $this->ok([
            'customer_id' => $maxId + 1,
            'car' => ['id' => 99, 'plate' => strtoupper($request->input('plate')), 'slot' => $slot, 'slot_label' => $this->slotLabel($slot)],
            'invite' => $this->inviteFor($request->input('name'), $request->input('phone', '0300-0000000')),
        ]);
    }

    public function customersRenew(Request $request, $id)
    {
        return $this->ok(['renewed' => true]);
    }

    public function customersUnsuspend(Request $request, $id)
    {
        return $this->ok(['unsuspended' => true]);
    }

    public function carsStore(Request $request)
    {
        return $this->ok(['saved' => true]);
    }

    /* ============================== EMPLOYEES ============================== */

    public function employeesIndex(Request $request)
    {
        $d = $this->d();
        return $this->ok([
            'items' => $d['employees'],
            'teams' => array_map(fn ($t) => ['id' => $t['id'], 'name' => $t['name'], 'site_id' => $t['site_id'], 'workers' => count($t['members'])], $d['teams']),
            'sites' => array_map(fn ($s) => ['id' => $s['id'], 'name' => $s['name']], array_values(array_filter($d['sites'], fn ($s) => $s['active']))),
        ]);
    }

    public function employeesShow(Request $request, $id)
    {
        $d = $this->d();
        $x = collect($d['employees'])->firstWhere('id', (int) $id);
        if (!$x) {
            return $this->fail('Employee not found.', 404);
        }

        $month = $this->payLine($x, $d['month']);

        $recent = array_values(array_map(function ($v) {
            return ['id' => $v['id'], 'date' => $v['date'], 'plate' => $v['plate'], 'status' => $v['status'], 'rating' => $v['rating']];
        }, array_slice($d['visits'], 0, 6)));

        return $this->ok([
            'employee' => $x,
            'month' => $month,
            'teams' => array_map(fn ($t) => ['id' => $t['id'], 'name' => $t['name'], 'site_id' => $t['site_id'], 'workers' => count($t['members'])], $d['teams']),
            'sites' => array_map(fn ($s) => ['id' => $s['id'], 'name' => $s['name']], $d['sites']),
            'recent' => $recent,
            'advances' => [
                ['id' => 1, 'date' => now()->subDays(9)->toDateString(), 'amount' => 5000, 'month' => now()->format('Y-m'), 'note' => 'Family emergency'],
            ],
            'leaves' => [
                ['id' => 2, 'date' => now()->subDays(4)->toDateString(), 'reason' => 'Medical appointment', 'status' => 'approved'],
            ],
            'supervises' => $x['kind'] === 'supervisor' ? [
                'areas' => [['id' => 1, 'name' => 'DHA Phase 8, Block B']],
                'teams' => [['name' => 'DHA team', 'site' => 'DHA Phase 8, Block B', 'cars' => 5, 'direct' => false]],
            ] : null,
        ]);
    }

    public function employeesStore(Request $request)
    {
        $v = Validator::make($request->all(), [
            'name' => 'required|string|max:120',
            'phone' => 'required|string|max:20',
        ]);
        if ($v->fails()) {
            return $this->invalid($v);
        }
        $d = $this->d();
        $maxId = max(array_column($d['employees'], 'id'));
        return $this->ok([
            'id' => $maxId + 1,
            'invite' => $this->inviteFor($request->input('name'), $request->input('phone', '0300-0000000')),
        ]);
    }

    /* ============================== SITES / TEAMS / SLOTS ============================== */

    public function sitesIndex(Request $request)
    {
        $d = $this->d();
        $sitesOut = array_map(function ($s) use ($d) {
            $staff = count(array_filter($d['employees'], fn ($x) => $x['site_id'] === $s['id']));
            $customers = count(array_unique(array_map(fn ($c) => $c['customer_id'], array_filter($d['cars'], fn ($car) => $car['site_id'] === $s['id'] && $car['active']))));
            $cars = count(array_filter($d['cars'], fn ($car) => $car['site_id'] === $s['id'] && $car['active']));
            return $s + ['staff' => $staff, 'customers' => $customers, 'cars' => $cars];
        }, $d['sites']);

        $teamsOut = array_map(function ($t) use ($d) {
            $members = array_map(fn ($m) => ['id' => $m['id'], 'name' => $m['name'], 'photo' => null], $t['members']);
            $emp = collect($d['employees'])->firstWhere('id', $t['supervisor_id']);
            return $t + [
                'members' => $members,
                'supervisor' => $t['supervisor_from_area'] ? ($d['sites'][0]['supervisor'] ?? null) : $t['supervisor'],
                'supervisor_id' => $t['supervisor_id'],
            ];
        }, $d['teams']);

        return $this->ok([
            'sites' => $sitesOut,
            'teams' => $teamsOut,
            'supervisors' => array_values(array_map(fn ($x) => ['id' => $x['id'], 'name' => $x['name']], array_filter($d['employees'], fn ($x) => $x['kind'] === 'supervisor'))),
            'team_max_cars' => 10,
            'team_size' => 2,
            'slot_minutes' => 10,
            'hours' => ['start' => '08:00', 'end' => '18:00', 'per_hour' => 6, 'minutes' => 10, 'slots' => 60, 'team_max_cars' => 10],
        ]);
    }

    public function sitesStore(Request $request)
    {
        return $this->ok(['paused' => 0, 'resumed' => 0, 'saved' => true]);
    }

    public function teamsStore(Request $request)
    {
        return $this->ok(['saved' => true]);
    }

    public function sitesSlots(Request $request, $id)
    {
        $d = $this->d();
        $site = collect($d['sites'])->firstWhere('id', (int) $id);
        if (!$site) {
            return $this->fail('Area not found.', 404);
        }

        $siteTeams = array_values(array_filter($d['teams'], fn ($t) => $t['site_id'] === $site['id'] && $t['active']));
        $capacity = max(1, count($siteTeams));
        $siteCars = array_values(array_filter($d['cars'], fn ($c) => $c['site_id'] === $site['id']));

        $slots = array_map(function ($s) use ($d, $siteTeams, $capacity, $siteCars) {
            $carsHere = [];
            $used = 0;
            foreach ($siteTeams as $t) {
                $teamCars = array_values(array_filter($siteCars, fn ($c) => $c['team'] === $t['name'] && $c['slot'] === $s['value']));
                foreach ($teamCars as $car) {
                    $used++;
                    $cust = collect($d['customers'])->firstWhere('id', $car['customer_id']);
                    $carsHere[] = [
                        'id' => $car['id'], 'plate' => $car['plate'], 'customer' => $cust['name'] ?? '',
                        'customer_id' => $car['customer_id'], 'slot' => $car['slot'],
                        'photo' => $car['photo'], 'model' => $car['name'], 'body_label' => $car['body_label'],
                        'parking' => $car['parking'],
                    ];
                }
            }
            return [
                'slot' => $s['value'], 'label' => $s['label'],
                'used' => $used, 'left' => max(0, $capacity - $used), 'capacity' => $capacity,
                'cars' => $carsHere,
            ];
        }, $this->slots());

        $unslotted = array_values(array_map(function ($car) use ($d) {
            $cust = collect($d['customers'])->firstWhere('id', $car['customer_id']);
            return ['id' => $car['id'], 'plate' => $car['plate'], 'customer' => $cust['name'] ?? '', 'customer_id' => $car['customer_id'], 'slot' => $car['slot'], 'photo' => $car['photo'], 'model' => $car['name'], 'body_label' => $car['body_label'], 'parking' => $car['parking']];
        }, array_filter($siteCars, fn ($c) => !$c['slot'] || !$c['active'])));

        $teamsOut = array_map(function ($t) use ($d) {
            $members = array_map(function ($m) use ($d) {
                $emp = collect($d['employees'])->firstWhere('id', $m['id']);
                return ['id' => $m['id'], 'name' => $m['name'], 'photo' => $emp['photo_url'] ?? null, 'police_status' => $emp['police_status'] ?? 'pending'];
            }, $t['members']);
            $siteSup = collect($d['sites'])->firstWhere('id', $t['site_id']);
            $supName = $t['supervisor_from_area'] ? ($siteSup['supervisor'] ?? null) : $t['supervisor'];
            return [
                'name' => $t['name'], 'cars' => $t['cars'], 'supervisor' => $supName,
                'members' => $members,
            ];
        }, $siteTeams);

        $activeCars = count(array_filter($siteCars, fn ($c) => $c['active']));

        return $this->ok([
            'site' => ['id' => $site['id'], 'name' => $site['name'], 'address' => $site['address']],
            'teams' => $teamsOut,
            'slots' => $slots,
            'unslotted' => $unslotted,
            'totals' => [
                'cars' => $activeCars,
                'free' => array_sum(array_map(fn ($s) => $s['left'], $slots)),
            ],
            'slot_minutes' => 10,
            'team_max_cars' => 10,
            'perfumes' => array_map(fn ($p) => ['id' => $p['id'], 'name' => $p['name']], array_filter($d['perfumes'], fn ($p) => $p['active'])),
        ]);
    }

    public function sitesDelete(Request $request, $id)
    {
        return $this->ok(['paused' => 2]);
    }

    public function carsSlot(Request $request, $id)
    {
        $slot = (string) $request->input('slot', '');
        return $this->ok(['car' => ['slot' => $slot, 'slot_label' => $this->slotLabel($slot)]]);
    }

    public function visitsShow(Request $request, $id)
    {
        $d = $this->d();
        $v = collect($d['visits'])->firstWhere('id', (int) $id);
        if (!$v) {
            return $this->fail('Visit not found.', 404);
        }
        $car = collect($d['cars'])->firstWhere('id', $v['car_id']);
        $cust = collect($d['customers'])->firstWhere('id', $v['customer_id']);
        return $this->ok([
            'visit' => $v,
            'car' => $car ? ['id' => $car['id'], 'plate' => $car['plate'], 'name' => $car['name'], 'team' => $car['team'], 'parking' => $car['parking']] : null,
            'customer' => ['id' => $cust['id'] ?? 0, 'name' => $cust['name'] ?? '', 'wa' => $cust['phone'] ?? ''],
        ]);
    }

    public function visitsStatus(Request $request, $id)
    {
        $v = Validator::make($request->all(), [
            'status' => 'required|string|in:scheduled,in_progress,done,absent,missed,cancelled',
        ]);
        if ($v->fails()) {
            return $this->invalid($v);
        }
        return $this->ok(['updated' => true]);
    }

    /* ============================== INVOICES ============================== */

    private function methods(): array
    {
        return ['cash' => 'Cash', 'bank' => 'Bank transfer', 'jazzcash' => 'JazzCash', 'easypaisa' => 'Easypaisa'];
    }

    private function business(): array
    {
        $s = $this->settingsData();
        return [
            'name' => $s['business_name'], 'tagline' => $s['business_tagline'],
            'phone' => $s['business_phone'], 'whatsapp' => $s['whatsapp'],
            'email' => $s['business_email'], 'support_hours' => $s['support_hours'],
            'address' => $s['business_address'], 'website' => $s['website'],
            'pay_bank' => $s['pay_bank'], 'pay_jazzcash' => $s['pay_jazzcash'], 'pay_easypaisa' => $s['pay_easypaisa'],
            'terms' => array_values(array_filter(array_map('trim', explode("\n", (string) $s['invoice_terms'])))),
        ];
    }

    public function invoicesIndex(Request $request)
    {
        $d = $this->d();
        $monthStart = now()->startOfMonth()->toDateString();
        $unpaid = array_values(array_filter($d['invoices'], fn ($i) => $i['status'] === 'unpaid'));
        $overdue = array_values(array_filter($unpaid, fn ($i) => $i['overdue']));

        $items = $d['invoices'];
        $status = $request->query('status', 'all');
        if ($status !== 'all') {
            $items = array_values(array_filter($items, function ($i) use ($status) {
                if ($status === 'overdue') {
                    return $i['overdue'];
                }
                return $i['status'] === $status;
            }));
        }
        $q = mb_strtolower((string) $request->query('q', ''));
        if ($q !== '') {
            $items = array_values(array_filter($items, fn ($i) => str_contains(mb_strtolower($i['number'] . ' ' . $i['customer']['name'] . ' ' . $i['customer']['phone_local']), $q)));
        }
        usort($items, fn ($a, $b) => strcmp($b['issue_date'], $a['issue_date']));

        return $this->ok([
            'items' => $items,
            'summary' => [
                'collected_month' => array_sum(array_map(fn ($i) => $i['status'] === 'paid' && $i['paid_at'] >= $monthStart ? $i['total'] : 0, $d['invoices'])),
                'issued_month' => array_sum(array_map(fn ($i) => $i['issue_date'] >= $monthStart ? $i['total'] : 0, $d['invoices'])),
                'unpaid' => array_sum(array_column($unpaid, 'total')),
                'overdue' => array_sum(array_column($overdue, 'total')),
            ],
            'methods' => $this->methods(),
        ]);
    }

    public function invoicesShow(Request $request, $id)
    {
        $d = $this->d();
        $inv = collect($d['invoices'])->firstWhere('id', (int) $id);
        if (!$inv) {
            return $this->fail('Invoice not found.', 404);
        }
        return $this->ok([
            'invoice' => $inv,
            'business' => $this->business(),
            'methods' => $this->methods(),
        ]);
    }

    public function invoicesStore(Request $request)
    {
        $v = Validator::make($request->all(), [
            'customer_id' => 'required',
            'period_start' => 'required|date',
            'due_date' => 'required|date',
            'items' => 'required|array|min:1',
        ]);
        if ($v->fails()) {
            return $this->invalid($v);
        }
        $d = $this->d();
        $maxId = max(array_column($d['invoices'], 'id'));
        $total = array_sum(array_map(fn ($it) => (float) ($it['amount'] ?? 0), $request->input('items', []))) - (float) $request->input('discount', 0);
        $c = collect($d['customers'])->firstWhere('id', (int) $request->input('customer_id'));
        $inv = $this->invoice($maxId + 1, 'HX-2026-' . str_pad((string) ($maxId + 1), 4, '0', STR_PAD_LEFT), (int) $request->input('customer_id'), 'unpaid', $d['today'], $request->input('due_date'), $request->input('period_start'), now()->parse($request->input('period_start'))->addMonth()->subDay()->toDateString(), max(0, $total), (float) $request->input('discount', 0), null, null, null, false, null, null, 0, $d['customers']);
        $inv['items'] = array_map(fn ($it) => ['label' => $it['label'] ?? '', 'amount' => (float) ($it['amount'] ?? 0)], $request->input('items', []));
        $inv['auto'] = 0;
        $inv['note'] = $request->input('note');
        return $this->ok(['invoice' => $inv]);
    }

    public function invoicesPrefill(Request $request)
    {
        $d = $this->d();
        $cid = (int) $request->query('customer_id', 0);
        $c = collect($d['customers'])->firstWhere('id', $cid) ?: $d['customers'][0];
        $s = $d['settings'];
        $price = $c['monthly_fee'] ?: ($s['plan_prices'][(string) count(array_filter($d['cars'], fn ($car) => $car['customer_id'] === $c['id'] && $car['active']))] ?? 4500);
        $start = $c['sub_end'] && $c['sub_end'] > $d['today'] ? now()->parse($c['sub_end'])->addDay()->toDateString() : now()->startOfMonth()->addMonth()->toDateString();
        return $this->ok([
            'plan' => $c['plan'],
            'price' => $price,
            'period_start' => $start,
            'period_end' => now()->parse($start)->addMonth()->subDay()->toDateString(),
            'referrals' => 1,
            'customer' => ['name' => $c['name'], 'email' => $c['email']],
        ]);
    }

    public function invoicesPay(Request $request, $id)
    {
        return $this->ok(['paid' => true]);
    }

    public function invoicesEmail(Request $request, $id)
    {
        return $this->ok(['message' => 'Invoice emailed to the customer.']);
    }

    public function invoicesWaSent(Request $request, $id)
    {
        return $this->ok(['sent' => true]);
    }

    public function invoicesWaiveFees(Request $request, $id)
    {
        $d = $this->d();
        $inv = collect($d['invoices'])->firstWhere('id', (int) $id);
        return $this->ok(['invoice' => $inv ? $inv + ['fees_waived' => true, 'penalties' => 0] : null]);
    }

    public function invoicesVoid(Request $request, $id)
    {
        return $this->ok(['voided' => true]);
    }

    /* ============================== PAYROLL ============================== */

    private function payLine(array $emp, string $month): array
    {
        $s = $this->settingsData();
        $perCar = (int) ($s['pay_per_car'] ?? 400);
        $perReview = (int) ($s['pay_per_review'] ?? 50);
        $complaint = (int) ($s['deduct_complaint'] ?? 300);
        $off = (int) ($s['deduct_off'] ?? 800);
        $late = (int) ($s['deduct_late'] ?? 200);

        $washes = $emp['kind'] === 'supervisor' ? 0 : 92;
        $reviews = $emp['rating_count'] ?? 0;
        $complaints = $emp['id'] === 6 ? 1 : 0;
        $offs = 0;
        $lates = $emp['id'] === 4 ? 1 : 0;
        $advances = $emp['id'] === 4 ? 5000 : 0;

        $earnCars = $washes * $perCar;
        $earnReviews = $reviews * $perReview;
        $dedComplaints = $complaints * $complaint;
        $dedOffs = $offs * $off;
        $dedLates = $lates * $late;
        $deductions = $dedComplaints + $dedOffs + $dedLates;
        $earn = $earnCars + $earnReviews;
        $computed = max(0, $earn - $deductions - $advances);

        $lines = [];
        if ($earnCars > 0) {
            $lines[] = ['label' => $washes . ' cars on the team list', 'amount' => $earnCars, 'type' => 'earn', 'key' => 'cars', 'items' => ['BRT-482', 'LEA-219', 'ISB-771', 'KHI-305', 'LHE-884']];
        }
        if ($earnReviews > 0) {
            $lines[] = ['label' => $reviews . ' positive reviews', 'amount' => $earnReviews, 'type' => 'earn', 'key' => 'reviews', 'items' => ['5 stars, BRT-482', '5 stars, LEA-219', '4 stars, KHI-305']];
        }
        if ($dedComplaints > 0) {
            $lines[] = ['label' => $complaints . ' complaint' . ($complaints > 1 ? 's' : ''), 'amount' => -$dedComplaints, 'type' => 'deduct', 'key' => 'complaint', 'detail' => 'Customer feedback about the clean.'];
        }
        if ($dedOffs > 0) {
            $lines[] = ['label' => $offs . ' day' . ($offs > 1 ? 's' : '') . ' off', 'amount' => -$dedOffs, 'type' => 'deduct', 'key' => 'off', 'detail' => 'Approved day off.'];
        }
        if ($dedLates > 0) {
            $lines[] = ['label' => $lates . ' late clock-in' . ($lates > 1 ? 's' : ''), 'amount' => -$dedLates, 'type' => 'deduct', 'key' => 'late', 'detail' => 'Clocked in after the first slot plus grace.'];
        }
        if ($advances > 0) {
            $lines[] = ['label' => 'Salary advance', 'amount' => -$advances, 'type' => 'advance', 'key' => 'advance', 'detail' => 'Family emergency, 12 ' . date('M', strtotime($month . '-01'))];
        }

        return [
            'employee_id' => $emp['id'], 'name' => $emp['name'], 'code' => $emp['code'],
            'month' => $month, 'status' => 'open', 'paid_at' => null, 'method' => null,
            'net' => $computed, 'days_worked' => 18, 'washes' => $washes,
            'rating_avg' => $emp['rating_avg'], 'rating_count' => $reviews,
            'deductions' => $deductions, 'advances' => $advances,
            'counts' => ['complaints' => $complaints, 'offs' => $offs, 'lates' => $lates, 'cars' => $washes, 'reviews' => $reviews],
            'breakdown' => [
                'lines' => $lines, 'earn' => $earn, 'deductions' => $deductions,
                'advances' => $advances, 'computed' => $computed, 'override' => null,
            ],
        ];
    }

    public function payroll(Request $request)
    {
        $d = $this->d();
        $month = $request->query('month', $d['month']);
        $workers = array_values(array_filter($d['employees'], fn ($x) => $x['kind'] === 'worker'));
        $lines = array_map(fn ($x) => $this->payLine($x, $month), $workers);
        $s = $d['settings'];

        return $this->ok([
            'month' => $month,
            'totals' => [
                'net' => array_sum(array_column($lines, 'net')),
                'paid' => 0,
                'earn' => array_sum(array_map(fn ($l) => $l['breakdown']['earn'], $lines)),
                'deductions' => array_sum(array_column($lines, 'deductions')),
                'advances' => array_sum(array_column($lines, 'advances')),
            ],
            'rules' => [
                'per_car' => (int) ($s['pay_per_car'] ?? 400),
                'per_review' => (int) ($s['pay_per_review'] ?? 50),
                'complaint' => (int) ($s['deduct_complaint'] ?? 300),
                'repeat_complaint' => (int) ($s['deduct_repeat_complaint'] ?? 600),
                'off' => (int) ($s['deduct_off'] ?? 800),
                'late' => (int) ($s['deduct_late'] ?? 200),
            ],
            'lines' => $lines,
            'advances' => [
                ['id' => 1, 'name' => 'Usman Ali', 'date' => now()->subDays(9)->toDateString(), 'amount' => 5000, 'note' => 'Family emergency'],
            ],
            'methods' => $this->methods(),
        ]);
    }

    public function payrollPay(Request $request)
    {
        return $this->ok(['paid' => true]);
    }

    public function payrollAdjust(Request $request)
    {
        $d = $this->d();
        $month = $request->input('month', $d['month']);
        $empId = (int) $request->input('employee_id', 0);
        $emp = collect($d['employees'])->firstWhere('id', $empId) ?: $d['employees'][0];
        $line = $this->payLine($emp, $month);

        $kind = $request->input('kind');
        $b = $line['breakdown'];
        if ($kind === 'deduct' || $kind === 'add') {
            $amount = (float) $request->input('amount', 0);
            $signed = $kind === 'deduct' ? -abs($amount) : abs($amount);
            $b['lines'][] = ['label' => $request->input('reason', $kind === 'deduct' ? 'Deduction' : 'Extra pay'), 'amount' => $signed, 'type' => 'deduct', 'adjustment' => 1, 'detail' => $request->input('reason')];
            $b['computed'] = max(0, $b['computed'] + $signed);
            $b['deductions'] = max(0, $b['deductions'] + ($kind === 'deduct' ? abs($amount) : -abs($amount)));
        } elseif ($kind === 'override') {
            $b['override'] = ['by' => Auth::user()->name ?? 'Admin', 'at' => now()->toDateString(), 'reason' => $request->input('reason', 'Final salary'), 'amount' => (float) $request->input('amount', 0)];
            $b['computed'] = $b['override']['amount'];
        } elseif ($kind === 'clear_override') {
            $b['override'] = null;
        }
        $line['net'] = $b['override'] ? $b['override']['amount'] : max(0, $b['computed']);
        $line['breakdown'] = $b;
        $line['deductions'] = $b['deductions'];

        return $this->ok(['line' => $line]);
    }

    public function payrollReopen(Request $request)
    {
        return $this->ok(['reopened' => true]);
    }

    public function advancesStore(Request $request)
    {
        return $this->ok(['added' => true]);
    }

    public function advancesDelete(Request $request, $id)
    {
        return $this->ok(['deleted' => true]);
    }

    /* ============================== SITES / PARTNERS / PERFUMES / ADMINS ============================== */

    public function partnersIndex(Request $request)
    {
        $d = $this->d();
        return $this->ok([
            'items' => $d['partners'],
            'app_url' => $d['settings']['app_url'],
            'qr_enabled' => (int) ($d['settings']['qr_discounts'] ?? 0),
        ]);
    }

    public function partnersStore(Request $request)
    {
        return $this->ok(['saved' => true]);
    }

    public function partnersDelete(Request $request, $id)
    {
        return $this->ok(['deleted' => true]);
    }

    public function perfumesIndex(Request $request)
    {
        return $this->ok(['items' => $this->d()['perfumes']]);
    }

    public function perfumesStore(Request $request)
    {
        return $this->ok(['saved' => true]);
    }

    public function adminsIndex(Request $request)
    {
        $me = Auth::id();
        $items = User::role('admin')->orderBy('id')->get()->map(function ($u) use ($me) {
            return [
                'id' => $u->id, 'name' => $u->name,
                'phone' => $u->phone, 'phone_local' => $u->phone,
                'email' => $u->email,
                'status' => $u->status === 'disabled' ? 'disabled' : ($u->password ? 'active' : 'invited'),
                'last_login' => $u->last_login_at,
                'me' => (int) $u->id === (int) $me,
            ];
        })->all();
        return $this->ok(['items' => $items]);
    }

    public function adminsStore(Request $request)
    {
        $v = Validator::make($request->all(), [
            'name' => 'required|string|max:120',
            'phone' => 'required|string|max:20',
        ]);
        if ($v->fails()) {
            return $this->invalid($v);
        }
        $maxId = (int) User::max('id');
        return $this->ok([
            'id' => $maxId + 1,
            'invite' => $this->inviteFor($request->input('name'), $request->input('phone', '0300-0000000')),
        ]);
    }

    public function audit(Request $request)
    {
        return $this->ok([
            'items' => [
                ['id' => 9, 'name' => 'Admin', 'action' => 'invoice.marked_paid', 'detail' => 'HX-2026-0007 marked paid by JazzCash', 'created_at' => now()->subHours(3)->toDateTimeString()],
                ['id' => 8, 'name' => 'Admin', 'action' => 'customer.suspended', 'detail' => 'Bilal Ahmed suspended for overdue invoice HX-2026-0011', 'created_at' => now()->subDay()->toDateTimeString()],
                ['id' => 7, 'name' => 'System', 'action' => 'invoice.sent', 'detail' => 'HX-2026-0008 sent to Rayyan Chaudhry', 'created_at' => now()->subDay()->subHours(5)->toDateTimeString()],
                ['id' => 6, 'name' => 'Admin', 'action' => 'visit.status', 'detail' => 'Visit #1 marked done', 'created_at' => now()->subHours(6)->toDateTimeString()],
                ['id' => 5, 'name' => 'System', 'action' => 'complaint.created', 'detail' => 'Complaint on ISB-771 from Ahmed Raza', 'created_at' => now()->subDays(2)->toDateTimeString()],
            ],
        ]);
    }

    /* ============================== SETTINGS / SYSTEM ============================== */

    public function settings(Request $request)
    {
        $s = $this->settingsData();
        $hours = ['start' => '08:00', 'end' => '18:00', 'per_hour' => 6, 'minutes' => 10, 'slots' => 60, 'team_max_cars' => 10];
        return $this->ok([
            'settings' => $s,
            'version' => '1.9.0',
            'php' => PHP_VERSION,
            'hours' => $hours,
            'cron_path' => 'php artisan schedule:run',
            'cron_last' => now()->subMinutes(4)->toDateTimeString(),
            'push_ready' => (bool) config('services.vapid.public'),
            'has_sample' => Cache::get('hx_has_sample', true),
        ]);
    }

    public function settingsSave(Request $request)
    {
        $incoming = $request->input('settings', []);
        $planPrices = $request->input('plan_prices', []);
        $current = Cache::get('hx_admin_settings', []);

        if (isset($incoming['qr_discounts'])) {
            Cache::put('hx_qr_discounts', (int) $incoming['qr_discounts'], now()->addDays(30));
        }
        unset($incoming['qr_discounts'], $incoming['app_url']);

        $merged = array_merge($current, $incoming);
        if (is_array($planPrices) && $planPrices) {
            $merged['plan_prices'] = array_merge($current['plan_prices'] ?? ['1' => 4500, '2' => 8000, '3' => 10500], $planPrices);
        }
        Cache::put('hx_admin_settings', $merged, now()->addDays(30));

        return $this->ok(['saved' => true]);
    }

    public function broadcast(Request $request)
    {
        $d = $this->d();
        $audience = $request->input('audience', 'everyone');
        $sent = $audience === 'customers' ? count($d['customers']) : ($audience === 'employees' ? count($d['employees']) : count($d['customers']) + count($d['employees']));
        return $this->ok(['sent' => $sent]);
    }

    public function cronRun(Request $request)
    {
        return $this->ok(['log' => ['Invoices checked', 'Renewal reminders sent', 'Visits planned for tomorrow', 'Missed-visit notices sent']]);
    }

    public function sampleClear(Request $request)
    {
        Cache::put('hx_has_sample', false, now()->addDays(30));
        return $this->ok(['message' => 'Sample data removed.']);
    }

    public function export(Request $request)
    {
        $kind = $request->query('kind', 'customers');
        $month = $request->query('month', '');
        $d = $this->d();
        $filename = 'hexagon-' . $kind . ($month ? '-' . $month : '') . '.csv';

        $rows = match ($kind) {
            'customers' => array_map(fn ($c) => [$c['name'], $c['phone_local'], $c['area'], $c['plan'], $c['price']], $d['customers']),
            'visits' => array_map(fn ($v) => [$v['date'], $v['plate'], $v['slot_label'], $v['status']], $d['visits']),
            'invoices' => array_map(fn ($i) => [$i['number'], $i['customer']['name'], $i['total'], $i['status'], $i['due_date']], $d['invoices']),
            'payroll' => array_map(fn ($l) => [$l['name'], $l['month'], $l['net'], $l['status']], $this->payrollLines($d)),
            'attendance' => array_map(fn ($x) => [$x['name'], $x['in_at'], $x['out_at']], $d['employees']),
            default => [],
        };

        $csv = '';
        foreach ($rows as $r) {
            $csv .= implode(',', array_map(fn ($v) => '"' . str_replace('"', '""', (string) $v) . '"', $r)) . "\n";
        }

        return $this->ok(['filename' => $filename, 'csv' => $csv]);
    }

    private function payrollLines(array $d): array
    {
        return array_map(fn ($x) => $this->payLine($x, $d['month']), array_values(array_filter($d['employees'], fn ($x) => $x['kind'] === 'worker')));
    }

    public function testEmail(Request $request)
    {
        return $this->ok(['message' => 'Test email saved to the outbox (mail_mode is log).']);
    }

    public function backup(Request $request)
    {
        $backupData = [
            'timestamp' => now()->toISOString(),
            'version' => '1.9.0',
            'app' => 'HEXAGON',
        ];
        return response()->json($backupData)
            ->header('Content-Type', 'application/json')
            ->header('Content-Disposition', 'attachment; filename="hexagon_backup_' . now()->format('Y-m-d_H-i-s') . '.json"');
    }

    /* ============================== USERS / MISC ============================== */

    public function usersStatus(Request $request, $id)
    {
        $v = Validator::make($request->all(), [
            'status' => 'required|string|in:active,disabled',
        ]);
        if ($v->fails()) {
            return $this->invalid($v);
        }
        $user = User::find($id);
        if ($user) {
            $user->forceFill(['status' => $request->input('status')])->save();
        }
        return $this->ok(['updated' => true]);
    }

    public function usersInvite(Request $request, $id)
    {
        $user = User::find($id);
        if (!$user) {
            return $this->fail('Account not found.', 404);
        }
        if (($user->status ?? 'active') === 'disabled') {
            return $this->fail('Turn this account on before sending a new code.', 422, 'id');
        }
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $user->forceFill([
            'setup_code' => Hash::make($code),
            'setup_expires' => now()->addDays(7),
        ])->save();
        $phoneLocal = $user->phone ?: '0300-0000000';
        $invite = $this->inviteFor($user->name, $phoneLocal);
        $invite['code'] = $code;
        return $this->ok($invite);
    }
}
