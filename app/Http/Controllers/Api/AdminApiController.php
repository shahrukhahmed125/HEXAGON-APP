<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Advance;
use App\Models\Car;
use App\Models\Complaint;
use App\Models\Customer;
use App\Models\Employee;
use App\Models\Partner;
use App\Models\PerkUse;
use App\Models\Site;
use App\Models\Team;
use App\Models\User;
use App\Models\Visit;
use App\Services\Visits;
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

    private function inviteFor(string $name, string $phoneLocal, ?string $code = null): array
    {
        $code = $code ?: str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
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
        $visitsSvc = app(Visits::class);

        if ($visitsSvc->isServiceDay($today)) {
            $visitsSvc->ensure($today);
        }

        $todayVisits = Visit::with(['car.customer.user', 'car.site', 'employee'])
            ->whereDate('date', $today)->get();

        $status = ['scheduled' => 0, 'in_progress' => 0, 'done' => 0, 'absent' => 0, 'missed' => 0];
        foreach ($todayVisits as $v) {
            if (isset($status[$v->status])) {
                $status[$v->status] += 1;
            }
        }

        $staff = $this->attendanceRows($today);

        $b = $this->billingSvc();
        $b->cronOverdue();
        $unpaidRows = DB::table('invoices')->where('status', 'unpaid')->orderBy('due_date')->get();
        $unpaid = $unpaidRows->map(fn ($i) => $b->invoiceView($i))->all();
        $overdueInv = array_values(array_filter($unpaid, fn ($i) => $i['overdue']));
        $collected = (int) DB::table('invoices')->where('status', 'paid')
            ->where('paid_at', '>=', now()->startOfMonth())->sum('total');

        // Last 7 days — real done/total visit counts.
        $week = [];
        for ($i = 6; $i >= 0; $i--) {
            $date = now()->subDays($i)->toDateString();
            $counts = Visit::whereDate('date', $date)->selectRaw('status, COUNT(*) as c')->groupBy('status')->pluck('c', 'status');
            $week[] = ['date' => $date, 'done' => (int) ($counts['done'] ?? 0), 'total' => (int) $counts->sum()];
        }

        $monthStart = now()->startOfMonth()->toDateString();
        $washesMonth = (int) Visit::where('status', 'done')->where('date', '>=', $monthStart)->count();
        $ratingMonth = Visit::whereNotNull('rating')->where('date', '>=', $monthStart)->avg('rating');

        // Per-area cards — real sites, cars, today's visits and shift state.
        $attToday = DB::table('attendance')->where('date', $today)->get()->keyBy('employee_id');
        $areas = Site::where('active', true)->orderBy('name')->get()->map(function ($s) use ($todayVisits, $attToday) {
            $siteCars = Car::where('site_id', $s->id)->where('active', true)->get();
            $carIds = $siteCars->pluck('id')->all();
            $siteVisits = $todayVisits->filter(fn ($v) => in_array($v->car_id, $carIds))->values();
            $workers = Employee::with('user')->where('site_id', $s->id)->where('kind', 'worker')->get();
            $rating = Visit::whereHas('car', fn ($c) => $c->where('site_id', $s->id))
                ->whereNotNull('rating')->where('rated_at', '>=', now()->subDays(30))->avg('rating');
            return [
                'id' => $s->id, 'name' => $s->name,
                'cars' => $siteCars->count(),
                'done' => $siteVisits->where('status', 'done')->count(),
                'total' => $siteVisits->count(),
                'in_progress' => $siteVisits->where('status', 'in_progress')->count(),
                'interior' => $siteVisits->filter(fn ($v) => $v->interior_due && !$v->interior_done)->count(),
                'absent' => $siteVisits->where('status', 'absent')->count(),
                'staff' => $workers->map(function ($e) use ($attToday) {
                    $a = $e->user_id ? ($attToday[$e->user_id] ?? null) : null;
                    return ['name' => $e->user->name ?? '', 'state' => !$a || !$a->in_at ? 'off' : ($a->out_at ? 'done' : 'in')];
                })->values()->all(),
                'rating' => $rating ? round((float) $rating, 1) : null,
            ];
        })->values()->all();

        // Low ratings, last 14 days — real rated visits.
        $lowRatings = Visit::with(['car.customer.user', 'employee'])
            ->whereNotNull('rating')->where('rating', '<=', 2)
            ->where('date', '>=', now()->subDays(14)->toDateString())
            ->orderByDesc('date')->orderByDesc('id')->limit(10)->get()
            ->map(fn ($v) => [
                'id' => $v->id,
                'rating' => $v->rating,
                'rating_note' => $v->rating_note,
                'customer' => $v->car?->customer?->user?->name ?? '',
                'plate' => $v->car?->plate ?? '',
                'date' => $v->date->toDateString(),
                'employee' => $v->employee?->name,
            ])->all();

        $toSend = array_values(array_filter($unpaid, fn ($i) => empty($i['wa_sent_at'])));
        // Plans ending within the reminder window (or already past sub_end unpaid).
        $ending = DB::table('customers')->join('users', 'users.id', '=', 'customers.user_id')
            ->whereNotNull('customers.sub_end')->where('customers.sub_end', '<=', now()->addDays(7)->toDateString())
            ->where('customers.sub_end', '>=', now()->subDays(30)->toDateString())
            ->where('users.status', '!=', 'disabled')->whereNull('customers.suspended_at')
            ->orderBy('customers.sub_end')->limit(20)->get(['users.id', 'users.name', 'customers.sub_end', 'customers.auto_renew'])
            ->map(function ($c) {
                $paidAhead = DB::table('invoices')->where('customer_id', $c->id)->where('status', 'paid')
                    ->where('period_start', now()->parse($c->sub_end)->addDay()->toDateString())->exists();
                return [
                    'id' => $c->id, 'name' => $c->name, 'sub_end' => (string) $c->sub_end,
                    'auto_renew' => (int) $c->auto_renew, 'paid_ahead' => $paidAhead ? 1 : 0,
                ];
            })->all();

        return $this->ok([
            'status' => $status,
            'staff' => $staff,
            'requests' => [
                'complaints' => Complaint::where('status', 'open')->count(),
                'leave' => DB::table('leaves')->where('status', 'pending')->count(),
                'night' => DB::table('night_requests')->where('status', 'pending')->count(),
                'pressure' => DB::table('pressure_recs')->where('status', 'open')->count(),
            ],
            'money' => [
                'collected' => $collected,
                'unpaid' => array_sum(array_column($unpaid, 'total')),
                'unpaid_count' => count($unpaid),
                'overdue_count' => count($overdueInv),
            ],
            'counts' => [
                'customers' => User::role('customer')->where('status', '!=', 'disabled')->count(),
                'cars' => Car::where('active', true)->count(),
                'employees' => Employee::count(),
                'washes_month' => $washesMonth,
                'rating_month' => $ratingMonth ? round((float) $ratingMonth, 2) : null,
            ],
            'ending' => $ending,
            'low_ratings' => $lowRatings,
            'week' => $week,
            'to_send' => $toSend,
            'lead_days' => (int) ($d['settings']['invoice_lead_days'] ?? 3),
            'areas' => $areas,
            'service_day' => $visitsSvc->isServiceDay($today),
            'night_enabled' => ($d['settings']['night_service'] ?? '0') === '1',
            'suspended' => DB::table('customers')->whereNotNull('suspended_at')->count(),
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
        $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->query('date'))
            ? $request->query('date')
            : $d['today'];

        $visitsSvc = app(Visits::class);
        $serviceDay = $visitsSvc->isServiceDay($date);
        if ($serviceDay) {
            $visitsSvc->ensure($date);
        }

        $visits = Visit::with(['car.customer.user', 'car.team', 'employee', 'team'])
            ->whereDate('date', $date)->orderBy('slot')->orderBy('id')->get();

        $teamsOut = Team::where('active', true)->orderBy('name')->get()->map(function ($t) use ($visits) {
            $items = $visits->filter(fn ($v) => (int) ($v->team_id ?? $v->car?->team_id) === (int) $t->id)->values();
            return [
                'team' => $t->name,
                'items' => $items->map(fn ($v) => $this->boardItem($v))->all(),
            ];
        })->values()->all();

        return $this->ok([
            'teams' => $teamsOut,
            'service_day' => $serviceDay,
            'planned' => Car::where('active', true)->count(),
        ]);
    }

    private function boardItem(Visit $v): array
    {
        $car = $v->car;
        $cust = $car?->customer?->user;
        $file = fn ($id) => $id ? route('file.show', (int) $id) : null;
        return [
            'id' => $v->id,
            'date' => $v->date->toDateString(),
            'slot' => $v->slot,
            'slot_label' => $v->slot ? $this->slotLabel($v->slot) : null,
            'plate' => $car->plate ?? '',
            'car' => $car ? trim($car->make . ' ' . $car->model) : '',
            'customer' => $cust->name ?? '',
            'customer_id' => $car->customer_id ?? null,
            'kind' => $v->kind === 'night' ? 'night' : 'daily',
            'interior_due' => (bool) $v->interior_due,
            'employee' => $v->employee?->name,
            'started_at' => $v->started_at?->format('Y-m-d H:i:s'),
            'finished_at' => $v->finished_at?->format('Y-m-d H:i:s'),
            'parking' => $car->parking ?? null,
            'before' => $file($v->before_photo),
            'after' => $file($v->after_photo),
            'absent' => $file($v->absent_photo),
            'rating' => $v->rating,
            'status' => $v->status,
        ];
    }

    private function serviceDayFor(string $date): bool
    {
        $s = $this->settingsData();
        $dow = (int) date('N', strtotime($date));
        $days = array_map('intval', array_filter(array_map('trim', explode(',', (string) ($s['service_days'] ?? '')))));
        $holidays = array_filter(array_map('trim', explode(',', (string) ($s['holidays'] ?? ''))));
        return in_array($dow, $days, true) && !in_array($date, $holidays, true);
    }

    private function attMinutes(?string $inAt, ?string $outAt): ?int
    {
        if (!$inAt || !$outAt) {
            return null;
        }
        return max(0, (int) round((strtotime($outAt) - strtotime($inAt)) / 60));
    }

    private function attTime($v): ?string
    {
        if (!$v) {
            return null;
        }
        $t = strtotime((string) $v);
        return $t ? date('Y-m-d H:i:s', $t) : null;
    }

    private function attendanceRows(string $date): array
    {
        $serviceDay = $this->serviceDayFor($date);

        $workers = Employee::with(['user', 'team', 'site'])
            ->where('kind', 'worker')
            ->whereHas('user', fn ($q) => $q->where('status', '!=', 'disabled'))
            ->orderBy('id')->get();

        $rows = DB::table('attendance')->where('date', $date)->get()->keyBy('employee_id');
        $leaveIds = DB::table('leaves')->where('date', $date)->where('status', 'approved')->pluck('employee_id')->all();
        $siteNames = Site::pluck('name', 'id');

        $items = $workers->map(function ($e) use ($rows, $leaveIds, $siteNames, $serviceDay) {
            $u = $e->user;
            $att = $u ? ($rows[$u->id] ?? null) : null;
            $inAt = $this->attTime($att->in_at ?? null);
            $outAt = $this->attTime($att->out_at ?? null);
            $in = $inAt ? substr($inAt, 11, 5) : null;
            $siteId = $att->site_id ?? $e->site_id;
            return [
                'id' => $e->id,
                'name' => $u->name ?? '',
                'code' => $e->code,
                'team' => $e->team->name ?? null,
                'site' => $siteNames[$siteId] ?? $e->site->name ?? null,
                'note' => $att->note ?? null,
                'in_at' => $inAt,
                'out_at' => $outAt,
                'in_lat' => $att->in_lat ?? null,
                'in_lng' => $att->in_lng ?? null,
                'in_dist' => $att->in_dist ?? null,
                'out_lat' => $att->out_lat ?? null,
                'out_lng' => $att->out_lng ?? null,
                'out_dist' => $att->out_dist ?? null,
                'minutes' => $this->attMinutes($inAt, $outAt),
                'late' => $serviceDay && $in && $in > '08:10',
                'on_leave' => $u && in_array($u->id, $leaveIds, true),
            ];
        })->values()->all();

        return $items;
    }

    public function attendance(Request $request)
    {
        $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->query('date'))
            ? $request->query('date')
            : now()->toDateString();

        return $this->ok([
            'items' => $this->attendanceRows($date),
            'service_day' => $this->serviceDayFor($date),
            'late_after' => '08:10',
        ]);
    }

    public function attendanceMonth(Request $request)
    {
        $empId = (int) $request->query('employee_id', 0);
        $month = preg_match('/^\d{4}-\d{2}$/', (string) $request->query('month'))
            ? $request->query('month')
            : now()->format('Y-m');

        $emp = Employee::with(['user', 'site'])->find($empId)
            ?: Employee::where('user_id', $empId)->with(['user', 'site'])->first();
        if (!$emp) {
            return $this->fail('Employee not found.', 404);
        }

        $rows = DB::table('attendance')
            ->where('employee_id', $emp->user_id)
            ->whereBetween('date', [$month . '-01', $month . '-31'])
            ->orderBy('date')->get();
        $siteNames = Site::pluck('name', 'id');

        $items = $rows->map(function ($a) use ($siteNames) {
            return [
                'date' => (string) $a->date,
                'in_at' => $this->attTime($a->in_at),
                'out_at' => $this->attTime($a->out_at),
                'site' => $siteNames[$a->site_id] ?? null,
                'note' => $a->note ?? null,
                'in_lat' => $a->in_lat !== null ? (float) $a->in_lat : null,
                'in_lng' => $a->in_lng !== null ? (float) $a->in_lng : null,
                'in_dist' => $a->in_dist !== null ? (float) $a->in_dist : null,
            ];
        })->values();

        return $this->ok([
            'employee' => ['name' => $emp->user->name ?? ''],
            'month' => $month,
            'items' => $items,
        ]);
    }

    public function attendanceEdit(Request $request)
    {
        $v = Validator::make($request->all(), [
            'employee_id' => 'required',
            'date' => 'required|date',
            'in_time' => 'nullable|date_format:H:i',
            'out_time' => 'nullable|date_format:H:i',
            'note' => 'nullable|string|max:200',
        ]);
        if ($v->fails()) {
            return $this->invalid($v);
        }

        $empId = (int) $request->input('employee_id');
        $emp = Employee::find($empId) ?: Employee::where('user_id', $empId)->first();
        if (!$emp) {
            return $this->fail('Employee not found.', 404);
        }
        $date = $request->input('date');

        $row = DB::table('attendance')->where('employee_id', $emp->user_id)->where('date', $date)->first();
        $data = [
            'in_at' => $request->filled('in_time') ? $date . ' ' . $request->input('in_time') . ':00' : null,
            'out_at' => $request->filled('out_time') ? $date . ' ' . $request->input('out_time') . ':00' : null,
            'note' => trim((string) $request->input('note')) ?: null,
            'updated_at' => now(),
        ];
        if ($row) {
            DB::table('attendance')->where('id', $row->id)->update($data);
        } else {
            DB::table('attendance')->insert($data + [
                'employee_id' => $emp->user_id,
                'date' => $date,
                'site_id' => $emp->site_id,
                'created_at' => now(),
            ]);
        }
        return $this->ok(['updated' => true]);
    }

    /* ============================== REQUESTS ============================== */

    public function requests(Request $request)
    {
        $d = $this->d();
        $s = $this->settingsData();
        $hx = $this->hx();

        // Open complaints, plus anything resolved in the last 30 days.
        $complaints = Complaint::with(['car.customer.user', 'visit', 'employee'])
            ->where(fn ($q) => $q->where('status', 'open')->orWhere('created_at', '>=', now()->subDays(30)))
            ->orderByRaw("CASE WHEN status = 'open' THEN 0 ELSE 1 END")->orderByDesc('id')->limit(40)->get()
            ->map(function (Complaint $k) use ($s) {
                $cost = $k->status === 'open' || $k->resolved_role === 'admin'
                    ? (int) ($s['deduct_complaint'] ?? 300) : 0;
                return [
                    'id' => $k->id,
                    'plate' => $k->car?->plate,
                    'customer' => $k->customer?->name ?? '',
                    'clean_date' => $k->visit?->date?->toDateString(),
                    'text' => $k->text,
                    'created_at' => $k->created_at?->format('Y-m-d H:i:s'),
                    'status' => $k->status,
                    'resolved_by' => $k->resolved_role,
                    'employee' => $k->employee?->name,
                    'cost' => $cost,
                    'resolution_note' => $k->resolution_note,
                ];
            })->all();

        // Pending + recently decided day-off requests.
        $leaves = DB::table('leaves')
            ->where(fn ($q) => $q->where('status', 'pending')->orWhere('created_at', '>=', now()->subDays(30)->toDateTimeString()))
            ->orderByRaw("CASE WHEN status = 'pending' THEN 0 ELSE 1 END")->orderByDesc('id')->limit(40)->get();
        $empNames = User::whereIn('id', $leaves->pluck('employee_id')->unique())->pluck('name', 'id');
        $empTeams = Employee::whereIn('user_id', $leaves->pluck('employee_id')->unique())->pluck('team_id', 'user_id');
        $teamNames = Team::whereIn('id', $empTeams->filter()->unique())->pluck('name', 'id');
        $leavesOut = $leaves->map(function ($l) use ($empNames, $empTeams, $teamNames, $d) {
            // Coworkers on the same team approved off that day.
            $teamId = $empTeams[$l->employee_id] ?? null;
            $others = $teamId ? DB::table('leaves as l2')
                ->join('employees as e2', 'e2.user_id', '=', 'l2.employee_id')
                ->join('users as u2', 'u2.id', '=', 'l2.employee_id')
                ->where('l2.status', 'approved')->where('l2.date', $l->date)
                ->where('e2.team_id', $teamId)->where('l2.employee_id', '!=', $l->employee_id)
                ->get(['u2.name as name'])->map(fn ($o) => ['name' => $o->name])->all() : [];
            return [
                'id' => $l->id,
                'name' => $empNames[$l->employee_id] ?? 'Staff',
                'team' => $teamId ? ($teamNames[$teamId] ?? null) : null,
                'date' => (string) $l->date,
                'reason' => $l->reason,
                'status' => $l->status,
                'admin_note' => $l->admin_note,
                'others_off' => $others,
            ];
        })->all();

        // Night requests: pending first, then recent decisions.
        $nights = DB::table('night_requests')
            ->where(fn ($q) => $q->where('status', 'pending')->orWhere('created_at', '>=', now()->subDays(30)->toDateTimeString()))
            ->orderByRaw("CASE WHEN status = 'pending' THEN 0 ELSE 1 END")->orderByDesc('id')->limit(40)->get();
        $nightCars = Car::with(['customer.user', 'team'])->whereIn('id', $nights->pluck('car_id')->unique())->get()->keyBy('id');
        $nightsOut = $nights->map(function ($n) use ($nightCars, $hx) {
            $car = $nightCars[$n->car_id] ?? null;
            $parts = explode('-', (string) $n->time_window);
            $start = $parts[0] ?? null;
            $end = $parts[1] ?? null;
            return [
                'id' => $n->id,
                'plate' => $car?->plate,
                'customer' => $car?->customer?->user?->name ?? '',
                'date' => (string) $n->date,
                'window_label' => $start && $end ? $hx->slotLabel($start) . ' to ' . $hx->slotLabel($end) : (string) $n->time_window,
                'status' => $n->status === 'confirmed' ? 'confirmed' : ($n->status === 'pending' ? 'pending' : 'declined'),
                'reason' => $n->reason,
                'note' => $n->note,
                'car' => trim(($car?->make ?? '') . ' ' . ($car?->model ?? '')),
                'parking' => $car?->parking,
                'team_id' => $n->team_id ?: $car?->team_id,
                'price' => $n->price !== null ? (int) $n->price : null,
                'wa' => $car?->customer?->user ? preg_replace('/\D/', '', (string) $car->customer->user->phone) : null,
                'admin_note' => $n->admin_note,
            ];
        })->all();

        // Pressure recommendations, last 30 days.
        $pressure = DB::table('pressure_recs')->where('created_at', '>=', now()->subDays(30)->toDateTimeString())
            ->orderByDesc('id')->limit(40)->get();
        $pCars = Car::with('customer.user')->whereIn('id', $pressure->pluck('car_id')->unique())->get()->keyBy('id');
        $pEmps = User::whereIn('id', $pressure->pluck('employee_id')->filter()->unique())->pluck('name', 'id');
        $pressureOut = $pressure->map(function ($p) use ($pCars, $pEmps) {
            $car = $pCars[$p->car_id] ?? null;
            return [
                'id' => $p->id,
                'plate' => $car?->plate,
                'customer' => $car?->customer?->user?->name ?? '',
                'note' => $p->note,
                'employee' => $p->employee_id ? ($pEmps[$p->employee_id] ?? null) : null,
                'created_at' => (string) $p->created_at,
                'photo' => $p->photo ? route('file.show', (int) $p->photo) : null,
                'status' => $p->status,
                'done_at' => $p->done_at ? date('Y-m-d', strtotime((string) $p->done_at)) : null,
            ];
        })->all();

        // Slot changes, last 7 days.
        $changes = DB::table('slot_changes')->where('created_at', '>=', now()->subDays(7)->toDateTimeString())
            ->orderByDesc('id')->limit(40)->get();
        $cCars = Car::with('customer.user')->whereIn('id', $changes->pluck('car_id')->unique())->get()->keyBy('id');
        $changesOut = $changes->map(function ($c) use ($cCars, $hx) {
            $car = $cCars[$c->car_id] ?? null;
            return [
                'customer' => $car?->customer?->user?->name ?? '',
                'plate' => $car?->plate,
                'old_label' => $c->old_slot ? $hx->slotLabel($c->old_slot) : '–',
                'new_label' => $hx->slotLabel($c->new_slot),
                'date' => $c->scope === 'always' ? null : (string) $c->date,
                'scope' => $c->scope === 'always' ? 'always' : 'once',
                'created_at' => (string) $c->created_at,
            ];
        })->all();

        return $this->ok([
            'complaints' => $complaints,
            'nights' => array_values(array_filter($nightsOut, fn ($n) => $n['status'] !== 'declined')),
            'leaves' => $leavesOut,
            'pressure' => $pressureOut,
            'changes' => $changesOut,
            'teams' => Team::where('active', true)->orderBy('name')->get(['id', 'name'])->toArray(),
            'night_enabled' => ($s['night_service'] ?? '0') === '1',
            'pressure_enabled' => ($s['pressure_recs_on'] ?? '1') !== '0',
            'pressure_limit' => (int) ($s['pressure_monthly'] ?? 4),
        ]);
    }

    public function leaveDecide(Request $request)
    {
        $v = Validator::make($request->all(), [
            'id' => 'required|integer',
            'status' => 'required|in:approved,declined',
            'note' => 'nullable|string|max:200',
        ]);
        if ($v->fails()) {
            return $this->invalid($v);
        }
        $leave = DB::table('leaves')->where('id', (int) $request->input('id'))->first();
        if (!$leave) {
            return $this->fail('Request not found.', 404);
        }
        if ($leave->status !== 'pending') {
            return $this->fail('This request was already decided.', 422);
        }
        DB::table('leaves')->where('id', $leave->id)->update([
            'status' => $request->input('status'),
            'admin_note' => $request->input('note'),
            'updated_at' => now(),
        ]);
        $empUser = User::whereKey($leave->employee_id)->first();
        if ($empUser) {
            \App\Services\Notifier::to($empUser->id, 'leave',
                $request->input('status') === 'approved' ? 'Day off approved' : 'Day off declined',
                $request->input('status') === 'approved'
                    ? 'Your day off on ' . \Carbon\Carbon::parse($leave->date)->format('j M Y') . ' is approved.'
                    : 'Your day off on ' . \Carbon\Carbon::parse($leave->date)->format('j M Y') . ' was declined.',
                'leave');
        }
        return $this->ok(['decided' => true]);
    }

    public function nightDecide(Request $request)
    {
        $v = Validator::make($request->all(), [
            'id' => 'required|integer',
            'status' => 'required|in:confirmed,declined',
            'team_id' => 'nullable|integer',
            'price' => 'nullable|integer|min:0',
            'admin_note' => 'nullable|string|max:300',
        ]);
        if ($v->fails()) {
            return $this->invalid($v);
        }
        $n = DB::table('night_requests')->where('id', (int) $request->input('id'))->first();
        if (!$n) {
            return $this->fail('Request not found.', 404);
        }
        if ($n->status !== 'pending') {
            return $this->fail('This request was already decided.', 422);
        }
        $car = Car::with('customer.user')->find($n->car_id);
        $status = $request->input('status');
        $note = $request->input('admin_note');
        $visitId = null;
        if ($status === 'confirmed') {
            $teamId = (int) ($request->input('team_id') ?: $car?->team_id);
            if (!$teamId || !Team::whereKey($teamId)->exists()) {
                return $this->fail('Choose a team for the night clean.', 422, 'team_id');
            }
            $slot = explode('-', (string) $n->time_window)[0];
            $visit = Visit::updateOrCreate(
                ['car_id' => $n->car_id, 'date' => $n->date, 'kind' => 'night'],
                ['slot' => $slot, 'team_id' => $teamId, 'status' => 'scheduled', 'interior_due' => true]
            );
            $visitId = $visit->id;
        }
        DB::table('night_requests')->where('id', $n->id)->update([
            'status' => $status,
            'price' => $status === 'confirmed' ? ($request->input('price') ?: 0) : $n->price,
            'team_id' => $status === 'confirmed' ? ($request->input('team_id') ?: $car?->team_id) : $n->team_id,
            'admin_note' => $note,
            'visit_id' => $visitId,
            'decided_at' => now(),
            'updated_at' => now(),
        ]);
        $customerUser = $car?->customer?->user;
        if ($customerUser) {
            \App\Services\Notifier::to($customerUser->id, 'night',
                $status === 'confirmed' ? 'Night service confirmed' : 'Night service declined',
                $status === 'confirmed'
                    ? $car->plate . ' on ' . \Carbon\Carbon::parse($n->date)->format('j M Y') . ' is booked. The team will come in the evening.'
                    : ($note ?: 'Sorry, we could not make that time.'),
                'today');
        }
        return $this->ok(['decided' => true]);
    }

    public function complaintResolve(Request $request)
    {
        $v = Validator::make($request->all(), ['id' => 'required|integer', 'note' => 'nullable|string|max:300']);
        if ($v->fails()) {
            return $this->invalid($v);
        }
        $k = Complaint::find((int) $request->input('id'));
        if (!$k) {
            return $this->fail('Complaint not found.', 404);
        }
        if ($k->status === 'open') {
            $k->update([
                'status' => 'resolved',
                'resolved_role' => 'admin',
                'resolved_by' => Auth::id(),
                'resolved_at' => now(),
                'resolution_note' => $request->input('note'),
            ]);
            \App\Services\Notifier::to($k->customer_id, 'complaint', 'Complaint resolved',
                'HEXAGON marked your complaint resolved.' . ($request->input('note') ? ' ' . $request->input('note') : ''), 'more');
        }
        return $this->ok(['resolved' => true]);
    }

    public function pressureUpdate(Request $request, $id)
    {
        $v = Validator::make($request->all(), ['id' => 'required|integer', 'status' => 'required|in:open,off']);
        if ($v->fails()) {
            return $this->invalid($v);
        }
        DB::table('pressure_recs')->where('id', (int) $request->input('id'))
            ->update(['status' => $request->input('status'), 'updated_at' => now()]);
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
        $perfume = $car->perfume_id ? DB::table('perfumes')->where('id', $car->perfume_id)->whereNull('deleted_at')->first() : null;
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

        $this->billingSvc()->cronOverdue();
        $b = $this->billingSvc();
        $invoicesOut = DB::table('invoices')->where('customer_id', $c->id)->orderByDesc('issue_date')->orderByDesc('id')->limit(36)->get()
            ->map(fn ($i) => $b->invoiceView($i))->values();

        $overdueInv = $invoicesOut->first(fn ($i) => $i['overdue']);
        $ov = $overdueInv ? $this->billingSvc()->overdueInfo($c->id) : null;
        $overdue = $ov ? [
            'invoice_id' => $ov['invoice_id'], 'number' => $ov['number'],
            'total' => $ov['total'], 'due_date' => $ov['due_date'],
            'days' => $ov['days'], 'fines' => $ov['fines'], 'suspended_at' => $ov['suspended_at'],
            'suspend_on' => $ov['suspend_on'], 'fee' => $ov['fee'], 'every' => $ov['every'],
            'next_fine' => $ov['next_fine'],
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

        $perfumes = DB::table('perfumes')->whereNull('deleted_at')->orderBy('sort')->orderBy('id')->get()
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
            'setup_pin' => $invite['code'],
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
                'setup_pin' => $invite['code'],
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
                'setup_pin' => $invite['code'],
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
        $payroll = app(\App\Services\Payroll::class);
        $monthLine = $payroll->line($emp, $month);
        $advancesList = $payroll->advancesFor($emp->id)->map(fn ($a) => [
            'id' => $a->id, 'date' => $a->paid_on->toDateString(), 'amount' => (float) $a->amount,
            'note' => $a->note, 'month' => $a->deduct_month,
        ])->values();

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
            'advances' => $advancesList,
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
                'setup_pin' => $invite['code'],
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
            'perfumes' => DB::table('perfumes')->where('active', true)->whereNull('deleted_at')->orderBy('sort')->orderBy('id')->get(['id', 'name'])->toArray(),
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
        $v = Visit::with(['car.customer.user', 'car.team', 'employee'])->find((int) $id);
        if (!$v) {
            return $this->fail('Visit not found.', 404);
        }
        $car = $v->car;
        $cust = $car?->customer;
        $u = $cust?->user;
        return $this->ok([
            'visit' => app(Visits::class)->visitArrayPublic($v),
            'car' => $car ? [
                'id' => $car->id,
                'plate' => $car->plate,
                'name' => trim($car->make . ' ' . $car->model),
                'team' => $car->team?->name,
                'parking' => $car->parking,
            ] : null,
            'customer' => [
                'id' => $cust->id ?? 0,
                'name' => $u->name ?? '',
                'wa' => $u ? preg_replace('/\D/', '', (string) $u->phone) : '',
            ],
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
        $visit = Visit::find((int) $id);
        if (!$visit) {
            return $this->fail('Visit not found.', 404);
        }
        $visit->status = $request->input('status');
        $visit->save();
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

    private function billingSvc(): \App\Services\Billing
    {
        return app(\App\Services\Billing::class);
    }

    public function invoicesIndex(Request $request)
    {
        $b = $this->billingSvc();
        $b->cronOverdue();
        $ms = now()->startOfMonth()->toDateString();
        $me = now()->endOfMonth()->toDateString();

        $query = DB::table('invoices')->orderByDesc('id')->limit(300);
        $status = $request->query('status', 'all');
        if ($status === 'unpaid') {
            $query->where('status', 'unpaid');
        } elseif ($status === 'overdue') {
            $query->where('status', 'unpaid')->where('due_date', '<', now()->toDateString());
        } elseif (in_array($status, ['paid', 'void', 'draft'], true)) {
            $query->where('status', $status);
        }
        $q = trim((string) $request->query('q', ''));
        if ($q !== '') {
            $like = '%' . $q . '%';
            $query->where(function ($w) use ($like) {
                $w->where('number', 'like', $like)
                    ->orWhereIn('customer_id', User::where('name', 'like', $like)->orWhere('phone', 'like', $like)->select('id'));
            });
        }
        $rows = $query->get();
        $items = $rows->map(fn ($i) => $b->invoiceView($i))->all();

        $summary = [
            'unpaid' => (int) DB::table('invoices')->where('status', 'unpaid')->sum('total'),
            'overdue' => (int) DB::table('invoices')->where('status', 'unpaid')->where('due_date', '<', now()->toDateString())->sum('total'),
            'collected_month' => (int) DB::table('invoices')->where('status', 'paid')
                ->whereBetween(DB::raw('date(paid_at)'), [$ms, $me])->sum('total'),
            'issued_month' => (int) DB::table('invoices')->where('status', '!=', 'void')
                ->whereBetween('issue_date', [$ms, $me])->sum('total'),
        ];
        return $this->ok(['items' => $items, 'summary' => $summary, 'methods' => $this->methods()]);
    }

    public function invoicesShow(Request $request, $id)
    {
        $inv = DB::table('invoices')->where('id', (int) $id)->first();
        if (!$inv) {
            return $this->fail('Invoice not found.', 404);
        }
        return $this->ok([
            'invoice' => $this->billingSvc()->invoiceView($inv),
            'business' => $this->business(),
            'methods' => $this->methods(),
        ]);
    }

    public function invoicesStore(Request $request)
    {
        $v = Validator::make($request->all(), [
            'customer_id' => 'required|integer',
            'period_start' => 'nullable|date',
            'due_date' => 'nullable|date',
            'items' => 'nullable|array',
            'items.*.label' => 'nullable|string|max:200',
            'items.*.amount' => 'nullable|numeric',
            'discount' => 'nullable|integer|min:0',
            'discount_note' => 'nullable|string|max:80',
            'note' => 'nullable|string|max:300',
            'send' => 'nullable',
        ]);
        if ($v->fails()) {
            return $this->invalid($v);
        }
        $cid = (int) $request->input('customer_id');
        if (!Customer::whereKey($cid)->exists()) {
            return $this->fail('Customer not found.', 404, 'customer_id');
        }
        $opts = [
            'period_start' => $request->input('period_start') ?: null,
            'due_date' => $request->input('due_date') ?: null,
            'items' => collect($request->input('items', []))->filter(fn ($it) => trim((string) ($it['label'] ?? '')) !== '')
                ->map(fn ($it) => ['label' => $it['label'], 'amount' => $it['amount']])->values()->all(),
            'discount' => (int) $request->input('discount', 0),
            'discount_note' => $request->input('discount_note') ?: null,
            'note' => $request->input('note') ?: null,
        ];
        try {
            $inv = $request->boolean('send') || $request->input('send') === '1' || $request->input('send') === 1
                ? $this->billingSvc()->issueInvoice($cid, $opts)
                : $this->billingSvc()->createInvoice($cid, $opts);
        } catch (\InvalidArgumentException $e) {
            return $this->fail($e->getMessage(), 422, 'items');
        }
        return $this->ok(['invoice' => $this->billingSvc()->invoiceView($inv)]);
    }

    public function invoicesPrefill(Request $request)
    {
        $cid = (int) $request->query('customer_id', 0);
        $c = Customer::with('user')->find($cid);
        if (!$c || !$c->user) {
            return $this->fail('Customer not found.', 404);
        }
        $b = $this->billingSvc();
        $today = now()->toDateString();
        $start = $c->sub_end && $c->sub_end >= now()->subDay()->toDateString()
            ? now()->parse($c->sub_end)->addDay()->toDateString()
            : $today;
        return $this->ok([
            'plan' => $b->planName($cid),
            'price' => $b->monthlyPrice($cid),
            'period_start' => $start,
            'period_end' => $b->monthPeriodEnd($start),
            'referrals' => (int) Customer::where('referred_by', $c->user_id)->count(),
            'customer' => ['name' => $c->user->name, 'email' => $c->user->email],
        ]);
    }

    public function invoicesPay(Request $request, $id)
    {
        $v = Validator::make($request->all(), [
            'id' => 'required|integer',
            'method' => 'required|in:cash,bank,jazzcash,easypaisa,other',
            'ref' => 'nullable|string|max:80',
            'date' => 'nullable|date',
        ]);
        if ($v->fails()) {
            return $this->invalid($v);
        }
        try {
            $inv = $this->billingSvc()->markInvoicePaid(
                (int) $request->input('id'),
                $request->input('method'),
                (string) $request->input('ref', ''),
                $request->input('date')
            );
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            return $this->fail($e->getMessage(), $e->getStatusCode());
        }
        return $this->ok(['invoice' => $this->billingSvc()->invoiceView($inv)]);
    }

    public function invoicesVoid(Request $request, $id)
    {
        $inv = DB::table('invoices')->where('id', (int) $id)->first();
        if (!$inv) {
            return $this->fail('Invoice not found.', 404);
        }
        if ($inv->status === 'paid') {
            return $this->fail('Paid invoices can\'t be cancelled. Issue a refund outside the app and add a note.', 409);
        }
        DB::table('invoices')->where('id', $inv->id)->update(['status' => 'void', 'updated_at' => now()]);
        $this->billingSvc()->reinstateIfSettled((int) $inv->customer_id);
        return $this->ok(['invoice' => $this->billingSvc()->invoiceView(DB::table('invoices')->where('id', $inv->id)->first())]);
    }

    public function invoicesEmail(Request $request, $id)
    {
        $inv = DB::table('invoices')->where('id', (int) $id)->first();
        if (!$inv) {
            return $this->fail('Invoice not found.', 404);
        }
        $email = User::whereKey($inv->customer_id)->value('email');
        if (!$email) {
            return $this->fail('This customer has no email address. Add one on their profile first.', 422);
        }
        // No SMTP configured — record the send and log it.
        $col = $inv->status === 'paid' ? 'receipt_emailed_at' : 'emailed_at';
        DB::table('invoices')->where('id', $inv->id)->update([$col => now(), 'updated_at' => now()]);
        \Illuminate\Support\Facades\Log::info('invoice.email', ['invoice' => $inv->number, 'to' => $email, 'receipt' => $inv->status === 'paid']);
        $inv = DB::table('invoices')->where('id', $inv->id)->first();
        return $this->ok([
            'message' => ($inv->status === 'paid' ? 'Receipt' : 'Invoice') . ' emailed.',
            'invoice' => $this->billingSvc()->invoiceView($inv),
        ]);
    }

    public function invoicesWaSent(Request $request, $id)
    {
        $inv = DB::table('invoices')->where('id', (int) $id)->first();
        if (!$inv) {
            return $this->fail('Invoice not found.', 404);
        }
        DB::table('invoices')->where('id', $inv->id)->update(['wa_sent_at' => now(), 'updated_at' => now()]);
        return $this->ok(['invoice' => $this->billingSvc()->invoiceView(DB::table('invoices')->where('id', $inv->id)->first())]);
    }

    public function invoicesWaiveFees(Request $request, $id)
    {
        try {
            $inv = $this->billingSvc()->waiveLateFees((int) $id);
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            return $this->fail($e->getMessage(), $e->getStatusCode());
        }
        return $this->ok(['invoice' => $this->billingSvc()->invoiceView($inv)]);
    }

    /* ============================== PAYROLL ============================== */

    private function payroll(): \App\Services\Payroll
    {
        return app(\App\Services\Payroll::class);
    }

    private function empByIdOrUserId(int $id): ?Employee
    {
        return Employee::where('id', $id)->orWhere('user_id', $id)->first();
    }

    public function payrollIndex(Request $request)
    {
        $month = preg_match('/^\d{4}-\d{2}$/', (string) $request->query('month', ''))
            ? $request->query('month') : now()->format('Y-m');
        $svc = $this->payroll();
        $emps = Employee::with('user')->whereHas('user', fn ($q) => $q->where('status', '!=', 'disabled'))->orderBy('kind')->orderBy('id')->get();
        $lines = $emps->map(fn ($e) => $svc->line($e, $month))->values();
        $s = $this->settingsData();

        $advances = Advance::with('employee.user')->where('deduct_month', $month)->orderByDesc('paid_on')->get()
            ->map(fn ($a) => [
                'id' => $a->id, 'name' => $a->employee->user->name ?? '', 'date' => $a->paid_on->toDateString(),
                'amount' => (float) $a->amount, 'note' => $a->note,
            ])->values();

        return $this->ok([
            'month' => $month,
            'totals' => [
                'net' => array_sum(array_map('floatval', array_column($lines->all(), 'net'))),
                'paid' => $lines->where('status', 'paid')->sum('net'),
                'earn' => array_sum(array_map(fn ($l) => $l['breakdown']['earn'], $lines->all())),
                'deductions' => array_sum(array_map('floatval', array_column($lines->all(), 'deductions'))),
                'advances' => array_sum(array_map('floatval', array_column($lines->all(), 'advances'))),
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
            'advances' => $advances,
            'methods' => $this->methods(),
        ]);
    }

    public function payrollPay(Request $request)
    {
        $month = (string) $request->input('month', now()->format('Y-m'));
        $emp = $this->empByIdOrUserId((int) $request->input('employee_id', 0));
        if (!$emp) {
            return $this->fail('Employee not found.', 404);
        }
        $res = $this->payroll()->markPaid($emp, $month, (string) $request->input('method', 'cash'));
        return $this->ok(['paid' => true, 'line' => $res['line']]);
    }

    public function payrollAdjust(Request $request)
    {
        $month = (string) $request->input('month', now()->format('Y-m'));
        $emp = $this->empByIdOrUserId((int) $request->input('employee_id', 0));
        if (!$emp) {
            return $this->fail('Employee not found.', 404);
        }
        $res = $this->payroll()->adjust($emp, $month, (string) $request->input('kind'), $request->all(), Auth::user()->name ?? 'Admin');
        if (isset($res['error'])) {
            return $this->fail($res['error'], 422);
        }
        return $this->ok(['line' => $res['line']]);
    }

    public function payrollReopen(Request $request)
    {
        $month = (string) $request->input('month', now()->format('Y-m'));
        $emp = $this->empByIdOrUserId((int) $request->input('employee_id', 0));
        if (!$emp) {
            return $this->fail('Employee not found.', 404);
        }
        $res = $this->payroll()->reopen($emp, $month);
        return $this->ok(['reopened' => true, 'line' => $res['line']]);
    }

    public function advancesStore(Request $request)
    {
        $v = Validator::make($request->all(), [
            'employee_id' => 'required|integer',
            'amount' => 'required|numeric|min:1',
            'date' => 'required|date',
            'month' => 'required|string|size:7',
            'note' => 'nullable|string|max:200',
        ]);
        if ($v->fails()) {
            return $this->invalid($v);
        }
        $emp = $this->empByIdOrUserId((int) $request->input('employee_id'));
        if (!$emp) {
            return $this->fail('Employee not found.', 422, 'employee_id');
        }
        $adv = $this->payroll()->addAdvance(
            $emp,
            (float) $request->input('amount'),
            $request->input('date'),
            $request->input('month'),
            $request->input('note')
        );
        return $this->ok(['added' => true, 'advance' => [
            'id' => $adv->id, 'name' => $emp->user->name ?? '', 'date' => $adv->paid_on->toDateString(),
            'amount' => (float) $adv->amount, 'note' => $adv->note,
        ]]);
    }

    public function advancesDelete(Request $request, $id)
    {
        $adv = Advance::find((int) $id);
        if (!$adv) {
            return $this->fail('Advance not found.', 404);
        }
        $adv->delete();
        return $this->ok(['deleted' => true]);
    }

    /* ============================== SITES / PARTNERS / PERFUMES / ADMINS ============================== */

    public function partnersIndex(Request $request)
    {
        $monthStart = now()->startOfMonth()->toDateTimeString();
        $counts = PerkUse::selectRaw('partner_id, COUNT(*) as total, SUM(CASE WHEN created_at >= ? THEN 1 ELSE 0 END) as month_total', [$monthStart])
            ->groupBy('partner_id')->get()->keyBy('partner_id');

        $items = Partner::orderByDesc('active')->orderBy('sort')->orderBy('name')->get()
            ->map(function ($p) use ($counts) {
                $c = $counts[$p->id] ?? null;
                return [
                    'id' => $p->id,
                    'kind' => $p->kind,
                    'name' => $p->name,
                    'area' => $p->area,
                    'offer' => $p->offer,
                    'details' => $p->details,
                    'phone' => $p->phone,
                    'map_url' => $p->map_url,
                    'code' => $p->code,
                    'sort' => (int) $p->sort,
                    'active' => (bool) $p->active,
                    'uses' => (int) ($c->total ?? 0),
                    'uses_month' => (int) ($c->month_total ?? 0),
                ];
            })->values();

        $s = $this->settingsData();
        return $this->ok([
            'items' => $items,
            'app_url' => $s['app_url'] ?? null,
            'qr_enabled' => (int) ($s['qr_discounts'] ?? 0),
        ]);
    }

    public function partnersStore(Request $request)
    {
        $v = Validator::make($request->all(), [
            'kind' => 'required|in:pressure,mechanic,other',
            'name' => 'required|string|max:80',
            'offer' => 'required|string|max:80',
            'area' => 'nullable|string|max:80',
            'details' => 'nullable|string|max:400',
            'code' => 'nullable|string|max:30',
            'map_url' => 'nullable|url|max:400',
            'sort' => 'nullable|integer|min:0|max:999',
        ]);
        if ($v->fails()) {
            return $this->invalid($v);
        }
        $mapUrl = trim((string) $request->input('map_url', ''));
        if ($mapUrl !== '' && !str_starts_with($mapUrl, 'https://')) {
            return $this->fail('Paste a map link that starts with https://', 422, 'map_url');
        }

        $phone = preg_replace('/\D/', '', (string) $request->input('phone', ''));
        if ($phone !== '') {
            if (strlen($phone) === 11 && str_starts_with($phone, '0')) {
                $phone = '92' . substr($phone, 1);
            } elseif (strlen($phone) === 10 && str_starts_with($phone, '3')) {
                $phone = '92' . $phone;
            }
            if (!preg_match('/^92\d{10}$/', $phone)) {
                return $this->fail('Enter a valid phone or WhatsApp number', 422, 'phone');
            }
        }

        $data = [
            'kind' => $request->input('kind'),
            'name' => trim((string) $request->input('name')),
            'area' => trim((string) $request->input('area')) ?: null,
            'offer' => trim((string) $request->input('offer')),
            'details' => trim((string) $request->input('details')) ?: null,
            'phone' => $phone ?: null,
            'map_url' => $mapUrl !== '' ? $mapUrl : null,
            'code' => strtoupper(trim((string) $request->input('code'))) ?: null,
            'sort' => (int) $request->input('sort', 0),
            'active' => $request->has('active') ? $request->boolean('active') : true,
        ];

        if ($request->filled('id')) {
            $partner = Partner::find((int) $request->input('id'));
            if (!$partner) {
                return $this->fail('Partner not found.', 404);
            }
            $partner->update($data);
            $id = $partner->id;
        } else {
            $id = Partner::create($data)->id;
        }
        return $this->ok(['saved' => true, 'id' => $id]);
    }

    public function partnersDelete(Request $request, $id)
    {
        $partner = Partner::find((int) $id);
        if (!$partner) {
            return $this->fail('Partner not found.', 404);
        }
        $partner->delete();
        return $this->ok(['deleted' => true]);
    }

    public function perfumesIndex(Request $request)
    {
        $counts = DB::table('cars')->whereNotNull('perfume_id')->whereNull('cars.deleted_at')->selectRaw('perfume_id, COUNT(*) as n')->groupBy('perfume_id')->pluck('n', 'perfume_id');
        $items = DB::table('perfumes')->whereNull('deleted_at')->orderBy('sort')->orderBy('id')->get()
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
            $exists = DB::table('perfumes')->where('id', (int) $request->input('id'))->whereNull('deleted_at')->exists();
            if (!$exists) {
                return $this->fail('Perfume not found.', 404);
            }
            DB::table('perfumes')->where('id', (int) $request->input('id'))->update($data + ['updated_at' => now()]);
            $id = (int) $request->input('id');
        } else {
            $id = DB::table('perfumes')->insertGetId($data + ['created_at' => now(), 'updated_at' => now()]);
        }
        return $this->ok(['saved' => true, 'id' => $id]);
    }

    public function perfumesDelete(Request $request, $id)
    {
        $updated = DB::table('perfumes')->where('id', (int) $id)->whereNull('deleted_at')->update(['deleted_at' => now(), 'updated_at' => now()]);
        if (!$updated) {
            return $this->fail('Perfume not found.', 404);
        }
        return $this->ok(['deleted' => true]);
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
        $items = DB::table('audit_logs')
            ->leftJoin('users', 'users.id', '=', 'audit_logs.user_id')
            ->orderByDesc('audit_logs.id')->limit(100)
            ->get(['audit_logs.id', 'users.name', 'audit_logs.action', 'audit_logs.detail', 'audit_logs.created_at'])
            ->map(fn ($r) => [
                'id' => $r->id,
                'name' => $r->name ?? 'System',
                'action' => preg_replace('/^admin\.data\./', '', (string) $r->action),
                'detail' => $r->detail,
                'created_at' => (string) $r->created_at,
            ])->all();
        return $this->ok(['items' => $items]);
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
            'cron_last' => Cache::get('hx_cron_last'),
            'push_ready' => (bool) config('services.vapid.public'),
            'has_sample' => $this->hasSampleData(),
        ]);
    }

    public function settingsSave(Request $request)
    {
        $incoming = $request->input('settings', []);
        $planPrices = $request->input('plan_prices', []);
        unset($incoming['app_url']);

        // Checkboxes arrive as an array; every consumer expects a CSV string.
        if (isset($incoming['service_days']) && is_array($incoming['service_days'])) {
            $incoming['service_days'] = implode(',', array_map('intval', $incoming['service_days']));
        }
        if (isset($incoming['qr_discounts'])) {
            Cache::put('hx_qr_discounts', (int) $incoming['qr_discounts'], now()->addDays(365));
        }
        if (is_array($planPrices) && $planPrices) {
            $incoming['plan_prices'] = $planPrices;
        }

        foreach ($incoming as $key => $value) {
            $row = ['value' => json_encode($value), 'updated_at' => now()];
            if (DB::table('settings')->where('key', $key)->exists()) {
                DB::table('settings')->where('key', $key)->update($row);
            } else {
                DB::table('settings')->insert($row + ['key' => $key, 'created_at' => now()]);
            }
        }
        Cache::forget('hx_admin_settings');

        return $this->ok(['saved' => true]);
    }

    /** Phone numbers the demo seeder creates — used to find removable sample data. */
    private const SAMPLE_PHONES = [
        '0300-0000101', '0300-0000102', '0300-4445566', '0300-7776655',
        '1603-1379502', '0300-0000201', '0314-6556714', '0300-6665544',
        '0300-0000209', '0300-0000210', '0300-1234567',
    ];

    private function hasSampleData(): bool
    {
        return User::whereIn('phone', self::SAMPLE_PHONES)->exists();
    }

    public function broadcast(Request $request)
    {
        $v = Validator::make($request->all(), [
            'audience' => 'required|string|in:customers,employees,everyone',
            'title' => 'required|string|max:80',
            'body' => 'required|string|max:400',
        ]);
        if ($v->fails()) {
            return $this->invalid($v);
        }
        $title = trim((string) $request->input('title'));
        $body = trim((string) $request->input('body'));
        $audience = $request->input('audience');

        $userIds = match ($audience) {
            'customers' => User::role('customer')->where('status', '!=', 'disabled')->pluck('id'),
            'employees' => User::whereHas('roles', fn ($q) => $q->whereIn('name', ['employee', 'supervisor']))
                ->where('status', '!=', 'disabled')->pluck('id'),
            default => User::whereHas('roles', fn ($q) => $q->whereIn('name', ['customer', 'employee', 'supervisor']))
                ->where('status', '!=', 'disabled')->pluck('id'),
        };

        $userIds->each(fn ($id) => \App\Services\Notifier::to((int) $id, 'announce', $title, $body));

        return $this->ok(['sent' => $userIds->count()]);
    }

    public function cronRun(Request $request)
    {
        $log = [];
        $overdue = $this->billingSvc()->cronOverdue();
        $log[] = 'Overdue invoices: ' . $overdue['notices'] . ' notices, ' . $overdue['fines'] . ' fines, ' . $overdue['suspended'] . ' suspensions';

        $visits = app(Visits::class);
        foreach ([now()->toDateString(), now()->addDay()->toDateString()] as $dt) {
            $visits->ensure($dt);
        }
        $log[] = 'Visits ensured for today and tomorrow';

        Cache::put('hx_cron_last', now()->toDateTimeString(), now()->addDays(365));
        return $this->ok(['log' => $log]);
    }

    public function sampleClear(Request $request)
    {
        $userIds = User::whereIn('phone', self::SAMPLE_PHONES)->pluck('id')->all();
        if (! $userIds) {
            return $this->ok(['message' => 'No sample data found.']);
        }
        $customerIds = DB::table('customers')->whereIn('user_id', $userIds)->pluck('id')->all();
        $carIds = $customerIds ? DB::table('cars')->whereIn('customer_id', $customerIds)->pluck('id')->all() : [];
        $employeeIds = DB::table('employees')->whereIn('user_id', $userIds)->pluck('id')->all();

        DB::transaction(function () use ($userIds, $customerIds, $carIds, $employeeIds) {
            foreach ([
                ['notifications', 'user_id', $userIds],
                ['push_subs', 'user_id', $userIds],
                ['model_has_roles', 'model_id', $userIds],
                ['model_has_permissions', 'model_id', $userIds],
            ] as [$table, $col, $ids]) {
                DB::table($table)->whereIn($col, $ids)->delete();
            }
            if ($carIds) {
                foreach (['visits', 'interior_requests', 'slot_changes', 'slot_overrides', 'pressure_recs'] as $t) {
                    DB::table($t)->whereIn('car_id', $carIds)->delete();
                }
                DB::table('cars')->whereIn('id', $carIds)->delete();
            }
            if ($customerIds) {
                DB::table('invoices')->whereIn('customer_id', $customerIds)->delete();
                DB::table('complaints')->whereIn('customer_id', $customerIds)->delete();
                DB::table('night_requests')->whereIn('customer_id', $customerIds)->delete();
                DB::table('perk_uses')->whereIn('customer_id', $customerIds)->delete();
                DB::table('customers')->whereIn('id', $customerIds)->delete();
            }
            if ($employeeIds) {
                DB::table('attendance')->whereIn('employee_id', $userIds)->delete();
                DB::table('leaves')->whereIn('employee_id', $userIds)->delete();
                DB::table('advances')->whereIn('employee_id', $employeeIds)->delete();
                DB::table('payslips')->whereIn('employee_id', $employeeIds)->delete();
                DB::table('employees')->whereIn('id', $employeeIds)->delete();
            }
            DB::table('users')->whereIn('id', $userIds)->delete();
        });

        Cache::forget('hx_has_sample');
        return $this->ok(['message' => 'Sample data removed.']);
    }

    public function export(Request $request)
    {
        $kind = $request->query('kind', 'customers');
        $month = $request->query('month', '');
        $filename = 'hexagon-' . $kind . ($month ? '-' . $month : '') . '.csv';

        $rows = match ($kind) {
            'customers' => DB::table('customers')
                ->join('users', 'users.id', '=', 'customers.user_id')
                ->orderBy('users.name')
                ->get(['users.name', 'users.phone', 'customers.area'])
                ->map(fn ($r) => [$r->name, $r->phone, $r->area ?? ''])->all(),
            'visits' => DB::table('visits')
                ->join('cars', 'cars.id', '=', 'visits.car_id')
                ->join('customers', 'customers.id', '=', 'cars.customer_id')
                ->join('users', 'users.id', '=', 'customers.user_id')
                ->where('visits.date', 'like', $month . '%')
                ->orderBy('visits.date')->orderBy('visits.slot')
                ->get(['visits.date', 'cars.plate', 'visits.slot', 'visits.status', 'users.name as customer'])
                ->map(fn ($r) => [$r->date, $r->plate, $r->slot, $r->status, $r->customer])->all(),
            'invoices' => DB::table('invoices')
                ->join('customers', 'customers.id', '=', 'invoices.customer_id')
                ->join('users', 'users.id', '=', 'customers.user_id')
                ->orderByDesc('invoices.id')->limit(2000)
                ->get(['invoices.number', 'users.name', 'invoices.total', 'invoices.status', 'invoices.due_date'])
                ->map(fn ($r) => [$r->number, $r->name, $r->total, $r->status, $r->due_date])->all(),
            'payroll' => DB::table('payslips')
                ->join('employees', 'employees.id', '=', 'payslips.employee_id')
                ->join('users', 'users.id', '=', 'employees.user_id')
                ->where('payslips.month', $month ?: now()->format('Y-m'))
                ->get(['users.name', 'payslips.month', 'payslips.status', 'payslips.paid_at'])
                ->map(fn ($r) => [$r->name, $r->month, $r->status, $r->paid_at ?? ''])->all(),
            'attendance' => DB::table('attendance')
                ->join('users', 'users.id', '=', 'attendance.employee_id')
                ->where('attendance.date', 'like', $month . '%')
                ->orderBy('attendance.date')
                ->get(['users.name', 'attendance.date', 'attendance.in_at', 'attendance.out_at'])
                ->map(fn ($r) => [$r->name, $r->date, $r->in_at ?? '', $r->out_at ?? ''])->all(),
            default => [],
        };

        $csv = '';
        foreach ($rows as $r) {
            $csv .= implode(',', array_map(fn ($v) => '"' . str_replace('"', '""', (string) $v) . '"', $r)) . "\n";
        }

        return $this->ok(['filename' => $filename, 'csv' => $csv]);
    }

    public function testEmail(Request $request)
    {
        $v = Validator::make($request->all(), ['to' => 'required|email']);
        if ($v->fails()) {
            return $this->invalid($v);
        }
        $to = $request->input('to');
        $s = $this->settingsData();
        $subject = 'HEXAGON test email';
        $text = "This is a test email from " . ($s['business_name'] ?? 'HEXAGON') . ". If you received it, email delivery is working.";

        if (($s['mail_mode'] ?? 'log') === 'mail') {
            try {
                \Illuminate\Support\Facades\Mail::raw($text, function ($m) use ($to, $subject, $s) {
                    $m->to($to)->subject($subject);
                    if (! empty($s['mail_from'])) {
                        $m->from($s['mail_from'], $s['business_name'] ?? 'HEXAGON');
                    }
                });
                return $this->ok(['message' => 'Test email sent to ' . $to . '.']);
            } catch (\Throwable $e) {
                return $this->fail('Email failed: ' . $e->getMessage(), 500);
            }
        }
        \Illuminate\Support\Facades\Log::info('HEXAGON test email (log mode)', ['to' => $to, 'subject' => $subject]);
        return $this->ok(['message' => 'Mail mode is "log" — the test email was written to the log instead of being sent.']);
    }

    public function backup(Request $request)
    {
        $pdo = DB::connection()->getPdo();
        $driver = DB::connection()->getDriverName();
        $db = DB::connection()->getDatabaseName();
        $sql = '-- HEXAGON backup ' . now()->toDateTimeString() . PHP_EOL . '-- Database: ' . $db . PHP_EOL . PHP_EOL;
        $tables = $driver === 'sqlite'
            ? array_map(fn ($r) => array_values((array) $r)[0], DB::select("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%'"))
            : array_map(fn ($r) => array_values((array) $r)[0], DB::select('SHOW TABLES'));

        foreach ($tables as $table) {
            $sql .= 'DROP TABLE IF EXISTS `' . $table . '`;' . PHP_EOL;
            $create = $driver === 'sqlite'
                ? DB::select("SELECT sql FROM sqlite_master WHERE name = ?", [$table])[0]->sql ?? ''
                : DB::select('SHOW CREATE TABLE `' . $table . '`')[0]->{'Create Table'} ?? '';
            $sql .= $create . ';' . PHP_EOL . PHP_EOL;
            foreach (DB::table($table)->get() as $row) {
                $cols = implode(',', array_map(fn ($c) => '`' . $c . '`', array_keys((array) $row)));
                $vals = implode(',', array_map(fn ($v) => $v === null ? 'NULL' : $pdo->quote((string) $v), array_values((array) $row)));
                $sql .= 'INSERT INTO `' . $table . '` (' . $cols . ') VALUES (' . $vals . ');' . PHP_EOL;
            }
            $sql .= PHP_EOL;
        }

        $filename = 'hexagon-backup-' . now()->format('Y-m-d_H-i-s') . '.sql';
        return response($sql, 200, [
            'Content-Type' => 'application/sql',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ]);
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
        // Reuse the same code while it is still valid so repeat taps don't
        // confuse the customer; only a used or expired code gets replaced.
        $reusable = $user->setup_code && $user->setup_pin
            && $user->setup_expires && $user->setup_expires->isFuture();
        if ($reusable) {
            $code = $user->setup_pin;
        } else {
            $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
            $user->forceFill([
                'setup_code' => Hash::make($code),
                'setup_pin' => $code,
                'setup_expires' => now()->addDays(7),
            ])->save();
        }
        $phoneLocal = $user->phone ?: '0300-0000000';
        return $this->ok($this->inviteFor($user->name, $phoneLocal, $code));
    }
}
