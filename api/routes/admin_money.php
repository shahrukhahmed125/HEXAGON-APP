<?php
/** Admin: payroll with salary advances and rating bonuses, and invoicing. */

function active_employees(?int $area = null): array
{
    return all("SELECT u.id, u.name, e.* FROM users u JOIN employees e ON e.user_id = u.id WHERE u.status != 'disabled'" . ($area ? ' AND e.site_id = ' . $area : '') . ' ORDER BY u.name');
}

function api_a_payroll(array $in, string $method): array
{
    $month = preg_match('/^\d{4}-\d{2}$/', (string) ($in['month'] ?? '')) ? $in['month'] : date('Y-m');
    $lines = [];
    $totals = ['earn' => 0, 'deductions' => 0, 'advances' => 0, 'net' => 0, 'paid' => 0];
    $ids = [];
    foreach (active_employees(area_id($in)) as $emp) {
        $ids[] = (int) $emp['user_id'];
        $lines[] = payroll_line($emp, $month);
    }
    // Paid payslips for people who have since left still belong to that month.
    foreach (area_id($in) ? [] : all('SELECT p.employee_id FROM payroll p WHERE p.month = ?', [$month]) as $p) {
        if (!in_array((int) $p['employee_id'], $ids, true) && ($emp = employee_row((int) $p['employee_id']))) {
            $lines[] = payroll_line($emp, $month);
        }
    }
    foreach ($lines as $l) {
        foreach (['earn', 'advances', 'deductions', 'net'] as $k) {
            $totals[$k] += $l[$k];
        }
        if ($l['status'] === 'paid') {
            $totals['paid'] += $l['net'];
        }
    }
    return [
        'month' => $month,
        'lines' => $lines,
        'totals' => $totals,
        'advances' => all('SELECT a.*, u.name FROM advances a JOIN users u ON u.id = a.employee_id JOIN employees e ON e.user_id = a.employee_id WHERE a.month = ?' . (area_id($in) ? ' AND e.site_id = ' . area_id($in) : '') . ' ORDER BY a.date DESC, a.id DESC', [$month]),
        'rules' => pay_rules(),
        'methods' => payment_methods(),
    ];
}

