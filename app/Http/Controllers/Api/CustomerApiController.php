<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\HxDemo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;

class CustomerApiController extends Controller
{
    private function hx(): HxDemo
    {
        return app(HxDemo::class);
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

    /* ============================== LOOKUPS ============================== */

    private function me(): array
    {
        $user = Auth::user();
        $d = $this->hx()->dataset();
        $customer = collect($d['customers'])->firstWhere('phone_local', $user->phone)
            ?: collect($d['customers'])->firstWhere('id', 101)
            ?: $d['customers'][0];
        return ['user' => $user, 'd' => $d, 'customer' => $customer];
    }

    private function carsFor(array $d, int $customerId): array
    {
        return array_values(array_filter($d['cars'], fn ($c) => $c['customer_id'] === $customerId && $c['active']));
    }

    private function carById(array $d, int $customerId, $carId): ?array
    {
        return collect($this->carsFor($d, $customerId))->firstWhere('id', (int) $carId)
            ?: collect($this->carsFor($d, $customerId))->first();
    }

    private function serviceDay(string $date, array $d): bool
    {
        $dow = (int) date('N', strtotime($date));
        $days = array_map('intval', array_filter(array_map('trim', explode(',', (string) $d['settings']['service_days']))));
        $holidays = array_filter(array_map('trim', explode(',', (string) $d['settings']['holidays'])));
        return in_array($dow, $days, true) && !in_array($date, $holidays, true);
    }

    /** Interior bookkeeping for one car: monthly quota use, last clean and next due date. */
    private function interiorInfo(array $car, array $d, ?string $date = null): array
    {
        $hx = $this->hx();
        $quota = (int) ($d['settings']['interior_quota'] ?? 4);
        $today = $d['today'];
        $month = substr($date ?: $today, 0, 7);
        // Deterministic "used" count per car+month so screens are stable.
        $used = min($quota, ($car['id'] * 7 + (int) date('n', strtotime($month . '-01'))) % ($quota + 2));
        $lastTs = strtotime($today) - (($car['id'] * 3 + 4) % 12) * 86400;
        $last = date('Y-m-d', $lastTs);
        $daysSince = (int) ((strtotime($today) - $lastTs) / 86400);
        $cycle = 14;
        $next = date('Y-m-d', $lastTs + $cycle * 86400);
        while ($next <= $today) {
            $next = date('Y-m-d', strtotime($next . ' +' . $cycle . ' days'));
        }
        // Booked interiors: deterministic demo bookings on future service days.
        $booked = [];
        $cursor = strtotime($today);
        $found = 0;
        while ($found < 2 && $cursor < strtotime($today . ' +40 days')) {
            $cursor += 86400;
            $dt = date('Y-m-d', $cursor);
            if (!$this->serviceDay($dt, $d)) {
                continue;
            }
            if ((($car['id'] * 13 + (int) date('j', $cursor)) % 11) === 0) {
                $booked[] = ['date' => $dt, 'cancellable' => $dt > $today];
                $found++;
            }
        }
        $dueToday = false;
        foreach ($booked as $b) {
            if ($b['date'] === $today) {
                $dueToday = true;
            }
        }
        return [
            'quota' => $quota,
            'used' => $used,
            'left' => max(0, $quota - $used - count(array_filter($booked, fn ($b) => substr($b['date'], 0, 7) === $month))),
            'resets' => date('Y-m-d', strtotime('first day of next month', strtotime($month . '-01'))),
            'last' => $last,
            'days_since' => $daysSince,
            'next' => $next,
            'due_today' => $dueToday,
            'booked' => $booked,
            'overdue' => $daysSince > (int) ($d['settings']['interior_overdue_days'] ?? 10),
        ];
    }

    /** Visit shape shared by home, calendar and visit detail. */
    private function visitShape(array $v, array $d, bool $rateable = false): array
    {
        $hx = $this->hx();
        $kind = $v['kind'] === 'night' ? 'night' : 'daily';
        return [
            'id' => $v['id'],
            'car_id' => $v['car_id'],
            'date' => $v['date'],
            'slot' => $v['slot'],
            'slot_label' => $v['slot_label'] ?? ($v['slot'] ? $hx->slotLabel($v['slot']) : null),
            'status' => $v['status'],
            'kind' => $kind,
            'interior_due' => (bool) $v['interior_due'],
            'interior_done' => $v['interior_done'],
            'interior_note' => $v['interior_note'],
            'employee' => $v['employee'] ?? null,
            'started_at' => $v['started_at'],
            'finished_at' => $v['finished_at'],
            'arrived_at' => $v['arrived_at'],
            'before' => $v['before'],
            'after' => $v['after'],
            'absent' => $v['absent'],
            'note' => $v['note'],
            'rating' => $v['rating'],
            'rating_note' => $v['rating_note'],
            'rated_at' => $v['rated_at'] ?? null,
            'rateable' => $rateable,
        ];
    }

    /** Car shape for the customer app (Today, More, sheets). */
    private function carShape(array $car, array $d, ?string $date = null): array
    {
        $hx = $this->hx();
        $todayVisit = collect($d['visits'])->first(fn ($v) => $v['car_id'] === $car['id'] && $v['date'] === $d['today']);
        $perfume = $car['perfume_id'] ? collect($d['perfumes'])->firstWhere('id', $car['perfume_id']) : null;
        return [
            'id' => $car['id'],
            'customer_id' => $car['customer_id'],
            'plate' => $car['plate'],
            'name' => $car['name'],
            'make' => $car['make'],
            'model' => $car['model'],
            'body_type' => $car['body_type'],
            'body_label' => $car['body_label'],
            'color' => $car['color'],
            'year' => $car['year'],
            'active' => $car['active'],
            'team_id' => $car['team_id'],
            'team' => $car['team'],
            'site' => $car['site'],
            'slot' => $car['slot'],
            'slot_label' => $car['slot_label'],
            'today_slot' => $todayVisit['slot'] ?? $car['slot'],
            'parking' => $car['parking'],
            'instructions' => $car['instructions'],
            'photo' => $car['photo_url'],
            'perfume' => $perfume ? ['id' => $perfume['id'], 'name' => $perfume['name'], 'hue' => $perfume['hue']] : null,
            'perfume_id' => $car['perfume_id'],
            'interior' => $this->interiorInfo($car, $d, $date),
        ];
    }

    /** A synthesized or real visit for a car on a date (calendar, next visit, recent). */
    private function visitForDate(array $car, string $date, array $d): ?array
    {
        $today = $d['today'];
        if ($date === $today) {
            $v = collect($d['visits'])->first(fn ($x) => $x['car_id'] === $car['id'] && $x['date'] === $today);
            if ($v) {
                return $v + ['kind' => 'daily'];
            }
        }
        if (!$this->serviceDay($date, $d)) {
            return null;
        }
        // Past service days get a deterministic finished wash; future days a plan.
        if ($date < $today) {
            $seed = crc32($car['id'] . $date) % 100;
            $status = $seed < 8 ? 'absent' : 'done';
            $slot = $car['slot'] ?: '08:00';
            return [
                'id' => 900000 + $car['id'] * 100 + (int) date('z', strtotime($date)),
                'car_id' => $car['id'], 'customer_id' => $car['customer_id'], 'date' => $date,
                'slot' => $slot, 'slot_label' => $this->hx()->slotLabel($slot),
                'status' => $status, 'kind' => 'daily',
                'interior_due' => $seed % 5 === 0, 'interior_done' => $seed % 5 === 0 ? true : null, 'interior_note' => null,
                'employee' => collect($d['employees'])->firstWhere('team', $car['team'])['name'] ?? null,
                'started_at' => $date . ' ' . $slot . ':00', 'finished_at' => $status === 'done' ? $date . ' ' . date('H:i', strtotime($slot) + 2400) . ':00' : null,
                'arrived_at' => $status === 'absent' ? $date . ' ' . date('H:i', strtotime($slot) + 900) . ':00' : null,
                'before' => null, 'after' => null, 'absent' => null,
                'rating' => $status === 'done' ? 4 + ($seed % 2) : null, 'rating_note' => null,
                'rated_at' => $status === 'done' ? $date . ' ' . date('H:i', strtotime($slot) + 3600) . ':00' : null,
                'note' => null, 'plate' => $car['plate'],
            ];
        }
        if ($date > $today) {
            $slot = $car['slot'] ?: '08:00';
            return [
                'id' => 900000 + $car['id'] * 100 + (int) date('z', strtotime($date)),
                'car_id' => $car['id'], 'customer_id' => $car['customer_id'], 'date' => $date,
                'slot' => $slot, 'slot_label' => $this->hx()->slotLabel($slot),
                'status' => 'scheduled', 'kind' => 'daily',
                'interior_due' => false, 'interior_done' => null, 'interior_note' => null,
                'employee' => null, 'started_at' => null, 'finished_at' => null, 'arrived_at' => null,
                'before' => null, 'after' => null, 'absent' => null,
                'rating' => null, 'rating_note' => null, 'rated_at' => null,
                'note' => null, 'plate' => $car['plate'],
            ];
        }
        return null;
    }

    private function subscription(array $customer, array $d, array $invoices): array
    {
        $hx = $this->hx();
        $sub = $customer['sub'];
        $today = $d['today'];
        $end = $sub['sub_end'];
        $sub += [
            'plan' => $customer['plan'],
            'price' => $customer['price'],
            'days_left' => $end ? max(0, (int) ((strtotime($end) - strtotime($today)) / 86400)) : null,
            'auto_renew' => (bool) $customer['auto_renew'],
        ];
        // Late-payment block: unpaid invoices past their due date.
        $overdueInv = collect($invoices)->first(fn ($i) => $i['status'] === 'unpaid' && $i['due_date'] < $today);
        $s = $hx->settings();
        if ($overdueInv) {
            $fee = (int) ($s['late_fee'] ?? 500);
            $every = (int) ($s['late_fee_days'] ?? 5);
            $suspendDays = (int) ($s['suspend_after_days'] ?? 12);
            $sub['overdue'] = [
                'invoice_id' => $overdueInv['id'],
                'number' => $overdueInv['number'],
                'total' => $overdueInv['total'],
                'due_date' => $overdueInv['due_date'],
                'days' => (int) ((strtotime($today) - strtotime($overdueInv['due_date'])) / 86400),
                'fines' => $overdueInv['penalties'] * $fee,
                'fee' => $fee,
                'every' => $every,
                'next_fine' => date('Y-m-d', strtotime($overdueInv['due_date'] . ' +' . $every . ' days')),
                'suspend_on' => date('Y-m-d', strtotime($overdueInv['due_date'] . ' +' . $suspendDays . ' days')),
                'suspended_at' => $overdueInv['suspended_at'],
            ];
            if ($overdueInv['suspended_at'] && $sub['status'] !== 'suspended') {
                $sub['status'] = 'suspended';
            }
        } else {
            $sub['overdue'] = null;
        }
        return $sub;
    }

    private function complaintsFor(array $d, int $customerId): array
    {
        $hx = $this->hx();
        // Demo complaints: one resolved, one open for the first customer.
        if ($customerId !== 101) {
            return [];
        }
        $today = $d['today'];
        return [
            [
                'id' => 1, 'visit_id' => 1, 'car_id' => 1, 'status' => 'resolved',
                'text' => 'The rims were still dusty after the wash.',
                'plate' => 'BRT-482', 'clean_date' => $today,
                'created_at' => $today . ' 09:05:00', 'resolved_at' => $today . ' 11:20:00',
                'resolved_by' => 'customer', 'resolution_note' => 'Team went back and finished the rims.',
            ],
            [
                'id' => 2, 'visit_id' => 2, 'car_id' => 2, 'status' => 'open',
                'text' => 'A water spot was left on the driver side window.',
                'plate' => 'LEA-219', 'clean_date' => $today,
                'created_at' => $today . ' 08:55:00', 'resolved_at' => null,
                'resolved_by' => null, 'resolution_note' => null,
            ],
        ];
    }

    private function pressureFor(array $d, int $customerId): array
    {
        if ($customerId !== 101) {
            return [];
        }
        return [
            [
                'id' => 1, 'car_id' => 1, 'visit_id' => null, 'status' => 'open',
                'note' => 'Heavy mud on the lower doors and wheel arches after the rain. A pressure wash would get it off safely.',
                'by' => 'Usman Ali', 'created_at' => $d['today'] . ' 08:35:00',
                'photo' => null, 'done' => false, 'done_at' => null,
            ],
        ];
    }

    private function nightRequestsFor(array $d, int $customerId): array
    {
        return [];
    }

    private function teamFor(array $car, array $d): array
    {
        $members = array_values(array_filter($d['employees'], fn ($e) => $e['team_id'] === $car['team_id'] && $e['kind'] === 'worker'));
        return array_map(fn ($m) => [
            'id' => $m['id'], 'name' => $m['name'], 'photo' => $m['photo_url'],
            'verified' => $m['police_status'] === 'verified', 'title' => $m['job_title'],
        ], $members);
    }

    /* ============================== HOME ============================== */

    public function home(Request $request)
    {
        ['d' => $d, 'customer' => $c] = $this->me();
        $hx = $this->hx();
        $cars = $this->carsFor($d, $c['id']);
        $car = $this->carById($d, $c['id'], $request->query('car_id'));
        $invoices = array_values(array_filter($d['invoices'], fn ($i) => $i['customer_id'] === $c['id']));
        usort($invoices, fn ($a, $b) => strcmp($b['issue_date'], $a['issue_date']));

        $today = null;
        $next = null;
        if ($car) {
            $v = $this->visitForDate($car, $d['today'], $d);
            if ($v) {
                $rateable = $v['status'] === 'done' && !$v['rating'] && $v['date'] >= date('Y-m-d', strtotime('-1 day'));
                $today = $this->visitShape($v, $d, $rateable);
            }
            // Next scheduled visit within the paid period.
            for ($i = 1; $i <= 14; $i++) {
                $dt = date('Y-m-d', strtotime($d['today'] . ' +' . $i . ' days'));
                $nv = $this->visitForDate($car, $dt, $d);
                if ($nv && $nv['status'] === 'scheduled' && (!$c['sub_end'] || $dt <= $c['sub_end'])) {
                    $next = ['date' => $dt, 'slot_label' => $nv['slot_label'], 'interior' => (bool) $nv['interior_due']];
                    break;
                }
            }
        }

        // A recent unrated wash from yesterday or before.
        $toRate = null;
        if ($car) {
            for ($i = 1; $i <= 7 && !$toRate; $i++) {
                $dt = date('Y-m-d', strtotime($d['today'] . ' -' . $i . ' days'));
                $rv = $this->visitForDate($car, $dt, $d);
                if ($rv && $rv['status'] === 'done' && !$rv['rating']) {
                    $toRate = $this->visitShape($rv, $d, true);
                }
            }
        }

        $recent = [];
        if ($car) {
            foreach ($cars as $cc) {
                for ($i = 0; $i <= 10; $i++) {
                    $dt = date('Y-m-d', strtotime($d['today'] . ' -' . $i . ' days'));
                    $rv = $this->visitForDate($cc, $dt, $d);
                    if ($rv && in_array($rv['status'], ['done', 'absent', 'missed'], true)) {
                        $recent[] = $this->visitShape($rv, $d);
                    }
                }
            }
            usort($recent, fn ($a, $b) => strcmp($b['date'] . $b['slot'], $a['date'] . $a['slot']));
            $recent = array_slice($recent, 0, 8);
        }

        $nightEnabled = (string) ($d['settings']['night_service'] ?? '0') === '1';
        $carsOut = array_map(fn ($cc) => $this->carShape($cc, $d), $cars);
        $carOut = $car ? $this->carShape($car, $d) : null;

        return $this->ok([
            'unread' => 0,
            'cars' => $carsOut,
            'car' => $carOut,
            'today' => $today,
            'to_rate' => $toRate,
            'next' => $next,
            'service_today' => $this->serviceDay($d['today'], $d),
            'subscription' => $this->subscription($c, $d, $invoices),
            'night_enabled' => $nightEnabled,
            'night_requests' => $this->nightRequestsFor($d, $c['id']),
            'complaints' => $this->complaintsFor($d, $c['id']),
            'pressure' => $this->pressureFor($d, $c['id']),
            'has_partners' => count($d['partners']) > 0,
            'team' => $car ? $this->teamFor($car, $d) : [],
            'recent' => $recent,
        ]);
    }

    /* ============================== VISIT ============================== */

    public function visit(Request $request, $id)
    {
        ['d' => $d, 'customer' => $c] = $this->me();
        $visit = null;
        $car = null;
        foreach ($this->carsFor($d, $c['id']) as $cc) {
            foreach ([0, 1, 2, 3, 4, 5, 6, 7] as $i) {
                $dt = date('Y-m-d', strtotime($d['today'] . ' -' . $i . ' days'));
                $v = $this->visitForDate($cc, $dt, $d);
                if ($v && (int) $v['id'] === (int) $id) {
                    $visit = $v;
                    $car = $cc;
                    break 2;
                }
            }
            $vt = $this->visitForDate($cc, $d['today'], $d);
            if ($vt && (int) $vt['id'] === (int) $id) {
                $visit = $vt;
                $car = $cc;
                break;
            }
        }
        if (!$visit || !$car) {
            return $this->fail('Visit not found.', 404);
        }
        $rateable = $visit['status'] === 'done' && !$visit['rating'] && $visit['date'] >= date('Y-m-d', strtotime('-1 day'));
        $complaint = collect($this->complaintsFor($d, $c['id']))->firstWhere('visit_id', (int) $id);
        $canComplain = in_array($visit['status'], ['done', 'absent', 'in_progress', 'missed'], true) && !$complaint;
        return $this->ok([
            'visit' => $this->visitShape($visit, $d, $rateable),
            'car' => $this->carShape($car, $d),
            'complaint' => $complaint,
            'can_complain' => $canComplain,
        ]);
    }

    /* ============================== CALENDAR ============================== */

    public function calendar(Request $request)
    {
        ['d' => $d, 'customer' => $c] = $this->me();
        $car = $this->carById($d, $c['id'], $request->query('car_id'));
        if (!$car) {
            return $this->fail('No car on your account yet.', 404);
        }
        $month = preg_match('/^\d{4}-\d{2}$/', (string) $request->query('month')) ? $request->query('month') : substr($d['today'], 0, 7);
        $first = strtotime($month . '-01');
        $daysIn = (int) date('t', $first);
        $days = [];
        $done = 0;
        $ratingSum = 0;
        $ratingCount = 0;
        for ($i = 1; $i <= $daysIn; $i++) {
            $dt = date('Y-m-d', strtotime('+' . ($i - 1) . ' days', $first));
            $visits = [];
            $planned = null;
            $v = $this->visitForDate($car, $dt, $d);
            if ($v) {
                if ($v['status'] === 'scheduled' && $dt >= $d['today']) {
                    $planned = ['slot_label' => $v['slot_label'], 'interior' => (bool) $v['interior_due']];
                } else {
                    $rateable = $v['status'] === 'done' && !$v['rating'] && $dt >= date('Y-m-d', strtotime('-1 day'));
                    $visits[] = $this->visitShape($v, $d, $rateable);
                    if ($v['status'] === 'done') {
                        $done++;
                        if ($v['rating']) {
                            $ratingSum += $v['rating'];
                            $ratingCount++;
                        }
                    }
                }
            }
            $days[] = ['date' => $dt, 'service' => $this->serviceDay($dt, $d), 'visits' => $visits, 'planned' => $planned];
        }
        $invoices = array_values(array_filter($d['invoices'], fn ($i) => $i['customer_id'] === $c['id']));
        $sub = $this->subscription($c, $d, $invoices);
        return $this->ok([
            'month' => $month,
            'sub_end' => $sub['sub_end'],
            'stats' => ['done' => $done, 'avg' => $ratingCount ? round($ratingSum / $ratingCount, 1) : null],
            'days' => $days,
        ]);
    }

    /* ============================== ACTIONS ============================== */

    public function rate(Request $request)
    {
        $v = Validator::make($request->all(), [
            'visit_id' => 'required|integer',
            'rating' => 'required|integer|min:1|max:5',
            'note' => 'nullable|string|max:400',
        ]);
        if ($v->fails()) {
            return $this->invalid($v);
        }
        return $this->ok(['message' => 'Thank you for the rating.']);
    }

    public function storeComplaint(Request $request)
    {
        $v = Validator::make($request->all(), [
            'visit_id' => 'required|integer',
            'text' => 'required|string|max:500',
        ]);
        if ($v->fails()) {
            return $this->invalid($v);
        }
        return $this->ok(['message' => 'Complaint sent. Your team and HEXAGON have been told.']);
    }

    public function resolveComplaint(Request $request, $id)
    {
        return $this->ok(['message' => 'Complaint marked resolved. Thank you.']);
    }

    public function teamMember(Request $request, $id)
    {
        ['d' => $d, 'customer' => $c] = $this->me();
        $car = $this->carById($d, $c['id'], $request->query('car_id'));
        $emp = collect($d['employees'])->firstWhere('id', (int) $id);
        if (!$emp) {
            return $this->fail('Team member not found.', 404);
        }
        $site = collect($d['sites'])->firstWhere('id', $emp['site_id']);
        $team = collect($d['teams'])->firstWhere('id', $emp['team_id']);
        $hx = $this->hx();
        return $this->ok([
            'name' => $emp['name'],
            'photo' => $emp['photo_url'],
            'title' => $emp['job_title'],
            'code' => $emp['code'],
            'area' => $site['name'] ?? $emp['site'],
            'team' => $team['name'] ?? $emp['team'],
            'joined' => $emp['join_date'],
            'cnic' => $emp['cnic'],
            'washes' => $emp['id'] === 4 ? 412 : ($emp['id'] === 6 ? 187 : 96),
            'rating' => $emp['rating_avg'],
            'ratings' => $emp['rating_count'],
            'police' => [
                'status' => $emp['police_status'] === 'verified' ? 'verified' : 'pending',
                'ref' => $emp['police_ref'],
                'date' => $emp['police_date'],
                'doc' => $emp['police_doc_url'],
            ],
        ]);
    }

    public function cancelInterior(Request $request)
    {
        $v = Validator::make($request->all(), ['car_id' => 'required', 'date' => 'required|date']);
        if ($v->fails()) {
            return $this->invalid($v);
        }
        return $this->ok(['message' => 'Interior clean cancelled. It is back in this month’s allowance.']);
    }

    public function pressureDone(Request $request)
    {
        return $this->ok(['message' => 'Updated.']);
    }

    public function cancelNight(Request $request)
    {
        return $this->ok(['message' => 'Night request cancelled.']);
    }

    /* ============================== SLOTS / SCHEDULE ============================== */

    private function slotGrid(): array
    {
        $out = [];
        for ($min = 5 * 60; $min <= 13 * 60 + 50; $min += 10) {
            $out[] = sprintf('%02d:%02d', intdiv($min, 60), $min % 60);
        }
        return $out;
    }

    public function slots(Request $request)
    {
        ['d' => $d, 'customer' => $c] = $this->me();
        $car = $this->carById($d, $c['id'], $request->query('car_id'));
        if (!$car) {
            return $this->fail('No car on your account yet.', 404);
        }
        $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->query('date')) ? $request->query('date') : $d['today'];
        $hx = $this->hx();
        $dates = [];
        for ($i = 0; $i < 14; $i++) {
            $dates[] = date('Y-m-d', strtotime($d['today'] . ' +' . $i . ' days'));
        }
        $visit = $this->visitForDate($car, $date, $d);
        $locked = $visit && in_array($visit['status'], ['done', 'in_progress', 'absent'], true);
        $regular = $car['slot'] ?: '08:00';
        $nowSlot = date('H:i', strtotime('-30 minutes'));
        // Slots already taken by other cars of the same team that day.
        $taken = [];
        foreach ($d['cars'] as $other) {
            if ($other['team_id'] === $car['team_id'] && $other['id'] !== $car['id'] && $other['active'] && $other['slot']) {
                $taken[$other['slot']] = true;
            }
        }
        $slots = [];
        foreach ($this->slotGrid() as $slot) {
            $isCurrent = $slot === ($visit['slot'] ?? $regular) || ($date === $d['today'] && $slot === $car['slot']);
            $slots[] = [
                'slot' => $slot,
                'label' => $hx->slotLabel($slot),
                'current' => $isCurrent,
                'full' => isset($taken[$slot]) && !$isCurrent,
                'past' => $date === $d['today'] && $slot < $nowSlot,
            ];
        }
        return $this->ok([
            'date' => $date,
            'regular_label' => $hx->slotLabel($regular),
            'locked' => (bool) $locked,
            'dates' => $dates,
            'slots' => $slots,
        ]);
    }

