<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Invoices, receipts, subscription periods and late-payment rules.
 * Ported from the original PHP api/lib/billing.php.
 *
 * NOTE: in this schema invoices.customer_id and cars.customer_id both
 * reference customers.id (the customers table PK), while notifications
 * and users reference users.id.
 */
class Billing
{
    public function __construct(private HxDemo $hx) {}

    private function settings(): array
    {
        return $this->hx->settings();
    }

    public function methods(): array
    {
        return $this->hx->methods();
    }

    /* ---------- Pricing ---------- */

    public function activeCarCount(int $customerId): int
    {
        return (int) DB::table('cars')->where('customer_id', $customerId)->where('active', true)->count();
    }

    public function monthlyPrice(int $customerId): int
    {
        $fee = DB::table('customers')->where('id', $customerId)->value('monthly_fee');
        if ($fee !== null && (int) $fee > 0) {
            return (int) $fee;
        }
        $n = max(1, $this->activeCarCount($customerId));
        $prices = $this->settings()['plan_prices'] ?? ['1' => 4500, '2' => 8000, '3' => 10500];
        if (isset($prices[(string) $n])) {
            return (int) $prices[(string) $n];
        }
        return (int) ($prices['3'] ?? 10000) + ($n - 3) * (int) ($this->settings()['extra_car_price'] ?? 3500);
    }

    public function planName(int $customerId): string
    {
        $n = max(1, $this->activeCarCount($customerId));
        return 'Premium Subscription, ' . ($n === 1 ? '1 car' : $n . ' cars');
    }

    /* ---------- Late-payment rules ---------- */

    public function lateRules(): array
    {
        $s = $this->settings();
        return [
            'fee' => max(0, (int) ($s['late_fee'] ?? 500)),
            'every' => max(1, (int) ($s['late_fee_days'] ?? 5)),
            'suspend' => max(1, (int) ($s['suspend_after_days'] ?? 12)),
        ];
    }

    public function suspendDate(object $inv, array $rules): string
    {
        $byDue = Carbon::parse($inv->due_date)->addDays($rules['suspend'] + 1)->toDateString();
        $byNotice = $inv->overdue_notified_at
            ? Carbon::parse($inv->overdue_notified_at)->addDays(3)->toDateString()
            : now()->addDays(3)->toDateString();
        return max($byDue, $byNotice);
    }