function api_a_payroll_pay(array $in, string $method): array
{
    post_only($method);
    $empId = in_int($in, 'employee_id', 'an employee', 1);
    $month = (string) ($in['month'] ?? '');
    if (!preg_match('/^\d{4}-\d{2}$/', $month)) {
        fail('Choose a month.', 422, 'month');
    }
    $emp = employee_row($empId);
    if (!$emp) {
        fail('Employee not found.', 404);
    }
    $pay = in_enum($in, 'method', 'how it was paid', array_keys(payment_methods()));
    pay_month_open($empId, $month);
    // The month's breakdown is saved with the payment, so later changes don't alter a paid month.
    $b = pay_breakdown($emp, $month);
    $line = payroll_line($emp, $month);
    $net = $b['net'];
    $cars = $b['lines'][0]['amount'];
    $row = [
        'salary' => $cars,
        'bonus' => $b['earn'] - $cars,
        'advances' => $b['advances'],
        'deductions' => $b['deductions'] + ($b['override'] ? $b['computed'] - $b['net'] : 0),
        'net' => $net,
        'breakdown' => json_encode($b, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        'rating_avg' => $line['rating_avg'],
        'rating_count' => $line['rating_count'],
        'days_worked' => $line['days_worked'],
        'status' => 'paid',
        'method' => $pay,
        'paid_at' => now(),
    ];
    if (val('SELECT 1 FROM payroll WHERE employee_id = ? AND month = ?', [$empId, $month])) {
        update_row('payroll', $row, 'employee_id = ? AND month = ?', [$empId, $month]);
    } else {
        insert('payroll', $row + ['employee_id' => $empId, 'month' => $month]);
    }
    $label = date('F Y', strtotime($month . '-01'));
    $detail = money($b['earn']) . ' earned' . ($b['deductions'] ? ', ' . money($b['deductions']) . ' deducted' : '') . ($b['advances'] ? ', ' . money($b['advances']) . ' advances' : '') . '. The breakdown is in your profile.';
    notify($empId, 'payroll', 'Pay for ' . $label . ': ' . money($net), $detail, 'profile');
    audit('payroll.pay', "Employee {$empId} {$month} " . money($net));
    return ['line' => payroll_line($emp, $month)];
}

/**
 * The admin's changes to a month's pay: waive or restore a line, add an extra deduction or extra pay,
 * set or clear the final amount, or remove an extra line. Each one needs a reason, shown in the breakdown.
 */
function api_a_pay_adjust(array $in, string $method): array
{
    post_only($method);
    $empId = in_int($in, 'employee_id', 'an employee', 1);
    $month = (string) ($in['month'] ?? '');
    $emp = employee_row($empId);
    if (!$emp) {
        fail('Employee not found.', 404);
    }
    pay_month_open($empId, $month);
    $kind = in_enum($in, 'kind', 'a change', ['waive', 'restore', 'deduct', 'add', 'override', 'clear_override', 'remove']);
    $me = (int) current_user()['id'];
    $row = ['employee_id' => $empId, 'month' => $month, 'kind' => $kind, 'created_by' => $me, 'created_at' => now()];
    switch ($kind) {
        case 'waive':
            $ref = (string) ($in['ref'] ?? '');
            $line = null;
            foreach (pay_breakdown($emp, $month)['lines'] as $l) {
                if ($l['key'] === $ref) {
                    $line = $l;
                }
            }
            if (!$line || $line['type'] !== 'deduct' || strpos($ref, 'adj:') === 0) {
                fail('That deduction was not found.', 404);
            }
            q("DELETE FROM pay_adjustments WHERE employee_id = ? AND month = ? AND kind = 'waive' AND ref = ?", [$empId, $month, $ref]);
            insert('pay_adjustments', $row + ['ref' => $ref, 'amount' => -$line['amount'], 'reason' => in_str($in, 'reason', 'why it is waived', 200)]);
            notify($empId, 'payroll', 'Deduction waived: ' . money(-$line['amount']), $line['label'] . '.', 'profile');
            break;
        case 'restore':
            q("DELETE FROM pay_adjustments WHERE employee_id = ? AND month = ? AND kind = 'waive' AND ref = ?", [$empId, $month, (string) ($in['ref'] ?? '')]);
            break;
        case 'deduct':
        case 'add':
            $amount = in_int($in, 'amount', 'the amount', 1, 10000000);
            $reason = in_str($in, 'reason', 'the reason', 200);
            insert('pay_adjustments', $row + ['amount' => $amount, 'reason' => $reason]);
            notify($empId, 'payroll', ($kind === 'add' ? 'Extra pay: ' : 'Deduction: ') . money($amount), $reason, 'profile');
            break;
        case 'override':
            q("DELETE FROM pay_adjustments WHERE employee_id = ? AND month = ? AND kind = 'override'", [$empId, $month]);
            insert('pay_adjustments', $row + ['amount' => in_int($in, 'amount', 'the final salary', 0, 10000000), 'reason' => in_str($in, 'reason', 'the reason', 200)]);
            break;
        case 'clear_override':
            q("DELETE FROM pay_adjustments WHERE employee_id = ? AND month = ? AND kind = 'override'", [$empId, $month]);
            break;
        case 'remove':
            q("DELETE FROM pay_adjustments WHERE id = ? AND employee_id = ? AND month = ? AND kind IN ('deduct', 'add')", [(int) ($in['id'] ?? 0), $empId, $month]);
            break;
    }
    audit('payroll.adjust', "Employee {$empId} {$month} {$kind}");
    return ['line' => payroll_line($emp, $month)];
}

function api_a_payroll_reopen(array $in, string $method): array
{
    post_only($method);
    q("UPDATE payroll SET status = 'draft', paid_at = NULL, method = NULL WHERE employee_id = ? AND month = ?", [(int) ($in['employee_id'] ?? 0), (string) ($in['month'] ?? '')]);
    audit('payroll.reopen', 'Employee ' . (int) ($in['employee_id'] ?? 0) . ' ' . ($in['month'] ?? ''));
    return ['ok' => true];
}

/** An advance is money paid early; it comes off the salary of the month you choose. */
function api_a_advance_add(array $in, string $method): array
{
    post_only($method);
    $empId = in_int($in, 'employee_id', 'an employee', 1);
    if (!employee_row($empId)) {
        fail('Employee not found.', 404);
    }
    $amount = in_int($in, 'amount', 'the amount', 1, 10000000);
    $date = in_date($in, 'date', 'the date') ?: today();
    $month = (string) ($in['month'] ?? substr($date, 0, 7));
    if (!preg_match('/^\d{4}-\d{2}$/', $month)) {
        fail('Choose the month to deduct it from.', 422, 'month');
    }
    if (val("SELECT 1 FROM payroll WHERE employee_id = ? AND month = ? AND status = 'paid'", [$empId, $month])) {
        fail('Pay for that month is already settled. Deduct it from next month instead.', 409, 'month');
    }
    $note = in_str($in, 'note', 'a note', 200, false);
    insert('advances', ['employee_id' => $empId, 'amount' => $amount, 'date' => $date, 'month' => $month, 'note' => $note ?: null, 'created_by' => current_user()['id'], 'created_at' => now()]);
    notify($empId, 'advance', 'Advance recorded: ' . money($amount), 'It will be deducted from your ' . date('F', strtotime($month . '-01')) . ' pay.' . ($note ? ' ' . $note : ''), 'profile');
    audit('advance.add', "Employee {$empId} " . money($amount) . " from {$month}");
    return ['ok' => true];
}

function api_a_advance_delete(array $in, string $method): array
{
    post_only($method);
    $a = one('SELECT * FROM advances WHERE id = ?', [(int) ($in['id'] ?? 0)]);
    if (!$a) {
        fail('Advance not found.', 404);
    }
    if (val("SELECT 1 FROM payroll WHERE employee_id = ? AND month = ? AND status = 'paid'", [$a['employee_id'], $a['month']])) {
        fail('That month is already paid, so this advance can\'t be removed.', 409);
    }
    q('DELETE FROM advances WHERE id = ?', [$a['id']]);
    audit('advance.delete', 'Advance ' . $a['id'] . ' ' . money($a['amount']));
    return ['ok' => true];
}

/* ---------- Invoices ---------- */

function api_a_invoices(array $in, string $method): array
{
    $status = (string) ($in['status'] ?? 'all');
    $qtxt = trim((string) ($in['q'] ?? ''));
    $where = ['1 = 1'];
    if ($area = area_id($in)) {
        $where[] = 'i.customer_id IN (SELECT customer_id FROM cars WHERE site_id = ' . $area . ')';
    }
    $params = [];
    if ($status === 'unpaid') {
        $where[] = "i.status = 'unpaid'";
    } elseif ($status === 'overdue') {
        $where[] = "i.status = 'unpaid' AND i.due_date < ?";
        $params[] = today();
    } elseif ($status === 'paid') {
        $where[] = "i.status = 'paid'";
    } elseif ($status === 'void') {
        $where[] = "i.status = 'void'";
    }
    if ($qtxt !== '') {
        $where[] = '(i.number LIKE ? OR u.name LIKE ? OR u.phone LIKE ?)';
        array_push($params, '%' . $qtxt . '%', '%' . $qtxt . '%', norm_phone($qtxt) !== '' ? '%' . norm_phone($qtxt) . '%' : '');
    }
    $rows = all('SELECT i.* FROM invoices i JOIN users u ON u.id = i.customer_id WHERE ' . implode(' AND ', $where) . ' ORDER BY i.id DESC LIMIT 300', $params);
    [$ms, $me] = month_bounds(date('Y-m'));
    return [
        'items' => array_map('invoice_view', $rows),
        'summary' => [
            'unpaid' => (int) val("SELECT COALESCE(SUM(total), 0) FROM invoices WHERE status = 'unpaid'"),
            'overdue' => (int) val("SELECT COALESCE(SUM(total), 0) FROM invoices WHERE status = 'unpaid' AND due_date < ?", [today()]),
            'collected_month' => (int) val("SELECT COALESCE(SUM(total), 0) FROM invoices WHERE status = 'paid' AND substr(paid_at, 1, 10) BETWEEN ? AND ?", [$ms, $me]),
            'issued_month' => (int) val("SELECT COALESCE(SUM(total), 0) FROM invoices WHERE status != 'void' AND issue_date BETWEEN ? AND ?", [$ms, $me]),
        ],
        'methods' => payment_methods(),
    ];
}

function api_a_invoice(array $in, string $method): array
{
    $inv = one('SELECT * FROM invoices WHERE id = ?', [(int) ($in['id'] ?? 0)]);
    if (!$inv) {
        fail('Invoice not found.', 404);
    }
    return ['invoice' => invoice_view($inv), 'business' => business_block(), 'methods' => payment_methods()];
}

/** Suggested next invoice for a customer: the month after their paid-until date. */
function api_a_invoice_prefill(array $in, string $method): array
{
    $cid = (int) ($in['customer_id'] ?? 0);
    $c = one('SELECT u.name, u.email, cu.* FROM users u JOIN customers cu ON cu.user_id = u.id WHERE u.id = ?', [$cid]);
    if (!$c) {
        fail('Customer not found.', 404);
    }
    $start = $c['sub_end'] && $c['sub_end'] >= add_days(today(), -1) ? add_days($c['sub_end'], 1) : today();
    $referrals = (int) val("SELECT COUNT(*) FROM customers WHERE referred_by = ?", [$cid]);
    return [
        'customer' => ['id' => $cid, 'name' => $c['name'], 'email' => $c['email']],
        'period_start' => $start,
        'period_end' => month_period_end($start),
        'price' => monthly_price($cid),
        'plan' => plan_name($cid),
        'referrals' => $referrals,
    ];
}

function api_a_invoice_create(array $in, string $method): array
{
    post_only($method);
    $cid = in_int($in, 'customer_id', 'a customer', 1);
    $start = in_date($in, 'period_start', 'the period start', false);
    $items = [];
    foreach ((array) ($in['items'] ?? []) as $it) {
        if (!is_array($it)) {
            continue;
        }
        $label = trim((string) ($it['label'] ?? ''));
        if ($label === '') {
            continue;
        }
        if (!is_numeric($it['amount'] ?? null)) {
            fail('Each line needs an amount.', 422, 'items');
        }
        $items[] = ['label' => $label, 'amount' => (int) $it['amount']];
    }
    $opts = [
        'period_start' => $start,
        'items' => $items,
        'discount' => in_int($in, 'discount', 'the discount', 0, 10000000, false) ?? 0,
        'discount_note' => in_str($in, 'discount_note', 'the discount reason', 80, false) ?: null,
        'due_date' => in_date($in, 'due_date', 'the due date', false),
        'note' => in_str($in, 'note', 'a note', 300, false) ?: null,
    ];
    if (!$opts['due_date']) {
        unset($opts['due_date']);
    }
    if (in_bool($in, 'send')) {
        $inv = issue_invoice($cid, $opts);
    } else {
        $inv = create_invoice($cid, $opts);
    }
    audit('invoice.create', $inv['number'] . ' ' . money($inv['total']));
    return ['invoice' => invoice_view($inv)];
}

function api_a_invoice_pay(array $in, string $method): array
{
    post_only($method);
    $id = in_int($in, 'id', 'an invoice', 1);
    $pay = in_enum($in, 'method', 'how it was paid', array_keys(payment_methods()));
    $ref = in_str($in, 'ref', 'the reference', 80, false);
    $date = in_date($in, 'date', 'the payment date', false);
    $inv = mark_invoice_paid($id, $pay, $ref, $date);
    audit('invoice.pay', $inv['number'] . ' ' . $pay);
    return ['invoice' => invoice_view($inv)];
}

function api_a_invoice_void(array $in, string $method): array
{
    post_only($method);
    $inv = one('SELECT * FROM invoices WHERE id = ?', [(int) ($in['id'] ?? 0)]);
    if (!$inv) {
        fail('Invoice not found.', 404);
    }
    if ($inv['status'] === 'paid') {
        fail('Paid invoices can\'t be cancelled. Issue a refund outside the app and add a note.', 409);
    }
    q("UPDATE invoices SET status = 'void' WHERE id = ?", [$inv['id']]);
    audit('invoice.void', $inv['number']);
    return ['invoice' => invoice_view(one('SELECT * FROM invoices WHERE id = ?', [$inv['id']]))];
}

function api_a_invoice_email(array $in, string $method): array
{
    post_only($method);
    $inv = one('SELECT * FROM invoices WHERE id = ?', [(int) ($in['id'] ?? 0)]);
    if (!$inv) {
        fail('Invoice not found.', 404);
    }
    $receipt = $inv['status'] === 'paid';
    if (!val('SELECT email FROM users WHERE id = ?', [$inv['customer_id']])) {
        fail('This customer has no email address. Add one on their profile first.', 422);
    }
    if (!email_invoice($inv, $receipt)) {
        fail('The email could not be sent. Check the email settings.', 500);
    }
    return ['message' => ($receipt ? 'Receipt' : 'Invoice') . ' emailed.', 'invoice' => invoice_view(one('SELECT * FROM invoices WHERE id = ?', [$inv['id']]))];
}

/** Remember that the admin opened WhatsApp to send this invoice, so the overview stops listing it. */
/** Admin's call: remove the late payment fines from an invoice and stop new ones. */
function api_a_invoice_waive_fees(array $in, string $method): array
{
    post_only($method);
    $inv = waive_late_fees((int) ($in['id'] ?? 0));
    notify((int) $inv['customer_id'], 'billing', 'Late payment fines removed', 'Invoice ' . $inv['number'] . ' is now ' . money((int) $inv['total']) . '.', 'billing/' . $inv['id']);
    audit('invoice.waive_fees', 'Invoice ' . $inv['number']);
    return ['invoice' => invoice_view($inv)];
}

function api_a_invoice_wa_sent(array $in, string $method): array
{
    post_only($method);
    $inv = one('SELECT * FROM invoices WHERE id = ?', [(int) ($in['id'] ?? 0)]);
    if (!$inv) {
        fail('Invoice not found.', 404);
    }
    q('UPDATE invoices SET wa_sent_at = ? WHERE id = ?', [now(), $inv['id']]);
    audit('invoice.whatsapp', $inv['number']);
    return ['invoice' => invoice_view(one('SELECT * FROM invoices WHERE id = ?', [$inv['id']]))];
}