    public function changeSlot(Request $request)
    {
        $v = Validator::make($request->all(), [
            'car_id' => 'required',
            'date' => 'required|date',
            'slot' => 'required|regex:/^\d{2}:\d{2}$/',
            'scope' => 'nullable|in:day,always',
        ]);
        if ($v->fails()) {
            return $this->invalid($v);
        }
        return $this->ok(['message' => 'Time changed. Your team has been told.']);
    }

    /* ============================== NIGHT SERVICE ============================== */

    public function nightOptions(Request $request)
    {
        ['d' => $d] = $this->me();
        $hx = $this->hx();
        $dates = [];
        for ($i = 0; $i < 7; $i++) {
            $dates[] = date('Y-m-d', strtotime($d['today'] . ' +' . $i . ' days'));
        }
        $windows = [];
        foreach (array_filter(array_map('trim', explode(',', (string) $d['settings']['night_windows']))) as $w) {
            [$a, $b] = array_pad(explode('-', $w), 2, '23:59');
            $windows[] = [
                'value' => $w,
                'label' => $hx->slotLabel($a) . ' to ' . $hx->slotLabel($b),
                'past_today' => $d['today'] && strtotime($b) < strtotime('now'),
            ];
        }
        return $this->ok([
            'note' => $d['settings']['night_note'],
            'dates' => $dates,
            'windows' => $windows,
        ]);
    }

