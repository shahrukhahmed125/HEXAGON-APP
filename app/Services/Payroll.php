<?php

namespace App\Services;

use App\Models\Advance;
use App\Models\Employee;
use App\Models\Payslip;
use Illuminate\Support\Facades\DB;

/**
 * Monthly pay for one employee: what was earned, deductions, advances and
 * the payslip overlay (paid status, admin adjustments, final-salary override).
 * Shared by the admin payroll screens and the employee's own profile.
 */
class Payroll
{
    public function __construct(private HxDemo $hx) {}

    private function settings(): array
    {
        return $this->hx->settings();
    }

    /** Advances booked against an employee, newest first. */
    public function advancesFor(int $employeeId)
    {
        return Advance::where('employee_id', $employeeId)->orderByDesc('paid_on')->orderByDesc('id')->get();
    }

    public function advancesForMonth(int $employeeId, string $month)
    {
        return Advance::where('employee_id', $employeeId)->where('deduct_month', $month)
            ->orderBy('paid_on')->get();
    }

    public function payslip(Employee $emp, string $month): ?Payslip
    {
        return Payslip::where('employee_id', $emp->id)->where('month', $month)->first();
    }

    /**
     * The payroll line for one employee and month, in the shape the admin
     * payroll table and the payslip sheet consume.
     */
    public function line(Employee $emp, string $month, ?string $by = null): array
    {
        $u = $emp->user;
        $s = $this->settings();
        $uid = $u->id;

        $monthVisits = DB::table('visits')->where('employee_id', $uid)
            ->where('date', 'like', $month . '%')->where('status', 'done')->get(['id', 'car_id', 'rating', 'rating_note', 'date']);
        $washes = $emp->kind === 'supervisor' ? 0 : $monthVisits->count();
        $daysWorked = DB::table('attendance')->where('employee_id', $uid)
            ->where('date', 'like', $month . '%')->whereNotNull('in_at')->distinct()->count('date');
        $rated = $monthVisits->whereNotNull('rating');
        $ratingCount = $rated->count();
        $ratingAvg = $ratingCount ? round($rated->avg('rating'), 2) : null;

        $offs = DB::table('leaves')->where('employee_id', $uid)->where('status', 'approved')
            ->where('date', 'like', $month . '%')->count();
        $complaints = 0;
        $lates = 0;

        $advances = $this->advancesForMonth($emp->id, $month);
        $advancesTotal = (float) $advances->sum('amount');

        $perCar = (int) ($s['pay_per_car'] ?? 400);
        $perReview = (int) ($s['pay_per_review'] ?? 50);
        $offRate = (int) ($s['deduct_off'] ?? 800);

        $earnCars = $washes * $perCar;
        $earnReviews = $ratingCount * $perReview;
        $dedOffs = $offs * $offRate;
        $deductions = $dedOffs;
        $earn = $emp->kind === 'supervisor' ? (float) $emp->salary : ($earnCars + $earnReviews);
        $computed = max(0, $earn - $deductions - $advancesTotal);

        $lines = [];
        if ($emp->kind === 'supervisor') {
            $lines[] = ['label' => 'Monthly salary', 'amount' => $earn, 'type' => 'earn', 'key' => 'salary', 'detail' => 'Fixed monthly pay.'];
        } else {
            if ($earnCars > 0) {
                $plates = DB::table('visits')->join('cars', 'cars.id', '=', 'visits.car_id')
                    ->where('visits.employee_id', $uid)->where('visits.date', 'like', $month . '%')->where('visits.status', 'done')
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
        if ($advancesTotal > 0) {
            $notes = $advances->pluck('note')->filter()->implode('; ');
            $lines[] = ['label' => 'Salary advance' . ($advances->count() > 1 ? 's' : ''), 'amount' => -$advancesTotal, 'type' => 'advance', 'key' => 'advance', 'detail' => $notes !== '' ? $notes : null];
        }

        $breakdown = [
            'lines' => $lines, 'earn' => $earn, 'deductions' => $deductions,
            'advances' => $advancesTotal, 'computed' => $computed, 'override' => null,
            'counts' => ['complaints' => $complaints, 'offs' => $offs, 'lates' => $lates, 'cars' => $washes, 'reviews' => $ratingCount],
        ];

        // Payslip overlay: admin adjustments and a final-salary override persist here.
        $payslip = $this->payslip($emp, $month);
        $status = 'open';
        $paidAt = null;
        $method = null;
        $extraDeductions = 0;
        if ($payslip) {
            $status = $payslip->status;
            $paidAt = $payslip->paid_at?->toDateTimeString();
            $method = $payslip->method;
            $extra = $payslip->extra_lines ?? [];
            foreach ($extra as $x) {
                $breakdown['lines'][] = $x;
                $extraDeductions += -(float) ($x['amount'] ?? 0);
            }
            $extraSum = array_sum(array_map(fn ($x) => (float) ($x['amount'] ?? 0), $extra));
            if ($extraSum != 0) {
                $breakdown['computed'] = max(0, $computed + $extraSum);
            }
            $breakdown['deductions'] = max(0, $deductions + $extraDeductions);
            if ($payslip->override) {
                $breakdown['override'] = $payslip->override;
                $breakdown['computed'] = (float) $payslip->override['amount'];
            }
        }

        $net = $breakdown['override'] ? (float) $breakdown['override']['amount'] : max(0, $breakdown['computed']);

        return [
            'employee_id' => $emp->id, 'name' => $u->name, 'code' => $emp->code,
            'month' => $month, 'status' => $status, 'paid_at' => $paidAt, 'method' => $method,
            'net' => $net, 'days_worked' => $daysWorked, 'washes' => $washes,
            'rating_avg' => $ratingAvg, 'rating_count' => $ratingCount,
            'deductions' => $breakdown['deductions'],
            'advances' => $advancesTotal,
            'counts' => ['complaints' => $complaints, 'offs' => $offs, 'lates' => $lates, 'cars' => $washes, 'reviews' => $ratingCount],
            'breakdown' => $breakdown,
        ];
    }

    /** Record an advance against an employee for a future pay month. */
    public function addAdvance(Employee $emp, float $amount, string $paidOn, string $month, ?string $note): Advance
    {
        return Advance::create([
            'employee_id' => $emp->id,
            'amount' => $amount,
            'paid_on' => $paidOn,
            'deduct_month' => $month,
            'note' => $note,
        ]);
    }

    /** Apply an admin adjustment / override and persist it on the payslip. */
    public function adjust(Employee $emp, string $month, string $kind, array $input, string $by): array
    {
        $payslip = $this->payslip($emp, $month) ?? new Payslip(['employee_id' => $emp->id, 'month' => $month, 'status' => 'open']);
        if ($payslip->status === 'paid') {
            return ['error' => 'This month is paid. Reopen it before changing the pay.'];
        }
        $extra = $payslip->extra_lines ?? [];
        $override = $payslip->override;

        if ($kind === 'deduct' || $kind === 'add') {
            $amount = (float) ($input['amount'] ?? 0);
            $signed = $kind === 'deduct' ? -abs($amount) : abs($amount);
            $extra[] = [
                'label' => $input['reason'] ?? ($kind === 'deduct' ? 'Deduction' : 'Extra pay'),
                'amount' => $signed, 'type' => 'deduct', 'adjustment' => 1,
                'detail' => $input['reason'] ?? null,
            ];
        } elseif ($kind === 'override') {
            $override = ['by' => $by, 'at' => now()->toDateString(), 'reason' => $input['reason'] ?? 'Final salary', 'amount' => (float) ($input['amount'] ?? 0)];
        } elseif ($kind === 'clear_override') {
            $override = null;
        } else {
            return ['error' => 'Unknown adjustment.'];
        }

        $payslip->extra_lines = $extra;
        $payslip->override = $override;
        $payslip->save();

        return ['line' => $this->line($emp, $month)];
    }

    public function markPaid(Employee $emp, string $month, string $method): array
    {
        $line = $this->line($emp, $month);
        $payslip = $this->payslip($emp, $month) ?? new Payslip(['employee_id' => $emp->id, 'month' => $month]);
        $payslip->status = 'paid';
        $payslip->paid_at = now();
        $payslip->method = $method;
        $payslip->save();
        return ['line' => $this->line($emp->fresh(['user']), $month)];
    }

    public function reopen(Employee $emp, string $month): array
    {
        $payslip = $this->payslip($emp, $month);
        if ($payslip) {
            $payslip->status = 'open';
            $payslip->paid_at = null;
            $payslip->save();
        }
        return ['line' => $this->line($emp->fresh(['user']), $month)];
    }
}
