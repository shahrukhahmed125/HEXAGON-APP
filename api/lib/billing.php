<?php
/** Invoices, receipts and the subscription period they pay for. */

function next_invoice_number(): string
{
    $prefix = preg_replace('/[^A-Z0-9]/', '', strtoupper((string) setting('invoice_prefix', 'HX'))) ?: 'HX';
    $year = date('Y');
    $last = val('SELECT number FROM invoices WHERE number LIKE ? ORDER BY id DESC LIMIT 1', [$prefix . '-' . $year . '-%']);
    $n = $last ? ((int) substr($last, strrpos($last, '-') + 1)) + 1 : 1;
    return sprintf('%s-%s-%04d', $prefix, $year, $n);
}

/**
 * Create an invoice. $items is a list of ['label' => ..., 'amount' => ...].
 * When $items is empty, one line is built from the customer's plan for the period.
 */
function create_invoice(int $customerId, array $opts = []): array
{
    $customer = one('SELECT u.*, c.* FROM users u JOIN customers c ON c.user_id = u.id WHERE u.id = ?', [$customerId]);
    if (!$customer) {
        fail('Customer not found.', 404);
    }
    $start = $opts['period_start'] ?? null;
    $end = $opts['period_end'] ?? ($start ? month_period_end($start) : null);
    $items = $opts['items'] ?? [];
    if (!$items) {
        $cars = all('SELECT plate, make, model FROM cars WHERE customer_id = ? AND active = 1 ORDER BY id', [$customerId]);
        $plates = implode(', ', array_map(function ($c) {
            return $c['plate'];
        }, $cars));
        $label = plan_name($customerId);
        if ($start && $end) {
            $label .= ', ' . date('j M', strtotime($start)) . ' to ' . date('j M Y', strtotime($end));
        }
        if ($plates) {
            $label .= ' (' . $plates . ')';
        }
        $items = [['label' => $label, 'amount' => monthly_price($customerId)]];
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
        fail('Add at least one line to the invoice.', 422, 'items');
    }
    $discount = max(0, min($subtotal, (int) ($opts['discount'] ?? 0)));
    $issue = $opts['issue_date'] ?? today();
    $due = $opts['due_date'] ?? ($start ? add_days($start, -1) : $issue);
    if ($due < $issue) {
        $due = $issue;
    }
    $id = insert('invoices', [
        'number' => next_invoice_number(),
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
        'status' => 'unpaid',
        'note' => $opts['note'] ?? null,
        'auto' => !empty($opts['auto']) ? 1 : 0,
        'created_at' => now(),
    ]);
    return one('SELECT * FROM invoices WHERE id = ?', [$id]);
}

function invoice_view(array $inv): array
{
    $cust = one('SELECT u.name, u.phone, u.email, c.address, c.area FROM users u LEFT JOIN customers c ON c.user_id = u.id WHERE u.id = ?', [$inv['customer_id']]);
    return [
        'id' => (int) $inv['id'],
        'number' => $inv['number'],
        'customer_id' => (int) $inv['customer_id'],
        'customer' => [
            'name' => $cust['name'] ?? '',
            'phone' => phone_local($cust['phone'] ?? ''),
            'email' => $cust['email'] ?? '',
            // The area is added unless the address already names it.
            'address' => trim(($cust['address'] ?? '') . ($cust && $cust['area'] && stripos((string) $cust['address'], $cust['area']) === false ? ', ' . $cust['area'] : ''), ', '),
        ],
        'issue_date' => $inv['issue_date'],
        'due_date' => $inv['due_date'],
        'period_start' => $inv['period_start'],
        'period_end' => $inv['period_end'],
        'items' => json_decode($inv['items'], true) ?: [],
        'subtotal' => (int) $inv['subtotal'],
        'discount' => (int) $inv['discount'],
        'discount_note' => $inv['discount_note'],
        'total' => (int) $inv['total'],
        'status' => $inv['status'],
        'overdue' => $inv['status'] === 'unpaid' && $inv['due_date'] < today(),
        'paid_at' => $inv['paid_at'],
        'method' => $inv['method'],
        'pay_ref' => $inv['pay_ref'],
        'emailed_at' => $inv['emailed_at'],
        'receipt_emailed_at' => $inv['receipt_emailed_at'],
        'note' => $inv['note'],
        'auto' => (int) $inv['auto'] === 1,
        'wa_sent_at' => $inv['wa_sent_at'] ?? null,
        'penalties' => (int) ($inv['penalties'] ?? 0),
        'fees_waived' => (int) ($inv['fees_waived'] ?? 0) === 1,
        'overdue_notified_at' => $inv['overdue_notified_at'] ?? null,
        'overdue_days' => $inv['status'] === 'unpaid' && $inv['due_date'] < today() ? days_between($inv['due_date'], today()) : 0,
        'public_url' => invoice_public_url($inv),
        'wa' => $cust['phone'] ?? '',
        'wa_text' => invoice_wa_text($inv, $cust),
    ];
}