    /** Adds one late fine as an item line, mirroring the original add_late_fee. */
    private function addLateFee(object $inv, int $n, array $rules): object
    {
        $items = json_decode((string) $inv->items, true) ?: [];
        $items[] = [
            'label' => 'Late Payment Penalty: A fine of Rs ' . number_format($rules['fee']) . ' applies every ' . $rules['every'] . ' days an invoice stays unpaid.',
            'amount' => $rules['fee'],
            'fee' => true,
        ];
        $subtotal = array_sum(array_map(fn ($it) => (int) ($it['amount'] ?? 0), $items));
        DB::table('invoices')->where('id', $inv->id)->update([
            'items' => json_encode($items, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'subtotal' => $subtotal,
            'total' => max(0, $subtotal - (int) $inv->discount),
            'amount' => max(0, $subtotal - (int) $inv->discount),
            'penalties' => $n,
            'updated_at' => now(),
        ]);
        return DB::table('invoices')->where('id', $inv->id)->first();
    }

    /**
     * Daily overdue rules, run lazily: overdue notice once, a fine every N days,
     * suspension after the grace period. Mirrors the original cron_overdue().
     */
    public function cronOverdue(): array
    {
        $rules = $this->lateRules();
        $today = now()->toDateString();
        $done = ['notices' => 0, 'fines' => 0, 'suspended' => 0];
        $rows = DB::table('invoices')
            ->join('customers', 'customers.id', '=', 'invoices.customer_id')
            ->join('users', 'users.id', '=', 'customers.user_id')
            ->where('invoices.status', 'unpaid')->where('invoices.due_date', '<', $today)
            ->where('users.status', '!=', 'disabled')
            ->orderBy('invoices.due_date')
            ->get(['invoices.*', 'customers.user_id as uid', 'customers.suspended_at as cust_suspended']);
        foreach ($rows as $inv) {
            $cid = (int) $inv->customer_id;
            $uid = (int) $inv->uid;
            if (!$inv->overdue_notified_at) {
                DB::table('invoices')->where('id', $inv->id)->update(['overdue_notified_at' => now()]);
                $inv->overdue_notified_at = now();
                $fineText = $rules['fee'] ? ' A fine of Rs ' . number_format($rules['fee']) . ' applies for every ' . $rules['every'] . ' days the payment stays late.' : '';
                Notifier::to($uid, 'billing', 'Payment overdue: invoice ' . $inv->number,
                    'Invoice ' . $inv->number . ' for Rs ' . number_format((int) $inv->total) . ' was due ' . Carbon::parse($inv->due_date)->format('j M') . '.' . $fineText
                    . ' Unless it is paid, daily service is suspended on ' . Carbon::parse($this->suspendDate($inv, $rules))->format('j M') . '.',
                    'billing/' . $inv->id);
                $done['notices']++;
            }
            $wasSuspended = (bool) ($inv->cust_suspended ?? null);
            if ($rules['fee'] && !(int) $inv->fees_waived) {
                $due = intdiv(max(0, (int) ((strtotime(now()->toDateString()) - strtotime(Carbon::parse($inv->overdue_notified_at)->toDateString())) / 86400)), $rules['every']);
                while ((int) $inv->penalties < $due) {
                    $inv = $this->addLateFee($inv, (int) $inv->penalties + 1, $rules);
                    $done['fines']++;
                    if ((int) $inv->penalties === $due) {
                        Notifier::to($uid, 'billing', 'Late payment fine added: Rs ' . number_format($rules['fee']),
                            'Invoice ' . $inv->number . ' is now Rs ' . number_format((int) $inv->total) . ', including Rs ' . number_format((int) $inv->penalties * $rules['fee']) . ' in late payment fines. Pay in full to stop further fines.',
                            'billing/' . $inv->id);
                    }
                }
            }
            if (!$wasSuspended && $today >= $this->suspendDate($inv, $rules)) {
                DB::table('customers')->where('id', $cid)->update(['suspended_at' => now()]);
                Notifier::to($uid, 'billing', 'Daily service suspended',
                    'Invoice ' . $inv->number . ' has been overdue since ' . Carbon::parse($inv->due_date)->format('j M') . ', so your daily service is suspended. Pay Rs ' . number_format((int) $inv->total) . ' in full to turn it back on.',
                    'billing/' . $inv->id);
                $done['suspended']++;
            }
        }
        return $done;
    }

    /** What a customer owes late, for the banner and the admin screens. */
    public function overdueInfo(int $customerId): ?array
    {
        $rows = DB::table('invoices')->where('customer_id', $customerId)
            ->where('status', 'unpaid')->where('due_date', '<', now()->toDateString())
            ->orderBy('due_date')->get();
        if ($rows->isEmpty()) {
            return null;
        }
        $rules = $this->lateRules();
        $first = $rows->first();
        $fines = $rows->sum(fn ($r) => (int) $r->penalties * $rules['fee']);
        $suspended = DB::table('customers')->where('id', $customerId)->value('suspended_at');
        $nextFine = $first->overdue_notified_at && $rules['fee'] && !(int) $first->fees_waived
            ? Carbon::parse($first->overdue_notified_at)->addDays(((int) $first->penalties + 1) * $rules['every'])->toDateString()
            : null;
        return [
            'invoice_id' => (int) $first->id,
            'number' => $first->number,
            'due_date' => (string) $first->due_date,
            'days' => (int) ((strtotime(now()->toDateString()) - strtotime($first->due_date)) / 86400),
            'total' => (int) $rows->sum('total'),
            'fines' => (int) $fines,
            'fee' => $rules['fee'],
            'every' => $rules['every'],
            'next_fine' => $nextFine,
            'suspend_on' => $suspended ? null : $this->suspendDate($first, $rules),
            'suspended_at' => $suspended ? Carbon::parse($suspended)->toDateString() : null,
        ];
    }

    /** Once nothing is overdue, a suspended customer's service comes back. */
    public function reinstateIfSettled(int $customerId, string $why = 'paid'): bool
    {
        $c = DB::table('customers')->where('id', $customerId)->first();
        if (!$c || !$c->suspended_at) {
            return false;
        }
        if ($why === 'paid' && DB::table('invoices')->where('customer_id', $customerId)
            ->where('status', 'unpaid')->where('due_date', '<', now()->toDateString())->exists()) {
            return false;
        }
        DB::table('customers')->where('id', $customerId)->update(['suspended_at' => null]);
        app(Visits::class)->ensure(now()->toDateString());
        app(Visits::class)->ensure(now()->addDay()->toDateString());
        if ($c->user_id) {
            Notifier::to((int) $c->user_id, 'billing', 'Your daily service is back on',
                $why === 'paid'
                    ? 'Thank you for settling your account. Your team is back from your next service day, at your usual time.'
                    : 'HEXAGON has turned your daily service back on. Your team is back from your next service day, at your usual time.',
                'today');
        }
        return true;
    }

    /* ---------- Invoice creation ---------- */

    public function nextInvoiceNumber(): string
    {
        $prefix = preg_replace('/[^A-Z0-9]/', '', strtoupper((string) ($this->settings()['invoice_prefix'] ?? 'HX'))) ?: 'HX';
        $year = date('Y');
        $last = DB::table('invoices')->where('number', 'like', $prefix . '-' . $year . '-%')
            ->orderByDesc('id')->value('number');
        $n = $last ? ((int) substr($last, strrpos($last, '-') + 1)) + 1 : 1;
        return sprintf('%s-%s-%04d', $prefix, $year, $n);
    }

    /** Create an invoice. $items = [['label'=>..,'amount'=>..]]; empty → one plan line. */
    public function createInvoice(int $customerId, array $opts = []): object
    {
        $customer = DB::table('customers')->join('users', 'users.id', '=', 'customers.user_id')
            ->where('customers.id', $customerId)->first();
        if (!$customer) {
            abort(404, 'Customer not found.');
        }
        $start = $opts['period_start'] ?? null;
        $end = $opts['period_end'] ?? ($start ? $this->monthPeriodEnd($start) : null);
        $items = $opts['items'] ?? [];
        if (!$items) {
            $plates = DB::table('cars')->where('customer_id', $customerId)->where('active', true)
                ->orderBy('id')->pluck('plate')->implode(', ');
            $label = $this->planName($customerId);
            if ($start && $end) {
                $label .= ', ' . Carbon::parse($start)->format('j M') . ' to ' . Carbon::parse($end)->format('j M Y');
            }
            if ($plates) {
                $label .= ' (' . $plates . ')';
            }
            $items = [['label' => $label, 'amount' => $this->monthlyPrice($customerId)]];
        }
        $clean = [];
        $subtotal = 0;
        foreach ($items as $it) {
            $label = trim((string) ($it['label'] ?? ''));
            $amount = (int) round((float) ($it['amount'] ?? 0));
            if ($label === '') {
                continue;
            }
            $clean[] = ['label' => mb_substr($label, 0, 200), 'amount' => $amount];
            $subtotal += $amount;
        }
        if (!$clean) {
            throw new \InvalidArgumentException('Add at least one line to the invoice.');
        }
        $discount = max(0, min($subtotal, (int) ($opts['discount'] ?? 0)));
        $issue = $opts['issue_date'] ?? now()->toDateString();
        $due = $opts['due_date'] ?? ($start ? Carbon::parse($start)->subDay()->toDateString() : $issue);
        if ($due < $issue) {
            $due = $issue;
        }
        $id = DB::table('invoices')->insertGetId([
            'number' => $this->nextInvoiceNumber(),
            'customer_id' => $customerId,
            'issue_date' => $issue,
            'due_date' => $due,
            'period_start' => $start,
            'period_end' => $end,
            'items' => json_encode($clean, JSON_UNESCAPED_UNICODE),
            'subtotal' => $subtotal,
            'discount' => $discount,
            'discount_note' => $opts['discount_note'] ?? null,
            'total' => $subtotal - $discount,
            'amount' => $subtotal - $discount,
            'status' => 'unpaid',
            'note' => $opts['note'] ?? null,
            'auto' => !empty($opts['auto']) ? 1 : 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        return DB::table('invoices')->where('id', $id)->first();
    }

    /** Issue + notify the customer (email is logged, not sent — no SMTP configured). */
    public function issueInvoice(int $customerId, array $opts = []): object
    {
        $inv = $this->createInvoice($customerId, $opts);
        $uid = (int) DB::table('customers')->where('id', $customerId)->value('user_id');
        if (!empty($opts['auto']) && $inv->period_start) {
            $ends = DB::table('customers')->where('id', $customerId)->value('sub_end');
            Notifier::to($uid, 'renewal',
                'Your plan renews on ' . Carbon::parse($inv->period_start)->format('l j M'),
                'Your current month ends ' . Carbon::parse((string) $ends)->format('l j M') . '. Invoice ' . $inv->number . ' for Rs ' . number_format((int) $inv->total) . ' is ready. Pay in advance and your daily clean carries on without a gap.',
                'billing/' . $inv->id);
            DB::table('customers')->where('id', $customerId)->update(['reminded_for' => $ends]);
        } else {
            Notifier::to($uid, 'invoice', 'New invoice: Rs ' . number_format((int) $inv->total),
                'Invoice ' . $inv->number . ' is due ' . Carbon::parse($inv->due_date)->format('j M') . '. Tap to see how to pay.',
                'billing/' . $inv->id);
        }
        return $inv;
    }

    /* ---------- Payments ---------- */

    /** Record a payment, extend the subscription and notify the customer. */
    public function markInvoicePaid(int $invoiceId, string $method, string $ref = '', ?string $paidOn = null): object
    {
        $inv = DB::table('invoices')->where('id', $invoiceId)->first();
        if (!$inv) {
            abort(404, 'Invoice not found.');
        }
        if ($inv->status === 'paid') {
            abort(409, 'This invoice is already marked as paid.');
        }
        if ($inv->status === 'void') {
            abort(409, 'This invoice was cancelled. Create a new one instead.');
        }
        $paidAt = ($paidOn && strtotime($paidOn) ? $paidOn : now()->toDateString()) . ' ' . now()->format('H:i:s');
        DB::transaction(function () use ($inv, $method, $ref, $paidAt) {
            DB::table('invoices')->where('id', $inv->id)->update([
                'status' => 'paid', 'method' => $method, 'pay_ref' => $ref ?: null, 'paid_at' => $paidAt, 'updated_at' => now(),
            ]);
            if ($inv->period_start && $inv->period_end) {
                $c = DB::table('customers')->where('id', $inv->customer_id)->first();
                $newEnd = (!$c->sub_end || $inv->period_end > $c->sub_end) ? $inv->period_end : $c->sub_end;
                $newStart = $c->sub_start ?: $inv->period_start;
                DB::table('customers')->where('id', $inv->customer_id)
                    ->update(['sub_start' => $newStart, 'sub_end' => $newEnd]);
            }
        });
        $inv = DB::table('invoices')->where('id', $invoiceId)->first();
        $this->reinstateIfSettled((int) $inv->customer_id);
        $uid = (int) DB::table('customers')->where('id', $inv->customer_id)->value('user_id');
        if ($uid) {
            Notifier::to($uid, 'receipt', 'Payment received, thank you',
                'Rs ' . number_format((int) $inv->total) . ' for invoice ' . $inv->number . '. Your receipt is in Billing.',
                'billing/' . $inv->id);
        }
        app(Visits::class)->ensure(now()->toDateString());
        app(Visits::class)->ensure(now()->addDay()->toDateString());
        return $inv;
    }

    public function waiveLateFees(int $invoiceId): object
    {
        $inv = DB::table('invoices')->where('id', $invoiceId)->first();
        if (!$inv || $inv->status !== 'unpaid') {
            abort(409, 'Only unpaid invoices can have their fines waived.');
        }
        $items = array_values(array_filter(json_decode((string) $inv->items, true) ?: [], fn ($it) => empty($it['fee'])));
        $subtotal = array_sum(array_map(fn ($it) => (int) ($it['amount'] ?? 0), $items));
        DB::table('invoices')->where('id', $inv->id)->update([
            'items' => json_encode($items, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'subtotal' => $subtotal,
            'total' => max(0, $subtotal - (int) $inv->discount),
            'amount' => max(0, $subtotal - (int) $inv->discount),
            'penalties' => 0,
            'fees_waived' => true,
            'updated_at' => now(),
        ]);
        $inv = DB::table('invoices')->where('id', $invoiceId)->first();
        $uid = (int) DB::table('customers')->where('id', $inv->customer_id)->value('user_id');
        if ($uid) {
            Notifier::to($uid, 'billing', 'Late payment fines removed',
                'Invoice ' . $inv->number . ' is now Rs ' . number_format((int) $inv->total) . '.', 'billing/' . $inv->id);
        }
        return $inv;
    }

    /* ---------- Sharing ---------- */

    private function shareSecret(): string
    {
        $secret = (string) ($this->settings()['share_secret'] ?? '');
        if ($secret === '') {
            $secret = bin2hex(random_bytes(24));
            Cache::put('hx_admin_settings', array_merge($this->settings(), ['share_secret' => $secret]));
        }
        return $secret;
    }

    public function invoiceToken(object $inv): string
    {
        return substr(hash_hmac('sha256', $inv->id . '|' . $inv->number, $this->shareSecret()), 0, 24);
    }

    public function invoicePublicUrl(object $inv): string
    {
        return route('invoice.public', ['number' => $inv->number, 't' => $this->invoiceToken($inv)]);
    }

    public function invoiceWaText(object $inv, ?User $cust = null): string
    {
        if (!$cust) {
            $uid = DB::table('customers')->where('id', $inv->customer_id)->value('user_id');
            $cust = $uid ? User::find($uid) : null;
        }
        $first = explode(' ', trim((string) ($cust->name ?? '')))[0];
        $items = json_decode((string) $inv->items, true) ?: [];
        $what = $inv->period_start
            ? Carbon::parse($inv->period_start)->format('j M') . ' to ' . Carbon::parse($inv->period_end)->format('j M Y')
            : ($items[0]['label'] ?? '');
        $link = $this->invoicePublicUrl($inv);
        $b = $this->hx->business();
        if ($inv->status === 'paid') {
            return "Hi {$first}, thank you! We received Rs " . number_format((int) $inv->total) . " for HEXAGON invoice {$inv->number} ({$what}).\n\nYour receipt: {$link}";
        }
        $lines = [
            "Hi {$first}, your HEXAGON invoice is ready.",
            '',
            "Invoice: {$inv->number}",
            'Amount: Rs ' . number_format((int) $inv->total),
            "For: {$what}",
            'Please pay by: ' . Carbon::parse($inv->due_date)->format('D j M'),
            '',
            "View or download: {$link}",
            '',
        ];
        if ($b['pay_bank']) {
            $lines[] = 'Bank transfer: ' . str_replace("\n", ', ', trim($b['pay_bank']));
        }
        if ($b['pay_jazzcash']) {
            $lines[] = 'JazzCash: ' . $b['pay_jazzcash'];
        }
        if ($b['pay_easypaisa']) {
            $lines[] = 'Easypaisa: ' . $b['pay_easypaisa'];
        }
        $lines[] = 'Cash is welcome too.';
        $lines[] = '';
        $lines[] = 'Questions? WhatsApp us at ' . ($b['phone'] ?: $b['whatsapp']);
        return implode("\n", $lines);
    }

    /* ---------- View shape (JS contract) ---------- */

    public function invoiceView(object $inv): array
    {
        $inv = DB::table('invoices')->where('id', $inv->id)->first() ?: $inv;
        $cust = DB::table('customers')->join('users', 'users.id', '=', 'customers.user_id')
            ->where('customers.id', $inv->customer_id)
            ->first(['users.name', 'users.phone', 'users.email', 'customers.address', 'customers.area', 'customers.suspended_at', 'customers.user_id']);
        $overdue = $inv->status === 'unpaid' && $inv->due_date < now()->toDateString();
        $overdueDays = $overdue ? (int) ((strtotime(now()->toDateString()) - strtotime($inv->due_date)) / 86400) : 0;
        $phone = preg_replace('/\D/', '', (string) ($cust->phone ?? ''));
        $phoneLocal = strlen($phone) > 10 ? '0' . substr($phone, -10) : $phone;
        $address = trim((string) ($cust->address ?? ''));
        if ($cust && $cust->area && stripos($address, (string) $cust->area) === false) {
            $address = trim($address . ($address ? ', ' : '') . $cust->area, ', ');
        }
        $user = $cust ? User::find($cust->user_id ?? null) : null;
        return [
            'id' => (int) $inv->id,
            'number' => $inv->number,
            'customer_id' => (int) $inv->customer_id,
            'customer' => [
                'name' => $cust->name ?? '',
                'phone' => $phoneLocal,
                'phone_local' => $phoneLocal,
                'email' => $cust->email ?? '',
                'address' => $address,
            ],
            'issue_date' => (string) $inv->issue_date,
            'due_date' => (string) $inv->due_date,
            'period_start' => $inv->period_start ? (string) $inv->period_start : null,
            'period_end' => $inv->period_end ? (string) $inv->period_end : null,
            'items' => json_decode((string) $inv->items, true) ?: [],
            'subtotal' => (int) $inv->subtotal,
            'discount' => (int) $inv->discount,
            'discount_note' => $inv->discount_note,
            'total' => (int) $inv->total,
            'amount' => (float) ($inv->amount ?? $inv->total),
            'status' => $inv->status,
            'overdue' => $overdue,
            'paid_at' => $inv->paid_at ? substr((string) $inv->paid_at, 0, 19) : null,
            'method' => $inv->method,
            'pay_ref' => $inv->pay_ref,
            'emailed_at' => $inv->emailed_at ? substr((string) $inv->emailed_at, 0, 19) : null,
            'receipt_emailed_at' => $inv->receipt_emailed_at ? substr((string) $inv->receipt_emailed_at, 0, 19) : null,
            'note' => $inv->note,
            'auto' => (int) $inv->auto === 1,
            'wa_sent_at' => $inv->wa_sent_at ? substr((string) $inv->wa_sent_at, 0, 19) : null,
            'penalties' => (int) $inv->penalties,
            'fees_waived' => (int) ($inv->fees_waived ?? 0) === 1,
            'overdue_notified_at' => $inv->overdue_notified_at ? substr((string) $inv->overdue_notified_at, 0, 19) : null,
            'overdue_days' => $overdueDays,
            'suspended_at' => $cust->suspended_at ?? null,
            'public_url' => $this->invoicePublicUrl($inv),
            'wa' => $phone,
            'wa_text' => $this->invoiceWaText($inv, $user),
        ];
    }

    public function monthPeriodEnd(string $start): string
    {
        $d = Carbon::parse($start);
        $day = (int) $d->format('j');
        $d->startOfMonth()->addMonth();
        $d->day(min($day, (int) $d->daysInMonth));
        return $d->subDay()->toDateString();
    }
}
