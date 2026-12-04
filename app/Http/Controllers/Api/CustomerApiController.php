<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Car;
use App\Models\Complaint;
use App\Models\Customer;
use App\Models\Employee;
use App\Models\Partner;
use App\Models\PerkUse;
use App\Models\Visit;
use App\Services\HxDemo;
use App\Services\Visits;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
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
        $real = $this->realCustomer($user, $d);
        if ($real) {
            return ['user' => $user, 'd' => $d, 'customer' => $real];
        }
        $customer = collect($d['customers'])->firstWhere('phone_local', $user->phone)
            ?: collect($d['customers'])->firstWhere('id', 101)
            ?: $d['customers'][0];
        return ['user' => $user, 'd' => $d, 'customer' => $customer];
    }

    private function fileUrl($id): ?string
    {
        return $id ? route('file.show', (int) $id) : null;
    }

    private function phoneLocal(?string $phone): string
    {
        $digits = preg_replace('/\D/', '', (string) $phone);
        if (str_starts_with($digits, '92')) {
            return '0' . substr($digits, 2);
        }
        return (string) $phone;
    }

    private function subStatusFor(?string $start, ?string $end, string $userStatus): array
    {
        $today = now()->toDateString();
        $s = ['sub_start' => $start, 'sub_end' => $end];
        if ($userStatus === 'suspended') {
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

    /** Real customer record shaped like a demo customer row. */
    private function realCustomer(\App\Models\User $user, array $d): ?array
    {
        $c = Customer::where('user_id', $user->id)->first();
        if (!$c) {
            return null;
        }
        $carCount = Car::where('customer_id', $c->id)->where('active', true)->count();
        $billing = app(\App\Services\Billing::class);
        $subStart = $c->sub_start?->toDateString();
        $subEnd = $c->sub_end?->toDateString();
        $sub = $this->subStatusFor($subStart, $subEnd, (string) $user->status);
        $sub['suspended_at'] = $c->suspended_at ? \Carbon\Carbon::parse($c->suspended_at)->toDateString() : null;
        if ($c->suspended_at) {
            $sub['status'] = 'suspended';
        } elseif ($sub['status'] === 'expired' && $c->auto_renew) {
            // Renewal billed but unpaid: service carries on until the grace period ends.
            $covering = DB::table('invoices')->where('customer_id', $c->id)->where('status', 'unpaid')
                ->whereNotNull('period_start')->where('period_start', '<=', now()->toDateString())
                ->where('period_end', '>=', now()->toDateString())->exists();
            if ($covering) {
                $sub['status'] = 'overdue';
            }
        }
        return [
            'id' => $c->id,
            'user_id' => $user->id,
            'name' => $user->name,
            'phone' => $user->phone,
            'phone_local' => $this->phoneLocal($user->phone),
            'email' => $user->email,
            'area' => $c->area,
            'address' => $c->address,
            'notes' => $c->notes,
            'status' => $user->status,
            'has_password' => true,
            'last_login' => $user->last_login_at?->toDateTimeString(),
            'created_at' => $c->created_at?->toDateString(),
            'sub_start' => $subStart,
            'sub_end' => $subEnd,
            'auto_renew' => (bool) $c->auto_renew,
            'monthly_fee' => $c->monthly_fee !== null ? (float) $c->monthly_fee : null,
            'price' => $c->monthly_fee !== null ? (float) $c->monthly_fee : (float) $billing->monthlyPrice($c->id),
            'plan' => $billing->planName($c->id),
            'referral_code' => $c->referral_code,
            'referrer' => $c->referred_by,
            'unpaid' => 0,
            'sub' => $sub,
            'real' => true,
        ];
    }

    /** Real cars shaped like demo car rows (consumed by carShape/visitForDate). */
    private function realCars(int $customerId): array
    {
        return Car::with(['customer.user', 'team', 'site', 'perfume'])->where('customer_id', $customerId)
            ->where('active', true)->orderBy('id')->get()
            ->map(fn (Car $car) => $this->realCarArray($car))->all();
    }

    private function realCarArray(Car $car): array
    {
        $bodies = ['hatchback' => 'Hatchback', 'sedan' => 'Sedan', 'crossover' => 'Crossover', 'suv' => 'SUV'];
        $todayVisit = app(Visits::class)->forCarOn($car->id, now()->toDateString());
        return [
            'id' => $car->id,
            'customer_id' => $car->customer_id,
            'plate' => $car->plate,
            'name' => trim($car->make . ' ' . $car->model),
            'make' => $car->make,
            'model' => $car->model,
            'body_type' => $car->body_type,
            'body_label' => $bodies[$car->body_type] ?? ucfirst((string) $car->body_type),
            'color' => $car->color,
            'year' => $car->year,
            'active' => (bool) $car->active,
            'team_id' => $car->team_id,
            'team' => $car->team?->name,
            'site' => $car->site?->name,
            'slot' => $car->slot,
            'slot_label' => $car->slot ? $this->hx()->slotLabel($car->slot) : null,
            'today_slot' => $todayVisit?->slot,
            'parking' => $car->parking,
            'instructions' => $car->instructions,
            'photo' => null,
            'photo_url' => $this->fileUrl($car->photo),
            'photo_id' => $car->photo,
            'perfume_id' => $car->perfume_id,
            'perfume_name' => $car->perfume?->name,
            'perfume_hue' => $car->perfume ? (int) $car->perfume->hue : 0,
            'last_interior' => $car->last_interior?->toDateString(),
            'real' => true,
            '_model' => $car,
        ];
    }

    /** Eloquent Car behind a real car array. */
    private function carModel(array $car): ?Car
    {
        return $car['_model'] ?? null;
    }

    private function carsFor(array $d, int $customerId): array
    {
        if ($this->isRealCustomerId($customerId)) {
            return $this->realCars($customerId);
        }
        return array_values(array_filter($d['cars'], fn ($c) => $c['customer_id'] === $customerId && $c['active']));
    }

    private function isRealCustomerId(int $customerId): bool
    {
        static $cache = [];
        if (!array_key_exists($customerId, $cache)) {
            $cache[$customerId] = Customer::whereKey($customerId)->exists();
        }
        return $cache[$customerId];
    }

    private function carById(array $d, int $customerId, $carId): ?array
    {
        $cars = $this->carsFor($d, $customerId);
        return collect($cars)->firstWhere('id', (int) $carId)
            ?: ($cars[0] ?? null);
    }

    private function serviceDay(string $date, array $d): bool
    {
        $dow = (int) date('N', strtotime($date));
        $days = array_map('intval', array_filter(array_map('trim', explode(',', (string) $d['settings']['service_days']))));
        $holidays = array_filter(array_map('trim', explode(',', (string) $d['settings']['holidays'])));
        return in_array($dow, $days, true) && !in_array($date, $holidays, true);
    }

    /** Real interior bookkeeping for a real car (bookings live in interior_requests). */
    private function realInteriorInfo(array $car, array $d): array
    {
        $model = $this->carModel($car);
        $carId = (int) $car['id'];
        $quota = (int) ($d['settings']['interior_quota'] ?? 4);
        $month = now()->format('Y-m');
        $doneThisMonth = Visit::where('car_id', $carId)->where('interior_done', true)
            ->where('date', 'like', $month . '%')->count();
        $requests = DB::table('interior_requests')->where('car_id', $carId)
            ->where('date', '>=', now()->toDateString())->orderBy('date')->get();
        $bookedThisMonth = $requests->filter(fn ($r) => str_starts_with((string) $r->date, $month))->count();
        $used = $doneThisMonth + $bookedThisMonth;
        $lastVisit = Visit::where('car_id', $carId)->where('interior_done', true)
            ->whereNotNull('finished_at')->orderByDesc('date')->value('date');
        $last = $lastVisit ? (string) $lastVisit : ($car['last_interior'] ?? null);
        $daysSince = $last ? (int) ((strtotime(now()->toDateString()) - strtotime($last)) / 86400) : null;
        $next = $requests->first()?->date;
        return [
            'quota' => $quota,
            'used' => min($quota, $used),
            'left' => max(0, $quota - $used),
            'resets' => date('Y-m-d', strtotime('first day of next month')),
            'last' => $last,
            'days_since' => $daysSince,
            'next' => $next ? (string) $next : null,
            'due_today' => $requests->contains(fn ($r) => (string) $r->date === now()->toDateString()),
            'booked' => $requests->map(fn ($r) => [
                'date' => (string) $r->date,
                'cancellable' => true,
            ])->values()->all(),
            'overdue' => $daysSince !== null && $daysSince > (int) ($d['settings']['interior_overdue_days'] ?? 10),
        ];
    }

    /** Interior bookkeeping for one car: monthly quota use, last clean and next due date. */
    private function interiorInfo(array $car, array $d, ?string $date = null): array
    {
        if (!empty($car['real'])) {
            return $this->realInteriorInfo($car, $d);
        }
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
        $todayVisit = $car['real'] ?? false
            ? app(Visits::class)->forCarOn($car['id'], $d['today'])
            : collect($d['visits'])->first(fn ($v) => $v['car_id'] === $car['id'] && $v['date'] === $d['today']);
        $perfume = null;
        if (!empty($car['real'])) {
            $perfume = !empty($car['perfume_id']) ? ['id' => $car['perfume_id'], 'name' => $car['perfume_name'], 'hue' => $car['perfume_hue']] : null;
        } else {
            $perfume = $car['perfume_id'] ? collect($d['perfumes'])->firstWhere('id', $car['perfume_id']) : null;
        }
        $todaySlot = $todayVisit instanceof Visit ? $todayVisit->slot : ($todayVisit['slot'] ?? null);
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
            'today_slot' => $todaySlot ?? $car['slot'],
            'parking' => $car['parking'],
            'instructions' => $car['instructions'],
            'photo' => $car['photo_url'],
            'perfume' => $perfume ? ['id' => $perfume['id'], 'name' => $perfume['name'], 'hue' => $perfume['hue']] : null,
            'perfume_id' => $car['perfume_id'],
            'interior' => $this->interiorInfo($car, $d, $date),
        ];
    }

    /** A real visit row for a real car on a date, shaped like a demo visit array. */
    private function realVisitForDate(array $car, string $date, array $d): ?array
    {
        $v = app(Visits::class)->forCarOn((int) $car['id'], $date);
        if (!$v) {
            return null;
        }
        return $this->visitModelToArray($v);
    }

    private function visitModelToArray(Visit $v): array
    {
        return app(Visits::class)->visitArrayPublic($v) + [
            'car_id' => $v->car_id,
            'customer_id' => $v->car?->customer_id,
            'plate' => $v->car?->plate,
        ];
    }

    /** A synthesized or real visit for a car on a date (calendar, next visit, recent). */
    private function visitForDate(array $car, string $date, array $d): ?array
    {
        if (!empty($car['real'])) {
            return $this->realVisitForDate($car, $date, $d);
        }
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

    /** Invoices shaped for subscription()/billing: real rows for real customers, demo rows otherwise. */
    private function invoicesFor(array $c, array $d): array
    {
        if (!empty($c['real'])) {
            $b = app(\App\Services\Billing::class);
            $b->cronOverdue();
            return DB::table('invoices')->where('customer_id', $c['id'])->where('status', '!=', 'void')
                ->orderByDesc('issue_date')->orderByDesc('id')->limit(36)->get()
                ->map(fn ($i) => $b->invoiceView($i))->all();
        }
        $invoices = array_values(array_filter($d['invoices'], fn ($i) => $i['customer_id'] === $c['id']));
        usort($invoices, fn ($a, $b) => strcmp($b['issue_date'], $a['issue_date']));
        return $invoices;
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
        if ($this->isRealCustomerId($customerId)) {
            $userId = Customer::whereKey($customerId)->value('user_id');
            return Complaint::with(['car', 'visit'])->where('customer_id', $userId)
                ->orderByDesc('id')->limit(10)->get()
                ->map(fn (Complaint $k) => [
                    'id' => $k->id,
                    'visit_id' => $k->visit_id,
                    'car_id' => $k->car_id,
                    'status' => $k->status,
                    'text' => $k->text,
                    'plate' => $k->car?->plate,
                    'clean_date' => $k->visit?->date?->toDateString(),
                    'created_at' => $k->created_at?->format('Y-m-d H:i:s'),
                    'resolved_at' => $k->resolved_at?->format('Y-m-d H:i:s'),
                    'resolved_by' => $k->resolved_role,
                    'resolution_note' => $k->resolution_note,
                ])->all();
        }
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
        if ($this->isRealCustomerId($customerId)) {
            $carIds = Car::where('customer_id', $customerId)->pluck('id');
            return DB::table('pressure_recs')->whereIn('car_id', $carIds)
                ->orderByDesc('id')->limit(10)->get()
                ->map(function ($r) {
                    $emp = $r->employee_id ? \App\Models\User::whereKey($r->employee_id)->value('name') : null;
                    return [
                        'id' => $r->id,
                        'car_id' => $r->car_id,
                        'visit_id' => $r->visit_id,
                        'status' => $r->status === 'done' ? 'done' : 'open',
                        'note' => $r->note,
                        'by' => $emp,
                        'created_at' => (string) $r->created_at,
                        'photo' => $this->fileUrl($r->photo),
                        'done' => $r->status === 'done',
                        'done_at' => $r->done_at ? (string) $r->done_at : null,
                    ];
                })->all();
        }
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
        if (!$this->isRealCustomerId($customerId)) {
            return [];
        }
        $hx = $this->hx();
        return DB::table('night_requests')->whereIn('car_id', Car::where('customer_id', $customerId)->pluck('id'))
            ->where('date', '>=', now()->toDateString())->whereIn('status', ['pending', 'confirmed'])
            ->orderBy('date')->get()
            ->map(function ($n) use ($hx) {
                $parts = explode('-', (string) $n->time_window);
                $label = isset($parts[1]) ? $hx->slotLabel($parts[0]) . ' to ' . $hx->slotLabel($parts[1]) : (string) $n->time_window;
                return [
                    'id' => $n->id,
                    'date' => (string) $n->date,
                    'window_label' => $label,
                    'status' => $n->status,
                    'price' => $n->price !== null ? (int) $n->price : null,
                    'admin_note' => $n->admin_note,
                ];
            })->all();
    }

    private function teamFor(array $car, array $d): array
    {
        if (!empty($car['real']) && $car['team_id']) {
            return Employee::where('team_id', $car['team_id'])->where('kind', 'worker')->with('user')->get()
                ->filter(fn ($e) => $e->user)->map(fn ($e) => [
                    'id' => $e->user->id,
                    'name' => $e->user->name,
                    'photo' => $this->fileUrl($e->photo),
                    'verified' => $e->police_status === 'verified',
                    'title' => $e->job_title,
                ])->values()->all();
        }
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
        $invoices = $this->invoicesFor($c, $d);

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
            'unread' => !empty($c['real'])
                ? (int) DB::table('notifications')->where('user_id', $this->me()['user']->id)->whereNull('read_at')->count()
                : 0,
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
            'has_partners' => Partner::where('active', true)->exists(),
            'team' => $car ? $this->teamFor($car, $d) : [],
            'recent' => $recent,
        ]);
    }

    /* ============================== VISIT ============================== */

    public function visit(Request $request, $id)
    {
        ['user' => $user, 'd' => $d, 'customer' => $c] = $this->me();
        if (!empty($c['real'])) {
            $v = Visit::with(['car.customer', 'car.team', 'car.site', 'car.perfume', 'employee'])->find((int) $id);
            if (!$v || !$v->car || (int) $v->car->customer_id !== (int) $c['id']) {
                return $this->fail('Visit not found.', 404);
            }
            $visitArr = $this->visitModelToArray($v);
            $rateable = $v->status === 'done' && !$v->rating && $v->date->toDateString() >= date('Y-m-d', strtotime('-1 day'));
            $k = Complaint::where('visit_id', $v->id)->where('customer_id', $user->id)->first();
            $complaint = $k ? [
                'id' => $k->id, 'visit_id' => $k->visit_id, 'car_id' => $k->car_id, 'status' => $k->status,
                'text' => $k->text, 'plate' => $v->car->plate, 'clean_date' => $v->date->toDateString(),
                'created_at' => $k->created_at?->format('Y-m-d H:i:s'), 'resolved_at' => $k->resolved_at?->format('Y-m-d H:i:s'),
                'resolved_by' => $k->resolved_role, 'resolution_note' => $k->resolution_note,
            ] : null;
            $canComplain = in_array($v->status, ['done', 'absent', 'in_progress', 'missed'], true) && !$k;
            return $this->ok([
                'visit' => $this->visitShape($visitArr, $d, $rateable),
                'car' => $this->carShape($this->realCarArray($v->car->loadMissing(['team', 'site', 'perfume'])), $d),
                'complaint' => $complaint,
                'can_complain' => $canComplain,
            ]);
        }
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
        ['user' => $user, 'customer' => $c] = $this->me();
        if (!empty($c['real'])) {
            $visit = Visit::with('car')->find((int) $request->input('visit_id'));
            if (!$visit || !$visit->car || (int) $visit->car->customer_id !== (int) $c['id']) {
                return $this->fail('Visit not found.', 404);
            }
            if ($visit->status !== 'done') {
                return $this->fail('This visit cannot be rated yet.', 422);
            }
            if ($visit->rating) {
                return $this->fail('This visit is already rated.', 422);
            }
            $visit->update([
                'rating' => (int) $request->input('rating'),
                'rating_note' => $request->input('note'),
                'rated_at' => now(),
            ]);
            return $this->ok(['message' => 'Thank you for the rating.']);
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
        ['user' => $user, 'customer' => $c] = $this->me();
        if (!empty($c['real'])) {
            $visit = Visit::with('car')->find((int) $request->input('visit_id'));
            if (!$visit || !$visit->car || (int) $visit->car->customer_id !== (int) $c['id']) {
                return $this->fail('Visit not found.', 404);
            }
            if (!in_array($visit->status, ['done', 'absent', 'in_progress', 'missed'], true)) {
                return $this->fail('You can complain once the visit is finished.', 422);
            }
            if (Complaint::where('visit_id', $visit->id)->where('customer_id', $user->id)->exists()) {
                return $this->fail('You already sent a complaint about this visit.', 422);
            }
            Complaint::create([
                'customer_id' => $user->id,
                'car_id' => $visit->car_id,
                'visit_id' => $visit->id,
                'employee_id' => $visit->employee_id,
                'team_id' => $visit->team_id ?? $visit->car->team_id,
                'text' => $request->input('text'),
                'status' => 'open',
            ]);
            $teamId = $visit->team_id ?? $visit->car->team_id;
            $team = $teamId ? \App\Models\Team::with('site')->find($teamId) : null;
            $supId = $team?->supervisor_id ?? $team?->site?->supervisor_id;
            if ($supId) {
                \App\Services\Notifier::to((int) $supId, 'complaint',
                    'New complaint: ' . $visit->car->plate,
                    mb_substr((string) $request->input('text'), 0, 200), 'today');
            }
            \App\Services\Notifier::role('admin', 'complaint',
                'New complaint: ' . $visit->car->plate,
                $user->name . ': ' . mb_substr((string) $request->input('text'), 0, 160), 'requests');
            return $this->ok(['message' => 'Complaint sent. Your team and HEXAGON have been told.']);
        }
        return $this->ok(['message' => 'Complaint sent. Your team and HEXAGON have been told.']);
    }

    public function resolveComplaint(Request $request, $id)
    {
        ['user' => $user, 'customer' => $c] = $this->me();
        if (!empty($c['real'])) {
            $k = Complaint::where('id', (int) $id)->where('customer_id', $user->id)->first();
            if (!$k) {
                return $this->fail('Complaint not found.', 404);
            }
            if ($k->status === 'open') {
                $k->update([
                    'status' => 'resolved',
                    'resolved_role' => 'customer',
                    'resolved_by' => $user->id,
                    'resolved_at' => now(),
                    'resolution_note' => $request->input('note'),
                ]);
            }
        }
        return $this->ok(['message' => 'Complaint marked resolved. Thank you.']);
    }

    public function teamMember(Request $request, $id)
    {
        ['d' => $d, 'customer' => $c] = $this->me();
        $car = $this->carById($d, $c['id'], $request->query('car_id'));
        if (!empty($car['real'])) {
            $e = Employee::where('user_id', (int) $id)->where('kind', 'worker')->with('user', 'site', 'team')->first();
            if (!$e || !$e->user || (int) $e->team_id !== (int) $car['team_id']) {
                return $this->fail('Team member not found.', 404);
            }
            $washes = Visit::where('employee_id', $e->user_id)->count();
            $agg = Visit::where('employee_id', $e->user_id)->whereNotNull('rating')
                ->selectRaw('AVG(rating) a, COUNT(*) c')->first();
            return $this->ok([
                'name' => $e->user->name,
                'photo' => $this->fileUrl($e->photo),
                'title' => $e->job_title,
                'code' => $e->code,
                'area' => $e->site?->name ?? $car['site'],
                'team' => $e->team?->name ?? $car['team'],
                'joined' => $e->join_date?->toDateString(),
                'cnic' => $e->cnic,
                'washes' => $washes,
                'rating' => $agg->a !== null ? round((float) $agg->a, 1) : null,
                'ratings' => (int) ($agg->c ?? 0),
                'police' => [
                    'status' => $e->police_status === 'verified' ? 'verified' : 'pending',
                    'ref' => $e->police_ref,
                    'date' => $e->police_date?->toDateString(),
                    'doc' => $this->fileUrl($e->police_doc),
                ],
            ]);
        }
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
        ['customer' => $c] = $this->me();
        if (!empty($c['real'])) {
            $carId = (int) $request->input('car_id');
            $date = $request->input('date');
            $owns = Car::whereKey($carId)->where('customer_id', $c['id'])->exists();
            if (!$owns) {
                return $this->fail('Car not found.', 404);
            }
            $visit = Visit::where('car_id', $carId)->whereDate('date', $date)->where('kind', 'daily')->first();
            if ($visit && !in_array($visit->status, ['scheduled', null], true)) {
                return $this->fail('This interior clean can no longer be cancelled.', 422);
            }
            DB::table('interior_requests')->where('car_id', $carId)->where('date', $date)->delete();
            if ($visit && $visit->status === 'scheduled') {
                $visit->update(['interior_due' => false]);
            }
        }
        return $this->ok(['message' => 'Interior clean cancelled. It is back in this month’s allowance.']);
    }

    public function pressureDone(Request $request)
    {
        ['customer' => $c] = $this->me();
        if (!empty($c['real']) && $request->filled('id')) {
            $carIds = Car::where('customer_id', $c['id'])->pluck('id');
            DB::table('pressure_recs')->where('id', (int) $request->input('id'))
                ->whereIn('car_id', $carIds)->where('status', '!=', 'done')
                ->update(['status' => 'done', 'done_at' => now(), 'updated_at' => now()]);
        }
        return $this->ok(['message' => 'Updated.']);
    }

    public function cancelNight(Request $request)
    {
        ['customer' => $c] = $this->me();
        if (!empty($c['real'])) {
            $n = DB::table('night_requests')->where('id', (int) $request->input('id'))
                ->where('customer_id', $this->me()['user']->id)->first();
            if (!$n || !in_array($n->status, ['pending', 'confirmed'], true)) {
                return $this->fail('This request can no longer be cancelled.', 422);
            }
            DB::table('night_requests')->where('id', $n->id)->update(['status' => 'cancelled', 'updated_at' => now()]);
            if ($n->visit_id) {
                Visit::where('id', $n->visit_id)->where('status', 'scheduled')->delete();
            } else {
                Visit::where('car_id', $n->car_id)->whereDate('date', $n->date)->where('kind', 'night')
                    ->where('status', 'scheduled')->delete();
            }
        }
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
        if (!empty($car['real'])) {
            $slotsTaken = Visit::whereDate('date', $date)->where('kind', 'daily')
                ->whereHas('car', fn ($q) => $q->where('team_id', $car['team_id'])->where('active', true)->where('id', '!=', $car['id']))
                ->pluck('slot')->all();
            foreach ($slotsTaken as $s) {
                $taken[$s] = true;
            }
            // Also honour one-off overrides on other cars.
            foreach (DB::table('slot_overrides')->where('date', $date)->where('car_id', '!=', $car['id'])->pluck('slot', 'car_id') as $cid => $s) {
                $taken[$s] = true;
            }
        } else {
            foreach ($d['cars'] as $other) {
                if ($other['team_id'] === $car['team_id'] && $other['id'] !== $car['id'] && $other['active'] && $other['slot']) {
                    $taken[$other['slot']] = true;
                }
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
        ['customer' => $c] = $this->me();
        if (!empty($c['real'])) {
            $car = Car::whereKey((int) $request->input('car_id'))->where('customer_id', $c['id'])->first();
            if (!$car) {
                return $this->fail('Car not found.', 404);
            }
            $date = $request->input('date');
            $slot = $request->input('slot');
            $scope = $request->input('scope') === 'always' ? 'always' : 'day';
            $grid = $this->slotGrid();
            if (!in_array($slot, $grid, true)) {
                return $this->fail('Pick a valid time.', 422, 'slot');
            }
            if ($scope === 'always') {
                $old = $car->slot;
                $car->update(['slot' => $slot]);
                DB::table('slot_changes')->insert([
                    'car_id' => $car->id, 'scope' => 'always', 'date' => null,
                    'old_slot' => $old, 'new_slot' => $slot, 'created_at' => now(), 'updated_at' => now(),
                ]);
            } else {
                DB::table('slot_overrides')->updateOrInsert(
                    ['car_id' => $car->id, 'date' => $date],
                    ['slot' => $slot, 'updated_at' => now(), 'created_at' => now()]
                );
                DB::table('slot_changes')->insert([
                    'car_id' => $car->id, 'scope' => 'day', 'date' => $date,
                    'old_slot' => null, 'new_slot' => $slot, 'created_at' => now(), 'updated_at' => now(),
                ]);
                Visit::where('car_id', $car->id)->whereDate('date', $date)->where('kind', 'daily')
                    ->where('status', 'scheduled')->update(['slot' => $slot]);
            }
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
        ['user' => $user, 'd' => $d, 'customer' => $c] = $this->me();
        if (!empty($c['real'])) {
            $settings = $this->hx()->settings();
            if ((string) ($settings['night_service'] ?? '0') !== '1') {
                return $this->fail('Night service is not available right now.', 422);
            }
            $car = Car::whereKey((int) $request->input('car_id'))->where('customer_id', $c['id'])->first();
            if (!$car) {
                return $this->fail('Car not found.', 404);
            }
            $windows = array_filter(array_map('trim', explode(',', (string) ($settings['night_windows'] ?? ''))));
            $window = $request->input('window');
            if (!in_array($window, $windows, true)) {
                return $this->fail('Choose one of the listed time windows.', 422, 'window');
            }
            $date = $request->input('date');
            $today = now()->toDateString();
            if ($date < $today || $date > date('Y-m-d', strtotime($today . ' +2 days'))) {
                return $this->fail('Night service can be booked for today or the next 2 days.', 422, 'date');
            }
            if ($date === $today && explode('-', $window)[0] <= date('H:i', strtotime('+1 hour'))) {
                return $this->fail('That window starts too soon. Choose a later one.', 422, 'window');
            }
            if (DB::table('night_requests')->where('car_id', $car->id)->where('date', $date)
                ->whereIn('status', ['pending', 'confirmed'])->exists()) {
                return $this->fail('You already have a night request for this car on that date.', 409, 'date');
            }
            DB::table('night_requests')->insert([
                'car_id' => $car->id,
                'customer_id' => $user->id,
                'date' => $date,
                'time_window' => $window,
                'reason' => $request->input('reason'),
                'note' => $request->input('note') ?: null,
                'status' => 'pending',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $hx = $this->hx();
            $parts = explode('-', $window);
            $label = isset($parts[1]) ? $hx->slotLabel($parts[0]) . ' to ' . $hx->slotLabel($parts[1]) : $window;
            \App\Services\Notifier::role('admin', 'night_request',
                'Night service request: ' . $car->plate,
                ($request->input('reason') === 'unsatisfied' ? 'Not happy with the clean' : 'Event, needs a fresh clean')
                . '. ' . \Carbon\Carbon::parse($date)->format('j M Y') . ', ' . $label . '. ' . $user->name . '.',
                'requests');
            return $this->ok(['request' => ['id' => DB::table('night_requests')->latest('id')->value('id')], 'message' => 'Request sent. We will confirm on WhatsApp and here.']);
        }
        return $this->ok(['message' => 'Request sent. We will confirm on WhatsApp and here.']);
    }

    /* ============================== PERFUME / CAR ============================== */

    public function perfumes(Request $request)
    {
        $items = DB::table('perfumes')->where('active', true)->whereNull('deleted_at')->orderBy('sort')->orderBy('id')->get()
            ->map(fn ($p) => ['id' => $p->id, 'name' => $p->name, 'note' => $p->note, 'hue' => (int) $p->hue])
            ->values();
        return $this->ok(['items' => $items]);
    }

    public function updateCar(Request $request)
    {
        ['d' => $d, 'customer' => $c] = $this->me();
        $car = $this->carById($d, $c['id'], $request->input('car_id'));
        if (!$car) {
            return $this->fail('Car not found.', 404);
        }
        if ($request->has('perfume_id') || $request->has('instructions')) {
            $customer = Customer::where('user_id', Auth::id())->first();
            $realCar = $customer
                ? Car::where('customer_id', $customer->id)->where('plate', $car['plate'])->first()
                : null;
            if ($realCar) {
                $update = [];
                if ($request->has('perfume_id')) {
                    $perfumeId = $request->input('perfume_id');
                    if ($perfumeId && !DB::table('perfumes')->where('id', (int) $perfumeId)->where('active', true)->whereNull('deleted_at')->exists()) {
                        return $this->fail('Perfume not found.', 422, 'perfume_id');
                    }
                    $update['perfume_id'] = $perfumeId ?: null;
                }
                if ($request->has('instructions')) {
                    $update['instructions'] = trim((string) $request->input('instructions'));
                }
                $realCar->update($update);
                $realCar->load('perfume');
                $car['perfume_id'] = $realCar->perfume_id;
                $car['perfume_name'] = $realCar->perfume?->name;
                $car['perfume_hue'] = $realCar->perfume ? (int) $realCar->perfume->hue : 0;
                $car['instructions'] = $realCar->instructions;
                $car['_model'] = $realCar;
            }
        }
        if ($request->has('perfume_id')) {
            $car['perfume_id'] = $request->input('perfume_id') ?: null;
            $realPerfume = $car['perfume_id'] ? DB::table('perfumes')->where('id', (int) $car['perfume_id'])->whereNull('deleted_at')->first() : null;
            $car['perfume'] = $realPerfume ? ['id' => $realPerfume->id, 'name' => $realPerfume->name, 'hue' => (int) $realPerfume->hue] : null;
            if ($realPerfume) {
                $entry = ['id' => $realPerfume->id, 'name' => $realPerfume->name, 'note' => $realPerfume->note, 'hue' => (int) $realPerfume->hue, 'sort' => 0, 'active' => 1, 'cars' => 0];
                $existing = collect($d['perfumes'])->search(fn ($p) => $p['id'] == $realPerfume->id);
                if ($existing === false) {
                    $d['perfumes'][] = $entry;
                } else {
                    $d['perfumes'][$existing] = $entry;
                }
            }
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

        if (!empty($car['real'])) {
            $carId = (int) $car['id'];
            $bookedRows = DB::table('interior_requests')->where('car_id', $carId)->get();
            $bookedDates = $bookedRows->map(fn ($r) => (string) $r->date)->all();
            $usedByMonth = $bookedRows->groupBy(fn ($r) => substr((string) $r->date, 0, 7))->map->count();
            $dates = [];
            $cursor = strtotime($d['today']);
            $count = 0;
            while ($count < 28 && $cursor < strtotime($d['today'] . ' +45 days')) {
                $cursor += 86400;
                $dt = date('Y-m-d', $cursor);
                if (!app(Visits::class)->isServiceDay($dt)) {
                    continue;
                }
                $m = substr($dt, 0, 7);
                $dates[] = [
                    'date' => $dt,
                    'start' => $m . '-01',
                    'end' => date('Y-m-t', strtotime($dt)),
                    'left' => max(0, $quota - (int) ($usedByMonth[$m] ?? 0)),
                    'booked' => in_array($dt, $bookedDates, true),
                ];
                $count++;
            }
            $nowUsed = (int) ($usedByMonth[now()->format('Y-m')] ?? 0);
            return $this->ok([
                'quota' => $quota,
                'suspended' => $suspended,
                'now' => ['left' => max(0, $quota - $nowUsed), 'quota' => $quota, 'end' => date('Y-m-t')],
                'dates' => $dates,
            ]);
        }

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
        ['customer' => $c] = $this->me();
        if (!empty($c['real'])) {
            $car = Car::whereKey((int) $request->input('car_id'))->where('customer_id', $c['id'])->first();
            if (!$car) {
                return $this->fail('Car not found.', 404);
            }
            $carId = $car->id;
            $date = $request->input('date');
            if (DB::table('interior_requests')->where('car_id', $carId)->where('date', $date)->exists()) {
                return $this->fail('That day is already booked.', 422);
            }
            if (!app(Visits::class)->isServiceDay($date)) {
                return $this->fail('We do not clean interiors on that day.', 422);
            }
            $quota = (int) ($this->hx()->settings()['interior_quota'] ?? 4);
            $used = DB::table('interior_requests')->where('car_id', $carId)
                ->where('date', 'like', substr($date, 0, 7) . '%')->count();
            if ($used >= $quota) {
                return $this->fail('This month’s interior allowance is used up.', 422);
            }
            DB::table('interior_requests')->insert([
                'car_id' => $carId, 'date' => $date, 'created_at' => now(), 'updated_at' => now(),
            ]);
            Visit::where('car_id', $carId)->whereDate('date', $date)->where('kind', 'daily')
                ->where('status', 'scheduled')->update(['interior_due' => true]);
        }
        return $this->ok(['message' => 'Interior clean booked. Keep your keys available that day.']);
    }

    /* ============================== PARTNERS / PASS ============================== */

    public function partners(Request $request)
    {
        $enabled = (int) ($this->hx()->settings()['qr_discounts'] ?? 0) === 1;
        $items = Partner::where('active', true)->orderBy('sort')->orderBy('name')->get()
            ->map(fn ($p) => [
                'id' => $p->id,
                'name' => $p->name,
                'kind' => $p->kind,
                'offer' => $p->offer,
                'area' => $p->area,
                'details' => $p->details,
                'phone' => $p->phone,
                'map_url' => $p->map_url,
            ])->values();
        return $this->ok(['enabled' => $enabled, 'items' => $items]);
    }

    public function pass(Request $request, $id)
    {
        $user = Auth::user();
        if (!(int) ($this->hx()->settings()['qr_discounts'] ?? 0)) {
            return $this->fail('Partner discounts are coming soon.', 409);
        }
        $partner = Partner::where('active', true)->find((int) $id);
        if (!$partner) {
            return $this->fail('This partner offer is no longer available.', 404);
        }

        $customer = Customer::where('user_id', $user->id)->first();
        $plates = $customer
            ? Car::where('customer_id', $customer->id)->where('active', true)->orderBy('id')->pluck('plate')->all()
            : [];
        $valid = $user->status === 'active'
            && $customer
            && $customer->sub_end
            && $customer->sub_end->gte(now()->toDateString());

        if ($valid && !PerkUse::where('partner_id', $partner->id)
            ->where('customer_id', $user->id)
            ->where('created_at', '>=', now()->subMinutes(30)->toDateTimeString())
            ->exists()) {
            PerkUse::create(['partner_id' => $partner->id, 'customer_id' => $user->id, 'created_at' => now()]);
        }
        $uses = (int) PerkUse::where('partner_id', $partner->id)->where('customer_id', $user->id)->count();

        return $this->ok([
            'partner' => ['name' => $partner->name, 'area' => $partner->area, 'offer' => $partner->offer],
            'member' => [
                'name' => $user->name,
                'plates' => $plates,
                'valid' => $valid,
                'sub_end' => $customer?->sub_end?->toDateString(),
                'since' => $customer?->sub_start?->toDateString(),
            ],
            'uses' => $uses,
        ]);
    }

    /* ============================== BILLING ============================== */

    public function billing(Request $request)
    {
        ['d' => $d, 'customer' => $c, 'user' => $user] = $this->me();
        $invoices = $this->invoicesFor($c, $d);
        $sub = $this->subscription($c, $d, $invoices);
        if (!empty($c['real'])) {
            $b = app(\App\Services\Billing::class);
            // Ensure a referral code exists, like the original billing endpoint.
            $custRow = Customer::where('user_id', $user->id)->first();
            if ($custRow && !$custRow->referral_code) {
                $base = strtoupper(preg_replace('/[^A-Za-z]/', '', explode(' ', $user->name)[0])) ?: 'HEX';
                $code = substr($base, 0, 6) . random_int(10, 99);
                $custRow->update(['referral_code' => $code]);
                $c['referral_code'] = $code;
            }
            return $this->ok([
                'subscription' => array_merge($sub, [
                    'plan' => $b->planName($c['id']),
                    'price' => $b->monthlyPrice($c['id']),
                    'cars' => $b->activeCarCount($c['id']),
                    'auto_renew' => (bool) $custRow->auto_renew,
                ]),
                'invoices' => $invoices,
                'business' => $this->hx()->business(),
                'methods' => $this->hx()->methods(),
                'referral_code' => $c['referral_code'],
                'referrals' => (int) Customer::where('referred_by', $user->id)->count(),
            ]);
        }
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
        if (!empty($c['real'])) {
            $inv = DB::table('invoices')->where('id', (int) $id)
                ->where('customer_id', $c['id'])->where('status', '!=', 'void')->first();
            if (!$inv) {
                return $this->fail('Invoice not found.', 404);
            }
            return $this->ok([
                'invoice' => app(\App\Services\Billing::class)->invoiceView($inv),
                'business' => $this->hx()->business(),
                'methods' => $this->hx()->methods(),
            ]);
        }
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
}
