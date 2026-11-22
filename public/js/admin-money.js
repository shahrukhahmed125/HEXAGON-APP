/* HEXAGON admin: invoices and receipts, payroll with salary advances and rating bonuses. */
(function (w, d, $) {
  'use strict';

  var e = HX.esc;
  var ic = HX.icon;
  var f = HX.fmt;
  var A = w.HXA;
  var S = { iStatus: 'all', iQuery: '', payMonth: null };

  A.invPill = function (inv) {
    if (inv.status === 'paid') { return '<span class="pill pill--go">Paid</span>'; }
    if (inv.status === 'void') { return '<span class="pill">Cancelled</span>'; }
    if (inv.overdue) { return '<span class="pill pill--stop">Overdue</span>'; }
    return '<span class="pill pill--amber">Due ' + e(f.dateShort(inv.due_date)) + '</span>';
  };

  /* ============================== INVOICES ============================== */

  A.routes.invoices = function (arg, $view) {
    if (arg === 'new') { setTimeout(function () { A.newInvoice(null); }, 50); }
    if (arg === 'unpaid' || arg === 'overdue' || arg === 'paid') { S.iStatus = arg; }
    $view.html(A.head('Invoices', 'Monthly invoices go out automatically. Mark them paid here to send the receipt.') + HX.skeleton(5));
    loadInvoices($view);
  };

  function loadInvoices($view) {
    A.get('a.invoices', { status: S.iStatus, q: S.iQuery }).then(function (r) {
      var s = r.summary;
      var html = A.head('Invoices', 'Monthly invoices go out automatically 3 days before each paid period ends. Mark them paid here to send the receipt.',
        '<button type="button" class="btn btn--sm btn--soft" data-export="invoices" data-month="' + HX.today().slice(0, 7) + '">' + ic('download', 'ic--s') + 'Export month</button><button type="button" class="btn btn--sm" data-inv-create>' + ic('plus', 'ic--s') + 'New invoice</button>');
      html += '<div class="kpis">' +
        '<div class="kpi kpi--stage"><span class="kpi__label">Collected this month</span><span class="kpi__value" data-count="' + s.collected_month + '" data-prefix="Rs ">0</span></div>' +
        '<div class="kpi"><span class="kpi__label">Issued this month</span><span class="kpi__value" data-count="' + s.issued_month + '" data-prefix="Rs ">0</span></div>' +
        '<div class="kpi"><span class="kpi__label">Waiting for payment</span><span class="kpi__value" data-count="' + s.unpaid + '" data-prefix="Rs ">0</span></div>' +
        '<div class="kpi"><span class="kpi__label">Overdue</span><span class="kpi__value' + (s.overdue ? ' t-stop' : '') + '" data-count="' + s.overdue + '" data-prefix="Rs ">0</span></div></div>';
      html += '<div class="toolbar"><div class="chips" role="group" aria-label="Filter invoices">' + [['all', 'All'], ['unpaid', 'Unpaid'], ['overdue', 'Overdue'], ['paid', 'Paid'], ['void', 'Cancelled']].map(function (x) {
        return '<button type="button" class="chip' + (S.iStatus === x[0] ? ' is-on' : '') + '" aria-pressed="' + (S.iStatus === x[0]) + '" data-ifilter="' + x[0] + '">' + x[1] + '</button>';
      }).join('') + '</div><label class="search"><span class="sr-only">Search invoices</span>' + ic('magnifying-glass', 'ic--s') + '<input class="input" type="search" placeholder="Number, name or mobile" value="' + e(S.iQuery) + '" data-isearch></label></div>';
      if (!r.items.length) {
        html += HX.empty({ icon: 'receipt', title: 'No invoices here', text: S.iStatus === 'all' && !S.iQuery ? 'Create the first invoice for a customer, or wait for the automatic monthly ones.' : 'Try another filter.' });
      } else {
        html += '<section class="panel"><div class="tablewrap"><table class="table"><thead><tr><th>Invoice</th><th>Customer</th><th class="hide-sm">Period</th><th class="r">Amount</th><th>Status</th><th class="r"><span class="sr-only">Actions</span></th></tr></thead><tbody>' + r.items.map(function (inv) {
          return '<tr data-click data-invoice-open="' + inv.id + '"><td><button type="button" class="link-btn table__name" data-invoice-open="' + inv.id + '">' + e(inv.number) + '</button><div class="table__sub">Issued ' + e(f.dateShort(inv.issue_date)) + (inv.auto ? ', automatic' : '') + '</div></td><td>' + e(inv.customer.name) + '<div class="table__sub">' + e(inv.customer.phone) + '</div></td>' +
            '<td class="hide-sm">' + e(inv.period_start ? f.dateShort(inv.period_start) + ' to ' + f.dateShort(inv.period_end) : '–') + '</td><td class="r">' + e(f.money(inv.total)) + '</td><td>' + A.invPill(inv) + (inv.status === 'paid' && inv.method ? '<div class="table__sub">' + e(r.methods[inv.method] || inv.method) + '</div>' : '') + '</td>' +
            '<td class="r nowrap">' + (inv.status !== 'void' && inv.wa ? '<button type="button" class="btn btn--sm ' + (inv.wa_sent_at ? 'btn--soft' : 'btn--wa') + '" data-wa-inv="' + inv.id + '" title="' + (inv.wa_sent_at ? 'Sent ' + e(f.ago(inv.wa_sent_at)) + '. Send again' : 'Send on WhatsApp') + '">' + ic('whatsapp-logo', 'ic--s') + (inv.wa_sent_at ? 'Sent' : 'Send') + '</button> ' : '') + (inv.status === 'unpaid' ? '<button type="button" class="btn btn--sm btn--go" data-quick-pay="' + inv.id + '">Mark paid</button>' : '') + '</td></tr>';
        }).join('') + '</tbody></table></div></section>';
      }
      $view.html(html);
      HX.countUp($view);
      var t;
      $view.find('[data-isearch]').on('input', function () {
        var v = this.value;
        clearTimeout(t);
        t = setTimeout(function () { S.iQuery = v; loadInvoices($view); setTimeout(function () { var i = $view.find('[data-isearch]')[0]; if (i) { i.focus(); i.setSelectionRange(v.length, v.length); } }, 0); }, 350);
      });
      $view.find('[data-ifilter]').on('click', function () { S.iStatus = $(this).data('ifilter'); loadInvoices($view); });
      $view.find('[data-wa-inv]').on('click', function () {
        var $b = $(this);
        var inv = r.items.filter(function (x) { return x.id === +$b.data('wa-inv'); })[0];
        A.sendWa(inv, function () { $b.removeClass('btn--wa').addClass('btn--soft').html(ic('whatsapp-logo', 'ic--s') + 'Sent'); });
      });
      $view.find('[data-quick-pay]').on('click', function () {
        var id = +$(this).data('quick-pay');
        payForm(r.items.filter(function (x) { return x.id === id; })[0], r.methods, function () { loadInvoices($view); });
      });
    }, A.fail($view, function () { loadInvoices($view); }));
  }

  $(d).on('click', '[data-inv-create]', function () { A.newInvoice(null); });
  $(d).on('click', '[data-invoice-open]', function (ev) {
    var ctl = $(ev.target).closest('button, a')[0];
    if (ctl && ctl !== this && !$(ctl).is('[data-invoice-open]')) { return; }
    ev.stopPropagation();
    openInvoice(+$(this).data('invoice-open'));
  });

  function payForm(inv, methods, done) {
    A.formSheet({
      title: 'Mark ' + inv.number + ' as paid',
      body: '<p class="t-2" style="margin-bottom:14px">' + e(inv.customer.name) + ', ' + e(f.money(inv.total)) + '. ' + (inv.period_start ? 'Their plan will run until ' + e(f.dateLong(inv.period_end)) + '. ' : '') + 'A receipt goes to their app and email.</p><div class="form-grid">' +
        A.field('method', 'Paid by', { type: 'select', options: Object.keys(methods).map(function (k) { return [k, methods[k]]; }) }) +
        A.field('date', 'Paid on', { type: 'date', value: HX.today() }) +
        A.field('ref', 'Reference', { optional: true, span: true, placeholder: 'Transaction ID from the screenshot', max: 80 }) + '</div>',
      save: 'Mark paid and send receipt',
      action: 'a.invoice_pay',
      extra: { id: inv.id },
      done: function () { HX.toast('Paid. Receipt sent.', { type: 'go' }); if (done) { done(); } }
    });
  }

  A.openInvoice = function (id) { openInvoice(id); };
  function openInvoice(id) {
    var sh = HX.sheet({ title: 'Invoice', wide: true, body: HX.skeleton(3) });
    A.get('a.invoice', { id: id }).then(function (r) {
      var inv = r.invoice;
      sh.setTitle(inv.number);
      var html = '<div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:16px">' + A.invPill(inv) +
        (inv.emailed_at ? '<span class="pill">' + ic('envelope', 'ic--s') + 'Emailed ' + e(f.ago(inv.emailed_at)) + '</span>' : '') +
        (inv.receipt_emailed_at ? '<span class="pill pill--go">' + ic('envelope', 'ic--s') + 'Receipt emailed</span>' : '') +
        (inv.wa_sent_at ? '<span class="pill pill--go">' + ic('whatsapp-logo', 'ic--s') + 'Sent on WhatsApp ' + e(f.ago(inv.wa_sent_at)) + '</span>' : '') +
        (inv.pay_ref ? '<span class="pill">Ref ' + e(inv.pay_ref) + '</span>' : '') + '</div>';
      html += '<div class="doc-frame">' + HX.invoiceDoc(inv, r.business, r.methods) + '</div>';
      html += '<div class="callout__actions" style="margin-top:18px">' +
        (inv.status !== 'void' && inv.wa ? '<button type="button" class="btn btn--wa" data-wa>' + ic('whatsapp-logo', 'ic--s') + (inv.status === 'paid' ? 'Send receipt on WhatsApp' : 'Send on WhatsApp') + '</button>' : '') +
        (inv.status === 'unpaid' ? '<button type="button" class="btn btn--go" data-pay>' + ic('check', 'ic--s') + 'Mark paid</button>' : '') +
        '<button type="button" class="btn btn--soft" data-print>' + ic('printer', 'ic--s') + 'Print or PDF</button>' +
        (inv.status !== 'void' ? '<button type="button" class="btn btn--soft" data-email>' + ic('envelope', 'ic--s') + 'Email ' + (inv.status === 'paid' ? 'receipt' : 'invoice') + '</button>' : '') +
        (inv.status !== 'void' ? '<a class="btn btn--soft" href="' + e(inv.public_url) + '" target="_blank" rel="noopener">' + ic('arrow-up-right', 'ic--s') + 'Customer view</a>' : '') +
        (inv.status === 'unpaid' && inv.penalties ? '<button type="button" class="btn btn--soft" data-waive>' + ic('x-circle', 'ic--s') + 'Waive late fines</button>' : '') +
        (inv.status === 'unpaid' ? '<button type="button" class="btn btn--danger" data-void>Cancel invoice</button>' : '') + '</div>' +
        (inv.status === 'unpaid' && inv.overdue_days ? '<p class="t-sm t-muted" style="margin-top:10px">Overdue ' + HX.plural(inv.overdue_days, 'day') + (inv.penalties ? ', ' + HX.plural(inv.penalties, 'late fine') + ' added' : '') + (inv.fees_waived ? '. Fines waived; no new ones are added.' : '.') + '</p>' : '');
      if (inv.status !== 'void') { html += '<details class="wa-preview"><summary>WhatsApp message</summary><pre>' + e(inv.wa_text) + '</pre></details>'; }
      sh.$body.html(html);
      sh.$el.on('click', '[data-wa]', function () { A.sendWa(inv, function () { HX.toast('WhatsApp opened with the invoice', { type: 'go' }); }); });
      sh.$el.on('click', '[data-print]', function () { HX.print(HX.invoiceDoc(inv, r.business, r.methods)); });
      sh.$el.on('click', '[data-email]', function () {
        HX.busy(this, HX.post('a.invoice_email', { id: inv.id })).then(function (res) { HX.toast(res.message, { type: 'go' }); });
      });
      sh.$el.on('click', '[data-pay]', function () {
        sh.close();
        setTimeout(function () { payForm(inv, r.methods, function () { HX.router.render(); }); }, 300);
      });
      sh.$el.on('click', '[data-waive]', function () {
        HX.confirm({ title: 'Waive the late fines on ' + inv.number + '?', text: 'The fines are removed from the invoice and no new ones are added to it. The customer is told.', ok: 'Waive fines' }).then(function (yes) {
          if (yes) { HX.post('a.invoice_waive_fees', { id: inv.id }).then(function (res) { sh.close(); HX.toast('Late fines waived', { type: 'go', text: res.invoice.number + ' is now ' + f.money(res.invoice.total) + '.' }); HX.router.render(); }); }
        });
      });
      sh.$el.on('click', '[data-void]', function () {
        HX.confirm({ title: 'Cancel ' + inv.number + '?', text: 'It stays in the record as cancelled and the customer no longer sees it.', ok: 'Cancel invoice', cancel: 'Keep it', danger: true }).then(function (yes) {
          if (yes) { HX.post('a.invoice_void', { id: inv.id }).then(function () { sh.close(); HX.toast('Invoice cancelled', { type: 'go' }); HX.router.render(); }); }
        });
      });
    }, function (err) { sh.$body.html(HX.errorCard(err)); });
  }

  /** New invoice: choose a customer, then the next month is filled in for you. */
  A.newInvoice = function (customerId) {
    var sh = HX.sheet({ title: 'New invoice', wide: true, body: HX.skeleton(3), foot: '<button type="button" class="btn btn--ghost" data-close>Cancel</button><button type="button" class="btn btn--soft" data-save="0">Save as draft</button><button type="button" class="btn" data-save="1">Send to customer</button>' });
    var prefill = null;
    var draw = function (customers) {
      var html = '<form novalidate>';
      if (!customerId) {
        html += '<div class="field" data-field="customer_id"><label class="label" for="inv-cust">Customer</label><select class="select" id="inv-cust" name="customer_id"><option value="">Choose a customer</option>' + customers.map(function (c) { return '<option value="' + c.id + '">' + e(c.name) + ' (' + e(c.plates || 'no car') + ')</option>'; }).join('') + '</select></div>';
      } else {
        html += '<input type="hidden" name="customer_id" value="' + customerId + '">';
      }
      html += '<div data-inv-body></div></form>';
      sh.$body.html(html);
      if (customerId) { loadPrefill(customerId); }
      sh.$body.find('#inv-cust').on('change', function () { if (this.value) { loadPrefill(+this.value); } else { sh.$body.find('[data-inv-body]').empty(); } });
    };
    var row = function (label, amount) {
      return '<div class="items-editor__row"><input class="input" name="item_label" value="' + e(label || '') + '" placeholder="Description" aria-label="Description"><input class="input" name="item_amount" type="number" inputmode="numeric" value="' + e(amount === undefined ? '' : amount) + '" placeholder="Amount" aria-label="Amount in rupees"><button type="button" class="icon-btn icon-btn--bare" data-del-row aria-label="Remove line">' + ic('trash', 'ic--s') + '</button></div>';
    };
    var total = function () {
      var t = 0;
      sh.$body.find('[name="item_amount"]').each(function () { t += +this.value || 0; });
      t -= +sh.$body.find('[name="discount"]').val() || 0;
      sh.$body.find('[data-total]').text(f.money(Math.max(0, t)));
    };
    function loadPrefill(cid) {
      var $b = sh.$body.find('[data-inv-body]').html(HX.skeleton(2));
      A.get('a.invoice_prefill', { customer_id: cid }).then(function (p) {
        prefill = p;
        var label = p.plan + ', ' + f.dateShort(p.period_start) + ' to ' + f.dateYear(p.period_end);
        $b.html('<div class="form-grid" style="margin-top:14px">' +
          A.field('period_start', 'Service period starts', { type: 'date', value: p.period_start, hint: 'Ends ' + e(f.dateLong(p.period_end)) + '. Marking the invoice paid extends the plan to this date.' }) +
          A.field('due_date', 'Due date', { type: 'date', value: HX.addDays(p.period_start, -1) < HX.today() ? HX.today() : HX.addDays(p.period_start, -1) }) + '</div>' +
          '<div class="field" data-field="items" style="margin-top:16px"><span class="label">Lines</span><div class="items-editor" data-items>' + row(label, p.price) + '</div><button type="button" class="btn btn--sm btn--ghost" style="margin-top:8px;justify-self:start" data-add-row>' + ic('plus', 'ic--s') + 'Add line</button></div>' +
          '<div class="form-grid" style="margin-top:16px">' + A.field('discount', 'Discount (Rs)', { type: 'number', mode: 'numeric', min: 0, value: '', optional: true, hint: p.referrals ? 'This customer has ' + HX.plural(p.referrals, 'referral') + '. A referral gives 50% off one month (' + e(f.money(Math.round(p.price / 2))) + ').' : '' }) +
          A.field('discount_note', 'Discount reason', { optional: true, placeholder: 'Referral reward, 50% off' }) +
          A.field('note', 'Note on the invoice', { optional: true, span: true, max: 300 }) + '</div>' +
          '<p style="margin-top:16px;font-size:1.25rem;font-weight:600;text-align:right">Total <span data-total>' + e(f.money(p.price)) + '</span></p>' +
          (p.customer.email ? '<p class="t-sm t-muted" style="text-align:right">Sending emails it to ' + e(p.customer.email) + ' and notifies their app.</p>' : '<p class="t-sm t-amber" style="text-align:right">No email on file: the customer sees it in the app only.</p>'));
        $b.on('input', 'input', total);
        $b.find('[name="period_start"]').on('change', function () {
          if (this.value) { $b.find('[name="due_date"]').val(HX.addDays(this.value, -1) < HX.today() ? HX.today() : HX.addDays(this.value, -1)); }
        });
      }, function (err) { $b.html(HX.errorCard(err)); });
    }
    sh.$el.on('click', '[data-add-row]', function () { sh.$body.find('[data-items]').append(row('', '')); });
    sh.$el.on('click', '[data-del-row]', function () { if (sh.$body.find('.items-editor__row').length > 1) { $(this).closest('.items-editor__row').remove(); total(); } });
    sh.$el.on('click', '[data-save]', function () {
      var $form = sh.$body.find('form');
      HX.clearErrors($form);
      var cid = +$form.find('[name="customer_id"]').val();
      if (!cid) { HX.showError($form, { field: 'customer_id', message: 'Choose a customer.' }); return; }
      if (!prefill) { return; }
      var items = [];
      $form.find('.items-editor__row').each(function () {
        var l = $(this).find('[name="item_label"]').val().trim();
        var a = $(this).find('[name="item_amount"]').val();
        if (l) { items.push({ label: l, amount: a }); }
      });
      var body = {
        customer_id: cid,
        period_start: $form.find('[name="period_start"]').val(),
        due_date: $form.find('[name="due_date"]').val(),
        items: items,
        discount: $form.find('[name="discount"]').val(),
        discount_note: $form.find('[name="discount_note"]').val(),
        note: $form.find('[name="note"]').val(),
        send: +$(this).data('save')
      };
      var send = body.send;
      HX.busy(this, HX.post('a.invoice_create', body, { quiet: true })).then(function (r) {
        sh.close();
        HX.toast(send ? 'Invoice sent' : 'Invoice saved', { type: 'go', text: r.invoice.number + ', ' + f.money(r.invoice.total) });
        HX.router.render();
      }, function (err) { HX.showError($form, err); });
    });
    if (customerId) { draw([]); } else {
      A.get('a.customers', { filter: 'all' }).then(function (r) { draw(r.items); }, function (err) { sh.$body.html(HX.errorCard(err)); });
    }
  };

  /* ============================== PAYROLL ============================== */

  A.routes.payroll = function (arg, $view) {
    var month = arg && /^\d{4}-\d{2}$/.test(arg) ? arg : HX.today().slice(0, 7);
    $view.html(A.head('Payroll', 'Pay worked out from cars, reviews, complaints, days off and late clock-ins.') + HX.skeleton(5));
    A.get('a.payroll', { month: month }).then(function (r) { renderPayroll(r, $view); }, A.fail($view, function () { A.routes.payroll(arg, $view); }));
  };

  function monthShift(ym, n) {
    var dt = new Date(+ym.slice(0, 4), +ym.slice(5) - 1 + n, 1);
    return HX.iso(dt).slice(0, 7);
  }

  function renderPayroll(r, $view) {
    var t = r.totals;
    var month = r.month;
    var ru = r.rules;
    var nav = '<div class="datenav"><button type="button" class="icon-btn" data-pm="' + monthShift(month, -1) + '" aria-label="Previous month">' + ic('caret-left', 'ic--s') + '</button><span class="t-strong" style="padding:0 8px">' + e(f.month(month)) + '</span><button type="button" class="icon-btn" data-pm="' + monthShift(month, 1) + '" aria-label="Next month"' + (monthShift(month, 1) > HX.today().slice(0, 7) ? ' disabled' : '') + '>' + ic('caret-right', 'ic--s') + '</button></div>';
    var html = A.head('Payroll', e(f.money(ru.per_car)) + ' per car on the team list and ' + e(f.money(ru.per_review)) + ' per positive review; less ' + e(f.money(ru.complaint)) + ' a complaint (' + e(f.money(ru.repeat_complaint)) + ' for a 2nd from the same customer), ' + e(f.money(ru.off)) + ' a day off and ' + e(f.money(ru.late)) + ' a late clock-in. <a href="#settings/staff">Change in Settings</a>', nav +
      '<button type="button" class="btn btn--sm btn--soft" data-export="payroll" data-month="' + month + '">' + ic('download', 'ic--s') + 'Export</button><button type="button" class="btn btn--sm" data-adv-any>' + ic('coins', 'ic--s') + 'Record advance</button>');
    html += '<div class="kpis">' +
      '<div class="kpi kpi--stage"><span class="kpi__label">Net payroll</span><span class="kpi__value" data-count="' + t.net + '" data-prefix="Rs ">0</span><span class="kpi__foot">Paid so far: ' + e(f.money(t.paid)) + '</span></div>' +
      '<div class="kpi"><span class="kpi__label">Earned</span><span class="kpi__value t-go" data-count="' + t.earn + '" data-prefix="Rs ">0</span></div>' +
      '<div class="kpi"><span class="kpi__label">Deductions</span><span class="kpi__value t-stop" data-count="' + t.deductions + '" data-prefix="Rs ">0</span></div>' +
      '<div class="kpi"><span class="kpi__label">Advances taken</span><span class="kpi__value t-amber" data-count="' + t.advances + '" data-prefix="Rs ">0</span></div></div>';
    if (!r.lines.length) {
      html += HX.empty({ icon: 'hand-coins', title: 'No employees yet', text: 'Add employees and their team to run payroll.', action: '<a class="btn" href="#employees">Add employees</a>' });
      $view.html(html);
      return;
    }
    html += '<section class="panel"><div class="tablewrap"><table class="table"><thead><tr><th>Employee</th><th class="r">Cars</th><th class="r">Reviews</th><th class="r">Deductions</th><th class="r">Advances</th><th class="r">Net</th><th><span class="sr-only">Actions</span></th></tr></thead><tbody>' + r.lines.map(function (l) {
      var paid = l.status === 'paid';
      var n = l.counts;
      var parts = n ? [[n.complaints, 'complaint'], [n.offs, 'day off'], [n.lates, 'late']].filter(function (p) { return p[0]; }).map(function (p) { return HX.plural(p[0], p[1]).replace('day offs', 'days off'); }).join(', ') : '';
      return '<tr><td><a class="table__name" href="#employee/' + l.employee_id + '">' + e(l.name) + '</a><div class="table__sub">' + e(l.code || '') + '</div></td>' +
        '<td class="r">' + (n ? n.cars : '–') + '</td><td class="r">' + (n ? n.reviews : '–') + '</td>' +
        '<td class="r t-stop">' + (l.deductions ? '−' + e(f.money(l.deductions)) : '–') + (parts ? '<div class="table__sub">' + e(parts) + '</div>' : '') + '</td>' +
        '<td class="r t-amber">' + (l.advances ? '−' + e(f.money(l.advances)) : '–') + '</td>' +
        '<td class="r"><strong>' + e(f.money(l.net)) + '</strong>' + (l.breakdown && l.breakdown.override ? '<div class="table__sub">Set by admin</div>' : '') + '</td>' +
        '<td class="r nowrap">' + (l.breakdown ? '<button type="button" class="btn btn--sm btn--soft" data-breakdown="' + l.employee_id + '">Breakdown</button> ' : '') +
        (paid ? '<span class="pill pill--go">Paid ' + e(f.dateShort(l.paid_at)) + '</span> <button type="button" class="btn btn--sm btn--ghost" data-slip="' + l.employee_id + '">Payslip</button> <button type="button" class="btn btn--sm btn--ghost" data-reopen="' + l.employee_id + '">Reopen</button>' :
          '<button type="button" class="btn btn--sm btn--go" data-paynow="' + l.employee_id + '">Pay</button>') + '</td></tr>';
    }).join('') + '</tbody></table></div></section>';
    html += '<section class="panel"><div class="panel__head"><h3 class="panel__title">Advances in ' + e(f.month(month)) + '</h3></div><div class="panel__body panel__body--flush">' + (r.advances.length ? '<div class="tablewrap"><table class="table"><tbody>' + r.advances.map(function (a) {
      return '<tr><td>' + e(a.name) + '</td><td class="nowrap">' + e(f.date(a.date)) + '</td><td class="r">' + e(f.money(a.amount)) + '</td><td class="t-sm">' + e(a.note || '') + '</td><td class="r"><button type="button" class="icon-btn icon-btn--bare" data-adv-del="' + a.id + '" aria-label="Remove advance">' + ic('trash', 'ic--s') + '</button></td></tr>';
    }).join('') + '</tbody></table></div>' : '<p class="t-muted" style="padding:0 20px 20px">No advances this month.</p>') + '</div></section>';
    $view.html(html);
    HX.countUp($view);

    var line = function (id) { return r.lines.filter(function (l) { return l.employee_id === +id; })[0]; };
    $view.find('[data-pm]').on('click', function () { if (!this.disabled) { HX.router.go('payroll/' + $(this).data('pm')); } });
    $view.find('[data-adv-any]').on('click', function () { A.advanceForm(null, null, r.lines); });
    $view.find('[data-adv-del]').on('click', function () {
      var id = $(this).data('adv-del');
      HX.confirm({ title: 'Remove this advance?', text: 'It will no longer be deducted.', ok: 'Remove', danger: true }).then(function (yes) { if (yes) { HX.post('a.advance_delete', { id: id }).then(function () { HX.router.render(); }); } });
    });
    $view.find('[data-breakdown]').on('click', function () { A.payBreakdown(line($(this).data('breakdown')), month, function () { HX.router.render(); }); });
    $view.find('[data-paynow]').on('click', function () { payNow(line($(this).data('paynow')), month, r.methods); });
    $view.find('[data-reopen]').on('click', function () {
      var id = $(this).data('reopen');
      HX.confirm({ title: 'Reopen this payslip?', text: 'Use this to correct a mistake. The pay is worked out again from the records; mark it paid again afterwards.', ok: 'Reopen' }).then(function (yes) { if (yes) { HX.post('a.payroll_reopen', { employee_id: id, month: month }).then(function () { HX.router.render(); }); } });
    });
    $view.find('[data-slip]').on('click', function () {
      var l = line($(this).data('slip'));
      HX.print(payslip(l, r.methods));
    });
  }

  function payNow(l, month, methods) {
    var b = l.breakdown;
    A.formSheet({
      title: 'Pay ' + l.name,
      body: '<div class="kpi kpi--stage" style="margin-bottom:16px"><span class="kpi__label">Net pay for ' + e(f.month(month)) + '</span><span class="kpi__value">' + e(f.money(l.net)) + '</span><span class="kpi__foot">' + e(f.money(b.earn)) + ' earned, ' + e(f.money(b.deductions)) + ' deducted, ' + e(f.money(b.advances)) + ' advances' + (b.override ? '. Final salary set by admin.' : '') + '</span></div>' +
        A.field('method', 'Paid by', { type: 'select', options: Object.keys(methods).map(function (k) { return [k, methods[k]]; }) }) +
        '<p class="field__hint" style="margin-top:10px">The breakdown is saved with the payment, so later complaints or changes don’t alter this month.</p>',
      save: 'Mark as paid',
      action: 'a.payroll_pay',
      extra: { employee_id: l.employee_id, month: month },
      done: function () { HX.toast(l.name + ' paid', { type: 'go', text: 'They were notified.' }); HX.router.render(); }
    });
  }

  /** One employee's month: every line with Waive, extra deduction or pay, and the final salary. Shared with the employee page. */
  A.payBreakdown = function (l, month, onChange) {
    var editable = l.status !== 'paid';
    var changed = false;
    var sh = HX.sheet({
      title: l.name + ', ' + f.month(month),
      wide: true,
      body: '',
      foot: '<button type="button" class="btn btn--ghost" data-close>Close</button>',
      onClose: function () { if (changed && onChange) { onChange(); } }
    });
    var draw = function (cur) {
      l = cur;
      var b = cur.breakdown;
      sh.$body.html('<div class="paysum"><div><p class="paysum__label">' + (cur.status === 'paid' ? 'Paid' : 'Pay so far') + '</p><p class="paysum__net">' + e(f.money(cur.net)) + '</p></div>' +
        (cur.status === 'paid' ? '<span class="pill pill--go">Paid ' + e(f.dateShort(cur.paid_at)) + '</span>' : '<span class="pill">Open</span>') + '</div>' +
        (editable ? '<div class="payacts"><button type="button" class="btn btn--sm btn--soft" data-pay-act="deduct">' + ic('minus', 'ic--s') + 'Add deduction</button><button type="button" class="btn btn--sm btn--soft" data-pay-act="add">' + ic('plus', 'ic--s') + 'Add extra pay</button>' +
          (b.override ? '<button type="button" class="btn btn--sm btn--ghost" data-pay-act="clear_override">Clear final salary</button>' : '<button type="button" class="btn btn--sm btn--soft" data-pay-act="override">' + ic('pencil', 'ic--s') + 'Set final salary</button>') + '</div>' :
          '<p class="t-sm t-muted" style="margin-bottom:14px">This month is paid, so it can’t change. Reopen it on the payroll page to correct it.</p>') +
        HX.payLinesHtml(b, { admin: true, editable: editable }));
    };
    var send = function (body, msg) {
      return HX.post('a.pay_adjust', $.extend({ employee_id: l.employee_id, month: month }, body)).then(function (r) {
        changed = true;
        HX.toast(msg, { type: 'go' });
        draw(r.line);
      });
    };
    var ask = function (o) {
      A.formSheet({
        title: o.title,
        body: (o.note ? '<p class="t-2 t-sm" style="margin-bottom:14px">' + o.note + '</p>' : '') + '<div class="form-grid">' +
          (o.amount ? A.field('amount', o.amount, { type: 'number', mode: 'numeric', min: 0, value: o.value }) : '') +
          A.field('reason', 'Reason', { span: !o.amount, max: 200, placeholder: o.placeholder, hint: 'Shown in the breakdown and to the employee.' }) + '</div>',
        save: o.save,
        action: 'a.pay_adjust',
        extra: $.extend({ employee_id: l.employee_id, month: month }, o.extra),
        done: function (r) { changed = true; HX.toast(o.done, { type: 'go' }); draw(r.line); }
      });
    };
    sh.$el.on('click', '[data-pay-act]', function () {
      var act = $(this).data('pay-act');
      if (act === 'waive') { ask({ title: 'Waive this deduction', note: e($(this).data('label')) + '.', save: 'Waive it', extra: { kind: 'waive', ref: $(this).data('ref') }, done: 'Deduction waived', placeholder: 'Customer was mistaken' }); }
      if (act === 'restore') { send({ kind: 'restore', ref: $(this).data('ref') }, 'Deduction restored'); }
      if (act === 'remove') { send({ kind: 'remove', id: $(this).data('id') }, 'Removed'); }
      if (act === 'deduct') { ask({ title: 'Add a deduction', amount: 'Amount (Rs)', save: 'Add deduction', extra: { kind: 'deduct' }, done: 'Deduction added', placeholder: 'Lost microfibre cloths' }); }
      if (act === 'add') { ask({ title: 'Add extra pay', amount: 'Amount (Rs)', save: 'Add extra pay', extra: { kind: 'add' }, done: 'Extra pay added', placeholder: 'Covered a colleague’s cars' }); }
      if (act === 'override') { ask({ title: 'Set the final salary', note: 'Worked out from the records: ' + e(f.money(Math.max(0, l.breakdown.computed))) + '. The final salary replaces it; the breakdown stays visible.', amount: 'Final salary (Rs)', value: Math.max(0, l.breakdown.computed), save: 'Set final salary', extra: { kind: 'override' }, done: 'Final salary set' }); }
      if (act === 'clear_override') { send({ kind: 'clear_override' }, 'Final salary cleared'); }
    });
    draw(l);
  };

  function payslip(l, methods) {
    var biz = HX.state.business;
    var b = l.breakdown;
    var row = function (a, amt, sub) { return '<tr><td>' + a + (sub ? '<div style="color:#6a6f78;font-size:12px">' + sub + '</div>' : '') + '</td><td class="r">' + amt + '</td></tr>'; };
    var lines = b ? b.lines.filter(function (x) { return !x.waived; }).map(function (x) { return row(e(x.label), (x.amount < 0 ? '&minus;' : '') + f.money(Math.abs(x.amount)), x.detail ? e(x.detail) : ''); }).join('') +
      (b.override ? row('Final salary set by ' + e(b.override.by), f.money(b.override.amount), e(b.override.reason)) : '') : row('Net pay', f.money(l.net));
    var meta = [['Paid', f.dateYear(l.paid_at)], ['Days worked', String(l.days_worked)], ['Cars cleaned', String(l.washes)], ['Rating', l.rating_avg ? l.rating_avg.toFixed(2) + ' from ' + l.rating_count : 'Not rated']];
    if (l.method) { meta.splice(1, 0, ['Paid by', methods[l.method] || l.method]); }
    return '<article class="doc doc--paid"><header class="doc__band"><svg class="doc__hex" viewBox="0 0 100 100" aria-hidden="true"><polygon points="50,3 93,27 93,73 50,97 7,73 7,27"/><polygon points="50,18 80,35 80,65 50,82 20,65 20,35"/></svg>' +
      '<div class="doc__from"><div class="doc__brand"><span class="logo-mark"></span><span class="logo-word" role="img" aria-label="' + e(biz.name || 'HEXAGON') + '"></span></div><p class="doc__contact">' + e(biz.address || '') + (biz.phone ? '<br>' + e(biz.phone) : '') + '</p></div>' +
      '<div class="doc__kind"><span class="doc__kind-label">Payslip</span><span class="doc__no">' + e(f.month(l.month)) + '</span></div></header>' +
      '<div class="doc__body"><section class="doc__hero"><div><p class="doc__label">Net paid</p><p class="doc__amount">' + f.money(l.net) + '</p></div><span class="doc__status doc__status--paid">Paid</span></section>' +
      '<dl class="doc__meta">' + meta.map(function (m) { return '<div><dt class="doc__label">' + e(m[0]) + '</dt><dd>' + e(m[1]) + '</dd></div>'; }).join('') + '</dl>' +
      '<div class="doc__parties"><div><p class="doc__label">Employee</p><p><strong>' + e(l.name) + '</strong>' + (l.code ? '<br>' + e(l.code) : '') + '</p></div><div><p class="doc__label">From</p><p><strong>' + e(biz.name || 'HEXAGON') + '</strong><br>' + e(biz.address || '') + '</p></div></div>' +
      '<table class="doc__items"><thead><tr><th>Item</th><th class="r">Amount</th></tr></thead><tbody>' + lines + '</tbody></table>' +
      '<div class="doc__totals"><div class="doc__grand"><span>Net paid</span><span class="r">' + f.money(l.net) + '</span></div></div>' +
      '<footer class="doc__foot"><span>' + e(biz.name || 'HEXAGON') + '</span>' + (biz.phone ? '<span>' + e(biz.phone) + '</span>' : '') + '</footer></div></article>';
  }
})(window, document, jQuery);
