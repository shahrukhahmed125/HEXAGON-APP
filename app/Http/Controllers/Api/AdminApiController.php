<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Car;
use App\Models\Customer;
use App\Models\Employee;
use App\Models\Site;
use App\Models\Team;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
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
        $items = Site::where('active', true)->orderBy('name')->get()
            ->map(fn ($s) => [
                'id' => $s->id,
                'name' => $s->name,
                'cars' => Car::where('site_id', $s->id)->where('active', true)->count(),
            ])->values();
        return $this->ok(['items' => $items]);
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

    /* ============================== CUSTOMERS ============================== */

    private function planPrice(int $cars): array
    {
        $s = $this->settingsData();
        $prices = $s['plan_prices'] ?? ['1' => 4500, '2' => 8000, '3' => 10500];
        $extra = (int) ($s['extra_car_price'] ?? 3500);
        $n = max(1, $cars);
        $price = isset($prices[$n]) ? (int) $prices[$n] : (int) ($prices[3] ?? 10500) + ($n - 3) * $extra;
        return [$price, $n . '-car plan'];
    }

    private function subFor(Customer $c, ?User $u, bool $hasOverdue): array
    {
        $today = now()->toDateString();
        $subStart = $c->sub_start?->toDateString();
        $subEnd = $c->sub_end?->toDateString();
        if ($u && $u->status === 'suspended') {
            $status = 'suspended';
        } elseif ($hasOverdue) {
            $status = 'overdue';
        } elseif ($subStart && $subStart > $today) {
            $status = 'upcoming';
        } elseif (!$subEnd) {
            $status = 'none';
        } elseif ($subEnd < $today) {
            $status = 'expired';
        } elseif ($subEnd <= now()->addDays(7)->toDateString()) {
            $status = 'ending';
        } else {
            $status = 'active';
        }
        return ['status' => $status, 'sub_start' => $subStart, 'sub_end' => $subEnd];
    }

    private function custItem(Customer $c, int $unpaid = 0, bool $hasOverdue = false): array
    {
        $u = $c->user;
        $activeCars = $c->cars->where('active', true);
        [$price, $plan] = $this->planPrice($activeCars->count());
        return [
            'id' => $c->id,
            'user_id' => $u->id ?? null,
            'name' => $u->name ?? '',
            'phone' => $u->phone ?? null,
            'phone_local' => $this->phoneLocal($u->phone ?? ''),
            'email' => $u->email ?? null,
            'area' => $c->area,
            'address' => $c->address,
            'plates' => $activeCars->pluck('plate')->implode(', '),
            'price' => $c->monthly_fee ? (float) $c->monthly_fee : $price,
            'monthly_fee' => $c->monthly_fee ? (float) $c->monthly_fee : null,
            'plan' => $plan,
            'sub' => $this->subFor($c, $u, $hasOverdue),
            'unpaid' => $unpaid,
            'status' => !$u ? 'active' : ($u->status === 'disabled' ? 'disabled' : ($u->status === 'suspended' ? 'suspended' : ($u->setup_code ? 'invited' : 'active'))),
            'last_login' => null,
            'has_password' => $u ? !$u->setup_code : false,
            'sub_start' => $c->sub_start?->toDateString(),
            'sub_end' => $c->sub_end?->toDateString(),
            'notes' => $c->notes,
            'referral_code' => $c->referral_code,
            'referrer' => $c->referred_by,
            'auto_renew' => (bool) $c->auto_renew,
            'created_at' => $c->created_at?->toDateTimeString(),
        ];
    }

    private function invoiceStats(): \Illuminate\Support\Collection
    {
        return DB::table('invoices')->where('status', 'unpaid')
            ->selectRaw('customer_id, COUNT(*) as n, SUM(due_date < ?) as overdue', [now()->toDateString()])
            ->groupBy('customer_id')->get()->keyBy('customer_id');
    }

    public function customersIndex(Request $request)
    {
        $filter = $request->query('filter', 'all');
        $q = mb_strtolower((string) $request->query('q', ''));
        $stats = $this->invoiceStats();

        $items = Customer::with(['user', 'cars' => fn ($q2) => $q2->where('active', true)])->get()
            ->map(function ($c) use ($stats) {
                $st = $stats->get($c->id);
                return $this->custItem($c, $st ? (int) $st->n : 0, $st && (int) $st->overdue > 0);
            })->values()->all();

        if ($q !== '') {
            $items = array_values(array_filter($items, fn ($c) => str_contains(mb_strtolower($c['name'] . ' ' . $c['phone_local'] . ' ' . $c['plates']), $q)));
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
            $items = array_values(array_filter($items, fn ($c) => in_array($subStatus($c), ['expired', 'none', 'upcoming', 'overdue'], true)));
        }

        return $this->ok(['items' => array_values($items)]);
    }

    private function carOut(Car $car, array $d): array
    {
        $monthStart = now()->startOfMonth()->toDateString();
        $monthEnd = now()->endOfMonth()->toDateString();
        $carVisits = DB::table('visits')->where('car_id', $car->id)->get(['date', 'interior_done', 'interior_due']);
        $interiorUsed = $carVisits->filter(fn ($v) => $v->interior_done && $v->date >= $monthStart && $v->date <= $monthEnd)->count();
        $lastInterior = $carVisits->filter(fn ($v) => $v->interior_done)->sortByDesc('date')->first();
        $nextInterior = DB::table('visits')->where('car_id', $car->id)->where('interior_due', true)->where('interior_done', false)->orderBy('date')->value('date');
        $perfume = $car->perfume_id ? DB::table('perfumes')->where('id', $car->perfume_id)->first() : null;
        $bodyLabels = ['hatchback' => 'Hatchback', 'sedan' => 'Sedan', 'crossover' => 'Crossover', 'suv' => 'SUV', 'pickup' => 'Pickup', 'van' => 'Van'];
        return [
            'id' => $car->id,
            'plate' => $car->plate,
            'name' => trim($car->make . ' ' . $car->model),
            'make' => $car->make,
            'model' => $car->model,
            'body_type' => $car->body_type,
            'body_label' => $bodyLabels[$car->body_type] ?? null,
            'color' => $car->color,
            'year' => $car->year,
            'site' => $car->site ? ['id' => $car->site->id, 'name' => $car->site->name] : null,
            'site_id' => $car->site_id,
            'parking' => $car->parking,
            'team' => $car->team->name ?? null,
            'team_id' => $car->team_id,
            'slot' => $car->slot,
            'slot_label' => $this->slotLabel($car->slot),
            'active' => (bool) $car->active,
            'photo' => $this->fileUrl($car->photo),
            'perfume' => $perfume ? ['id' => $perfume->id, 'name' => $perfume->name] : null,
            'perfume_id' => $car->perfume_id,
            'instructions' => $car->instructions,
            'interior' => [
                'quota' => ['used' => $interiorUsed, 'quota' => (int) ($d['settings']['interior_quota'] ?? 4), 'resets' => $monthEnd],
                'next' => $nextInterior,
                'days_since' => $lastInterior ? (int) ((strtotime(now()->toDateString()) - strtotime($lastInterior->date)) / 86400) : null,
            ],
        ];
    }

    public function customersShow(Request $request, $id)
    {
        $c = Customer::with(['user', 'cars.site', 'cars.team'])->find((int) $id)
            ?? Customer::with(['user', 'cars.site', 'cars.team'])->where('user_id', (int) $id)->first();
        if (!$c) {
            return $this->fail('Customer not found.', 404);
        }
        $d = $this->d();

        $carIds = $c->cars->pluck('id')->all();
        $stats = $this->invoiceStats()->get($c->id);
        $item = $this->custItem($c, $stats ? (int) $stats->n : 0, $stats && (int) $stats->overdue > 0);

        $visitsOut = $carIds ? DB::table('visits')
            ->join('cars', 'cars.id', '=', 'visits.car_id')
            ->leftJoin('users', 'users.id', '=', 'visits.employee_id')
            ->whereIn('visits.car_id', $carIds)
            ->orderByDesc('visits.date')->orderByDesc('visits.id')->limit(10)
            ->get(['visits.id', 'visits.date', 'visits.status', 'visits.finished_at', 'visits.slot', 'visits.rating', 'cars.plate', 'users.name as employee'])
            ->map(fn ($v) => [
                'id' => $v->id, 'date' => (string) $v->date, 'plate' => $v->plate, 'status' => $v->status,
                'finished_at' => $v->finished_at ? substr((string) $v->finished_at, 0, 19) : null,
                'slot_label' => $this->slotLabel($v->slot), 'employee' => $v->employee, 'rating' => $v->rating,
            ])->values() : collect();

        $invoicesOut = DB::table('invoices')->where('customer_id', $c->id)->orderByDesc('issue_date')->orderByDesc('id')->get()
            ->map(function ($i) {
                $overdue = $i->status === 'unpaid' && $i->due_date < now()->toDateString();
                return [
                    'id' => $i->id, 'number' => $i->number, 'customer_id' => $i->customer_id,
                    'period_start' => $i->period_start, 'period_end' => $i->period_end,
                    'issue_date' => $i->issue_date, 'due_date' => $i->due_date,
                    'amount' => (float) $i->amount, 'total' => (float) $i->amount,
                    'status' => $i->status, 'method' => $i->method, 'paid_at' => $i->paid_at,
                    'overdue' => $overdue,
                    'overdue_days' => $overdue ? (int) ((strtotime(now()->toDateString()) - strtotime($i->due_date)) / 86400) : 0,
                    'penalties' => 0, 'suspended_at' => null,
                ];
            })->values();

        $overdueInv = $invoicesOut->first(fn ($i) => $i['overdue']);
        $overdue = $overdueInv ? [
            'invoice_id' => $overdueInv['id'], 'number' => $overdueInv['number'],
            'total' => $overdueInv['total'], 'due_date' => $overdueInv['due_date'],
            'days' => $overdueInv['overdue_days'], 'fines' => 0, 'suspended_at' => null,
            'suspend_on' => now()->addDays(12)->toDateString(),
        ] : null;
        $item['overdue'] = $overdue;

        // Car form context: every active team with its per-slot usage.
        $teams = Team::where('active', true)->with('site')->get()->map(function ($t) {
            $teamCars = Car::where('team_id', $t->id)->where('active', true)->get(['slot']);
            $slots = [];
            foreach ($this->slots() as $s) {
                $slots[$s['value']] = $teamCars->where('slot', $s['value'])->count();
            }
            return [
                'id' => $t->id, 'name' => $t->name, 'site_id' => $t->site_id,
                'site' => $t->site->name ?? null, 'cars' => $teamCars->count(), 'slots' => $slots,
            ];
        })->values();

        $perfumes = DB::table('perfumes')->orderBy('sort')->orderBy('id')->get()
            ->map(fn ($p) => ['id' => $p->id, 'name' => $p->name, 'active' => (bool) $p->active])->values();

        return $this->ok([
            'customer' => $item,
            'cars' => $c->cars->sortByDesc('active')->values()->map(fn ($car) => $this->carOut($car, $d))->values(),
            'visits' => $visitsOut,
            'invoices' => $invoicesOut,
            'sites' => Site::orderBy('name')->get(['id', 'name', 'active'])->toArray(),
            'teams' => $teams,
            'slots' => $this->slots(),
            'capacity' => 1,
            'team_max_cars' => (int) ($d['settings']['team_max_cars'] ?? 10),
            'perfumes' => $perfumes,
        ]);
    }

    private function newCustomerUser(Request $request, string $phone): User
    {
        $invite = $this->inviteFor($request->input('name'), $phone);
        $user = User::create([
            'name' => $request->input('name'),
            'phone' => $phone,
            'email' => $request->input('email'),
            'password' => Hash::make(Str::random(48)),
            'setup_code' => Hash::make($invite['code']),
            'setup_expires' => now()->addDays(7),
            'status' => 'active',
        ]);
        $user->assignRole('customer');
        return $user;
    }

    private function referralCode(string $name): string
    {
        $base = strtoupper(preg_replace('/[^A-Za-z]/', '', explode(' ', trim($name))[0] ?? 'HX'));
        $base = substr($base !== '' ? $base : 'HX', 0, 4);
        do {
            $code = $base . str_pad((string) random_int(0, 99), 2, '0', STR_PAD_LEFT);
        } while (Customer::withTrashed()->where('referral_code', $code)->exists());
        return $code;
    }

    public function customersStore(Request $request)
    {
        $v = Validator::make($request->all(), [
            'name' => 'required|string|max:120',
            'phone' => 'required|string|max:40',
            'email' => 'nullable|email|max:160',
            'area' => 'nullable|string|max:120',
            'address' => 'nullable|string|max:300',
            'sub_start' => 'nullable|date',
            'sub_end' => 'nullable|date',
            'monthly_fee' => 'nullable|numeric|min:0',
            'notes' => 'nullable|string|max:600',
            'referral' => 'nullable|string|max:40',
        ]);
        if ($v->fails()) {
            return $this->invalid($v);
        }

        $isNew = !$request->filled('id');
        $phone = $this->phoneLocal($request->input('phone'));

        $custData = [
            'address' => $request->input('address') ?: 'Not added',
            'area' => $request->input('area') ?: 'Not set',
            'sub_start' => $request->input('sub_start'),
            'sub_end' => $request->input('sub_end'),
            'monthly_fee' => $request->input('monthly_fee') ?: null,
            'notes' => $request->input('notes'),
            'auto_renew' => true,
        ];

        if (!$isNew) {
            $cust = Customer::find((int) $request->input('id'))
                ?? Customer::where('user_id', (int) $request->input('id'))->first();
            if (!$cust) {
                return $this->fail('Customer not found.', 404);
            }
            $user = $cust->user;
            $phoneTaken = User::where('phone', $phone)->where('id', '!=', $user->id)->exists();
            if ($phoneTaken) {
                return $this->fail('This mobile number already has an account.', 422, 'phone');
            }
            $user->forceFill([
                'name' => $request->input('name'),
                'phone' => $phone,
                'email' => $request->input('email'),
            ])->save();
            if (!$user->hasRole('customer')) {
                $user->syncRoles(['customer']);
            }
            $cust->update($custData);
            return $this->ok(['id' => $cust->id, 'saved' => true]);
        }

        $digits = preg_replace('/\D/', '', $phone);
        $candidates = array_unique([$phone, $digits]);
        if (strlen($digits) === 11 && $digits[0] === '0') {
            $candidates[] = '92' . substr($digits, 1);
        }
        if (User::whereIn('phone', $candidates)->exists()) {
            return $this->fail('This mobile number already has an account.', 422, 'phone');
        }
        $email = $request->input('email');
        if ($email && User::whereRaw('LOWER(email) = ?', [strtolower($email)])->exists()) {
            return $this->fail('This email is already used by another account.', 422, 'email');
        }

        $result = DB::transaction(function () use ($request, $phone, $custData) {
            $invite = $this->inviteFor($request->input('name'), $phone);
            $user = User::create([
                'name' => $request->input('name'),
                'phone' => $phone,
                'email' => $request->input('email'),
                'password' => Hash::make(Str::random(48)),
                'setup_code' => Hash::make($invite['code']),
                'setup_expires' => now()->addDays(7),
                'status' => 'active',
            ]);
            $user->assignRole('customer');
            $cust = Customer::create($custData + [
                'user_id' => $user->id,
                'referral_code' => $this->referralCode($request->input('name')),
                'referred_by' => $request->input('referral'),
            ]);
            return ['customer' => $cust, 'invite' => $invite];
        });

        return $this->ok(['id' => $result['customer']->id, 'invite' => $result['invite']]);
    }

    public function customersDelete(Request $request, $id)
    {
        $cust = Customer::find((int) $id) ?? Customer::where('user_id', (int) $id)->first();
        if (!$cust) {
            return $this->fail('Customer not found.', 404);
        }
        $name = $cust->user->name ?? 'This customer';
        DB::transaction(function () use ($cust) {
            $cust->delete();
            if ($cust->user) {
                $cust->user->forceFill(['status' => 'disabled'])->save();
            }
        });
        return $this->ok(['deleted' => true, 'name' => $name]);
    }

    public function customersQuick(Request $request)
    {
        $v = Validator::make($request->all(), [
            'name' => 'required|string|max:120',
            'phone' => 'required|string|max:40',
            'email' => 'nullable|email|max:160',
            'sub_start' => 'nullable|date',
            'sub_end' => 'nullable|date',
            'site_id' => 'required|integer',
            'plate' => 'required|string|max:20',
            'model' => 'nullable|string|max:80',
            'body_type' => 'nullable|string|max:20',
            'color' => 'nullable|string|max:40',
            'parking' => 'nullable|string|max:120',
            'perfume_id' => 'nullable|integer',
            'photo' => 'nullable|integer',
            'slot' => 'nullable|string|max:10',
        ]);
        if ($v->fails()) {
            return $this->invalid($v);
        }
        $site = Site::find((int) $request->input('site_id'));
        if (!$site) {
            return $this->fail('Area not found.', 422, 'site_id');
        }
        $plate = strtoupper(trim((string) $request->input('plate')));
        if (Car::where('plate', $plate)->exists()) {
            return $this->fail('This number plate is already registered.', 422, 'plate');
        }
        $phone = $this->phoneLocal($request->input('phone'));
        $digits = preg_replace('/\D/', '', $phone);
        $candidates = array_unique([$phone, $digits]);
        if (strlen($digits) === 11 && $digits[0] === '0') {
            $candidates[] = '92' . substr($digits, 1);
        }
        if (User::whereIn('phone', $candidates)->exists()) {
            return $this->fail('This mobile number already has an account.', 422, 'phone');
        }

        $result = DB::transaction(function () use ($request, $phone, $site, $plate) {
            $invite = $this->inviteFor($request->input('name'), $phone);
            $user = User::create([
                'name' => $request->input('name'),
                'phone' => $phone,
                'email' => $request->input('email'),
                'password' => Hash::make(Str::random(48)),
                'setup_code' => Hash::make($invite['code']),
                'setup_expires' => now()->addDays(7),
                'status' => 'active',
            ]);
            $user->assignRole('customer');
            $cust = Customer::create([
                'user_id' => $user->id,
                'address' => 'Not added',
                'area' => $site->name,
                'sub_start' => $request->input('sub_start'),
                'sub_end' => $request->input('sub_end'),
                'referral_code' => $this->referralCode($request->input('name')),
                'auto_renew' => true,
            ]);
            // The area's team, or the first active team when the area has none.
            $team = Team::where('site_id', $site->id)->where('active', true)->first()
                ?? Team::where('active', true)->first();
            $slot = $request->input('slot') ?: '08:00';
            $car = Car::create([
                'customer_id' => $cust->id,
                'plate' => $plate,
                'make' => '',
                'model' => $request->input('model') ?: 'Car',
                'body_type' => $request->input('body_type') ?: 'sedan',
                'color' => $request->input('color') ?: 'Not set',
                'year' => now()->year,
                'site_id' => $site->id,
                'parking' => $request->input('parking'),
                'team_id' => $team->id ?? null,
                'slot' => $slot,
                'perfume_id' => $request->input('perfume_id') ?: null,
                'photo' => $request->input('photo') ?: null,
                'active' => true,
            ]);
            return ['customer' => $cust, 'car' => $car, 'invite' => $invite];
        });

        return $this->ok([
            'customer_id' => $result['customer']->id,
            'car' => ['id' => $result['car']->id, 'plate' => $plate, 'slot' => $result['car']->slot, 'slot_label' => $this->slotLabel($result['car']->slot)],
            'invite' => $result['invite'],
        ]);
    }

    public function customersRenew(Request $request, $id)
    {
        $cust = Customer::find((int) $id) ?? Customer::where('user_id', (int) $id)->first();
        if (!$cust) {
            return $this->fail('Customer not found.', 404);
        }
        $cust->update(['auto_renew' => $request->boolean('auto_renew')]);
        return $this->ok(['renewed' => true, 'auto_renew' => (bool) $cust->auto_renew]);
    }

    public function customersUnsuspend(Request $request, $id)
    {
        $cust = Customer::find((int) $id) ?? Customer::where('user_id', (int) $id)->first();
        if (!$cust) {
            return $this->fail('Customer not found.', 404);
        }
        if ($cust->user) {
            $cust->user->forceFill(['status' => 'active'])->save();
        }
        return $this->ok(['unsuspended' => true]);
    }

    public function carsStore(Request $request)
    {
        $v = Validator::make($request->all(), [
            'customer_id' => 'required|integer',
            'plate' => 'required|string|max:20',
            'make' => 'nullable|string|max:60',
            'model' => 'required|string|max:80',
            'body_type' => 'required|in:hatchback,sedan,crossover,suv,pickup,van',
            'color' => 'nullable|string|max:40',
            'year' => 'nullable|integer|min:1950|max:' . (now()->year + 1),
            'site_id' => 'nullable|integer',
            'parking' => 'nullable|string|max:120',
            'team_id' => 'nullable|integer',
            'slot' => 'nullable|string|max:10',
            'perfume_id' => 'nullable|integer',
            'instructions' => 'nullable|string|max:400',
            'photo' => 'nullable|integer',
            'active' => 'nullable|boolean',
        ]);
        if ($v->fails()) {
            return $this->invalid($v);
        }
        if (!Customer::where('id', (int) $request->input('customer_id'))->exists()) {
            return $this->fail('Customer not found.', 422, 'customer_id');
        }
        $plate = strtoupper(trim((string) $request->input('plate')));
        $existing = Car::where('plate', $plate);
        if ($request->filled('id')) {
            $existing->where('id', '!=', (int) $request->input('id'));
        }
        if ($existing->exists()) {
            return $this->fail('This number plate is already registered.', 422, 'plate');
        }

        $data = [
            'customer_id' => (int) $request->input('customer_id'),
            'plate' => $plate,
            'make' => $request->input('make') ?: '',
            'model' => $request->input('model'),
            'body_type' => $request->input('body_type'),
            'color' => $request->input('color') ?: 'Not set',
            'year' => $request->input('year') ?: now()->year,
            'site_id' => $request->input('site_id') ?: null,
            'parking' => $request->input('parking'),
            'team_id' => $request->input('team_id') ?: null,
            'slot' => $request->input('slot') ?: '08:00',
            'perfume_id' => $request->input('perfume_id') ?: null,
            'instructions' => $request->input('instructions'),
        ];
        if ($request->has('active')) {
            $data['active'] = $request->boolean('active');
        }
        if ($request->has('photo')) {
            $data['photo'] = $request->input('photo') ?: null;
        }
        // No team picked: the area's team, else the first active team.
        if (empty($data['team_id']) && $data['site_id']) {
            $data['team_id'] = Team::where('site_id', $data['site_id'])->where('active', true)->value('id')
                ?? Team::where('active', true)->value('id');
        }

        if ($request->filled('id')) {
            $car = Car::find((int) $request->input('id'));
            if (!$car) {
                return $this->fail('Car not found.', 404);
            }
            $car->update($data);
        } else {
            $car = Car::create($data);
        }
        return $this->ok(['saved' => true, 'car' => ['id' => $car->id, 'plate' => $car->plate, 'slot' => $car->slot, 'slot_label' => $this->slotLabel($car->slot)]]);
    }

    public function carsDelete(Request $request, $id)
    {
        $car = Car::find((int) $id);
        if (!$car) {
            return $this->fail('Car not found.', 404);
        }
        $plate = $car->plate;
        $car->delete();
        return $this->ok(['deleted' => true, 'plate' => $plate]);
    }

    /* ============================== EMPLOYEES ============================== */

    private function fileUrl($id): ?string
    {
        return $id ? route('file.show', (int) $id) : null;
    }

    private function phoneLocal(string $phone): string
    {
        $d = preg_replace('/\D/', '', (string) $phone);
        if (strlen($d) === 12 && str_starts_with($d, '92')) {
            $d = '0' . substr($d, 2);
        } elseif (strlen($d) === 10 && str_starts_with($d, '3')) {
            $d = '0' . $d;
        }
        return strlen($d) === 11 ? substr($d, 0, 4) . '-' . substr($d, 4) : (string) $phone;
    }

    private function empItem(Employee $e): array
    {
        $u = $e->user;
        $att = $u ? DB::table('attendance')->where('employee_id', $u->id)->where('date', now()->toDateString())->first() : null;
        $ratings = $u ? DB::table('visits')->where('employee_id', $u->id)->whereNotNull('rating')->selectRaw('COUNT(*) as n, AVG(rating) as avg')->first() : null;
        $siteName = $e->site->name ?? $e->team->site->name ?? null;
        return [
            'id' => $e->id,
            'user_id' => $u->id ?? null,
            'name' => $u->name ?? '',
            'code' => $e->code,
            'kind' => $e->kind,
            'team_id' => $e->team_id,
            'team' => $e->team->name ?? null,
            'site_id' => $e->site_id,
            'site' => $siteName,
            'phone' => $u->phone ?? null,
            'phone_local' => $this->phoneLocal($u->phone ?? ''),
            'email' => $u->email ?? null,
            'photo' => $e->photo,
            'photo_url' => $this->fileUrl($e->photo),
            'police_status' => $e->police_status,
            'police_ref' => $e->police_ref,
            'police_date' => $e->police_date?->toDateString(),
            'police_doc_url' => $this->fileUrl($e->police_doc),
            'status' => !$u ? 'active' : ($u->status === 'disabled' ? 'disabled' : ($u->setup_code ? 'invited' : 'active')),
            'has_password' => $u ? !$u->setup_code : false,
            'in_at' => $att && $att->in_at ? substr((string) $att->in_at, 11, 8) : null,
            'out_at' => $att && $att->out_at ? substr((string) $att->out_at, 11, 8) : null,
            'rating_avg' => $ratings && $ratings->n ? round((float) $ratings->avg, 2) : null,
            'rating_count' => $ratings ? (int) $ratings->n : 0,
            'salary' => $e->kind === 'supervisor' ? (float) $e->salary : null,
            'job_title' => $e->job_title,
            'join_date' => $e->join_date?->toDateString(),
            'supervises' => $u ? DB::table('sites')->where('supervisor_id', $u->id)->count() : 0,
            'last_login' => null,
        ];
    }

    private function empLookups(): array
    {
        $teams = Team::with(['employees' => fn ($q) => $q->where('kind', 'worker'), 'site'])->get()
            ->map(fn ($t) => [
                'id' => $t->id,
                'name' => $t->name,
                'site_id' => $t->site_id,
                'workers' => $t->employees->count(),
            ])->values();
        $sites = Site::where('active', true)->orderBy('name')->get(['id', 'name'])->toArray();
        return ['teams' => $teams, 'sites' => $sites];
    }

    public function employeesIndex(Request $request)
    {
        $items = Employee::with(['user', 'team.site', 'site'])->orderBy('kind')->orderBy('id')->get()
            ->map(fn ($e) => $this->empItem($e))->values();
        return $this->ok($this->empLookups() + ['items' => $items]);
    }

    public function employeesShow(Request $request, $id)
    {
        // The list links by employee id; the form posts the user id. Try the
        // employee id first so a user id can never resolve to the wrong person.
        $emp = Employee::with(['user', 'team.site', 'site'])->find((int) $id)
            ?? Employee::with(['user', 'team.site', 'site'])->where('user_id', (int) $id)->first();
        if (!$emp || !$emp->user) {
            return $this->fail('Employee not found.', 404);
        }
        $u = $emp->user;
        $month = now()->format('Y-m');
        $s = $this->settingsData();

        $monthVisits = DB::table('visits')->where('employee_id', $u->id)
            ->where('date', 'like', $month . '%')->where('status', 'done')->get(['id', 'car_id', 'rating', 'rating_note', 'date']);
        $washes = $emp->kind === 'supervisor' ? 0 : $monthVisits->count();
        $daysWorked = DB::table('attendance')->where('employee_id', $u->id)
            ->where('date', 'like', $month . '%')->whereNotNull('in_at')->distinct()->count('date');
        $rated = $monthVisits->whereNotNull('rating');
        $ratingCount = $rated->count();
        $ratingAvg = $ratingCount ? round($rated->avg('rating'), 2) : null;

        $offs = DB::table('leaves')->where('employee_id', $u->id)->where('status', 'approved')
            ->where('date', 'like', $month . '%')->count();
        $complaints = 0;
        $lates = 0;
        $advancesTotal = 0;

        $perCar = (int) ($s['pay_per_car'] ?? 400);
        $perReview = (int) ($s['pay_per_review'] ?? 50);
        $complaintRate = (int) ($s['deduct_complaint'] ?? 300);
        $offRate = (int) ($s['deduct_off'] ?? 800);
        $lateRate = (int) ($s['deduct_late'] ?? 200);

        $earnCars = $washes * $perCar;
        $earnReviews = $ratingCount * $perReview;
        $dedOffs = $offs * $offRate;
        $dedComplaints = $complaints * $complaintRate;
        $dedLates = $lates * $lateRate;
        $deductions = $dedOffs + $dedComplaints + $dedLates;
        $earn = $emp->kind === 'supervisor' ? (float) $emp->salary : ($earnCars + $earnReviews);
        $computed = max(0, $earn - $deductions - $advancesTotal);

        $lines = [];
        if ($emp->kind === 'supervisor') {
            $lines[] = ['label' => 'Monthly salary', 'amount' => $earn, 'type' => 'earn', 'key' => 'salary', 'detail' => 'Fixed monthly pay.'];
        } else {
            if ($earnCars > 0) {
                $plates = DB::table('visits')->join('cars', 'cars.id', '=', 'visits.car_id')
                    ->where('visits.employee_id', $u->id)->where('visits.date', 'like', $month . '%')->where('visits.status', 'done')
                    ->limit(5)->pluck('cars.plate')->all();
                $lines[] = ['label' => $washes . ' cars cleaned', 'amount' => $earnCars, 'type' => 'earn', 'key' => 'cars', 'items' => $plates];
            }
            if ($earnReviews > 0) {
                $lines[] = ['label' => $ratingCount . ' positive review' . ($ratingCount > 1 ? 's' : ''), 'amount' => $earnReviews, 'type' => 'earn', 'key' => 'reviews', 'items' => []];
            }
        }
        if ($dedOffs > 0) {
            $lines[] = ['label' => $offs . ' approved day' . ($offs > 1 ? 's' : '') . ' off', 'amount' => -$dedOffs, 'type' => 'deduct', 'key' => 'off', 'detail' => 'Approved day off.'];
        }
        if ($dedComplaints > 0) {
            $lines[] = ['label' => $complaints . ' complaint' . ($complaints > 1 ? 's' : ''), 'amount' => -$dedComplaints, 'type' => 'deduct', 'key' => 'complaint', 'detail' => 'Customer feedback about the clean.'];
        }
        if ($dedLates > 0) {
            $lines[] = ['label' => $lates . ' late clock-in' . ($lates > 1 ? 's' : ''), 'amount' => -$dedLates, 'type' => 'deduct', 'key' => 'late', 'detail' => 'Clocked in after the first slot plus grace.'];
        }

        $monthLine = [
            'employee_id' => $emp->id, 'name' => $u->name, 'code' => $emp->code,
            'month' => $month, 'status' => 'open', 'paid_at' => null, 'method' => null,
            'net' => $computed, 'days_worked' => $daysWorked, 'washes' => $washes,
            'rating_avg' => $ratingAvg, 'rating_count' => $ratingCount,
            'deductions' => $deductions, 'advances' => $advancesTotal,
            'counts' => ['complaints' => $complaints, 'offs' => $offs, 'lates' => $lates, 'cars' => $washes, 'reviews' => $ratingCount],
            'breakdown' => [
                'lines' => $lines, 'earn' => $earn, 'deductions' => $deductions,
                'advances' => $advancesTotal, 'computed' => $computed, 'override' => null,
            ],
        ];

        $recent = Visit::with('car:id,plate')->where('employee_id', $u->id)
            ->orderByDesc('date')->orderByDesc('id')->limit(6)->get()
            ->map(fn ($v) => [
                'id' => $v->id, 'date' => $v->date?->toDateString() ?? (string) $v->date,
                'plate' => $v->car->plate ?? '', 'status' => $v->status, 'rating' => $v->rating,
            ])->values();

        $leaves = DB::table('leaves')->where('employee_id', $u->id)->orderByDesc('date')->limit(12)->get()
            ->map(fn ($l) => [
                'id' => $l->id, 'date' => (string) $l->date, 'reason' => $l->reason, 'status' => $l->status,
            ])->values();

        $supervises = null;
        if ($emp->kind === 'supervisor') {
            $areas = Site::where('supervisor_id', $u->id)->get(['id', 'name']);
            $areaIds = $areas->pluck('id')->all();
            $teamsOut = $areaIds ? Team::whereIn('site_id', $areaIds)->with('site')->get()
                ->map(fn ($t) => [
                    'name' => $t->name, 'site' => $t->site->name ?? null,
                    'cars' => DB::table('cars')->where('team_id', $t->id)->where('active', true)->count(),
                    'direct' => false,
                ])->values() : collect();
            $supervises = [
                'areas' => $areas->map(fn ($a) => ['id' => $a->id, 'name' => $a->name])->values(),
                'teams' => $teamsOut,
            ];
        }

        $item = $this->empItem($emp);
        $item += [
            'cnic' => $emp->cnic, 'dob' => $emp->dob?->toDateString(), 'address' => $emp->address,
            'emergency_name' => $emp->emergency_name, 'emergency_phone_local' => $emp->emergency_phone,
            'notes' => $emp->notes,
        ];

        return $this->ok($this->empLookups() + [
            'employee' => $item,
            'month' => $monthLine,
            'recent' => $recent,
            'advances' => [],
            'leaves' => $leaves,
            'supervises' => $supervises,
        ]);
    }

    public function employeesStore(Request $request)
    {
        $v = Validator::make($request->all(), [
            'name' => 'required|string|max:120',
            'phone' => 'required|string|max:40',
            'email' => 'nullable|email|max:160',
            'kind' => 'required|in:worker,supervisor',
            'job_title' => 'nullable|string|max:80',
            'team_id' => 'nullable|integer',
            'site_id' => 'nullable|integer',
            'salary' => 'nullable|numeric|min:0',
            'join_date' => 'nullable|date',
            'cnic' => 'nullable|string|max:20',
            'dob' => 'nullable|date',
            'address' => 'nullable|string|max:300',
            'emergency_name' => 'nullable|string|max:120',
            'emergency_phone' => 'nullable|string|max:40',
            'notes' => 'nullable|string|max:600',
            'police_status' => 'required|in:pending,verified,expired',
            'police_ref' => 'nullable|string|max:80',
            'code' => 'nullable|string|max:20',
            'police_date' => 'nullable|date',
            'photo' => 'nullable|integer',
            'police_doc' => 'nullable|integer',
        ]);
        if ($v->fails()) {
            return $this->invalid($v);
        }

        $kind = $request->input('kind');
        $isNew = !$request->filled('id');

        // Disabled fields are not submitted: a supervisor never joins a team, a worker has no salary.
        $empData = [
            'kind' => $kind,
            'job_title' => $request->input('job_title') ?: ($kind === 'supervisor' ? 'Supervisor' : 'Car care specialist'),
            'site_id' => $request->input('site_id') ?: null,
            'cnic' => $request->input('cnic'),
            'dob' => $request->input('dob'),
            'address' => $request->input('address'),
            'emergency_name' => $request->input('emergency_name'),
            'emergency_phone' => $request->input('emergency_phone'),
            'join_date' => $request->input('join_date') ?: now()->toDateString(),
            'police_status' => $request->input('police_status'),
            'police_ref' => $request->input('police_ref'),
            'police_date' => $request->input('police_date'),
            'notes' => $request->input('notes'),
        ];
        if ($request->has('team_id') || $kind === 'supervisor') {
            $empData['team_id'] = $kind === 'supervisor' ? null : ($request->input('team_id') ?: null);
        }
        if ($request->has('salary')) {
            $empData['salary'] = $request->input('salary') ?: 0;
        }
        foreach (['photo', 'police_doc'] as $f) {
            if ($request->has($f)) {
                $empData[$f] = $request->input($f) ?: null;
            }
        }

        if ($kind === 'supervisor') {
            $empData['team_id'] = null;
        }

        if (!$isNew) {
            // The edit form posts the user id; fall back to the employee id.
            $emp = Employee::where('user_id', (int) $request->input('id'))->first()
                ?? Employee::where('id', (int) $request->input('id'))->first();
            if (!$emp) {
                return $this->fail('Employee not found.', 404);
            }
            $user = $emp->user;
            $phone = $this->phoneLocal($request->input('phone'));
            $phoneTaken = User::where('phone', $phone)->where('id', '!=', $user->id)->exists();
            if ($phoneTaken) {
                return $this->fail('This mobile number already has an account.', 422, 'phone');
            }
            $code = trim((string) $request->input('code'));
            if ($code !== '' && Employee::withTrashed()->where('code', $code)->where('id', '!=', $emp->id)->exists()) {
                return $this->fail('This staff ID is already used by another employee.', 422, 'code');
            }
            $user->forceFill([
                'name' => $request->input('name'),
                'phone' => $phone,
                'email' => $request->input('email'),
            ])->save();
            if ($user->hasRole('employee') || $user->hasRole('supervisor')) {
                $user->syncRoles([$kind === 'supervisor' ? 'supervisor' : 'employee']);
            }
            if ($code !== '') {
                $empData['code'] = $code;
            }
            $emp->update($empData);
            return $this->ok(['id' => $emp->id, 'saved' => true]);
        }

        $phone = $this->phoneLocal($request->input('phone'));
        $digits = preg_replace('/\D/', '', $phone);
        $candidates = array_unique([$phone, $digits]);
        if (strlen($digits) === 11 && $digits[0] === '0') {
            $candidates[] = '92' . substr($digits, 1);
        }
        if (User::whereIn('phone', $candidates)->exists()) {
            return $this->fail('This mobile number already has an account.', 422, 'phone');
        }
        $email = $request->input('email');
        if ($email && User::whereRaw('LOWER(email) = ?', [strtolower($email)])->exists()) {
            return $this->fail('This email is already used by another account.', 422, 'email');
        }

        $customCode = trim((string) $request->input('code'));
        if ($customCode !== '' && Employee::withTrashed()->where('code', $customCode)->exists()) {
            return $this->fail('This staff ID is already used by another employee.', 422, 'code');
        }

        $invite = $this->inviteFor($request->input('name'), $phone);
        $emp = DB::transaction(function () use ($request, $kind, $empData, $phone, $email, $invite, $customCode) {
            $user = User::create([
                'name' => $request->input('name'),
                'phone' => $phone,
                'email' => $email,
                'password' => Hash::make(Str::random(48)),
                'setup_code' => Hash::make($invite['code']),
                'setup_expires' => now()->addDays(7),
                'status' => 'active',
            ]);
            $user->assignRole($kind === 'supervisor' ? 'supervisor' : 'employee');

            $nextCode = collect(Employee::withTrashed()->pluck('code'))->map(fn ($c) => (int) preg_replace('/\D/', '', (string) $c))->filter()->max() ?: 1000;
            return Employee::create($empData + [
                'user_id' => $user->id,
                'code' => $customCode !== '' ? $customCode : 'HX-' . str_pad((string) ($nextCode + 1), 4, '0', STR_PAD_LEFT),
                'team_id' => $empData['team_id'] ?? null,
                'salary' => $empData['salary'] ?? 0,
                'photo' => $empData['photo'] ?? null,
                'police_doc' => $empData['police_doc'] ?? null,
            ]);
        });

        return $this->ok(['id' => $emp->id, 'invite' => $invite]);
    }

    public function employeesDelete(Request $request, $id)
    {
        // JS always sends the user id; the employee id is only a fallback.
        $emp = Employee::where('user_id', (int) $id)->first()
            ?? Employee::find((int) $id);
        if (!$emp) {
            return $this->fail('Employee not found.', 404);
        }
        $name = $emp->user->name ?? 'This employee';
        DB::transaction(function () use ($emp) {
            // Soft-delete the staff profile and switch the sign-in off; both can be restored.
            $emp->delete();
            if ($emp->user) {
                $emp->user->forceFill(['status' => 'disabled'])->save();
            }
        });
        return $this->ok(['deleted' => true, 'name' => $name]);
    }

    /* ============================== SITES / TEAMS / SLOTS ============================== */

    /* ============================== AREAS AND TEAMS ============================== */

    private function teamMaxCars(): int
    {
        return (int) ($this->settingsData()['team_max_cars'] ?? 10);
    }

    private function teamSize(): int
    {
        return (int) ($this->settingsData()['team_size'] ?? 2);
    }

    private function siteOut(Site $s): array
    {
        $carIds = Car::where('site_id', $s->id)->where('active', true)->pluck('id');
        $customerIds = $carIds->isEmpty() ? collect() : Customer::whereHas('cars', fn ($q) => $q->whereIn('id', $carIds))->pluck('user_id');
        $paused = $s->active ? 0 : User::whereIn('id', $customerIds)->where('status', 'suspended')->count();
        return [
            'id' => $s->id,
            'name' => $s->name,
            'address' => $s->address,
            'lat' => $s->lat !== null ? (float) $s->lat : null,
            'lng' => $s->lng !== null ? (float) $s->lng : null,
            'radius' => (int) $s->radius,
            'supervisor_id' => $s->supervisor_id,
            'supervisor' => $s->supervisor->name ?? null,
            'active' => (bool) $s->active,
            'paused' => $paused,
            'staff' => Employee::where('site_id', $s->id)->count(),
            'customers' => $customerIds->unique()->count(),
            'cars' => $carIds->count(),
        ];
    }

    private function teamMemberOut(Employee $e): array
    {
        return [
            'id' => $e->id,
            'name' => $e->user->name ?? '',
            'photo' => $this->fileUrl($e->photo),
            'police_status' => $e->police_status,
        ];
    }

    private function teamOut(Team $t): array
    {
        $site = $t->site;
        $areaSupId = $site->supervisor_id ?? null;
        return [
            'id' => $t->id,
            'name' => $t->name,
            'site_id' => $t->site_id,
            'site' => $site->name ?? null,
            'active' => (bool) $t->active,
            'cars' => Car::where('team_id', $t->id)->where('active', true)->count(),
            'members' => $t->employees->where('kind', 'worker')->sortBy('id')->map(fn ($e) => $this->teamMemberOut($e))->values(),
            'supervisor_id' => $t->supervisor_id,
            'supervisor' => $t->supervisor->name ?? ($areaSupId ? ($site->supervisor->name ?? null) : null),
            'supervisor_from_area' => !$t->supervisor_id && $areaSupId,
            'area_supervisor_id' => $areaSupId,
        ];
    }

    private function supervisorsList(): \Illuminate\Support\Collection
    {
        return Employee::where('kind', 'supervisor')->with('user')->get()
            ->filter(fn ($e) => $e->user && $e->user->status !== 'disabled')
            ->map(fn ($e) => ['id' => $e->user_id, 'name' => $e->user->name])->values();
    }

    public function sitesIndex(Request $request)
    {
        return $this->ok([
            'sites' => Site::orderBy('name')->get()->map(fn ($s) => $this->siteOut($s))->values(),
            'teams' => Team::with(['site.supervisor', 'supervisor', 'employees.user'])->orderBy('name')->get()
                ->map(fn ($t) => $this->teamOut($t))->values(),
            'supervisors' => $this->supervisorsList(),
            'team_max_cars' => $this->teamMaxCars(),
            'team_size' => $this->teamSize(),
            'slot_minutes' => 10,
            'hours' => ['start' => '08:00', 'end' => '18:00', 'per_hour' => 6, 'minutes' => 10, 'slots' => 60, 'team_max_cars' => $this->teamMaxCars()],
        ]);
    }

    /** Customers whose cars sit in this area get suspended / resumed with the area. */
    private function customersInSite(int $siteId)
    {
        $carCustomerIds = Car::where('site_id', $siteId)->pluck('customer_id');
        return Customer::whereIn('id', $carCustomerIds)->with('user')->get();
    }

    public function sitesStore(Request $request)
    {
        $v = Validator::make($request->all(), [
            'name' => 'required|string|max:160',
            'address' => 'nullable|string|max:300',
            'lat' => 'nullable|numeric|between:-90,90',
            'lng' => 'nullable|numeric|between:-180,180',
            'radius' => 'nullable|integer|min:30|max:2000',
            'supervisor_id' => 'nullable|integer',
            'active' => 'nullable|boolean',
        ]);
        if ($v->fails()) {
            return $this->invalid($v);
        }
        if ($request->filled('supervisor_id') && !User::whereKey((int) $request->input('supervisor_id'))->exists()) {
            return $this->fail('Supervisor not found.', 422, 'supervisor_id');
        }

        $data = [
            'name' => $request->input('name'),
            'address' => $request->input('address') ?: 'Not set',
            'lat' => $request->input('lat'),
            'lng' => $request->input('lng'),
            'radius' => (int) ($request->input('radius') ?: 150),
            'supervisor_id' => $request->input('supervisor_id') ?: null,
        ];
        if ($request->has('active')) {
            $data['active'] = $request->boolean('active');
        }

        $paused = 0;
        $resumed = 0;
        if ($request->filled('id')) {
            $site = Site::find((int) $request->input('id'));
            if (!$site) {
                return $this->fail('Area not found.', 404);
            }
            $wasActive = (bool) $site->active;
            $site->update($data);
            if ($wasActive && !$site->active) {
                foreach ($this->customersInSite($site->id) as $c) {
                    if ($c->user && $c->user->status !== 'disabled') {
                        $c->user->forceFill(['status' => 'suspended'])->save();
                        $paused++;
                    }
                }
            } elseif (!$wasActive && $site->active) {
                foreach ($this->customersInSite($site->id) as $c) {
                    if ($c->user && $c->user->status === 'suspended') {
                        $c->user->forceFill(['status' => 'active'])->save();
                        $resumed++;
                    }
                }
            }
        } else {
            $site = Site::create($data);
        }
        return $this->ok(['saved' => true, 'id' => $site->id, 'paused' => $paused, 'resumed' => $resumed]);
    }

    public function sitesDelete(Request $request, $id)
    {
        $site = Site::find((int) $id);
        if (!$site) {
            return $this->fail('Area not found.', 404);
        }
        $paused = 0;
        DB::transaction(function () use ($site, &$paused) {
            foreach ($this->customersInSite($site->id) as $c) {
                if ($c->user && $c->user->status !== 'disabled') {
                    $c->user->forceFill(['status' => 'suspended'])->save();
                    $paused++;
                }
            }
            // Cars, teams and staff keep their links so a restore brings everything back.
            $site->delete();
        });
        return $this->ok(['deleted' => true, 'paused' => $paused]);
    }

    public function teamsStore(Request $request)
    {
        $v = Validator::make($request->all(), [
            'name' => 'required|string|max:120',
            'site_id' => 'nullable|integer',
            'supervisor_id' => 'nullable|integer',
            'active' => 'nullable|boolean',
            'members' => 'nullable|array',
            'members.*' => 'integer',
        ]);
        if ($v->fails()) {
            return $this->invalid($v);
        }
        if ($request->filled('site_id') && !Site::whereKey((int) $request->input('site_id'))->exists()) {
            return $this->fail('Area not found.', 422, 'site_id');
        }
        if ($request->filled('supervisor_id') && !User::whereKey((int) $request->input('supervisor_id'))->exists()) {
            return $this->fail('Supervisor not found.', 422, 'supervisor_id');
        }

        $members = collect($request->input('members', []));
        if ($members->count() > $this->teamSize()) {
            return $this->fail('A team has at most ' . $this->teamSize() . ' workers.', 422, 'members');
        }
        // Member ids arrive as employee ids (the list's id); fall back to user ids.
        $emps = Employee::where('kind', 'worker')
            ->where(fn ($q) => $q->whereIn('id', $members->all())->orWhereIn('user_id', $members->all()))
            ->get();
        if ($emps->count() !== $members->unique()->count()) {
            return $this->fail('One of the chosen workers was not found.', 422, 'members');
        }

        $data = [
            'name' => $request->input('name'),
            'site_id' => $request->input('site_id') ?: null,
            'supervisor_id' => $request->input('supervisor_id') ?: null,
        ];
        if ($request->has('active')) {
            $data['active'] = $request->boolean('active');
        }

        if ($request->filled('id')) {
            $team = Team::find((int) $request->input('id'));
            if (!$team) {
                return $this->fail('Team not found.', 404);
            }
            $team->update($data);
        } else {
            $team = Team::create($data);
        }

        // Sync members: chosen workers join, everyone else leaves the team.
        Employee::where('team_id', $team->id)->whereNotIn('id', $emps->pluck('id'))->update(['team_id' => null]);
        Employee::whereIn('id', $emps->pluck('id'))->update(['team_id' => $team->id]);

        return $this->ok(['saved' => true, 'id' => $team->id]);
    }

    public function teamsDelete(Request $request, $id)
    {
        $team = Team::find((int) $id);
        if (!$team) {
            return $this->fail('Team not found.', 404);
        }
        // Cars and workers keep their links so a restore brings the team back.
        $team->delete();
        return $this->ok(['deleted' => true, 'name' => $team->name]);
    }

    public function sitesSlots(Request $request, $id)
    {
        $site = Site::with('supervisor')->find((int) $id);
        if (!$site) {
            return $this->fail('Area not found.', 404);
        }

        $siteTeams = Team::where('site_id', $site->id)->where('active', true)
            ->with(['employees.user', 'supervisor'])->get();
        $capacity = max(1, $siteTeams->count());
        $teamIds = $siteTeams->pluck('id');
        $siteCars = Car::where('site_id', $site->id)->with('customer.user')->get();

        $carChip = function (Car $car) {
            return [
                'id' => $car->id, 'plate' => $car->plate,
                'customer' => $car->customer->user->name ?? '',
                'customer_id' => $car->customer_id, 'slot' => $car->slot,
                'photo' => $this->fileUrl($car->photo),
                'model' => trim($car->make . ' ' . $car->model),
                'body_label' => ['hatchback' => 'Hatchback', 'sedan' => 'Sedan', 'crossover' => 'Crossover', 'suv' => 'SUV', 'pickup' => 'Pickup', 'van' => 'Van'][$car->body_type] ?? null,
                'parking' => $car->parking,
            ];
        };

        $slots = array_map(function ($s) use ($siteCars, $teamIds, $capacity, $carChip) {
            $carsHere = [];
            foreach ($siteCars as $car) {
                if ($car->active && $teamIds->contains($car->team_id) && $car->slot === $s['value']) {
                    $carsHere[] = $carChip($car);
                }
            }
            $used = count($carsHere);
            return [
                'slot' => $s['value'], 'label' => $s['label'],
                'used' => $used, 'left' => max(0, $capacity - $used), 'capacity' => $capacity,
                'cars' => $carsHere,
            ];
        }, $this->slots());

        $unslotted = $siteCars
            ->filter(fn ($c) => !$c->active || !$c->slot || !$teamIds->contains($c->team_id))
            ->map($carChip)->values();

        $teamsOut = $siteTeams->map(function ($t) {
            $areaSup = $t->site->supervisor ?? null;
            return [
                'name' => $t->name,
                'cars' => Car::where('team_id', $t->id)->where('active', true)->count(),
                'supervisor' => $t->supervisor->name ?? $areaSup->name ?? null,
                'members' => $t->employees->where('kind', 'worker')->map(fn ($e) => $this->teamMemberOut($e))->values(),
            ];
        })->values();

        return $this->ok([
            'site' => ['id' => $site->id, 'name' => $site->name, 'address' => $site->address],
            'teams' => $teamsOut,
            'slots' => $slots,
            'unslotted' => $unslotted,
            'totals' => [
                'cars' => $siteCars->where('active', true)->count(),
                'free' => array_sum(array_map(fn ($s) => $s['left'], $slots)),
            ],
            'slot_minutes' => 10,
            'team_max_cars' => $this->teamMaxCars(),
            'perfumes' => DB::table('perfumes')->where('active', true)->orderBy('sort')->orderBy('id')->get(['id', 'name'])->toArray(),
        ]);
    }

    public function carsSlot(Request $request, $id)
    {
        $car = Car::find((int) $id);
        if (!$car) {
            return $this->fail('Car not found.', 404);
        }
        $slot = (string) $request->input('slot', '');
        $valid = collect($this->slots())->contains('value', $slot);
        if (!$valid) {
            return $this->fail('Choose a time from the timetable.', 422, 'slot');
        }
        $car->update(['slot' => $slot]);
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
        $counts = DB::table('cars')->whereNotNull('perfume_id')->selectRaw('perfume_id, COUNT(*) as n')->groupBy('perfume_id')->pluck('n', 'perfume_id');
        $items = DB::table('perfumes')->orderBy('sort')->orderBy('id')->get()
            ->map(fn ($p) => [
                'id' => $p->id, 'name' => $p->name, 'note' => $p->note, 'hue' => (int) $p->hue,
                'sort' => (int) $p->sort, 'active' => (bool) $p->active, 'cars' => (int) ($counts[$p->id] ?? 0),
            ])->values();
        return $this->ok(['items' => $items]);
    }

    public function perfumesStore(Request $request)
    {
        $v = Validator::make($request->all(), [
            'name' => 'required|string|max:80',
            'note' => 'nullable|string|max:200',
            'hue' => 'nullable|integer|min:0|max:360',
            'sort' => 'nullable|integer|min:0',
            'active' => 'nullable|boolean',
        ]);
        if ($v->fails()) {
            return $this->invalid($v);
        }
        $data = [
            'name' => $request->input('name'),
            'note' => $request->input('note'),
            'hue' => (int) $request->input('hue', 150),
            'sort' => (int) $request->input('sort', 0),
            'active' => $request->has('active') ? $request->boolean('active') : true,
        ];
        if ($request->filled('id')) {
            DB::table('perfumes')->where('id', (int) $request->input('id'))->update($data + ['updated_at' => now()]);
            $id = (int) $request->input('id');
        } else {
            $id = DB::table('perfumes')->insertGetId($data + ['created_at' => now(), 'updated_at' => now()]);
        }
        return $this->ok(['saved' => true, 'id' => $id]);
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
