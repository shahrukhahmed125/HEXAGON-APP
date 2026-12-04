<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Car;
use App\Models\Complaint;
use App\Models\Employee;
use App\Models\Payslip;
use App\Models\Site;
use App\Models\Team;
use App\Models\User;
use App\Models\Visit;
use App\Services\HxDemo;
use App\Services\Payroll;
use App\Services\Visits;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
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
        $real = $this->realEmp($user);
        if ($real) {
            $emp = $real;
        }
        return ['user' => $user, 'd' => $d, 'emp' => $emp];
    }

    private function fileUrl($id): ?string
    {
        return $id ? route('file.show', (int) $id) : null;
    }

    /** Real employee profile shaped like a demo employee row, or null when the user has no staff record. */
    private function realEmp(User $user): ?array
    {
        $e = Employee::where('user_id', $user->id)->first();
        if (!$e) {
            return null;
        }
        $team = $e->team_id ? Team::find($e->team_id) : null;
        $site = $e->site_id ? Site::find($e->site_id) : null;
        return [
            'id' => $user->id,
            'user_id' => $user->id,
            'employee_id' => $e->id,
            'name' => $user->name,
            'code' => $e->code,
            'kind' => $e->kind,
            'team_id' => $e->team_id,
            'team' => $team?->name,
            'site_id' => $e->site_id,
            'site' => $site?->name,
            'phone' => $user->phone,
            'phone_local' => $this->phoneLocal($user->phone),
            'email' => $user->email,
            'status' => $user->status,
            'has_password' => true,
            'police_status' => $e->police_status,
            'police_ref' => $e->police_ref,
            'police_date' => $e->police_date?->toDateString(),
            'police_doc_url' => $this->fileUrl($e->police_doc),
            'photo' => $e->photo,
            'photo_url' => $this->fileUrl($e->photo),
            'in_at' => null,
            'out_at' => null,
            'on_leave' => false,
            'job_title' => $e->job_title,
            'salary' => (float) $e->salary,
            'cnic' => $e->cnic,
            'dob' => $e->dob?->toDateString(),
            'address' => $e->address,
            'emergency_name' => $e->emergency_name,
            'emergency_phone' => $e->emergency_phone,
            'emergency_phone_local' => $this->phoneLocal((string) $e->emergency_phone),
            'join_date' => $e->join_date?->toDateString(),
            'rating' => null,
            'rating_avg' => null,
            'rating_count' => 0,
            'real' => true,
        ];
    }

    private function isRealEmp(array $emp): bool
    {
        return !empty($emp['real']);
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
    /** Real attendance rows for the employee's user account, keyed by date. Memoized per request. */
    private array $realAttCache = [];
    private array $siteNames = [];

    /**
     * Returns the real attendance row for a date, false when the employee has a
     * real account but no row that day, or null when there is no real account
     * (caller falls back to demo data).
     */
    private function realAttRow(array $emp, string $date)
    {
        $key = $emp['phone_local'] ?? (string) ($emp['id'] ?? '?');
        $reqKey = spl_object_id(request());
        if (!isset($this->realAttCache[$reqKey][$key])) {
            $user = User::where('phone', $emp['phone_local'] ?? '')->first();
            $this->realAttCache[$reqKey][$key] = $user
                ? ['user_id' => $user->id, 'rows' => DB::table('attendance')->where('employee_id', $user->id)->get()->keyBy(fn ($r) => (string) $r->date)]
                : ['user_id' => null, 'rows' => collect()];
        }
        $real = $this->realAttCache[$reqKey][$key];
        if (!$real['user_id']) {
            return null;
        }
        $row = $real['rows'][$date] ?? null;
        return $row ?: false;
    }

    private function siteName(?int $siteId): ?string
    {
        $reqKey = spl_object_id(request());
        if (!isset($this->siteNames[$reqKey])) {
            $this->siteNames[$reqKey] = Site::pluck('name', 'id')->all();
        }
        return $siteId ? ($this->siteNames[$reqKey][$siteId] ?? null) : null;
    }

    private function attendanceFor(array $emp, string $date, array $d): ?array
    {
        if (!$this->serviceDay($date, $d)) {
            return null;
        }
        $real = $this->realAttRow($emp, $date);
        if ($real === false) {
            return null;
        }
        if ($real) {
            $inAt = $real->in_at ? date('Y-m-d H:i:s', strtotime($real->in_at)) : null;
            $outAt = $real->out_at ? date('Y-m-d H:i:s', strtotime($real->out_at)) : null;
            $in = $inAt ? substr($inAt, 11, 5) : null;
            $minutes = ($inAt && $outAt) ? max(0, (int) round((strtotime($outAt) - strtotime($inAt)) / 60)) : 0;
            return [
                'date' => $date,
                'site' => $this->siteName($real->site_id ? (int) $real->site_id : null) ?: ($emp['site'] ?: ($emp['team'] ?? '')),
                'in_at' => $inAt,
                'out_at' => $outAt,
                'minutes' => $minutes,
                'late' => $in && $in > '08:10',
                'real' => true,
            ];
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
        // Real clock rows drive today's shift status.
        if ($date === $d['today'] && !empty($att['real'])) {
            return [
                'status' => $att['out_at'] ? 'done' : ($att['in_at'] ? 'in' : 'out'),
                'in_at' => $att['in_at'],
                'out_at' => $att['out_at'],
            ];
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

        if ($this->isRealEmp($emp)) {
            if ($emp['kind'] === 'supervisor') {
                return $this->supervisorHomeReal($user, $emp, $d, $date, $isToday, $serviceDay, $onLeave, $clock, $request);
            }
            return $this->workerHomeReal($user, $emp, $d, $date, $isToday, $serviceDay, $onLeave, $clock);
        }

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

    /* ============================== REAL HOME ============================== */

    private function workerHomeReal(User $user, array $emp, array $d, string $date, bool $isToday, bool $serviceDay, bool $onLeave, array $clock): \Illuminate\Http\JsonResponse
    {
        $site = $emp['site_id'] ? Site::find($emp['site_id']) : null;
        $mates = Employee::where('team_id', $emp['team_id'])->where('kind', 'worker')
            ->where('user_id', '!=', $user->id)->with('user')->get()
            ->map(fn ($e) => $e->user?->name)->filter()->values()->all();
        $items = ($serviceDay && $emp['team_id']) ? app(Visits::class)->forTeamDay((int) $emp['team_id'], $date) : [];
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
            'site' => $site ? ['id' => $site->id, 'name' => $site->name, 'radius' => (int) $site->radius, 'lat' => (float) $site->lat, 'lng' => (float) $site->lng] : null,
            'team' => $emp['team'],
            'team_id' => $emp['team_id'],
            'areas' => $site ? [$site->name] : [],
            'mates' => $mates,
            'counts' => $counts,
            'items' => $items,
            'active_visit' => $activeVisit,
            'unread' => $this->unreadCount($user->id),
        ]);
    }

    /** Minimal emp-shaped array so clock/leaves helpers work for a team member. */
    private function liteEmp(Employee $e): array
    {
        $u = $e->user;
        return [
            'id' => $u?->id ?? $e->user_id,
            'phone_local' => $this->phoneLocal((string) ($u?->phone ?? '')),
            'site' => $e->site?->name,
            'team' => $e->team?->name,
            'in_at' => null,
            'out_at' => null,
            'real' => true,
        ];
    }

    /** Approved leave dates (Y-m-d) for a user id. */
    private function approvedLeaveDates(int $userId): array
    {
        return DB::table('leaves')->where('employee_id', $userId)->where('status', 'approved')
            ->pluck('date')->map(fn ($d) => (string) $d)->all();
    }

    private function supervisedTeamIds(int $userId): array
    {
        return Team::where('active', true)->where(function ($q) use ($userId) {
            $q->where('supervisor_id', $userId)
                ->orWhere(fn ($q2) => $q2->whereNull('supervisor_id')->whereHas('site', fn ($s) => $s->where('supervisor_id', $userId)));
        })->pluck('id')->all();
    }

    private function supervisorHomeReal(User $user, array $emp, array $d, string $date, bool $isToday, bool $serviceDay, bool $onLeave, array $clock, Request $request): \Illuminate\Http\JsonResponse
    {
        $visitsSvc = app(Visits::class);
        $hx = $this->hx();
        $settings = $hx->settings();
        $quota = (int) ($settings['interior_quota'] ?? 4);
        $maxCars = (int) ($settings['team_max_cars'] ?? 10);
        $since30 = now()->subDays(30)->toDateString();
        $since60 = now()->subDays(60)->toDateTimeString();

        $teams = Team::with('site')->where('active', true)->where(function ($q) use ($user) {
            $q->where('supervisor_id', $user->id)
                ->orWhere(fn ($q2) => $q2->whereNull('supervisor_id')->whereHas('site', fn ($s) => $s->where('supervisor_id', $user->id)));
        })->orderBy('name')->get();

        $selectedId = (int) $request->query('team_id', 0) ?: (int) ($teams->first()->id ?? 0);

        $teamsOut = [];
        $totals = ['total' => 0, 'done' => 0, 'absent' => 0, 'left' => 0, 'interior' => 0];
        $itemsByTeam = [];
        $selected = null;
        foreach ($teams as $t) {
            $items = $visitsSvc->forTeamDay($t->id, $date);
            $itemsByTeam[$t->id] = $items;
            $counts = $this->counts($items);
            foreach (['total', 'done', 'absent', 'left', 'interior'] as $k) {
                $totals[$k] += $counts[$k];
            }
            $memberNames = Employee::where('team_id', $t->id)->where('kind', 'worker')->with('user')->get()
                ->map(fn ($e) => $e->user?->name)->filter()->values()->all();
            $openComplaints = Complaint::where('team_id', $t->id)->where('status', 'open')->count();
            $agg = Visit::where('team_id', $t->id)->whereNotNull('rating')->where('date', '>=', $since30)
                ->selectRaw('AVG(rating) AS a, COUNT(*) AS c')->first();
            $teamsOut[] = [
                'id' => $t->id,
                'name' => $t->name,
                'site' => $t->site?->name ?? 'No area',
                'cars' => Car::where('team_id', $t->id)->where('active', true)->count(),
                'open_complaints' => $openComplaints,
                'day' => $counts,
                'rating' => $agg->a !== null ? round((float) $agg->a, 1) : null,
                'ratings' => (int) ($agg->c ?? 0),
                'members' => $memberNames,
            ];
            if ($t->id === $selectedId) {
                $selected = $t;
            }
        }
        if (!$selected && $teams->isNotEmpty()) {
            $selected = $teams->first();
            $selectedId = $selected->id;
        }

        $teamItems = $selected ? ($itemsByTeam[$selected->id] ?? []) : [];

        // Members of the selected team with live status.
        $members = [];
        if ($selected) {
            foreach (Employee::where('team_id', $selected->id)->where('kind', 'worker')->with(['user', 'site', 'team'])->get() as $me) {
                $u = $me->user;
                if (!$u) {
                    continue;
                }
                $busy = null;
                foreach ($teamItems as $it) {
                    if ($it['visit']['status'] === 'in_progress' && (int) ($it['visit']['employee_id'] ?? 0) === (int) $u->id) {
                        $busy = $it['car']['plate'];
                    }
                }
                $mClock = $this->clockFor($this->liteEmp($me), $date, $d);
                $members[] = [
                    'id' => $u->id,
                    'name' => $u->name,
                    'phone' => $this->phoneLocal($u->phone),
                    'photo' => $this->fileUrl($me->photo),
                    'verified' => $me->police_status === 'verified',
                    'on_leave' => in_array($date, $this->approvedLeaveDates((int) $u->id), true),
                    'in_at' => $mClock['in_at'],
                    'out_at' => $mClock['out_at'],
                    'busy' => $busy,
                ];
            }
        }

        // All cars of the selected team.
        $carsOut = [];
        if ($selected) {
            foreach (Car::with(['customer.user', 'perfume'])->where('team_id', $selected->id)->where('active', true)->orderBy('slot')->get() as $car) {
                $carsOut[] = [
                    'plate' => $car->plate,
                    'name' => trim($car->make . ' ' . $car->model),
                    'customer' => $car->customer?->user?->name ?? '',
                    'details' => trim(implode(' ', array_filter([$car->color, $car->year, $car->body_type]))),
                    'parking' => $car->parking,
                    'slot_label' => $car->slot ? $hx->slotLabel($car->slot) : null,
                    'interior_used' => Visit::where('car_id', $car->id)->where('interior_done', true)
                        ->where('date', 'like', now()->format('Y-m') . '%')->count(),
                    'interior_quota' => $quota,
                    'interior_next' => DB::table('interior_requests')->where('car_id', $car->id)
                        ->where('date', '>=', $date)->orderBy('date')->value('date'),
                ];
            }
        }

        // Reviews (last 30 days) and complaints (last 60 days) for the selected team.
        $reviews = [];
        $complaints = [];
        if ($selected) {
            $reviews = Visit::with(['car', 'employee'])->where('team_id', $selected->id)
                ->whereNotNull('rating')->where('date', '>=', $since30)
                ->orderByDesc('date')->orderByDesc('id')->limit(40)->get()
                ->map(fn (Visit $v) => [
                    'rating' => $v->rating,
                    'date' => $v->date->toDateString(),
                    'plate' => $v->car?->plate,
                    'by' => $v->employee?->name,
                    'note' => $v->rating_note,
                ])->all();
            usort($reviews, fn ($a, $b) => strcmp($b['date'], $a['date']));

            $complaints = Complaint::with(['car.customer.user', 'visit', 'employee'])
                ->where('team_id', $selected->id)
                ->where(fn ($q) => $q->where('status', 'open')->orWhere('created_at', '>=', $since60))
                ->orderByRaw("CASE WHEN status = 'open' THEN 0 ELSE 1 END")
                ->orderByDesc('id')->limit(40)->get()
                ->map(fn (Complaint $k) => [
                    'id' => $k->id,
                    'status' => $k->status,
                    'created_at' => $k->created_at?->format('Y-m-d H:i:s'),
                    'resolved_at' => $k->resolved_at?->format('Y-m-d H:i:s'),
                    'plate' => $k->car?->plate,
                    'customer' => $k->customer?->name ?? '',
                    'clean_date' => $k->visit?->date?->toDateString(),
                    'text' => $k->text,
                    'employee' => $k->employee?->name,
                    'resolved_by' => $k->resolved_role,
                    'resolution_note' => $k->resolution_note,
                ])->all();
        }

        $areas = $teams->map(fn ($t) => $t->site?->name)->filter()->unique()->values()
            ->merge(Site::where('supervisor_id', $user->id)->where('active', true)->pluck('name'))
            ->unique()->values()->all();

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
            'unread' => $this->unreadCount($user->id),
            'sup' => [
                'teams' => $teamsOut,
                'team_id' => $selectedId,
                'max_cars' => $maxCars,
                'members' => $members,
                'cars' => $carsOut,
                'reviews' => $reviews,
                'complaints' => $complaints,
                'items' => $teamItems,
            ],
        ]);
    }

    /* ============================== SUPERVISOR ============================== */

    private function supervisorTeams(array $emp, array $d): array
    {
        if ($this->isRealEmp($emp)) {
            return Team::with('site')->where('active', true)->where(function ($q) use ($emp) {
                $q->where('supervisor_id', $emp['id'])
                    ->orWhere(fn ($q2) => $q2->whereNull('supervisor_id')->whereHas('site', fn ($s) => $s->where('supervisor_id', $emp['id'])));
            })->orderBy('name')->get()->all();
        }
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
        ['user' => $user, 'd' => $d, 'emp' => $emp] = $this->me();
        $site = $this->siteOf($d, $emp['site_id']);
        $isIn = $request->input('type') === 'in';
        $dist = null;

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

        // Persist the punch to the real attendance table.
        $realEmp = Employee::where('user_id', $user->id)->first();
        $lat = (float) $request->input('lat');
        $lng = (float) $request->input('lng');
        $siteId = $realEmp->site_id ?? ($emp['site_id'] ?? null);
        $row = DB::table('attendance')->where('employee_id', $user->id)->where('date', now()->toDateString())->first();
        $stamp = [
            'site_id' => $siteId,
            $isIn ? 'in_at' : 'out_at' => now()->toDateTimeString(),
            ($isIn ? 'in' : 'out') . '_lat' => $lat,
            ($isIn ? 'in' : 'out') . '_lng' => $lng,
            ($isIn ? 'in' : 'out') . '_acc' => $acc,
            ($isIn ? 'in' : 'out') . '_dist' => $dist,
            'updated_at' => now(),
        ];
        if ($row) {
            DB::table('attendance')->where('id', $row->id)->update($stamp);
        } else {
            DB::table('attendance')->insert($stamp + [
                'employee_id' => $user->id,
                'date' => now()->toDateString(),
                'created_at' => now(),
            ]);
        }
        $this->realAttCache = [];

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
        if ($this->isRealEmp($emp)) {
            $items = DB::table('leaves')->where('employee_id', $emp['id'])->orderByDesc('date')->limit(30)->get()
                ->map(fn ($r) => [
                    'id' => $r->id,
                    'employee_id' => $r->employee_id,
                    'date' => (string) $r->date,
                    'reason' => $r->reason,
                    'status' => $r->status,
                    'admin_note' => $r->admin_note,
                    'created_at' => (string) $r->created_at,
                ])->all();
            return ['notice_days' => $notice, 'earliest' => $earliest, 'items' => $items];
        }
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
        if ($this->isRealEmp($emp)) {
            DB::table('leaves')->insert([
                'employee_id' => $emp['id'],
                'date' => $v->validated()['date'],
                'reason' => $request->input('reason'),
                'status' => 'pending',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            \App\Services\Notifier::role('admin', 'leave',
                $emp['name'] . ' requested a day off',
                \Carbon\Carbon::parse($v->validated()['date'])->format('j M Y') . ($request->input('reason') ? ': ' . $request->input('reason') : ''),
                'requests');
        }
        return $this->ok(['message' => 'Request sent. HEXAGON will confirm shortly.']);
    }

    public function cancelLeave(Request $request, $id)
    {
        ['d' => $d, 'emp' => $emp] = $this->me();
        if ($this->isRealEmp($emp)) {
            DB::table('leaves')->where('id', (int) $id)->where('employee_id', $emp['id'])
                ->where('status', 'pending')->delete();
        }
        return $this->ok(['message' => 'Request withdrawn.']);
    }

    /* ============================== PROFILE ============================== */


    public function profile(Request $request)
    {
        ['user' => $user, 'd' => $d, 'emp' => $emp] = $this->me();
        $hx = $this->hx();
        $biz = $hx->business();
        $team = $this->teamOf($d, $emp['team_id']);
        $site = $this->siteOf($d, $emp['site_id']);
        $month = substr($d['today'], 0, 7);
        $payroll = app(Payroll::class);
        $empModel = Employee::where('user_id', $user->id)->first();
        $line = $empModel ? $payroll->line($empModel, $month) : null;
        $breakdown = $line ? $line['breakdown'] : ['lines' => [], 'earn' => 0, 'deductions' => 0, 'advances' => 0, 'computed' => 0, 'override' => null, 'counts' => ['complaints' => 0, 'offs' => 0, 'lates' => 0, 'cars' => 0, 'reviews' => 0]];
        $net = $line ? $line['net'] : 0;

        $monthAdvances = $empModel ? $payroll->advancesForMonth($empModel->id, $month) : collect();
        $advancesTotal = (float) $monthAdvances->sum('amount');

        $payslips = $empModel ? Payslip::where('employee_id', $empModel->id)->orderByDesc('month')->limit(6)->get()
            ->map(function ($ps) use ($payroll, $empModel) {
                $l = $payroll->line($empModel, $ps->month);
                return [
                    'month' => $ps->month,
                    'salary' => $l['breakdown']['earn'],
                    'bonus' => 0,
                    'advances' => $l['breakdown']['advances'],
                    'net' => $l['net'],
                ];
            })->values() : collect();

        $supervised = [];
        if ($emp['kind'] === 'supervisor') {
            foreach ($this->supervisorTeams($emp, $d) as $t) {
                if ($this->isRealEmp($emp)) {
                    $supervised[] = $t->site?->name ?? 'No area';
                } else {
                    $supervised[] = $this->siteOf($d, $t['site_id'])['name'] ?? $t['site'];
                }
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
            'team' => $emp['kind'] === 'supervisor' ? implode(', ', array_unique($supervised)) : ($this->isRealEmp($emp) ? $emp['team'] : ($team['name'] ?? null)),
            'site' => $emp['kind'] === 'supervisor' ? implode(', ', array_unique($supervised)) : ($this->isRealEmp($emp) ? $emp['site'] : ($site['name'] ?? $emp['site'])),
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
            'advances_total' => $advancesTotal,
            'advances' => $monthAdvances->map(fn ($a) => ['amount' => (float) $a->amount, 'date' => $a->paid_on->toDateString(), 'note' => $a->note])->values(),
            'pay' => [
                'month' => $month,
                'status' => $line['status'] ?? 'open',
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

    /** Find a real visit the employee may act on (workers: own team; supervisors: their teams). */
    private function findRealVisit(User $user, array $emp, int $visitId): ?Visit
    {
        $v = Visit::with(['car.team', 'car.customer.user', 'car.site', 'employee'])->find($visitId);
        if (!$v) {
            return null;
        }
        $teamId = $v->team_id ?? $v->car?->team_id;
        if ($emp['kind'] === 'worker') {
            return (int) $teamId === (int) $emp['team_id'] ? $v : null;
        }
        if ($emp['kind'] === 'supervisor' && $this->isRealEmp($emp)) {
            return in_array((int) $teamId, array_map('intval', $this->supervisedTeamIds($user->id)), true) ? $v : null;
        }
        return null;
    }

    private function realItem(Visit $v): array
    {
        return app(Visits::class)->employeeItem(
            $v->fresh(['car.team', 'car.customer.user', 'car.site', 'employee'])
        );
    }

    /** Tell the customer their car's visit changed state. */
    private function notifyCustomerVisit(Visit $visit, string $state): void
    {
        $visit->loadMissing('car.customer.user');
        $customerUser = $visit->car?->customer?->user;
        if (!$customerUser) {
            return;
        }
        $plate = $visit->car->plate;
        if ($state === 'done') {
            \App\Services\Notifier::to($customerUser->id, 'visit', $plate . ' is clean',
                'Your car was washed today. Open the app to see the before and after photos and rate the clean.', 'today');
        } elseif ($state === 'absent') {
            \App\Services\Notifier::to($customerUser->id, 'visit', $plate . ' was not found',
                'Your team could not find the car at the parking spot today. Message us if it was parked elsewhere.', 'today');
        }
    }

    private function unreadCount(int $userId): int
    {
        return (int) DB::table('notifications')->where('user_id', $userId)->whereNull('read_at')->count();
    }

    public function startVisit(Request $request)
    {
        $v = Validator::make($request->all(), ['visit_id' => 'required|integer', 'photo_id' => 'nullable']);
        if ($v->fails()) {
            return $this->invalid($v);
        }
        ['user' => $user, 'd' => $d, 'emp' => $emp] = $this->me();
        if ($this->isRealEmp($emp)) {
            $visit = $this->findRealVisit($user, $emp, (int) $request->input('visit_id'));
            if (!$visit) {
                return $this->fail('Visit not found.', 404);
            }
            if ($visit->date->toDateString() !== now()->toDateString()) {
                return $this->fail('You can start cars on the day only.', 422);
            }
            if ($visit->status !== 'scheduled') {
                return $this->fail('This car is not waiting to be started.', 422);
            }
            $visit->update([
                'status' => 'in_progress',
                'started_at' => now(),
                'employee_id' => $user->id,
                'before_photo' => $request->input('photo_id') ?: $visit->before_photo,
            ]);
            return $this->ok(['item' => $this->realItem($visit)]);
        }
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
        ['user' => $user, 'd' => $d, 'emp' => $emp] = $this->me();
        if ($this->isRealEmp($emp)) {
            $visit = $this->findRealVisit($user, $emp, (int) $request->input('visit_id'));
            if (!$visit) {
                return $this->fail('Visit not found.', 404);
            }
            if (!in_array($visit->status, ['in_progress', 'scheduled'], true)) {
                return $this->fail('This car is not being cleaned.', 422);
            }
            if ($visit->interior_due && !$request->input('interior')) {
                return $this->fail('Choose whether the interior was cleaned.', 422, 'interior');
            }
            $visit->update([
                'status' => 'done',
                'started_at' => $visit->started_at ?: now()->subMinutes(40),
                'finished_at' => now(),
                'employee_id' => $visit->employee_id ?: $user->id,
                'interior_done' => $visit->interior_due ? ($request->input('interior') === 'done' ? true : false) : $visit->interior_done,
                'interior_note' => $visit->interior_due && $request->input('interior') === 'skipped' ? $request->input('interior_note') : $visit->interior_note,
                'note' => $request->input('note'),
                'after_photo' => $request->input('photo_id') ?: $visit->after_photo,
            ]);
            $this->notifyCustomerVisit($visit, 'done');
            return $this->ok(['item' => $this->realItem($visit)]);
        }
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
        ['user' => $user, 'd' => $d, 'emp' => $emp] = $this->me();
        if ($this->isRealEmp($emp)) {
            $visit = $this->findRealVisit($user, $emp, (int) $request->input('visit_id'));
            if (!$visit) {
                return $this->fail('Visit not found.', 404);
            }
            if (!in_array($visit->status, ['scheduled', 'in_progress'], true)) {
                return $this->fail('This car cannot be marked absent.', 422);
            }
            $visit->update([
                'status' => 'absent',
                'arrived_at' => now(),
                'employee_id' => $visit->employee_id ?: $user->id,
                'absent_photo' => $request->input('photo_id') ?: $visit->absent_photo,
            ]);
            $this->notifyCustomerVisit($visit, 'absent');
            return $this->ok(['item' => $this->realItem($visit)]);
        }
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
        ['user' => $user, 'd' => $d, 'emp' => $emp] = $this->me();
        if ($this->isRealEmp($emp)) {
            $visit = $this->findRealVisit($user, $emp, (int) $request->input('visit_id'));
            if (!$visit) {
                return $this->fail('Visit not found.', 404);
            }
            DB::table('pressure_recs')->insert([
                'car_id' => $visit->car_id,
                'visit_id' => $visit->id,
                'employee_id' => $user->id,
                'note' => $request->input('note'),
                'photo' => $request->input('photo_id'),
                'status' => 'open',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            return $this->ok(['message' => 'Recommendation sent to the customer.']);
        }
        return $this->ok(['message' => 'Recommendation sent to the customer.']);
    }
}
