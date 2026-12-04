<?php

namespace App\Services;

use App\Models\Car;
use App\Models\Perfume;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Support\Facades\DB;

/**
 * Real visit pipeline: generates scheduled visit rows for eligible cars on
 * service days and shapes them for the employee/supervisor/customer apps.
 */
class Visits
{
    public function __construct(private HxDemo $hx) {}

    private function fileUrl($id): ?string
    {
        return $id ? route('file.show', (int) $id) : null;
    }

    public function isServiceDay(string $date): bool
    {
        $s = $this->hx->settings();
        $dow = (int) date('N', strtotime($date));
        $days = array_map('intval', array_filter(array_map('trim', explode(',', (string) ($s['service_days'] ?? '1,2,3,4,5,6')))));
        $holidays = array_filter(array_map('trim', explode(',', (string) ($s['holidays'] ?? ''))));
        return in_array($dow, $days, true) && !in_array($date, $holidays, true);
    }

    /**
     * Make sure every car due on $date has a visit row, keeping untouched rows
     * in step with slot/team/interior changes. Past dates are never generated;
     * untouched past rows become "missed".
     */
    public function ensure(string $date): void
    {
        $today = now()->toDateString();
        Visit::whereDate('date', '<', $today)->whereIn('status', ['scheduled', 'in_progress'])->update(['status' => 'missed']);
        if ($date < $today) {
            return;
        }
        if (!$this->isServiceDay($date)) {
            Visit::whereDate('date', $date)->where('kind', 'daily')->where('status', 'scheduled')->delete();
            return;
        }

        $cars = Car::with(['customer.user', 'team', 'site'])
            ->where('active', true)
            ->whereHas('customer.user', fn ($q) => $q->where('status', 'active'))
            ->whereHas('customer', function ($q) use ($date) {
                $q->where(fn ($q2) => $q2->whereNull('sub_start')->orWhere('sub_start', '<=', $date))
                    ->where('sub_end', '>=', $date);
            })
            ->where(function ($q) {
                $q->whereNull('site_id')->orWhereHas('site', fn ($s) => $s->where('active', true));
            })
            ->get();

        $ids = [];
        $interiorDates = DB::table('interior_requests')
            ->whereIn('car_id', $cars->pluck('id'))
            ->where('date', $date)
            ->pluck('car_id')
            ->all();
        $overrides = DB::table('slot_overrides')
            ->whereIn('car_id', $cars->pluck('id'))
            ->where('date', $date)
            ->pluck('slot', 'car_id');

        foreach ($cars as $car) {
            $ids[] = $car->id;
            $slot = $overrides[$car->id] ?? $car->slot;
            $visit = Visit::firstOrNew(['car_id' => $car->id, 'date' => $date, 'kind' => 'daily']);
            if ($visit->exists && $visit->status !== 'scheduled') {
                continue;
            }
            $visit->fill([
                'slot' => $slot ?: '08:00',
                'team_id' => $car->team_id,
                'status' => 'scheduled',
                'interior_due' => in_array($car->id, $interiorDates, true),
            ])->save();
        }

        Visit::whereDate('date', $date)->where('kind', 'daily')->where('status', 'scheduled')
            ->whereNotIn('car_id', $ids ?: [0])
            ->delete();
    }

    /** The real visit row for a car on a date (null when none was ever planned). */
    public function forCarOn(int $carId, string $date): ?Visit
    {
        if ($date >= now()->toDateString()) {
            $this->ensure($date);
        }
        return Visit::with(['car.customer.user', 'car.team', 'car.site', 'employee'])
            ->where('car_id', $carId)->whereDate('date', $date)->where('kind', 'daily')
            ->first();
    }

    /** All daily visits for a team on a date, employee-item shaped. */
    public function forTeamDay(int $teamId, string $date): array
    {
        if ($date >= now()->toDateString()) {
            $this->ensure($date);
        }
        $visits = Visit::with(['car.customer.user', 'car.team', 'car.site', 'employee'])
            ->whereDate('date', $date)->where('kind', 'daily')
            ->where(fn ($q) => $q->where('team_id', $teamId)->orWhereHas('car', fn ($c) => $c->where('team_id', $teamId)))
            ->orderBy('slot')->orderBy('id')
            ->get();
        return $visits->map(fn (Visit $v) => $this->employeeItem($v))->all();
    }

    /* ============================== SHAPES ============================== */

    private function perfumeOut(?int $perfumeId): ?array
    {
        if (!$perfumeId) {
            return null;
        }
        $p = Perfume::find($perfumeId);
        return $p ? ['id' => $p->id, 'name' => $p->name, 'hue' => (int) $p->hue] : null;
    }