function payment_methods(): array
{
    return [
        'cash' => 'Cash',
        'bank' => 'Bank transfer',
        'jazzcash' => 'JazzCash',
        'easypaisa' => 'Easypaisa',
        'other' => 'Other',
    ];
}

function business_block(): array
{
    return [
        'name' => setting('business_name', 'HEXAGON'),
        'tagline' => setting('business_tagline', ''),
        'phone' => setting('business_phone', ''),
        'whatsapp' => setting('whatsapp', ''),
        'email' => setting('business_email', ''),
        'address' => setting('business_address', ''),
        'website' => setting('website', ''),
        'support_hours' => setting('support_hours', ''),
        'pay_bank' => setting('pay_bank', ''),
        'pay_jazzcash' => setting('pay_jazzcash', ''),
        'pay_easypaisa' => setting('pay_easypaisa', ''),
        'terms' => array_values(array_filter(array_map('trim', explode("\n", (string) setting('invoice_terms', ''))), 'strlen')),
    ];
}

function invoice_email_html(array $inv, bool $receipt): string
{
    $v = invoice_view($inv);
    $b = business_block();
    $rows = '<tr><td style="padding:0 0 8px;border-bottom:1px solid #0a0b0d;font-size:11px;font-weight:700;letter-spacing:0.12em;text-transform:uppercase;color:#5f646d">Description</td><td align="right" style="padding:0 0 8px;border-bottom:1px solid #0a0b0d;font-size:11px;font-weight:700;letter-spacing:0.12em;text-transform:uppercase;color:#5f646d">Amount</td></tr>';
    foreach ($v['items'] as $it) {
        $rows .= '<tr><td style="padding:12px 12px 12px 0;border-bottom:1px solid #e8eaed;font-size:15px;line-height:1.45">' . h($it['label']) . '</td><td align="right" style="padding:12px 0;border-bottom:1px solid #e8eaed;font-size:15px;white-space:nowrap">' . money($it['amount']) . '</td></tr>';
    }
    if ($v['discount'] > 0) {
        $rows .= '<tr><td style="padding:10px 0;font-size:15px;color:#0a7a3e">' . h($v['discount_note'] ?: 'Discount') . '</td><td align="right" style="padding:10px 0;font-size:15px;color:#0a7a3e">&minus;' . money($v['discount']) . '</td></tr>';
    }
    $rows .= '<tr><td style="padding:16px 0 0;font-size:13px;font-weight:700;letter-spacing:0.12em;text-transform:uppercase">' . ($receipt ? 'Total paid' : 'Total due') . '</td><td align="right" style="padding:16px 0 0 12px;font-size:22px;font-weight:700;white-space:nowrap">' . money($v['total']) . '</td></tr>';
    $first = h(explode(' ', $v['customer']['name'])[0] ?? '');
    if ($receipt) {
        $intro = '<h1 style="margin:0 0 8px;font-size:24px">Payment received</h1><p style="margin:0 0 18px;font-size:16px;line-height:1.55;color:#24272c">Thank you, ' . $first . '. We received ' . money($v['total']) . ' by ' . h(payment_methods()[$v['method']] ?? 'payment') . ' on ' . h(nice_date(substr((string) $v['paid_at'], 0, 10))) . '. This email is your receipt.</p>';
    } else {
        $intro = '<h1 style="margin:0 0 8px;font-size:24px">Invoice ' . h($v['number']) . '</h1><p style="margin:0 0 18px;font-size:16px;line-height:1.55;color:#24272c">Hi ' . $first . ', here is your HEXAGON invoice. Please pay by ' . h(nice_date($v['due_date'])) . ' so your daily clean continues without a break.</p>';
    }
    $pay = '';
    if (!$receipt) {
        $lines = [];
        if ($b['pay_bank']) {
            $lines[] = '<strong>Bank transfer:</strong> ' . nl2br(h($b['pay_bank']));
        }
        if ($b['pay_jazzcash']) {
            $lines[] = '<strong>JazzCash:</strong> ' . h($b['pay_jazzcash']);
        }
        if ($b['pay_easypaisa']) {
            $lines[] = '<strong>Easypaisa:</strong> ' . h($b['pay_easypaisa']);
        }
        $lines[] = 'Cash is welcome too. Once you have paid, share a screenshot of the payment on WhatsApp at ' . h($b['phone']) . '.';
        $pay = '<div style="margin:22px 0 0;padding:16px 18px;background:#f2f3f5;border-radius:14px;font-size:14px;line-height:1.6;color:#24272c">' . implode('<br>', $lines) . '</div>';
    }
    $terms = '';
    if ($b['terms']) {
        $terms = '<p style="margin:28px 0 8px;font-size:11px;font-weight:700;letter-spacing:0.12em;text-transform:uppercase;color:#5f646d">Terms and conditions</p><ol style="margin:0;padding-left:18px;color:#5f646d;font-size:12.5px;line-height:1.6">';
        foreach ($b['terms'] as $t) {
            $terms .= '<li style="margin-bottom:4px">' . (preg_match('/^([^:]{3,40}):\s*(.+)$/u', $t, $m) ? '<strong style="color:#24272c">' . h($m[1]) . ':</strong> ' . h($m[2]) : h($t)) . '</li>';
        }
        $terms .= '</ol>';
    }
    $status = $receipt
        ? '<span style="display:inline-block;padding:5px 12px;border-radius:999px;background:#d9f7e6;color:#0a6e39;font-size:12px;font-weight:700;letter-spacing:0.08em">PAID</span>'
        : '<span style="display:inline-block;padding:5px 12px;border-radius:999px;background:' . ($v['overdue'] ? '#fde3e1;color:#a8231b' : '#fdf0d8;color:#8f5400') . ';font-size:12px;font-weight:700;letter-spacing:0.08em">' . ($v['overdue'] ? 'OVERDUE' : 'DUE ' . strtoupper(h(nice_date($v['due_date'])))) . '</span>';
    $summary = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:4px 0 22px;background:#0a0b0d;border-radius:16px"><tr><td style="padding:20px 22px;color:#ffffff">'
        . '<p style="margin:0;font-size:11px;font-weight:700;letter-spacing:0.14em;text-transform:uppercase;color:#9aa0a8">' . ($receipt ? 'Receipt' : 'Invoice') . ' ' . h($v['number']) . '</p>'
        . '<p style="margin:6px 0 10px;font-size:32px;font-weight:700;letter-spacing:-0.01em">' . money($v['total']) . '</p>' . $status
        . '<p style="margin:14px 0 0;font-size:13px;line-height:1.6;color:#c9cdd3">Issued ' . h(nice_date($v['issue_date'])) . ($v['period_start'] ? '<br>Service period ' . h(nice_date($v['period_start'])) . ' to ' . h(nice_date($v['period_end'])) . ', Monday to Saturday' : '') . '</p>'
        . '</td></tr></table>';
    $inner = $intro
        . $summary
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0">' . $rows . '</table>'
        . $pay
        . mail_button($receipt ? 'View receipt in the app' : 'View invoice in the app', app_url() . 'customer.html#billing/' . $v['id'])
        . $terms;
    return mail_layout(($receipt ? 'Receipt ' : 'Invoice ') . $v['number'], $inner);
}