    public function createNight(Request $request)
    {
        $v = Validator::make($request->all(), [
            'car_id' => 'required',
            'date' => 'required|date',
            'window' => 'required|string',
            'reason' => 'required|in:unsatisfied,event',
            'note' => 'nullable|string|max:400',
        ]);
        if ($v->fails()) {
            return $this->invalid($v);
        }
        return $this->ok(['message' => 'Request sent. We will confirm on WhatsApp and here.']);
    }

    /* ============================== PERFUME / CAR ============================== */

    public function perfumes(Request $request)
    {
        ['d' => $d] = $this->me();
        $items = array_values(array_filter($d['perfumes'], fn ($p) => $p['active']));
        return $this->ok(['items' => array_map(fn ($p) => ['id' => $p['id'], 'name' => $p['name'], 'note' => $p['note'], 'hue' => $p['hue']], $items)]);
    }

    public function updateCar(Request $request)
    {
        ['d' => $d, 'customer' => $c] = $this->me();
        $car = $this->carById($d, $c['id'], $request->input('car_id'));
        if (!$car) {
            return $this->fail('Car not found.', 404);
        }
        if ($request->has('perfume_id')) {
            $car['perfume_id'] = $request->input('perfume_id') ?: null;
            $car['perfume'] = $car['perfume_id'] ? ['id' => $car['perfume_id'], 'name' => collect($d['perfumes'])->firstWhere('id', $car['perfume_id'])['name'] ?? ''] : null;
        }
        if ($request->has('instructions')) {
            $car['instructions'] = trim((string) $request->input('instructions'));
        }
        return $this->ok(['car' => $this->carShape($car, $d), 'message' => 'Saved.']);
    }

