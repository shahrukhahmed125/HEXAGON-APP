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

    private function hx(): \App\Services\HxDemo
    {
        return app(\App\Services\HxDemo::class);
    }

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
        return $this->ds = $this->hx()->dataset();
    }

    private function slotLabel(string $slot): string
    {
        return $this->hx()->slotLabel($slot);
    }

    private function shortDate(string $date): string
    {
        return $this->hx()->shortDate($date);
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
        return $this->hx()->settings();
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
        return $this->hx()->methods();
    }

    private function business(): array
    {
        return $this->hx()->business();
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