function email_invoice(array $inv, bool $receipt = false): bool
{
    $email = val('SELECT email FROM users WHERE id = ?', [$inv['customer_id']]);
    if (!$email) {
        return false;
    }
    $subject = $receipt
        ? 'Receipt for ' . $inv['number'] . ': ' . money($inv['total']) . ' received'
        : 'HEXAGON invoice ' . $inv['number'] . ': ' . money($inv['total']) . ' due ' . date('j M', strtotime($inv['due_date']));
    $ok = send_mail($email, $subject, invoice_email_html($inv, $receipt));
    if ($ok) {
        q('UPDATE invoices SET ' . ($receipt ? 'receipt_emailed_at' : 'emailed_at') . ' = ? WHERE id = ?', [now(), $inv['id']]);
    }
    return $ok;
}

/** Issue + notify + email in one step. Used by the admin screen and the daily automation. */
function issue_invoice(int $customerId, array $opts = []): array
{
    $inv = create_invoice($customerId, $opts);
    if (!empty($opts['auto']) && $inv['period_start']) {
        // The renewal invoice doubles as the 3-day reminder, so the customer gets one clear message.
        $ends = val('SELECT sub_end FROM customers WHERE user_id = ?', [$customerId]);
        notify($customerId, 'renewal', 'Your plan renews on ' . date('l j M', strtotime($inv['period_start'])), 'Your current month ends ' . date('l j M', strtotime((string) $ends)) . '. Invoice ' . $inv['number'] . ' for ' . money($inv['total']) . ' is ready. Pay in advance and your daily clean carries on without a gap.', 'billing/' . $inv['id']);
        q('UPDATE customers SET reminded_for = sub_end WHERE user_id = ?', [$customerId]);
    } else {
        notify($customerId, 'invoice', 'New invoice: ' . money($inv['total']), 'Invoice ' . $inv['number'] . ' is due ' . nice_date($inv['due_date']) . '. Tap to see how to pay.', 'billing/' . $inv['id']);
    }
    email_invoice($inv, false);
    return $inv;
}