    /* ============================== INTERIOR ============================== */

    public function interiorOptions(Request $request)
    {
        ['d' => $d, 'customer' => $c] = $this->me();
        $car = $this->carById($d, $c['id'], $request->query('car_id'));
        if (!$car) {
            return $this->fail('No car on your account yet.', 404);
        }
        $hx = $this->hx();
        $quota = (int) ($d['settings']['interior_quota'] ?? 4);
        $invoices = array_values(array_filter($d['invoices'], fn ($i) => $i['customer_id'] === $c['id']));
        $sub = $this->subscription($c, $d, $invoices);
        $suspended = $sub['status'] === 'suspended';

        $dates = [];
        $cursor = strtotime($d['today']);
        $count = 0;
        while ($count < 28 && $cursor < strtotime($d['today'] . ' +45 days')) {
            $cursor += 86400;
            $dt = date('Y-m-d', $cursor);
            if (!$this->serviceDay($dt, $d)) {
                continue;
            }
            $monthStart = date('Y-m-01', $cursor);
            $monthEnd = date('Y-m-t', $cursor);
            // Deterministic bookings already made this month for this car.
            $bookedCount = 0;
            $bookedDates = [];
            for ($b = 1; $b <= (int) date('j', $cursor); $b++) {
                $bd = date('Y-m-', $cursor) . str_pad((string) $b, 2, '0', STR_PAD_LEFT);
                if ((($car['id'] * 11 + $b) % 13) === 0 && $this->serviceDay($bd, $d)) {
                    $bookedCount++;
                    $bookedDates[] = $bd;
                }
            }
            $left = max(0, $quota - $bookedCount);
            $dates[] = [
                'date' => $dt,
                'start' => $monthStart,
                'end' => $monthEnd,
                'left' => $left,
                'booked' => in_array($dt, $bookedDates, true),
            ];
            $count++;
        }
        // "now" = remaining in the current billing month.
        $nowUsed = 0;
        $dim = (int) date('t');
        for ($b = 1; $b <= (int) date('j'); $b++) {
            $bd = date('Y-m-', strtotime($d['today'])) . str_pad((string) $b, 2, '0', STR_PAD_LEFT);
            if ((($car['id'] * 11 + $b) % 13) === 0 && $this->serviceDay($bd, $d)) {
                $nowUsed++;
            }
        }
        return $this->ok([
            'quota' => $quota,
            'suspended' => $suspended,
            'now' => ['left' => max(0, $quota - $nowUsed), 'quota' => $quota, 'end' => date('Y-m-t')],
            'dates' => $dates,
        ]);
    }