    private function interiorInfo(Visit $v): array
    {
        $car = $v->car;
        $last = Visit::where('car_id', $car->id)->where('interior_done', true)
            ->whereNotNull('finished_at')->orderByDesc('date')->value('date');
        $lastDate = $last ? (string) $last : ($car->last_interior ? $car->last_interior->toDateString() : null);
        $daysSince = $lastDate ? (int) ((strtotime(now()->toDateString()) - strtotime($lastDate)) / 86400) : null;
        $next = DB::table('interior_requests')->where('car_id', $car->id)
            ->where('date', '>=', now()->toDateString())->orderBy('date')->value('date');
        return [
            'days_since' => $daysSince,
            'next' => $next,
        ];
    }

    private function visitArray(Visit $v): array
    {
        return [
            'id' => $v->id,
            'date' => $v->date->toDateString(),
            'slot' => $v->slot,
            'slot_label' => $v->slot ? $this->hx->slotLabel($v->slot) : null,
            'status' => $v->status,
            'kind' => $v->kind === 'night' ? 'night' : 'daily',
            'interior_due' => (bool) $v->interior_due,
            'interior_done' => $v->interior_done === null ? null : (bool) $v->interior_done,
            'interior_note' => $v->interior_note,
            'employee' => $v->employee?->name,
            'employee_id' => $v->employee_id,
            'started_at' => $v->started_at?->format('Y-m-d H:i:s'),
            'finished_at' => $v->finished_at?->format('Y-m-d H:i:s'),
            'arrived_at' => $v->arrived_at?->format('Y-m-d H:i:s'),
            'before' => $this->fileUrl($v->before_photo),
            'after' => $this->fileUrl($v->after_photo),
            'absent' => $this->fileUrl($v->absent_photo),
            'note' => $v->note,
            'rating' => $v->rating,
            'rating_note' => $v->rating_note,
            'rated_at' => $v->rated_at?->format('Y-m-d H:i:s'),
        ];
    }

    private function carArray(Visit $v): array
    {
        $car = $v->car;
        return [
            'id' => $car->id,
            'plate' => $car->plate,
            'name' => trim($car->make . ' ' . $car->model),
            'make' => $car->make,
            'model' => $car->model,
            'body_type' => $car->body_type,
            'body_label' => $car->body_type,
            'color' => $car->color,
            'year' => $car->year,
            'photo' => $this->fileUrl($car->photo),
            'parking' => $car->parking,
            'site' => $car->site?->name,
            'site_id' => $car->site_id,
            'team' => $car->team?->name,
            'team_id' => $car->team_id,
            'slot' => $car->slot,
            'slot_label' => $car->slot ? $this->hx->slotLabel($car->slot) : null,
            'instructions' => $car->instructions,
            'perfume' => $this->perfumeOut($car->perfume_id),
            'perfume_id' => $car->perfume_id,
            'interior' => $this->interiorInfo($v),
        ];
    }

    /** Employee/supervisor job item: {visit, car, customer, night, pressure_open, pressure}. */
    public function employeeItem(Visit $v): array
    {
        $s = $this->hx->settings();
        $car = $v->car;
        $customerUser = $car->customer?->user;
        $month = now()->format('Y-m');
        $used = DB::table('pressure_recs')->where('car_id', $car->id)
            ->where('status', '!=', 'cancelled')
            ->where('created_at', '>=', $month . '-01')->count();
        return [
            'visit' => $this->visitArray($v),
            'car' => $this->carArray($v),
            'customer' => [
                'first' => $customerUser ? explode(' ', $customerUser->name)[0] : 'Customer',
                'area' => $car->customer?->area,
            ],
            'night' => null,
            'pressure_open' => false,
            'pressure' => [
                'on' => (string) ($s['pressure_recs_on'] ?? '1') === '1',
                'left' => max(0, (int) ($s['pressure_monthly'] ?? 4) - $used),
                'limit' => (int) ($s['pressure_monthly'] ?? 4),
            ],
        ];
    }

    /** Customer-facing visit shape (home card, calendar, detail, rating). */
    public function customerVisit(Visit $v, bool $rateable = false): array
    {
        return $this->visitArray($v) + ['car_id' => $v->car_id, 'rateable' => $rateable];
    }

    /** Public access to the shared visit array shape. */
    public function visitArrayPublic(Visit $v): array
    {
        return $this->visitArray($v);
    }

    public function employeeName(?int $userId): ?string
    {
        return $userId ? User::where('id', $userId)->value('name') : null;
    }
}
