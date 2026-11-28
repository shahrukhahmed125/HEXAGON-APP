<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\HxDemo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;

class EmployeeApiController extends Controller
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

    /** The demo employee record for the signed-in user (matched on phone, then role). */
    private function me(): array
    {
        $user = Auth::user();
        $d = $this->hx()->dataset();
        $emp = collect($d['employees'])->firstWhere('phone_local', $user->phone);
        if (!$emp) {
            $emp = collect($d['employees'])->firstWhere('kind', 'supervisor')
                ?: collect($d['employees'])->firstWhere('kind', 'worker');
        }
        return ['user' => $user, 'd' => $d, 'emp' => $emp];
    }

    private function serviceDay(string $date, array $d): bool
    {
        $dow = (int) date('N', strtotime($date));
        $days = array_map('intval', array_filter(array_map('trim', explode(',', (string) $d['settings']['service_days']))));
        $holidays = array_filter(array_map('trim', explode(',', (string) $d['settings']['holidays'])));
        return in_array($dow, $days, true) && !in_array($date, $holidays, true);
    }

    private function teamOf(array $d, ?int $teamId): ?array
    {
        return $teamId ? collect($d['teams'])->firstWhere('id', $teamId) : null;
    }

    private function siteOf(array $d, ?int $siteId): ?array
    {
        return $siteId ? collect($d['sites'])->firstWhere('id', $siteId) : null;
    }

    /** Cars a team cleans: active cars assigned to the team. */
    private function teamCars(array $d, int $teamId): array
    {
        return array_values(array_filter($d['cars'], fn ($c) => $c['team_id'] === $teamId && $c['active']));
    }

    /** The visit for a car on a date: real today-record, synthesized otherwise. */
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
        $slot = $car['slot'] ?: '08:00';
        $id = 900000 + $car['id'] * 100 + (int) date('z', strtotime($date));
        if ($date < $today) {
            $seed = crc32($car['id'] . $date . 'e') % 100;
            $status = $seed < 6 ? 'absent' : ($seed < 9 ? 'missed' : 'done');
            return [
                'id' => $id, 'car_id' => $car['id'], 'customer_id' => $car['customer_id'], 'date' => $date,
                'slot' => $slot, 'slot_label' => $this->hx()->slotLabel($slot), 'status' => $status, 'kind' => 'daily',
                'interior_due' => $seed % 4 === 0, 'interior_done' => $seed % 4 === 0 ? true : null, 'interior_note' => null,
                'employee' => null,
                'started_at' => $status === 'done' ? $date . ' ' . $slot . ':00' : null,
                'finished_at' => $status === 'done' ? $date . ' ' . date('H:i', strtotime($slot) + 2400) . ':00' : null,
                'arrived_at' => $status === 'absent' ? $date . ' ' . date('H:i', strtotime($slot) + 900) . ':00' : null,
                'before' => null, 'after' => null, 'absent' => null,
                'rating' => $status === 'done' ? 4 + ($seed % 2) : null, 'rating_note' => null,
                'note' => null, 'plate' => $car['plate'],
            ];
        }
        return [
            'id' => $id, 'car_id' => $car['id'], 'customer_id' => $car['customer_id'], 'date' => $date,
            'slot' => $slot, 'slot_label' => $this->hx()->slotLabel($slot), 'status' => 'scheduled', 'kind' => 'daily',
            'interior_due' => false, 'interior_done' => null, 'interior_note' => null,
            'employee' => null, 'started_at' => null, 'finished_at' => null, 'arrived_at' => null,
            'before' => null, 'after' => null, 'absent' => null,
            'rating' => null, 'rating_note' => null, 'note' => null, 'plate' => $car['plate'],
        ];
    }

    /** Employee-facing item: {visit, car, customer, night, pressure_open, pressure}. */
    private function itemShape(array $v, array $car, array $d, array $employees): array
    {
        $hx = $this->hx();
        $customer = collect($d['customers'])->firstWhere('id', $car['customer_id']);
        $daysSince = (int) ((strtotime($d['today']) - strtotime($d['today'] . ' -' . (($car['id'] * 3 + 4) % 12) . ' days')) / 86400);
        $empName = $v['employee'] ?? null;
        if (!$empName && !empty($v['employee_id'])) {
            $empName = $this->empName($employees, $v['employee_id']);
        }
        $visit = [
            'id' => $v['id'], 'date' => $v['date'], 'slot' => $v['slot'],
            'slot_label' => $v['slot_label'] ?? ($v['slot'] ? $hx->slotLabel($v['slot']) : null),
            'status' => $v['status'], 'kind' => ($v['kind'] ?? 'daily') === 'night' ? 'night' : 'daily',
            'interior_due' => (bool) $v['interior_due'], 'interior_done' => $v['interior_done'],
            'interior_note' => $v['interior_note'], 'employee' => $empName,
            'started_at' => $v['started_at'], 'finished_at' => $v['finished_at'], 'arrived_at' => $v['arrived_at'],
            'before' => $v['before'], 'after' => $v['after'], 'absent' => $v['absent'],
            'note' => $v['note'], 'rating' => $v['rating'], 'rating_note' => $v['rating_note'],
        ];
        $carOut = [
            'id' => $car['id'], 'plate' => $car['plate'], 'name' => $car['name'],
            'body_label' => $car['body_label'], 'color' => $car['color'], 'year' => $car['year'],
            'photo' => $car['photo_url'], 'parking' => $car['parking'], 'site' => $car['site'],
            'instructions' => $car['instructions'],
            'interior' => ['days_since' => $daysSince, 'next' => date('Y-m-d', strtotime($d['today'] . ' +' . (14 - $daysSince % 14) . ' days'))],
            'perfume' => $car['perfume_id'] ? ['id' => $car['perfume_id'], 'name' => collect($d['perfumes'])->firstWhere('id', $car['perfume_id'])['name'] ?? '', 'hue' => collect($d['perfumes'])->firstWhere('id', $car['perfume_id'])['hue'] ?? 0] : null,
        ];
        return [
            'visit' => $visit,
            'car' => $carOut,
            'customer' => [
                'first' => $customer ? explode(' ', $customer['name'])[0] : 'Customer',
                'area' => $customer['area'] ?? null,
            ],
            'night' => null,
            'pressure_open' => false,
            'pressure' => ['on' => (string) ($d['settings']['pressure_recs_on'] ?? '1') === '1', 'left' => 2, 'limit' => (int) ($d['settings']['pressure_monthly'] ?? 4)],
        ];
    }

    /** All job items for a team on a date. */
    private function itemsForTeam(array $d, int $teamId, string $date): array
    {
        $items = [];
        foreach ($this->teamCars($d, $teamId) as $car) {
            $v = $this->visitForDate($car, $date, $d);
            if ($v) {
                $items[] = $this->itemShape($v, $car, $d, $d['employees']);
            }
        }
        usort($items, fn ($a, $b) => strcmp($a['visit']['slot'] ?? '99:99', $b['visit']['slot'] ?? '99:99'));
        return $items;
    }

    /** Deterministic attendance record for an employee on a date. */
    private function attendanceFor(array $emp, string $date, array $d): ?array
    {
        if (!$this->serviceDay($date, $d)) {
            return null;
        }
        $seed = crc32($emp['id'] . $date . 'a') % 100;
        $shiftStart = '05:00';
        $lateMin = (int) ($d['settings']['late_grace_minutes'] ?? 15);
        // Clock-in between 07:35 and 08:35.
        $inMin = 7 * 60 + 35 + ($seed % 60);
        $inAt = sprintf('%02d:%02d', intdiv($inMin, 60), $inMin % 60);
        // ~12% late beyond grace after the first slot window (08:00 + grace).
        $late = $inAt > '08:' . str_pad((string) min(59, $lateMin + 30), 2, '0', STR_PAD_LEFT) && $seed % 9 === 0;
        $outH = 16 + ($seed % 2);
        $outM = 30 + ($seed % 30);
        $outAt = sprintf('%02d:%02d', $outH, $outM);
        $mins = ($outH * 60 + $outM) - ($inMin);
        // Day-off pattern: occasional approved leave.
        if ($seed % 23 === 0) {
            return null;
        }
        return [
            'date' => $date,
            'site' => $emp['site'] ?: ($emp['team'] ?? ''),
            'in_at' => $date . ' ' . $inAt . ':00',
            'out_at' => $date . ' ' . $outAt . ':00',
            'minutes' => max(0, $mins),
            'late' => $late,
        ];
    }

    private function clockFor(array $emp, string $date, array $d): array
    {
        $att = $this->attendanceFor($emp, $date, $d);
        if (!$att) {
            return ['status' => 'out', 'in_at' => null, 'out_at' => null];
        }
        // Today uses the live shift times from the dataset.
        if ($date === $d['today'] && $emp['in_at']) {
            return [
                'status' => $emp['out_at'] ? 'done' : 'in',
                'in_at' => $emp['in_at'],
                'out_at' => $emp['out_at'],
            ];
        }
        if ($date === $d['today']) {
            return ['status' => 'out', 'in_at' => null, 'out_at' => null];
        }
        return ['status' => 'done', 'in_at' => $att['in_at'], 'out_at' => $att['out_at']];
    }

    /* ============================== HOME ============================== */

    public function home(Request $request)
    {
        ['user' => $user, 'd' => $d, 'emp' => $emp] = $this->me();
        $hx = $this->hx();
        $today = $d['today'];
        $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->query('date')) ? $request->query('date') : $today;
        $isToday = $date === $today;
        $serviceDay = $this->serviceDay($date, $d);

        $isSupervisor = $emp['kind'] === 'supervisor';
        $team = $this->teamOf($d, $emp['team_id']);
        $site = $this->siteOf($d, $emp['site_id']);
        $mates = $team ? array_values(array_filter($d['employees'], fn ($e) => $e['team_id'] === $team['id'] && $e['id'] !== $emp['id'])) : [];

        // Leave today?
        $onLeave = false;
        foreach ($this->leavesFor($emp, $d)['items'] as $l) {
            if ($l['status'] === 'approved' && $l['date'] === $date) {
                $onLeave = true;
            }
        }

        $clock = $this->clockFor($emp, $date, $d);

        if ($isSupervisor) {
            return $this->supervisorHome($emp, $d, $date, $isToday, $serviceDay, $onLeave, $clock, $request);
        }

        $items = $team ? $this->itemsForTeam($d, $team['id'], $date) : [];
        $counts = $this->counts($items);
        $activeVisit = null;
        foreach ($items as $it) {
            if ($it['visit']['status'] === 'in_progress') {
                $activeVisit = $it['visit']['id'];
            }
        }

        return $this->ok([
            'kind' => 'worker',
            'date' => $date,
            'is_today' => $isToday,
            'service_day' => $serviceDay,
            'on_leave' => $onLeave,
            'clock' => $clock,
            'shift' => ['start' => '05:00'],
            'site' => $site ? ['id' => $site['id'], 'name' => $site['name'], 'radius' => $site['radius'], 'lat' => (float) $site['lat'], 'lng' => (float) $site['lng']] : null,
            'team' => $team['name'] ?? null,
            'team_id' => $team['id'] ?? null,
            'areas' => $site ? [$site['name']] : [],
            'mates' => array_map(fn ($m) => $m['name'], $mates),
            'counts' => $counts,
            'items' => $items,
            'active_visit' => $activeVisit,
            'unread' => 0,
        ]);
    }

    private function counts(array $items): array
    {
        $total = count($items);
        $done = 0;
        $absent = 0;
        $left = 0;
        $interior = 0;
        foreach ($items as $it) {
            $s = $it['visit']['status'];
            if ($s === 'done' || $s === 'absent') {
                $done++;
            }
            if ($s === 'absent') {
                $absent++;
            }
            if ($s === 'scheduled' || $s === 'in_progress') {
                $left++;
            }
            if ($it['visit']['interior_due']) {
                $interior++;
            }
        }
        return ['total' => $total, 'done' => $done, 'absent' => $absent, 'left' => $left, 'interior' => $interior];
    }

    /* ============================== SUPERVISOR ============================== */

    private function supervisorTeams(array $emp, array $d): array
    {
        // Teams in the areas this supervisor looks after.
        $siteIds = array_map(fn ($s) => $s['id'], array_filter($d['sites'], fn ($s) => $s['supervisor_id'] === $emp['id']));
        if (!$siteIds) {
            $siteIds = array_map(fn ($s) => $s['id'], array_filter($d['sites'], fn ($s) => $s['active']));
        }
        $teams = array_values(array_filter($d['teams'], fn ($t) => in_array($t['site_id'], $siteIds, true)));
        return $teams;
    }

    private function supervisorHome(array $emp, array $d, string $date, bool $isToday, bool $serviceDay, bool $onLeave, array $clock, Request $request)
    {
        $hx = $this->hx();
        $teams = $this->supervisorTeams($emp, $d);
        $selectedId = (int) $request->query('team_id', 0) ?: ($teams[0]['id'] ?? 0);

        $teamsOut = [];
        $totals = ['total' => 0, 'done' => 0, 'absent' => 0, 'left' => 0, 'interior' => 0];
        $selected = null;
        foreach ($teams as $t) {
            $items = $this->itemsForTeam($d, $t['id'], $date);
            $counts = $this->counts($items);
            foreach (['total', 'done', 'absent', 'left', 'interior'] as $k) {
                $totals[$k] += $counts[$k];
            }
            $site = $this->siteOf($d, $t['site_id']);
            $members = array_values(array_filter($d['employees'], fn ($e) => $e['team_id'] === $t['id'] && $e['kind'] === 'worker'));
            // Open complaints for this team (demo: team 1 has one).
            $openComplaints = $t['id'] === 1 ? 1 : 0;
            $ratings = $t['id'] === 1 ? 36 : 14;
            $teamsOut[] = [
                'id' => $t['id'], 'name' => $t['name'], 'site' => $site['name'] ?? $t['site'],
                'cars' => count($this->teamCars($d, $t['id'])),
                'open_complaints' => $openComplaints,
                'day' => $counts,
                'rating' => $t['id'] === 1 ? 4.7 : 4.9,
                'ratings' => $ratings,
                'members' => array_map(fn ($m) => $m['name'], $members),
            ];
            if ($t['id'] === $selectedId) {
                $selected = $t;
            }
        }
        if (!$selected && $teams) {
            $selected = $teams[0];
            $selectedId = $selected['id'];
        }

        // Members of the selected team with live status.
        $members = [];
        $teamItems = [];
        if ($selected) {
            $teamItems = $this->itemsForTeam($d, $selected['id'], $date);
            foreach (array_values(array_filter($d['employees'], fn ($e) => $e['team_id'] === $selected['id'] && $e['kind'] === 'worker')) as $m) {
                $busy = null;
                foreach ($teamItems as $it) {
                    if ($it['visit']['status'] === 'in_progress' && $it['visit']['employee'] === $m['name']) {
                        $busy = $it['car']['plate'];
                    }
                }
                $mClock = $this->clockFor($m, $date, $d);
                $onLeaveM = false;
                foreach ($this->leavesFor($m, $d)['items'] as $l) {
                    if ($l['status'] === 'approved' && $l['date'] === $date) {
                        $onLeaveM = true;
                    }
                }
                $members[] = [
                    'id' => $m['id'], 'name' => $m['name'], 'phone' => $m['phone_local'],
                    'photo' => $m['photo_url'], 'verified' => $m['police_status'] === 'verified',
                    'on_leave' => $onLeaveM,
                    'in_at' => $mClock['in_at'], 'out_at' => $mClock['out_at'],
                    'busy' => $busy,
                ];
            }
        }

        // All cars of the selected team.
        $carsOut = [];
        if ($selected) {
            foreach ($this->teamCars($d, $selected['id']) as $car) {
                $customer = collect($d['customers'])->firstWhere('id', $car['customer_id']);
                $carsOut[] = [
                    'plate' => $car['plate'], 'name' => $car['name'], 'customer' => $customer['name'] ?? '',
                    'details' => trim(($car['body_label'] ?? '') . ' ' . ($car['color'] ?? '') . ' ' . ($car['year'] ?? '')),
                    'parking' => $car['parking'], 'slot_label' => $car['slot_label'],
                    'interior_used' => $car['id'] % 3, 'interior_quota' => (int) ($d['settings']['interior_quota'] ?? 4),
                    'interior_next' => date('Y-m-d', strtotime($d['today'] . ' +' . (5 + $car['id'] * 2) . ' days')),
                ];
            }
        }

        // Reviews (last 30 days) and complaints (last 60 days) for the selected team.
        $reviews = [];
        $complaints = [];
        if ($selected) {
            foreach ($teamItems as $it) {
                if ($it['visit']['rating'] && $it['visit']['date'] >= date('Y-m-d', strtotime('-30 days'))) {
                    $reviews[] = [
                        'rating' => $it['visit']['rating'], 'date' => $it['visit']['date'],
                        'plate' => $it['car']['plate'], 'by' => $it['visit']['employee'],
                        'note' => $it['visit']['rating_note'],
                    ];
                }
            }
            // A couple of synthetic older reviews so the tab is never empty.
            if (count($reviews) < 3) {
                $extra = [
                    ['rating' => 5, 'date' => date('Y-m-d', strtotime('-6 days')), 'plate' => 'BRT-482', 'by' => 'Usman Ali', 'note' => 'Very happy, please keep the same team.'],
                    ['rating' => 4, 'date' => date('Y-m-d', strtotime('-9 days')), 'plate' => 'ISB-771', 'by' => 'Ali Raza', 'note' => null],
                ];
                foreach ($extra as $r) {
                    if (count($reviews) < 4) {
                        $reviews[] = $r;
                    }
                }
            }
            usort($reviews, fn ($a, $b) => strcmp($b['date'], $a['date']));
            $complaints = $selected['id'] === 1 ? [[
                'id' => 11, 'status' => 'open', 'created_at' => date('Y-m-d', strtotime('-1 day')) . ' 19:22:00',
                'resolved_at' => null, 'plate' => 'ISB-771', 'customer' => 'Ahmed Raza',
                'clean_date' => date('Y-m-d', strtotime('-1 day')), 'text' => 'Bird droppings were baked onto the boot and not removed.',
                'employee' => 'Ali Raza', 'resolved_by' => null, 'resolution_note' => null,
            ]] : [];
        }

        $siteIds = array_map(fn ($s) => $s['id'], array_filter($d['sites'], fn ($s) => $s['supervisor_id'] === $emp['id']));
        if (!$siteIds) {
            $siteIds = array_map(fn ($s) => $s['id'], array_filter($d['sites'], fn ($s) => $s['active']));
        }
        $areas = array_values(array_map(fn ($s) => $s['name'], array_filter($d['sites'], fn ($s) => in_array($s['id'], $siteIds, true))));

        return $this->ok([
            'kind' => 'supervisor',
            'date' => $date,
            'is_today' => $isToday,
            'service_day' => $serviceDay,
            'on_leave' => $onLeave,
            'clock' => $clock,
            'shift' => ['start' => '05:00'],
            'site' => null,
            'team' => null,
            'team_id' => null,
            'areas' => $areas,
            'mates' => [],
            'counts' => $totals,
            'items' => [],
            'active_visit' => null,
            'unread' => 0,
            'sup' => [
                'teams' => $teamsOut,
                'team_id' => $selectedId,
                'max_cars' => 10,
                'members' => $members,
                'cars' => $carsOut,
                'reviews' => $reviews,
                'complaints' => $complaints,
                'items' => $teamItems,
            ],
        ]);
    }

    private function empName(array $employees, ?int $id): ?string
    {
        $e = collect($employees)->firstWhere('id', $id);
        return $e['name'] ?? null;
    }

    /* ============================== CLOCK ============================== */

    private function distanceM(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $r = 6371000;
        $p1 = deg2rad($lat1);
        $p2 = deg2rad($lat2);
        $dp = deg2rad($lat2 - $lat1);
        $dl = deg2rad($lng2 - $lng1);
        $a = sin($dp / 2) ** 2 + cos($p1) * cos($p2) * sin($dl / 2) ** 2;
        return 2 * $r * asin(sqrt($a));
    }

    public function clock(Request $request)
    {
        $v = Validator::make($request->all(), [
            'type' => 'required|in:in,out',
            'lat' => 'required|numeric',
            'lng' => 'required|numeric',
            'acc' => 'nullable|numeric',
        ]);
        if ($v->fails()) {
            return $this->invalid($v);
        }
        ['d' => $d, 'emp' => $emp] = $this->me();
        $site = $this->siteOf($d, $emp['site_id']);
        $isIn = $request->input('type') === 'in';

        if ($site) {
            $dist = $this->distanceM((float) $request->input('lat'), (float) $request->input('lng'), (float) $site['lat'], (float) $site['lng']);
            $radius = (int) $site['radius'];
            if ($dist > $radius) {
                return $this->fail('You are about ' . round($dist) . ' m from ' . $site['name'] . '. Clock ' . ($isIn ? 'in' : 'out') . ' within ' . $radius . ' m of the location.', 422, 'location');
            }
        }
        $acc = (float) $request->input('acc', 0);
        $maxAcc = (int) ($d['settings']['geo_max_accuracy'] ?? 80);
        if ($acc > $maxAcc) {
            return $this->fail('Your location is not accurate enough (about ' . round($acc) . ' m). Step into the open and try again.', 422, 'location');
        }

        $time = now()->format('H:i');
        return $this->ok([
            'message' => ($isIn ? 'Clocked in' : 'Clocked out') . ' at ' . $time . ($site ? ' at ' . $site['name'] : '') . '.',
        ]);
    }

    /* ============================== ATTENDANCE ============================== */

    public function attendance(Request $request)
    {
        ['d' => $d, 'emp' => $emp] = $this->me();
        $hx = $this->hx();
        $month = preg_match('/^\d{4}-\d{2}$/', (string) $request->query('month')) ? $request->query('month') : substr($d['today'], 0, 7);
        $first = strtotime($month . '-01');
        $isCurrent = $month === substr($d['today'], 0, 7);
        $lastDay = $isCurrent ? (int) date('j', strtotime($d['today'])) : (int) date('t', $first);

        $items = [];
        $minutes = 0;
        $washes = 0;
        $ratingSum = 0;
        $ratingCount = 0;
        for ($day = 1; $day <= $lastDay; $day++) {
            $dt = date('Y-m-d', strtotime('+' . ($day - 1) . ' days', $first));
            $att = $this->attendanceFor($emp, $dt, $d);
            if (!$att) {
                continue;
            }
            $minutes += $att['minutes'];
            // Cars cleaned that day (team cars, done visits).
            $dayWashes = 0;
            if ($emp['team_id']) {
                foreach ($this->teamCars($d, $emp['team_id']) as $car) {
                    $v = $this->visitForDate($car, $dt, $d);
                    if ($v && $v['status'] === 'done') {
                        $dayWashes++;
                        if ($v['rating']) {
                            $ratingSum += $v['rating'];
                            $ratingCount++;
                        }
                    }
                }
            }
            $washes += $dayWashes;
            $items[] = [
                'date' => $dt, 'site' => $att['site'], 'late' => $att['late'],
                'in_at' => $att['in_at'], 'out_at' => $att['out_at'], 'minutes' => $att['minutes'],
            ];
        }
        usort($items, fn ($a, $b) => strcmp($b['date'], $a['date']));

        return $this->ok([
            'month' => $month,
            'days' => count($items),
            'washes' => $washes,
            'rating_avg' => $ratingCount ? round($ratingSum / $ratingCount, 1) : ($emp['rating_avg'] ?? null),
            'rating_count' => $ratingCount ?: ($emp['rating_count'] ?? 0),
            'minutes' => $minutes,
            'items' => $items,
        ]);
    }

    /* ============================== LEAVE ============================== */

    private function leavesFor(array $emp, array $d): array
    {
        $hx = $this->hx();
        $notice = (int) ($d['settings']['leave_notice_days'] ?? 2);
        $earliest = date('Y-m-d', strtotime($d['today'] . ' +' . $notice . ' days'));
        // Demo requests: one pending, one approved last month, one declined.
        $items = [
            ['id' => 1, 'employee_id' => $emp['id'], 'date' => date('Y-m-d', strtotime($d['today'] . ' +5 days')), 'reason' => 'Family function out of town.', 'status' => 'pending', 'admin_note' => null, 'created_at' => $d['today'] . ' 10:00:00'],
            ['id' => 2, 'employee_id' => $emp['id'], 'date' => date('Y-m-d', strtotime('-12 days')), 'reason' => 'Personal work.', 'status' => 'approved', 'admin_note' => 'Enjoy your day.', 'created_at' => date('Y-m-d', strtotime('-16 days')) . ' 09:00:00'],
            ['id' => 3, 'employee_id' => $emp['id'], 'date' => date('Y-m-d', strtotime('+9 days')), 'reason' => 'Doctor appointment.', 'status' => 'declined', 'admin_note' => 'Too many cars that day, please pick another.', 'created_at' => date('Y-m-d', strtotime('-2 days')) . ' 18:00:00'],
        ];
        return ['notice_days' => $notice, 'earliest' => $earliest, 'items' => $items];
    }

    public function leaveIndex(Request $request)
    {
        ['d' => $d, 'emp' => $emp] = $this->me();
        $l = $this->leavesFor($emp, $d);
        return $this->ok(['notice_days' => $l['notice_days'], 'earliest' => $l['earliest'], 'items' => $l['items']]);
    }

    public function storeLeave(Request $request)
    {
        ['d' => $d, 'emp' => $emp] = $this->me();
        $l = $this->leavesFor($emp, $d);
        $v = Validator::make($request->all(), [
            'date' => 'required|date|after_or_equal:' . $l['earliest'],
            'reason' => 'nullable|string|max:300',
        ]);
        if ($v->fails()) {
            return $this->invalid($v);
        }
        return $this->ok(['message' => 'Request sent. HEXAGON will confirm shortly.']);
    }

    public function cancelLeave(Request $request, $id)
    {
        return $this->ok(['message' => 'Request withdrawn.']);
    }

    /* ============================== PROFILE ============================== */

    private function payBreakdown(array $emp, string $month, array $d): array
    {
        $hx = $this->hx();
        $s = $d['settings'];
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
            $lines[] = ['label' => $washes . ' cars on the team list', 'amount' => $earnCars, 'type' => 'earn', 'key' => 'cars', 'items' => ['BRT-482', 'LEA-219', 'ISB-771']];
        }
        if ($earnReviews > 0) {
            $lines[] = ['label' => $reviews . ' positive reviews', 'amount' => $earnReviews, 'type' => 'earn', 'key' => 'reviews', 'items' => ['5 stars, BRT-482', '5 stars, LEA-219']];
        }
        if ($dedComplaints > 0) {
            $lines[] = ['label' => $complaints . ' complaint' . ($complaints > 1 ? 's' : ''), 'amount' => -$dedComplaints, 'type' => 'deduct', 'key' => 'complaint', 'detail' => 'Customer feedback about the clean.'];
        }
        if ($dedLates > 0) {
            $lines[] = ['label' => $lates . ' late clock-in' . ($lates > 1 ? 's' : ''), 'amount' => -$dedLates, 'type' => 'deduct', 'key' => 'late', 'detail' => 'Clocked in after the first slot plus grace.'];
        }
        if ($advances > 0) {
            $lines[] = ['label' => 'Salary advance', 'amount' => -$advances, 'type' => 'advance', 'key' => 'advance', 'detail' => 'Family emergency'];
        }

        return [
            'lines' => $lines, 'earn' => $earn, 'deductions' => $deductions,
            'advances' => $advances, 'computed' => $computed, 'override' => null,
            'counts' => ['complaints' => $complaints, 'offs' => $offs, 'lates' => $lates, 'cars' => $washes, 'reviews' => $reviews],
        ];
    }

    public function profile(Request $request)
    {
        ['user' => $user, 'd' => $d, 'emp' => $emp] = $this->me();
        $hx = $this->hx();
        $biz = $hx->business();
        $team = $this->teamOf($d, $emp['team_id']);
        $site = $this->siteOf($d, $emp['site_id']);
        $month = substr($d['today'], 0, 7);
        $breakdown = $this->payBreakdown($emp, $month, $d);
        $net = $breakdown['computed'];

        $payslips = [];
        for ($i = 1; $i <= 3; $i++) {
            $m = date('Y-m', strtotime('first day of this month -' . $i . ' month'));
            $payslips[] = [
                'month' => $m,
                'salary' => $breakdown['earn'],
                'bonus' => 0,
                'advances' => $breakdown['advances'],
                'net' => max(0, $breakdown['earn'] - $breakdown['advances']),
            ];
        }

        $supervised = [];
        if ($emp['kind'] === 'supervisor') {
            foreach ($this->supervisorTeams($emp, $d) as $t) {
                $supervised[] = $this->siteOf($d, $t['site_id'])['name'] ?? $t['site'];
            }
        }

        return $this->ok([
            'user' => [
                'name' => $user->name,
                'phone' => $user->phone,
                'phone_local' => $this->phoneLocal($user->phone),
                'email' => $user->email,
            ],
            'photo' => $emp['photo_url'],
            'title' => $emp['job_title'],
            'code' => $emp['code'],
            'kind' => $emp['kind'],
            'team' => $emp['kind'] === 'supervisor' ? implode(', ', array_unique($supervised)) : ($team['name'] ?? null),
            'site' => $emp['kind'] === 'supervisor' ? implode(', ', array_unique($supervised)) : ($site['name'] ?? $emp['site']),
            'join_date' => $emp['join_date'],
            'cnic' => $emp['cnic'],
            'dob' => $emp['dob'],
            'address' => $emp['address'],
            'emergency' => ['name' => $emp['emergency_name'], 'phone' => $emp['emergency_phone_local']],
            'police' => [
                'status' => $emp['police_status'] === 'verified' ? 'verified' : 'pending',
                'date' => $emp['police_date'],
                'ref' => $emp['police_ref'],
                'doc' => $emp['police_doc_url'],
            ],
            'advances_total' => $breakdown['advances'],
            'advances' => $breakdown['advances'] ? [['amount' => $breakdown['advances'], 'date' => date('Y-m-12', strtotime($month . '-01')), 'note' => 'Family emergency']] : [],
            'pay' => [
                'month' => $month,
                'status' => 'open',
                'net' => $net,
                'breakdown' => $breakdown,
            ],
            'payslips' => $payslips,
            'business' => ['phone' => $biz['phone']],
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

    /* ============================== VISITS ============================== */

    private function findVisitItem(array $d, int $visitId): ?array
    {
        ['emp' => $emp] = $this->me();
        $team = $this->teamOf($d, $emp['team_id']);
        if (!$team) {
            return null;
        }
        foreach ($this->teamCars($d, $team['id']) as $car) {
            foreach ([0, 1, 2] as $i) {
                $dt = $i === 0 ? $d['today'] : date('Y-m-d', strtotime($d['today'] . ' -' . $i . ' days'));
                $v = $this->visitForDate($car, $dt, $d);
                if ($v && (int) $v['id'] === $visitId) {
                    return ['visit' => $v, 'car' => $car];
                }
            }
        }
        return null;
    }

    public function startVisit(Request $request)
    {
        $v = Validator::make($request->all(), ['visit_id' => 'required|integer', 'photo_id' => 'nullable']);
        if ($v->fails()) {
            return $this->invalid($v);
        }
        ['d' => $d] = $this->me();
        $found = $this->findVisitItem($d, (int) $request->input('visit_id'));
        if (!$found) {
            return $this->fail('Visit not found.', 404);
        }
        $visit = $found['visit'];
        if ($visit['date'] !== $d['today']) {
            return $this->fail('You can start cars on the day only.', 422);
        }
        if ($visit['status'] !== 'scheduled') {
            return $this->fail('This car is not waiting to be started.', 422);
        }
        $visit['status'] = 'in_progress';
        $visit['started_at'] = now()->toDateTimeString();
        return $this->ok(['item' => $this->itemShape($visit, $found['car'], $d, $d['employees'])]);
    }

    public function finishVisit(Request $request)
    {
        $v = Validator::make($request->all(), [
            'visit_id' => 'required|integer',
            'photo_id' => 'nullable',
            'interior' => 'nullable|in:done,skipped',
            'interior_note' => 'nullable|string|max:200',
            'note' => 'nullable|string|max:300',
        ]);
        if ($v->fails()) {
            return $this->invalid($v);
        }
        ['d' => $d] = $this->me();
        $found = $this->findVisitItem($d, (int) $request->input('visit_id'));
        if (!$found) {
            return $this->fail('Visit not found.', 404);
        }
        $visit = $found['visit'];
        if (!in_array($visit['status'], ['in_progress', 'scheduled'], true)) {
            return $this->fail('This car is not being cleaned.', 422);
        }
        if ($visit['interior_due'] && !$request->input('interior')) {
            return $this->fail('Choose whether the interior was cleaned.', 422, 'interior');
        }
        $visit['status'] = 'done';
        $visit['started_at'] = $visit['started_at'] ?: now()->subMinutes(40)->toDateTimeString();
        $visit['finished_at'] = now()->toDateTimeString();
        if ($visit['interior_due']) {
            $visit['interior_done'] = $request->input('interior') === 'done';
            $visit['interior_note'] = $request->input('interior') === 'skipped' ? $request->input('interior_note') : null;
        }
        $visit['note'] = $request->input('note');
        return $this->ok(['item' => $this->itemShape($visit, $found['car'], $d, $d['employees'])]);
    }

    public function markAbsent(Request $request)
    {
        $v = Validator::make($request->all(), ['visit_id' => 'required|integer', 'photo_id' => 'nullable']);
        if ($v->fails()) {
            return $this->invalid($v);
        }
        ['d' => $d] = $this->me();
        $found = $this->findVisitItem($d, (int) $request->input('visit_id'));
        if (!$found) {
            return $this->fail('Visit not found.', 404);
        }
        $visit = $found['visit'];
        if (!in_array($visit['status'], ['scheduled', 'in_progress'], true)) {
            return $this->fail('This car cannot be marked absent.', 422);
        }
        $visit['status'] = 'absent';
        $visit['arrived_at'] = now()->toDateTimeString();
        return $this->ok(['item' => $this->itemShape($visit, $found['car'], $d, $d['employees'])]);
    }

    public function pressure(Request $request)
    {
        $v = Validator::make($request->all(), [
            'visit_id' => 'required|integer',
            'note' => 'nullable|string|max:300',
            'photo_id' => 'nullable',
        ]);
        if ($v->fails()) {
            return $this->invalid($v);
        }
        return $this->ok(['message' => 'Recommendation sent to the customer.']);
    }
}