    public function requestInterior(Request $request)
    {
        $v = Validator::make($request->all(), ['car_id' => 'required', 'date' => 'required|date']);
        if ($v->fails()) {
            return $this->invalid($v);
        }
        return $this->ok(['message' => 'Interior clean booked. Keep your keys available that day.']);
    }

    /* ============================== PARTNERS / PASS ============================== */

    public function partners(Request $request)
    {
        ['d' => $d] = $this->me();
        $enabled = (int) ($d['settings']['qr_discounts'] ?? 0) === 1;
        $items = array_map(fn ($p) => [
            'id' => $p['id'], 'name' => $p['name'], 'kind' => $p['kind'], 'offer' => $p['offer'],
            'area' => $p['area'], 'details' => $p['details'], 'phone' => $p['phone'], 'map_url' => $p['map_url'],
        ], array_values(array_filter($d['partners'], fn ($p) => $p['active'])));
        return $this->ok(['enabled' => $enabled, 'items' => $items]);
    }

    public function pass(Request $request, $id)
    {
        ['d' => $d, 'customer' => $c] = $this->me();
        $partner = collect($d['partners'])->firstWhere('id', (int) $id);
        if (!$partner) {
            return $this->fail('Partner not found.', 404);
        }
        if (!(int) ($d['settings']['qr_discounts'] ?? 0)) {
            return $this->fail('Partner discounts are coming soon.', 409);
        }
        $cars = $this->carsFor($d, $c['id']);
        $invoices = array_values(array_filter($d['invoices'], fn ($i) => $i['customer_id'] === $c['id']));
        $sub = $this->subscription($c, $d, $invoices);
        return $this->ok([
            'partner' => ['name' => $partner['name'], 'area' => $partner['area'], 'offer' => $partner['offer']],
            'member' => [
                'name' => $c['name'],
                'plates' => array_map(fn ($cc) => $cc['plate'], $cars),
                'valid' => in_array($sub['status'], ['active', 'ending'], true),
                'sub_end' => $sub['sub_end'],
            ],
            'uses' => $partner['uses'] ?? 0,
        ]);
    }