/** Record a payment, extend the subscription to the end of the paid period and send the receipt. */
function mark_invoice_paid(int $invoiceId, string $method, string $ref = '', ?string $paidOn = null): array
{
    $inv = one('SELECT * FROM invoices WHERE id = ?', [$invoiceId]);
    if (!$inv) {
        fail('Invoice not found.', 404);
    }
    if ($inv['status'] === 'paid') {
        fail('This invoice is already marked as paid.', 409);
    }
    if ($inv['status'] === 'void') {
        fail('This invoice was cancelled. Create a new one instead.', 409);
    }
    $paidAt = ($paidOn && valid_date($paidOn) ? $paidOn : today()) . ' ' . date('H:i:s');
    tx(function () use ($inv, $method, $ref, $paidAt) {
        q("UPDATE invoices SET status = 'paid', method = ?, pay_ref = ?, paid_at = ? WHERE id = ?", [$method, $ref, $paidAt, $inv['id']]);
        if ($inv['period_start'] && $inv['period_end']) {
            $c = one('SELECT sub_start, sub_end FROM customers WHERE user_id = ?', [$inv['customer_id']]);
            $newEnd = (!$c['sub_end'] || $inv['period_end'] > $c['sub_end']) ? $inv['period_end'] : $c['sub_end'];
            $newStart = $c['sub_start'] ?: $inv['period_start'];
            q('UPDATE customers SET sub_start = ?, sub_end = ? WHERE user_id = ?', [$newStart, $newEnd, $inv['customer_id']]);
        }
    });
    $inv = one('SELECT * FROM invoices WHERE id = ?', [$invoiceId]);
    reinstate_if_settled((int) $inv['customer_id']);
    notify((int) $inv['customer_id'], 'receipt', 'Payment received, thank you', money($inv['total']) . ' for invoice ' . $inv['number'] . '. Your receipt is in Billing and your email.', 'billing/' . $inv['id']);
    email_invoice($inv, true);
    ensure_visits(today(), true);
    ensure_visits(add_days(today(), 1), true);
    return $inv;
}

/* ---------- Sharing invoices outside the app (WhatsApp) ---------- */

function share_secret(): string
{
    $secret = (string) setting('share_secret', '');
    if ($secret === '') {
        $secret = bin2hex(random_bytes(24));
        set_setting('share_secret', $secret);
    }
    return $secret;
}

function invoice_token(array $inv): string
{
    return substr(hash_hmac('sha256', $inv['id'] . '|' . $inv['number'], share_secret()), 0, 24);
}

/** A read-only page anyone with the link can open: no sign-in, nothing else visible. */
function invoice_public_url(array $inv): string
{
    return app_url() . 'invoice.html?n=' . rawurlencode($inv['number']) . '&t=' . invoice_token($inv);
}

/** The WhatsApp message for an invoice or receipt, ready to send from the admin console. */
function invoice_wa_text(array $inv, ?array $cust = null): string
{
    $cust = $cust ?: one('SELECT name FROM users WHERE id = ?', [$inv['customer_id']]);
    $first = explode(' ', trim((string) ($cust['name'] ?? '')))[0];
    $items = json_decode($inv['items'], true) ?: [];
    $what = $inv['period_start'] ? date('j M', strtotime($inv['period_start'])) . ' to ' . date('j M Y', strtotime($inv['period_end'])) : ($items[0]['label'] ?? '');
    $link = invoice_public_url($inv);
    if ($inv['status'] === 'paid') {
        return "Hi {$first}, thank you! We received " . money($inv['total']) . " for HEXAGON invoice {$inv['number']} ({$what}).\n\nYour receipt: {$link}";
    }
    $b = business_block();
    $lines = [
        "Hi {$first}, your HEXAGON invoice is ready.",
        '',
        "Invoice: {$inv['number']}",
        'Amount: ' . money($inv['total']),
        "For: {$what}",
        'Please pay by: ' . date('D j M', strtotime($inv['due_date'])),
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
    $lines[] = 'Once paid, reply here with the payment screenshot. Thank you!';
    return implode("\n", $lines);
}

/* ---------- Late payment: notice, fines, suspension, reinstatement ---------- */

function late_rules(): array
{
    return [
        'fee' => max(0, (int) setting('late_fee', '500')),
        'every' => max(1, (int) setting('late_fee_days', '7')),
        'suspend' => max(1, (int) setting('suspend_after_days', '15')),
    ];
}

/** Customer message in the app, on the phone and by email. */
function billing_notice(int $uid, string $type, string $title, string $body, string $link): void
{
    notify($uid, $type, $title, $body, $link);
    $u = one('SELECT name, email FROM users WHERE id = ?', [$uid]);
    if ($u && $u['email']) {
        $inner = '<h1 style="margin:0 0 8px;font-size:24px">' . h($title) . '</h1>'
            . '<p style="margin:0 0 6px;font-size:16px;line-height:1.55;color:#24272c">Hi ' . h(explode(' ', $u['name'])[0]) . ', ' . h($body) . '</p>'
            . mail_button('See invoice and payment details', app_url() . 'customer.html#' . $link);
        send_mail($u['email'], $title, mail_layout($title, $inner));
    }
}

/** Adds one late payment fine as a line on the overdue invoice, so one amount settles everything. */
function add_late_fee(array $inv, int $n, array $rules): array
{
    $items = json_decode($inv['items'], true) ?: [];
    $items[] = ['label' => 'Late payment fine ' . $n . ' (' . ($n * $rules['every']) . ' days after the overdue notice)', 'amount' => $rules['fee'], 'fee' => true];
    $subtotal = (int) $inv['subtotal'] + $rules['fee'];
    q('UPDATE invoices SET items = ?, subtotal = ?, total = ?, penalties = ? WHERE id = ?', [
        json_encode($items, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $subtotal, $subtotal - (int) $inv['discount'], $n, $inv['id'],
    ]);
    return one('SELECT * FROM invoices WHERE id = ?', [$inv['id']]);
}

/** Removes the late payment fines from an invoice and stops new ones (admin's call). */
function waive_late_fees(int $invoiceId): array
{
    $inv = one('SELECT * FROM invoices WHERE id = ?', [$invoiceId]);
    if (!$inv || $inv['status'] !== 'unpaid') {
        fail('Only unpaid invoices can have their fines waived.', 409);
    }
    $items = array_values(array_filter(json_decode($inv['items'], true) ?: [], function ($it) {
        return empty($it['fee']);
    }));
    $subtotal = array_sum(array_map(function ($it) { return (int) $it['amount']; }, $items));
    q('UPDATE invoices SET items = ?, subtotal = ?, total = ?, penalties = 0, fees_waived = 1 WHERE id = ?', [
        json_encode($items, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $subtotal, max(0, $subtotal - (int) $inv['discount']), $inv['id'],
    ]);
    return one('SELECT * FROM invoices WHERE id = ?', [$inv['id']]);
}

/** The date service stops if an invoice stays unpaid: the given number of days after the due date, and never sooner than 3 days after the overdue notice. */
function suspend_date(array $inv, array $rules): string
{
    $byDue = add_days($inv['due_date'], $rules['suspend'] + 1);
    $byNotice = $inv['overdue_notified_at'] ? add_days(substr($inv['overdue_notified_at'], 0, 10), 3) : add_days(today(), 3);
    return max($byDue, $byNotice);
}

/** What a customer owes late, for the banner and the admin screens. Null when nothing is overdue. */
function overdue_info(int $uid): ?array
{
    $rows = all("SELECT * FROM invoices WHERE customer_id = ? AND status = 'unpaid' AND due_date < ? ORDER BY due_date", [$uid, today()]);
    if (!$rows) {
        return null;
    }
    $rules = late_rules();
    $first = $rows[0];
    $fines = 0;
    foreach ($rows as $r) {
        $fines += (int) $r['penalties'] * $rules['fee'];
    }
    $suspended = val('SELECT suspended_at FROM customers WHERE user_id = ?', [$uid]);
    return [
        'invoice_id' => (int) $first['id'],
        'number' => $first['number'],
        'due_date' => $first['due_date'],
        'days' => days_between($first['due_date'], today()),
        'total' => array_sum(array_map(function ($r) { return (int) $r['total']; }, $rows)),
        'fines' => $fines,
        'fee' => $rules['fee'],
        'every' => $rules['every'],
        'next_fine' => $first['overdue_notified_at'] && $rules['fee'] && !(int) $first['fees_waived'] ? add_days(substr($first['overdue_notified_at'], 0, 10), ((int) $first['penalties'] + 1) * $rules['every']) : null,
        'suspend_on' => $suspended ? null : suspend_date($first, $rules),
        'suspended_at' => $suspended ?: null,
    ];
}

/** Once nothing is overdue any more, a suspended customer's daily service comes back. */
function reinstate_if_settled(int $uid, string $why = 'paid'): bool
{
    $c = one('SELECT suspended_at FROM customers WHERE user_id = ?', [$uid]);
    if (!$c || !$c['suspended_at']) {
        return false;
    }
    if ($why === 'paid' && val("SELECT 1 FROM invoices WHERE customer_id = ? AND status = 'unpaid' AND due_date < ?", [$uid, today()])) {
        return false;
    }
    q('UPDATE customers SET suspended_at = NULL WHERE user_id = ?', [$uid]);
    ensure_visits(today(), true);
    ensure_visits(add_days(today(), 1), true);
    billing_notice($uid, 'billing', 'Your daily service is back on', $why === 'paid'
        ? 'thank you for settling your account. Your team is back from your next service day, at your usual time.'
        : 'HEXAGON has turned your daily service back on. Your team is back from your next service day, at your usual time.', 'today');
    foreach (all('SELECT plate, team_id FROM cars WHERE customer_id = ? AND active = 1 AND team_id IS NOT NULL', [$uid]) as $car) {
        notify_team((int) $car['team_id'], 'schedule', $car['plate'] . ' is back on your list', 'From the next service day, at the usual time.', 'today');
    }
    audit('customer.reinstated', 'Customer ' . $uid . ($why === 'paid' ? ' after payment' : ' by admin'));
    return true;
}

/**
 * Daily rules for unpaid invoices past their due date:
 * an overdue notice once, a fine every few days after it, and suspension after the grace period.
 */
function cron_overdue(): array
{
    $rules = late_rules();
    $today = today();
    $done = ['notices' => 0, 'fines' => 0, 'suspended' => 0];
    // Accounts switched off (for example with their area) are left alone.
    foreach (all("SELECT i.* FROM invoices i JOIN users u ON u.id = i.customer_id AND u.status != 'disabled' WHERE i.status = 'unpaid' AND i.due_date < ? ORDER BY i.due_date", [$today]) as $inv) {
        $uid = (int) $inv['customer_id'];
        if (!$inv['overdue_notified_at']) {
            q('UPDATE invoices SET overdue_notified_at = ? WHERE id = ?', [now(), $inv['id']]);
            $inv['overdue_notified_at'] = now();
            $fineText = $rules['fee'] ? ' A fine of ' . money($rules['fee']) . ' applies for every ' . $rules['every'] . ' days the payment stays late.' : '';
            billing_notice($uid, 'billing', 'Payment overdue: invoice ' . $inv['number'], 'invoice ' . $inv['number'] . ' for ' . money((int) $inv['total']) . ' was due ' . nice_date($inv['due_date']) . '.' . $fineText . ' Unless it is paid, daily service is suspended on ' . nice_date(suspend_date($inv, $rules)) . '.', 'billing/' . $inv['id']);
            $done['notices']++;
        }
        if ($rules['fee'] && !(int) $inv['fees_waived']) {
            $due = intdiv(max(0, days_between(substr($inv['overdue_notified_at'], 0, 10), $today)), $rules['every']);
            while ((int) $inv['penalties'] < $due) {
                $inv = add_late_fee($inv, (int) $inv['penalties'] + 1, $rules);
                $done['fines']++;
                if ((int) $inv['penalties'] === $due) {
                    billing_notice($uid, 'billing', 'Late payment fine added: ' . money($rules['fee']), 'invoice ' . $inv['number'] . ' is now ' . money((int) $inv['total']) . ', including ' . money((int) $inv['penalties'] * $rules['fee']) . ' in late payment fines. Pay in full to stop further fines.', 'billing/' . $inv['id']);
                }
            }
        }
        $c = one('SELECT suspended_at, auto_renew FROM customers WHERE user_id = ?', [$uid]);
        if ($c && !$c['suspended_at'] && $today >= suspend_date($inv, $rules)) {
            q('UPDATE customers SET suspended_at = ? WHERE user_id = ?', [now(), $uid]);
            billing_notice($uid, 'billing', 'Daily service suspended', 'invoice ' . $inv['number'] . ' has been overdue since ' . nice_date($inv['due_date']) . ', so your daily service is suspended. Pay ' . money((int) $inv['total']) . ', the overdue amount and fines in full, to turn it back on.', 'billing/' . $inv['id']);
            foreach (all('SELECT plate, team_id FROM cars WHERE customer_id = ? AND active = 1 AND team_id IS NOT NULL', [$uid]) as $car) {
                notify_team((int) $car['team_id'], 'schedule', $car['plate'] . ' is paused', 'It is off your list until further notice.', 'today');
            }
            $name = val('SELECT name FROM users WHERE id = ?', [$uid]);
            notify_role('admin', 'billing', 'Service suspended: ' . $name, 'Invoice ' . $inv['number'] . ', ' . money((int) $inv['total']) . ', overdue since ' . nice_date($inv['due_date']) . '.', 'customer/' . $uid);
            audit('customer.suspended', 'Customer ' . $uid . ', invoice ' . $inv['number']);
            $done['suspended']++;
        }
    }
    if ($done['suspended']) {
        ensure_visits($today, true);
        ensure_visits(add_days($today, 1), true);
    }
    return $done;
}