    /* ============================== BILLING ============================== */

    public function billing(Request $request)
    {
        ['d' => $d, 'customer' => $c, 'user' => $user] = $this->me();
        $invoices = array_values(array_filter($d['invoices'], fn ($i) => $i['customer_id'] === $c['id']));
        usort($invoices, fn ($a, $b) => strcmp($b['issue_date'], $a['issue_date']));
        $sub = $this->subscription($c, $d, $invoices);
        $referrals = $c['id'] === 101 ? 1 : 0;
        return $this->ok([
            'subscription' => $sub,
            'invoices' => $invoices,
            'business' => $this->hx()->business(),
            'methods' => $this->hx()->methods(),
            'referral_code' => $c['referral_code'] ?: 'HEXAGON' . $c['id'],
            'referrals' => $referrals,
        ]);
    }

    public function invoice(Request $request, $id)
    {
        ['d' => $d, 'customer' => $c] = $this->me();
        $inv = collect($d['invoices'])->first(fn ($i) => $i['id'] === (int) $id && $i['customer_id'] === $c['id']);
        if (!$inv) {
            return $this->fail('Invoice not found.', 404);
        }
        return $this->ok([
            'invoice' => $inv,
            'business' => $this->hx()->business(),
            'methods' => $this->hx()->methods(),
        ]);
    }

    /* ============================== PROFILE ============================== */

    public function profile(Request $request)
    {
        ['d' => $d, 'customer' => $c, 'user' => $user] = $this->me();
        $hx = $this->hx();
        $biz = $hx->business();
        return $this->ok([
            'user' => [
                'name' => $user->name,
                'phone' => $user->phone,
                'phone_local' => $this->phoneLocal($user->phone),
                'email' => $user->email,
            ],
            'member_since' => $c['created_at'],
            'business' => [
                'phone' => $biz['phone'],
                'whatsapp' => $biz['whatsapp'],
                'website' => $biz['website'],
                'support_hours' => $biz['support_hours'],
            ],
        ]);
    }

    private function phoneLocal(?string $phone): ?string
    {
        $digits = preg_replace('/\D/', '', (string) $phone);
        if (str_starts_with($digits, '92')) {
            return '0' . substr($digits, 2);
        }
        return $phone;
    }
}
