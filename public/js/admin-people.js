/* HEXAGON admin: customers and their cars, employees, locations and teams. */
(function (w, d, $) {
  'use strict';

  var e = HX.esc;
  var ic = HX.icon;
  var f = HX.fmt;
  var A = w.HXA;
  var S = { cFilter: 'all', cQuery: '' };

  /* ============================== CUSTOMERS ============================== */

  A.routes.customers = function (arg, $view) {
    if (arg === 'new') { setTimeout(function () { customerForm(null); }, 50); }
    if (arg === 'suspended') { S.cFilter = 'suspended'; }
    $view.html(A.head('Customers', 'Subscriptions, cars and contact details.', '<button type="button" class="btn btn--sm" data-new-customer>' + ic('user-plus', 'ic--s') + 'Add customer</button>') + HX.skeleton(5));
    loadCustomers($view);
  };

  function loadCustomers($view) {
    A.get('a.customers', { q: S.cQuery, filter: S.cFilter }).then(function (r) {
      var html = A.head('Customers', HX.plural(r.items.length, 'customer') + (S.cFilter !== 'all' || S.cQuery ? ' match' : '') + '.', '<button type="button" class="btn btn--sm btn--soft" data-export="customers">' + ic('download', 'ic--s') + 'Export</button><button type="button" class="btn btn--sm" data-new-customer>' + ic('user-plus', 'ic--s') + 'Add customer</button>');
      html += '<div class="toolbar"><div class="chips" role="group" aria-label="Filter customers">' + [['all', 'All'], ['active', 'Active'], ['ending', 'Ending soon'], ['unpaid', 'Unpaid'], ['suspended', 'Suspended'], ['expired', 'Ended or not started']].map(function (x) {
        return '<button type="button" class="chip' + (S.cFilter === x[0] ? ' is-on' : '') + '" aria-pressed="' + (S.cFilter === x[0]) + '" data-cfilter="' + x[0] + '">' + x[1] + '</button>';
      }).join('') + '</div><label class="search"><span class="sr-only">Search customers</span>' + ic('magnifying-glass', 'ic--s') + '<input class="input" type="search" placeholder="Name, mobile or plate" value="' + e(S.cQuery) + '" data-csearch></label></div>';
      if (!r.items.length) {
        html += HX.empty({ icon: 'users-three', title: S.cQuery || S.cFilter !== 'all' ? 'No customers match' : 'No customers yet', text: S.cQuery || S.cFilter !== 'all' ? 'Try another search or filter.' : 'Add your first customer and their car. They get a setup code on WhatsApp.', action: '<button type="button" class="btn" data-new-customer>Add customer</button>' });
      } else {
        html += '<section class="panel"><div class="tablewrap"><table class="table"><thead><tr><th>Customer</th><th>Cars</th><th class="r hide-sm">Monthly</th><th>Plan</th><th class="hide-sm">App</th><th><span class="sr-only">Actions</span></th></tr></thead><tbody>' + r.items.map(function (c) {
          return '<tr data-href="customer/' + c.id + '"><td><div class="cell-person">' + HX.avatar(c.name, null, 'avatar--sm') + '<div><a class="table__name" href="#customer/' + c.id + '">' + e(c.name) + '</a><div class="table__sub">' + e(c.phone_local) + (c.area ? ', ' + e(c.area) : '') + '</div></div></div></td>' +
            '<td>' + (c.plates ? c.plates.split(', ').map(function (p) { return HX.plate(p); }).join(' ') : '<span class="t-muted">No car</span>') + '</td>' +
            '<td class="r hide-sm">' + e(f.money(c.price)) + (c.monthly_fee ? '<div class="table__sub">custom</div>' : '') + '</td>' +
            '<td>' + A.subPill(c.sub) + (+c.unpaid ? ' <span class="pill pill--stop">' + c.unpaid + ' unpaid</span>' : '') + '</td>' +
            '<td class="hide-sm">' + (c.status === 'disabled' ? '<span class="pill">Off</span>' : c.status === 'invited' ? '<span class="pill pill--amber">Invited</span>' : '<span class="t-sm t-muted">' + (c.last_login ? 'Seen ' + e(f.ago(c.last_login)) : 'Active') + '</span>') + '</td>' +
            '<td class="r">' + custMenu(c) + '</td></tr>';
        }).join('') + '</tbody></table></div></section>';
      }
      $view.html(html);
      var t;
      $view.find('[data-csearch]').on('input', function () {
        var v = this.value;
        clearTimeout(t);
        t = setTimeout(function () { S.cQuery = v; loadCustomers($view); setTimeout(function () { var i = $view.find('[data-csearch]')[0]; if (i) { i.focus(); i.setSelectionRange(v.length, v.length); } }, 0); }, 350);
      });
      $view.find('[data-cfilter]').on('click', function () { S.cFilter = $(this).data('cfilter'); loadCustomers($view); });
    }, A.fail($view, function () { loadCustomers($view); }));
  }

  /** The three-dot menu on a customer row: edit (loads the full profile first) and delete. */
  function custMenu(c) {
    return '<span class="rowmenu"><button type="button" class="icon-btn icon-btn--bare" data-cust-menu aria-label="More for ' + e(c.name) + '" aria-haspopup="menu" aria-expanded="false">' + ic('dots-three', 'ic--s') + '</button>' +
      '<span class="rowmenu__list" role="menu" hidden>' +
      '<button type="button" role="menuitem" data-cust-edit="' + c.id + '">' + ic('pencil', 'ic--s') + 'Edit</button>' +
      '<button type="button" role="menuitem" class="is-danger" data-cust-del="' + c.id + '" data-cust-name="' + e(c.name) + '">' + ic('trash', 'ic--s') + 'Delete</button>' +
      '</span></span>';
  }

  function deleteCustomer(id, name, done) {
    HX.confirm({
      title: 'Delete ' + name + '?',
      text: 'This removes them from the customer list and switches off their sign-in. Their cars, visits and invoices are kept, and the profile can be restored.',
      ok: 'Delete customer',
      danger: true
    }).then(function (yes) {
      if (yes) {
        HX.post('a.customer_delete', { id: id }).then(function () {
          HX.toast(name + ' deleted', { type: 'go' });
          done();
        });
      }
    });
  }

  $(d).on('click', '[data-cust-menu]', function (ev) {
    ev.stopPropagation();
    var $m = $(this).closest('.rowmenu');
    var wasOpen = !$m.find('.rowmenu__list').prop('hidden');
    closeEmpMenus();
    if (!wasOpen) {
      $m.find('.rowmenu__list').prop('hidden', false);
      $(this).attr('aria-expanded', 'true');
    }
  });

  $(d).on('click', '[data-cust-edit]', function () {
    var id = +$(this).data('cust-edit');
    A.get('a.customer', { id: id }).then(function (r) { customerForm(r.customer); });
  });

  $(d).on('click', '[data-cust-del]', function () {
    var id = +$(this).data('cust-del');
    var name = $(this).data('cust-name') || 'this customer';
    deleteCustomer(id, name, function () { HX.router.render(); });
  });

  $(d).on('click', '[data-new-customer]', function () { customerForm(null); });

  function customerForm(c) {
    var isNew = !c;
    c = c || {};
    A.formSheet({
      title: isNew ? 'Add customer' : 'Edit ' + c.name,
      wide: true,
      body: '<div class="form-grid">' +
        A.field('name', 'Full name', { value: c.name, auto: 'off' }) +
        A.field('phone', 'Mobile number', { value: c.phone_local, type: 'tel', mode: 'tel', placeholder: '0300-1234567', hint: 'They sign in with this number.' }) +
        A.field('email', 'Email', { value: c.email, type: 'email', mode: 'email', optional: true, hint: 'Invoices and receipts are emailed here.' }) +
        A.field('area', 'Area', { value: c.area, optional: true, placeholder: 'DHA Phase 8' }) +
        A.field('address', 'Address', { value: c.address, optional: true, span: true }) +
        '</div><div class="form-section"><p class="form-section__title">Subscription</p><div class="form-grid">' +
        A.field('sub_start', 'Start date', { type: 'date', value: c.sub_start, optional: true, hint: 'First day of service.' }) +
        A.field('sub_end', 'Paid until', { type: 'date', value: c.sub_end, optional: true, hint: 'Usually set by marking an invoice paid.' }) +
        A.field('monthly_fee', 'Custom monthly price (Rs)', { type: 'number', mode: 'numeric', min: 0, value: c.monthly_fee, optional: true, hint: 'Leave empty to use the plan price for the number of cars. Use it for 4 or more cars.' }) +
        (isNew ? A.field('referral', 'Referral code', { optional: true, placeholder: 'e.g. RAYYAN20', hint: 'The referrer is told and gets 50% off a month.' }) : '<div></div>') +
        A.field('notes', 'Private notes', { type: 'textarea', value: c.notes, optional: true, span: true, max: 600 }) + '</div></div>',
      save: isNew ? 'Add customer' : 'Save changes',
      action: 'a.customer_save',
      extra: isNew ? {} : { id: c.id },
      done: function (r) {
        HX.toast(isNew ? 'Customer added' : 'Saved', { type: 'go' });
        if (isNew) {
          HX.router.go('customer/' + r.id);
          setTimeout(function () { A.invite(r.invite, 'Your customer'); }, 300);
        } else {
          HX.router.render();
        }
      }
    });
  }

  A.routes.customer = function (arg, $view) {
    $view.html(A.head('Customer', '') + HX.skeleton('stage'));
    A.get('a.customer', { id: arg }).then(function (r) { renderCustomer(r, $view); }, A.fail($view, function () { A.routes.customer(arg, $view); }));
  };

  function renderCustomer(r, $view) {
    var c = r.customer;
    var sub = c.sub;
    var actions = '<a class="btn btn--sm btn--wa" href="' + HX.wa('Hi ' + c.name.split(' ')[0] + ', this is HEXAGON.', c.phone) + '" target="_blank" rel="noopener">' + ic('whatsapp-logo', 'ic--s') + 'WhatsApp</a>' +
      '<button type="button" class="btn btn--sm btn--soft" data-edit-c>' + ic('pencil', 'ic--s') + 'Edit</button>' +
      '<button type="button" class="btn btn--sm btn--soft" data-code>' + ic('key', 'ic--s') + (c.has_password ? 'Reset password' : 'Send setup code') + '</button>' +
      '<button type="button" class="btn btn--sm" data-inv-new>' + ic('receipt', 'ic--s') + 'New invoice</button>' +
      '<button type="button" class="btn btn--sm btn--soft" data-cust-del-page="' + c.id + '">' + ic('trash', 'ic--s') + 'Delete</button>';
    var html = '<p style="margin:4px 0 0"><a class="t-sm t-strong" href="#customers">' + ic('arrow-left', 'ic--s') + ' Customers</a></p>';
    html += A.head(c.name, e(c.phone_local) + (c.email ? ' &middot; ' + e(c.email) : '') + (c.area ? ' &middot; ' + e(c.area) : ''), actions);
    var o = c.overdue;
    if (o) {
      html += '<div class="callout callout--stop" style="margin-bottom:16px"><span class="callout__icon">' + ic(o.suspended_at ? 'prohibit' : 'warning') + '</span><div><p class="callout__title">' + (o.suspended_at ? 'Service suspended since ' + e(f.dateShort(o.suspended_at)) : 'Payment overdue, ' + HX.plural(o.days, 'day')) + '</p>' +
        '<p class="callout__text">' + e(f.money(o.total)) + ' owed on invoice ' + e(o.number) + ', due ' + e(f.dateShort(o.due_date)) + (o.fines ? ', including ' + e(f.money(o.fines)) + ' in late fines' : '') + '.' + (o.suspended_at ? ' Their cars are off the schedule until it is paid in full.' : ' Service is suspended on ' + e(f.dateShort(o.suspend_on)) + ' unless it’s paid.') + '</p>' +
        '<div class="callout__actions"><button type="button" class="btn btn--sm" data-invoice-open="' + o.invoice_id + '">Open invoice</button>' + (o.suspended_at ? '<button type="button" class="btn btn--sm btn--soft" data-unsuspend>Turn service back on</button>' : '') + '</div></div></div>';
    }
    html += '<div class="kpis">' +
      '<div class="kpi kpi--stage"><span class="kpi__label">' + e(c.plan) + '</span><span class="kpi__value">' + e(f.money(c.price)) + '<small> a month</small></span><span class="kpi__foot">' + (c.monthly_fee ? 'Custom price' : 'Plan price') + '</span></div>' +
      '<div class="kpi"><span class="kpi__label">Paid until</span><span class="kpi__value" style="font-size:1.6rem">' + e(sub.sub_end ? f.dateYear(sub.sub_end) : 'Not set') + '</span><span class="kpi__foot">' + A.subPill(sub) + ' ' +
        (+c.auto_renew ? '<span class="pill pill--go">' + ic('refresh', 'ic--s') + 'Renews monthly</span> <button type="button" class="link-btn" data-renew="0">Stop</button>' : '<span class="pill pill--stop">Stops ' + e(sub.sub_end ? f.dateShort(sub.sub_end) : '') + '</span> <button type="button" class="link-btn" data-renew="1">Resume</button>') + '</span></div>' +
      '<div class="kpi"><span class="kpi__label">Customer since</span><span class="kpi__value" style="font-size:1.6rem">' + e(c.sub_start ? f.dateYear(c.sub_start) : f.dateYear(c.created_at)) + '</span><span class="kpi__foot">' + (c.referrer ? 'Referred by ' + e(c.referrer) : 'Referral code ' + e(c.referral_code || 'not yet issued')) + '</span></div>' +
      '<div class="kpi"><span class="kpi__label">App account</span><span class="kpi__value" style="font-size:1.6rem">' + (c.status === 'disabled' ? 'Switched off' : c.has_password ? 'Active' : 'Invited') + '</span><span class="kpi__foot">' + (c.last_login ? 'Last seen ' + e(f.ago(c.last_login)) : 'Not signed in yet') + ' &middot; <button type="button" class="link-btn" data-toggle-user="' + (c.status === 'disabled' ? 'active' : 'disabled') + '">' + (c.status === 'disabled' ? 'Turn on' : 'Switch off') + '</button></span></div></div>';
    html += '<div class="grid-2"><div>';
    html += '<section class="panel"><div class="panel__head"><h3 class="panel__title">Cars</h3><button type="button" class="btn btn--sm btn--soft" data-car-new>' + ic('plus', 'ic--s') + 'Add car</button></div><div class="panel__body">';
    if (!r.cars.length) { html += HX.empty({ icon: 'car', title: 'No car yet', text: 'Add the customer’s car, its parking spot, team and daily time.' }); }
    r.cars.forEach(function (car) {
      html += '<div class="card card--flat" style="margin-bottom:12px;' + (car.active ? '' : 'opacity:.55') + '">' + (car.photo ? '<div class="thumb" style="margin-bottom:12px;aspect-ratio:16/7"><img src="' + e(car.photo) + '" alt="' + e(car.name + ' ' + car.plate) + '" loading="lazy"></div>' : '') + '<div class="card__head" style="margin-bottom:8px"><div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap">' + HX.plate(car.plate, true) + '<strong>' + e(car.name) + '</strong><span class="t-muted">' + e([car.color, car.year].filter(Boolean).join(', ')) + '</span>' + (car.active ? '' : '<span class="pill">Inactive</span>') + '</div><button type="button" class="btn btn--sm btn--ghost" data-car-edit="' + car.id + '">' + ic('pencil', 'ic--s') + 'Edit</button></div>' +
        '<dl class="kv"><dt>Body type</dt><dd>' + (car.body_label ? e(car.body_label) : '<span class="t-amber">Not set</span>') + '</dd><dt>Daily time</dt><dd>' + e(car.slot_label) + '</dd><dt>Team</dt><dd>' + e(car.team || 'Not assigned') + '</dd><dt>Parked at</dt><dd>' + e(car.parking || 'Not set') + (car.site ? ', ' + e(car.site.name) : '') + '</dd>' +
        '<dt>Interior cleans</dt><dd>' + car.interior.quota.used + ' of ' + car.interior.quota.quota + ' used this month, starts again ' + e(f.dateShort(car.interior.quota.resets)) + (car.interior.next ? '. Next: ' + e(f.date(car.interior.next)) : '. None booked') + '</dd><dt>Last interior</dt><dd>' + e(f.daysAgo(car.interior.days_since)) + '</dd><dt>Perfume</dt><dd>' + e(car.perfume ? car.perfume.name : 'None') + '</dd>' +
        (car.instructions ? '<dt>Instructions</dt><dd>' + e(car.instructions) + '</dd>' : '') + '</dl></div>';
    });
    html += '</div></section>';
    html += '<section class="panel"><div class="panel__head"><h3 class="panel__title">Recent visits</h3></div><div class="panel__body panel__body--flush">' + (r.visits.length ? '<div class="tablewrap"><table class="table"><tbody>' + r.visits.map(function (v) {
      return '<tr data-click data-visit-open="' + v.id + '"><td class="nowrap"><button type="button" class="link-btn" data-visit-open="' + v.id + '">' + e(f.date(v.date)) + '</button></td><td>' + HX.plate(v.plate) + '</td><td>' + A.visitPill(v.status) + '</td><td class="t-sm">' + e(v.finished_at ? f.time(v.finished_at) : v.slot_label) + (v.employee ? ', ' + e(v.employee) : '') + '</td><td class="r">' + (v.rating ? HX.stars(v.rating) : '') + '</td></tr>';
    }).join('') + '</tbody></table></div>' : '<p class="t-muted" style="padding:0 20px 20px">No visits yet.</p>') + '</div></section>';
    html += '</div><div>';
    html += '<section class="panel"><div class="panel__head"><h3 class="panel__title">Invoices</h3></div><div class="panel__body panel__body--flush">' + (r.invoices.length ? '<div class="tablewrap"><table class="table"><tbody>' + r.invoices.map(function (inv) {
      return '<tr data-click data-invoice-open="' + inv.id + '"><td><button type="button" class="link-btn table__name" data-invoice-open="' + inv.id + '">' + e(inv.number) + '</button><div class="table__sub">' + e(inv.period_start ? f.dateShort(inv.period_start) + ' to ' + f.dateShort(inv.period_end) : f.date(inv.issue_date)) + '</div></td><td class="r">' + e(f.money(inv.total)) + '</td><td class="r">' + A.invPill(inv) + '</td></tr>';
    }).join('') + '</tbody></table></div>' : '<p class="t-muted" style="padding:0 20px 20px">No invoices yet.</p>') + '</div></section>';
    if (c.notes) { html += '<section class="panel"><div class="panel__head"><h3 class="panel__title">Notes</h3></div><div class="panel__body"><p class="t-2" style="white-space:pre-line">' + e(c.notes) + '</p></div></section>'; }
    html += '<section class="panel"><div class="panel__head"><h3 class="panel__title">Address</h3></div><div class="panel__body"><p class="t-2">' + e(c.address || 'Not added') + '</p></div></section>';
    html += '</div></div>';
    $view.html(html);
    $('#bar-title').text(c.name);

    $view.find('[data-renew]').on('click', function () {
      var on = +$(this).data('renew') === 1;
      HX.confirm({ title: on ? 'Resume monthly billing?' : 'Stop the monthly subscription?', text: on ? 'Invoices go out automatically again, 3 days before each month ends.' : 'No more invoices are created. Daily cleaning continues until ' + (c.sub_end ? f.dateLong(c.sub_end) : 'the paid-until date') + ', then stops. An unpaid renewal invoice for next month is cancelled.', ok: on ? 'Resume' : 'Stop subscription', danger: !on }).then(function (yes) {
        if (yes) { HX.post('a.customer_renew', { id: c.id, auto_renew: on ? 1 : 0 }).then(function () { HX.toast(on ? 'Monthly billing resumed' : 'Subscription stopped', { type: 'go', text: 'The customer was notified.' }); HX.router.render(); }); }
      });
    });
    $view.find('[data-edit-c]').on('click', function () { customerForm(c); });
    $view.find('[data-cust-del-page]').on('click', function () {
      deleteCustomer(+$(this).data('cust-del-page'), c.name, function () { HX.router.go('customers'); });
    });
    $view.find('[data-invoice-open]').on('click', function () { A.openInvoice(+$(this).data('invoice-open')); });
    $view.find('[data-unsuspend]').on('click', function () {
      HX.confirm({ title: 'Turn ' + c.name.split(' ')[0] + '’s service back on?', text: 'Their cars go back on the schedule now, before the overdue invoice is paid. Fines on the invoice stay unless you waive them.', ok: 'Turn it back on' }).then(function (yes) {
        if (yes) { HX.post('a.customer_unsuspend', { id: c.id }).then(function () { HX.toast('Service turned back on', { type: 'go', text: 'The customer and the team were told.' }); HX.router.render(); }); }
      });
    });
    $view.find('[data-code]').on('click', function () { A.sendCode(c.user_id, c.name.split(' ')[0]); });
    $view.find('[data-inv-new]').on('click', function () { A.newInvoice(c.id); });
    $view.find('[data-car-new]').on('click', function () { carForm(null, c.id, r); });
    $view.find('[data-car-edit]').on('click', function () {
      var id = +$(this).data('car-edit');
      carForm(r.cars.filter(function (x) { return x.id === id; })[0], c.id, r);
    });
    $view.find('[data-toggle-user]').on('click', function () {
      var st = $(this).data('toggle-user');
      HX.confirm({ title: st === 'disabled' ? 'Switch off this account?' : 'Turn this account back on?', text: st === 'disabled' ? 'They can’t sign in and their cars leave the daily schedule. Records stay.' : 'They can sign in again and their cars return to the schedule while the plan is paid.', ok: st === 'disabled' ? 'Switch off' : 'Turn on', danger: st === 'disabled' }).then(function (yes) {
        if (yes) { HX.post('a.user_status', { id: c.id, status: st }).then(function () { HX.toast('Updated', { type: 'go' }); HX.router.render(); }); }
      });
    });
  }

  function carForm(car, customerId, ctx) {
    var isNew = !car;
    car = car || { slot: '06:00', active: true };
    var teamFor = function (siteId, teamId) {
      if (teamId) { return ctx.teams.filter(function (t) { return +t.id === +teamId; })[0]; }
      return ctx.teams.filter(function (t) { return +t.site_id === +siteId; })[0];
    };
    var slotOptions = function (team) {
      var load = (team && team.slots) || {};
      var same = team && car.team_id && +team.id === +car.team_id;
      return ctx.slots.map(function (s) {
        var used = (load[s.value] || 0) - (same && s.value === car.slot && !isNew ? 1 : 0);
        var left = Math.max(0, (ctx.capacity || 1) - used);
        return [s.value, s.label + (team ? (left ? ', free' : ', taken') : '')];
      });
    };
    A.formSheet({
      title: isNew ? 'Add car' : 'Edit ' + car.plate,
      wide: true,
      body: '<div class="form-grid">' +
        A.field('plate', 'Number plate', { value: car.plate, placeholder: 'BRT-482' }) +
        A.field('make', 'Make', { value: car.make, placeholder: 'Toyota', optional: true }) +
        A.field('model', 'Model', { value: car.model, placeholder: 'Fortuner' }) +
        A.bodyPick(car.body_type) +
        A.field('color', 'Colour', { value: car.color, optional: true }) +
        A.field('year', 'Year', { type: 'number', mode: 'numeric', value: car.year, optional: true }) +
        A.field('perfume_id', 'Perfume', { type: 'select', value: car.perfume ? car.perfume.id : '', options: [['', 'None']].concat(ctx.perfumes.map(function (p) { return [p.id, p.name]; })) }) +
        '<div class="span-2">' + uploadField('photo', 'Car photo (shown on the cleaners’ list)', car.photo, 'car', 'image/*') + '</div>' +
        '</div><div class="form-section"><p class="form-section__title">Area and schedule</p><div class="form-grid">' +
        A.field('site_id', 'Area', { type: 'select', value: car.site ? car.site.id : '', options: [['', 'Choose an area']].concat(ctx.sites.map(function (s) { return [s.id, s.name]; })) }) +
        A.field('parking', 'Parking spot', { value: car.parking, placeholder: 'Basement 2, bay 14', optional: true }) +
        A.field('team_id', 'Team', { type: 'select', value: car.team_id || '', options: [['', 'The area’s team, one with room']].concat(ctx.teams.map(function (t) { return [t.id, t.name + ', ' + t.cars + ' of ' + ctx.team_max_cars + ' cars']; })), hint: 'Each team looks after at most ' + ctx.team_max_cars + ' cars.' }) +
        A.field('slot', 'Daily time', { type: 'select', value: car.slot, options: slotOptions(teamFor(car.site && car.site.id, car.team_id)) }) +
        '<p class="span-2 field__hint" style="margin:0">One car fits in each 10-minute time for a team. Interior cleans are booked by the customer in their app, within their monthly allowance.</p>' +
        A.field('instructions', 'Special instructions', { type: 'textarea', value: car.instructions, optional: true, span: true, max: 400 }) +
        '</div></div>' + (isNew ? '' : '<div class="form-section"><div class="list-row" style="padding:0"><span class="list-row__body"><span class="list-row__title" style="display:block">Active</span><span class="list-row__meta">Inactive cars leave the schedule and the plan price.</span></span><button type="button" class="switch" role="switch" aria-label="Car is active" aria-checked="' + (car.active ? 'true' : 'false') + '" data-name="active"></button></div></div>'),
      save: isNew ? 'Add car' : 'Save car',
      action: 'a.car_save',
      extraFoot: isNew ? '' : '<button type="button" class="btn btn--danger" data-car-del>' + ic('trash', 'ic--s') + 'Delete car</button>',
      ready: function ($form, sh) {
        if (!isNew) {
          sh.$el.on('click', '[data-car-del]', function () {
            HX.confirm({
              title: 'Delete ' + car.plate + '?',
              text: 'The car leaves the schedule and the plan price. Its visit history is kept, and the plate can be registered again.',
              ok: 'Delete car',
              danger: true
            }).then(function (yes) {
              if (yes) {
                HX.post('a.car_delete', { id: car.id }).then(function () {
                  sh.close();
                  HX.toast(car.plate + ' deleted', { type: 'go' });
                  HX.router.render();
                });
              }
            });
          });
        }
        $form.on('change', '[name="site_id"], [name="team_id"]', function () {
          var tm = teamFor($form.find('[name="site_id"]').val(), $form.find('[name="team_id"]').val());
          var $slot = $form.find('[name="slot"]');
          var keepSlot = $slot.val();
          $slot.html(slotOptions(tm).map(function (o) { return '<option value="' + e(o[0]) + '"' + (o[0] === keepSlot ? ' selected' : '') + '>' + e(o[1]) + '</option>'; }).join(''));
        });
      },
      extra: function ($form) {
        var x = { customer_id: customerId };
        if (!isNew) { x.id = car.id; }
        var ph = $form.find('[name="_up_photo"]').val();
        if (ph) { x.photo = +ph; }
        return x;
      },
      done: function () { HX.toast(isNew ? 'Car added' : 'Car saved', { type: 'go' }); HX.router.render(); }
    });
  }


  /* ============================== EMPLOYEES ============================== */

  A.routes.employees = function (arg, $view) {
    $view.html(A.head('Employees', 'Profiles, police verification, teams and locations.') + HX.skeleton(5));
    A.get('a.employees').then(function (r) {
      A.cache = A.cache || {};
      A.cache.teams = r.teams;
      A.cache.sites = r.sites;
      var html = A.head('Employees', HX.plural(r.items.filter(function (x) { return x.status !== 'disabled'; }).length, 'active employee') + '.', '<button type="button" class="btn btn--sm" data-new-emp>' + ic('user-plus', 'ic--s') + 'Add employee</button>');
      if (!r.items.length) {
        html += HX.empty({ icon: 'identification-badge', title: 'No employees yet', text: 'Add your cleaners with their details and police verification, then put them in a team.', action: '<button type="button" class="btn" data-new-emp>Add employee</button>' });
      } else {
        html += '<section class="panel"><div class="tablewrap"><table class="table"><thead><tr><th>Employee</th><th>Team</th><th>Police</th><th>Today</th><th class="r hide-sm">Rating</th><th class="r hide-sm">Pay</th><th><span class="sr-only">Actions</span></th></tr></thead><tbody>' + r.items.map(function (x) {
          var today = x.in_at ? (x.out_at ? '<span class="pill">Out ' + e(f.time(x.out_at)) + '</span>' : '<span class="pill pill--go"><span class="led led--live"></span>In ' + e(f.time(x.in_at)) + '</span>') : '<span class="t-sm t-muted">Not in</span>';
          return '<tr data-href="employee/' + x.id + '"' + (x.status === 'disabled' ? ' style="opacity:.5"' : '') + '><td><div class="cell-person">' + HX.avatar(x.name, x.photo, 'avatar--sm', x.police_status === 'verified') + '<div><a class="table__name" href="#employee/' + x.id + '">' + e(x.name) + '</a><div class="table__sub">' + e(x.code || '') + ', ' + e(x.phone_local) + (x.status === 'invited' ? ' <span class="pill pill--amber">Invited</span>' : '') + (x.status === 'disabled' ? ' <span class="pill">Off</span>' : '') + '</div></div></div></td>' +
            '<td>' + (x.kind === 'supervisor' ? '<span class="pill">Supervisor</span><div class="table__sub">' + (x.supervises ? HX.plural(x.supervises, 'team') + ' under them' : 'No teams yet') + '</div>' : e(x.team || 'No team') + '<div class="table__sub">' + e(x.site || '') + '</div>') + '</td><td>' + A.policePill(x.police_status) + '</td><td>' + today + '</td>' +
            '<td class="r hide-sm">' + (x.rating_avg ? x.rating_avg.toFixed(2) + '<div class="table__sub">' + x.rating_count + ' ratings</div>' : '<span class="t-muted">–</span>') + '</td><td class="r hide-sm">' + (x.kind === 'supervisor' ? e(f.money(x.salary)) + '<div class="table__sub">a month</div>' : '<span class="t-sm">Per car</span><div class="table__sub">and review</div>') + '</td>' +
            '<td class="r">' + empMenu(x) + '</td></tr>';
        }).join('') + '</tbody></table></div></section>';
      }
      $view.html(html);
    }, A.fail($view, function () { A.routes.employees(arg, $view); }));
  };

  /** The three-dot menu on an employee row: edit (loads the full profile first) and delete. */
  function empMenu(x) {
    return '<span class="rowmenu"><button type="button" class="icon-btn icon-btn--bare" data-emp-menu aria-label="More for ' + e(x.name) + '" aria-haspopup="menu" aria-expanded="false">' + ic('dots-three', 'ic--s') + '</button>' +
      '<span class="rowmenu__list" role="menu" hidden>' +
      '<button type="button" role="menuitem" data-emp-edit="' + x.id + '">' + ic('pencil', 'ic--s') + 'Edit</button>' +
      '<button type="button" role="menuitem" class="is-danger" data-emp-del="' + x.user_id + '" data-emp-name="' + e(x.name) + '">' + ic('trash', 'ic--s') + 'Delete</button>' +
      '</span></span>';
  }

  function closeEmpMenus() {
    $('.rowmenu__list').prop('hidden', true);
    $('[data-emp-menu]').attr('aria-expanded', 'false');
  }

  function deleteEmployee(id, name, done) {
    HX.confirm({
      title: 'Delete ' + name + '?',
      text: 'This removes them from the team list and switches off their sign-in. Their visit, attendance and leave records are kept, and the profile can be restored.',
      ok: 'Delete employee',
      danger: true
    }).then(function (yes) {
      if (yes) {
        HX.post('a.employee_delete', { id: id }).then(function () {
          HX.toast(name + ' deleted', { type: 'go' });
          done();
        });
      }
    });
  }

  $(d).on('click', '[data-emp-menu]', function (ev) {
    ev.stopPropagation();
    var $m = $(this).closest('.rowmenu');
    var wasOpen = !$m.find('.rowmenu__list').prop('hidden');
    closeEmpMenus();
    if (!wasOpen) {
      $m.find('.rowmenu__list').prop('hidden', false);
      $(this).attr('aria-expanded', 'true');
    }
  });

  $(d).on('click', function () { closeEmpMenus(); });

  $(d).on('click', '.rowmenu__list button', function (ev) { ev.stopPropagation(); closeEmpMenus(); });

  $(d).on('click', '[data-emp-edit]', function () {
    var id = +$(this).data('emp-edit');
    A.get('a.employee', { id: id }).then(function (r) {
      A.cache = A.cache || {};
      A.cache.teams = r.teams;
      A.cache.sites = r.sites;
      employeeForm(r.employee);
    }, A.fail($('#view'), function () {}));
  });

  $(d).on('click', '[data-emp-del]', function () {
    var id = +$(this).data('emp-del');
    var name = $(this).data('emp-name') || 'this employee';
    deleteEmployee(id, name, function () { HX.router.render(); });
  });

  $(d).on('click', '[data-new-emp]', function () {
    var go = function () { employeeForm(null); };
    if (A.cache && A.cache.teams) { go(); } else { A.get('a.employees').then(function (r) { A.cache = { teams: r.teams, sites: r.sites }; go(); }); }
  });

  A.uploadField = uploadField;

  /** Body type: one of four, required on every car. */
  A.bodyPick = function (current) {
    var types = [['hatchback', 'Hatchback'], ['sedan', 'Sedan'], ['crossover', 'Crossover'], ['suv', 'SUV']];
    return '<div class="field span-2" data-field="body_type"><span class="label" id="body-type-label">Body type</span><div class="daypick" role="radiogroup" aria-labelledby="body-type-label">' + types.map(function (t) {
      return '<label><input type="radio" name="body_type" value="' + t[0] + '"' + (current === t[0] ? ' checked' : '') + '><span>' + t[1] + '</span></label>';
    }).join('') + '</div></div>';
  };

  function uploadField(name, label, current, kind, accept) {
    return '<div class="field" data-upload="' + name + '"><span class="label">' + e(label) + '</span><div class="upload-tile">' +
      (current ? (/\.pdf|document/.test(kind) && !/image/.test(accept) ? '' : '<img src="' + e(current) + '" alt="">') : '<span class="list-row__icon">' + ic(kind === 'avatar' ? 'user' : 'notebook') + '</span>') +
      '<span class="t-sm t-muted" style="flex:1" data-up-msg>' + (current ? 'Uploaded. <a href="' + e(current) + '" target="_blank" rel="noopener">View</a>' : 'No file yet') + '</span>' +
      '<label class="btn btn--sm btn--soft" style="cursor:pointer">' + ic('upload', 'ic--s') + 'Upload<input type="file" accept="' + accept + '" data-kind="' + kind + '" hidden></label></div><input type="hidden" name="_up_' + name + '" value=""></div>';
  }

  /* Uploads are async: the hidden _up_* field only gets the file id when the
     upload finishes. Saving mid-upload would keep the old file, so track
     in-flight uploads and make formSheet refuse to submit meanwhile. */
  var pendingUploads = 0;
  A.uploadsPending = function () { return pendingUploads; };

  $(d).on('change', '[data-upload] input[type="file"]', function () {
    var file = this.files && this.files[0];
    var $f = $(this).closest('[data-upload]');
    var kind = $(this).data('kind');
    if (!file) { return; }
    var send = function (blob) {
      $f.find('[data-up-msg]').text('Uploading…');
      pendingUploads++;
      var $save = $f.closest('.sheet').find('[data-save]');
      $save.prop('disabled', true);
      var done = function () {
        pendingUploads--;
        if (pendingUploads <= 0) { $f.closest('.sheet').find('[data-save]').prop('disabled', false); }
      };
      HX.upload(kind, blob).then(function (r) {
        done();
        $f.find('input[type="hidden"]').val(r.id);
        $f.find('[data-up-msg]').html('Uploaded. <a href="' + e(r.url) + '" target="_blank" rel="noopener">View</a>');
        if (/^image\//.test(blob.type)) {
          $f.find('.upload-tile img, .upload-tile .list-row__icon').first().replaceWith('<img src="' + URL.createObjectURL(blob) + '" alt="">');
        }
      }, function (err) {
        done();
        $f.find('[data-up-msg]').addClass('t-stop').text(err.message);
      });
    };
    if (/^image\//.test(file.type)) { HX.photo.process(file, null).then(function (p) { send(p.blob); }, function (err) { HX.toast(err.message, { type: 'stop' }); }); } else { send(file); }
  });

  function employeeForm(x) {
    var isNew = !x;
    x = x || { police_status: 'pending', kind: 'worker' };
    var teams = A.cache.teams || [];
    var DEFAULT_TITLE = { worker: 'Car care specialist', supervisor: 'Supervisor' };
    var sites = A.cache.sites || [];
    A.formSheet({
      title: isNew ? 'Add employee' : 'Edit ' + x.name,
      wide: true,
      body: '<div class="form-grid">' +
        A.field('name', 'Full name', { value: x.name }) +
        A.field('phone', 'Mobile number', { type: 'tel', mode: 'tel', value: x.phone_local, placeholder: '0300-1234567', hint: 'They sign in with this number.' }) +
        A.field('code', 'Staff ID', { value: x.code, optional: true, placeholder: 'Created automatically' }) +
        A.field('kind', 'Role', { type: 'select', value: x.kind || 'worker', options: [['worker', 'Worker, in a team of two'], ['supervisor', 'Supervisor, not in a team']] }) +
        A.field('job_title', 'Job title', { value: x.job_title || DEFAULT_TITLE[x.kind || 'worker'] }) +
        A.field('team_id', 'Team', { type: 'select', value: x.team_id || '', options: [['', 'No team yet']].concat(teams.map(function (t) {
          var n = +t.workers - (+t.id === +x.team_id ? 1 : 0);
          return [t.id, t.name + (n >= 2 ? ', full' : n === 1 ? ', 1 worker' : ', no workers yet')];
        })), hint: 'Two workers make a team. A full team needs one moved out first.' }) +
        A.field('salary', 'Monthly salary (Rs)', { type: 'number', mode: 'numeric', min: 0, value: x.salary || '', placeholder: '60000', hint: 'Supervisors are paid a fixed salary. Workers are paid per car and review.' }) +
        A.field('site_id', 'Area (clock-in location)', { type: 'select', value: x.site_id || '', options: [['', 'Same as team']].concat(sites.map(function (s) { return [s.id, s.name]; })), hint: 'They can only clock in and out here.' }) +
        A.field('join_date', 'Joining date', { type: 'date', value: x.join_date, optional: true }) +
        uploadField('photo', 'Photo (shown to customers)', x.photo_url, 'avatar', 'image/*') +
        A.field('email', 'Email', { type: 'email', value: x.email, optional: true }) +
        '</div><div class="form-section"><p class="form-section__title">Police verification</p><div class="form-grid">' +
        A.field('police_status', 'Status', { type: 'select', value: x.police_status, options: [['pending', 'Pending'], ['verified', 'Verified'], ['expired', 'Expired']] }) +
        A.field('police_ref', 'Certificate number', { value: x.police_ref, optional: true }) +
        A.field('police_date', 'Verified on', { type: 'date', value: x.police_date, optional: true }) +
        uploadField('police_doc', 'Certificate (photo or PDF)', x.police_doc_url, 'document', 'image/*,application/pdf') +
        '</div></div><div class="form-section"><p class="form-section__title">Personal details</p><div class="form-grid">' +
        A.field('cnic', 'CNIC', { value: x.cnic, placeholder: '42101-1234567-1', optional: true }) +
        A.field('dob', 'Date of birth', { type: 'date', value: x.dob, optional: true }) +
        A.field('address', 'Home address', { value: x.address, optional: true, span: true }) +
        A.field('emergency_name', 'Emergency contact', { value: x.emergency_name, optional: true }) +
        A.field('emergency_phone', 'Emergency number', { type: 'tel', value: x.emergency_phone_local, optional: true }) +
        A.field('notes', 'Private notes', { type: 'textarea', value: x.notes, optional: true, span: true, max: 600 }) + '</div></div>',
      save: isNew ? 'Add employee' : 'Save changes',
      action: 'a.employee_save',
      ready: function ($form) {
        var $kind = $form.find('[name="kind"]');
        var last = $kind.val();
        var sync = function () {
          var sup = $kind.val() === 'supervisor';
          // Disabled fields are not sent, so a worker's save never touches the salary and a supervisor never joins a team.
          $form.find('[name="team_id"]').prop('disabled', sup).closest('.field').prop('hidden', sup);
          $form.find('[name="salary"]').prop('disabled', !sup).closest('.field').prop('hidden', !sup);
          $form.find('[name="site_id"] option[value=""]').text(sup ? 'Any area under them' : 'Same as team');
          $form.find('[name="site_id"]').closest('.field').find('.field__hint').text(sup ? 'Supervisors can clock in at any area or team’s area under them, and here.' : 'They can only clock in and out here.');
          var $title = $form.find('[name="job_title"]');
          if (!$title.val() || $title.val() === DEFAULT_TITLE[last]) { $title.val(DEFAULT_TITLE[$kind.val()]); }
          last = $kind.val();
        };
        $kind.on('change', sync);
        sync();
      },
      extra: function ($form) {
        var out = isNew ? {} : { id: x.user_id };
        $form.find('[data-upload] input[type="hidden"]').each(function () { if (this.value) { out[this.name.replace(/^_up_/, '')] = +this.value; } });
        return out;
      },
      done: function (r) {
        HX.toast(isNew ? 'Employee added' : 'Saved', { type: 'go' });
        if (isNew) {
          HX.router.go('employee/' + r.id);
          setTimeout(function () { A.invite(r.invite, 'Your new employee'); }, 300);
        } else {
          HX.router.render();
        }
      }
    });
  }

  A.routes.employee = function (arg, $view) {
    $view.html(A.head('Employee', '') + HX.skeleton('stage'));
    A.get('a.employee', { id: arg }).then(function (r) {
      A.cache = A.cache || {};
      A.cache.teams = r.teams;
      A.cache.sites = r.sites;
      var x = r.employee;
      var m = r.month;
      var html = '<p style="margin:4px 0 0"><a class="t-sm t-strong" href="#employees">' + ic('arrow-left', 'ic--s') + ' Employees</a></p>';
      html += A.head(x.name, e(x.code || '') + ' &middot; ' + e(x.job_title) + ' &middot; ' + e(x.phone_local),
        '<a class="btn btn--sm btn--wa" href="' + HX.wa('Hi ' + x.name.split(' ')[0] + ', HEXAGON office here.', x.phone) + '" target="_blank" rel="noopener">' + ic('whatsapp-logo', 'ic--s') + 'WhatsApp</a>' +
        '<button type="button" class="btn btn--sm btn--soft" data-edit-e>' + ic('pencil', 'ic--s') + 'Edit</button><button type="button" class="btn btn--sm btn--soft" data-code>' + ic('key', 'ic--s') + (x.has_password ? 'Reset password' : 'Send setup code') + '</button>' +
        '<button type="button" class="btn btn--sm" data-adv>' + ic('coins', 'ic--s') + 'Record advance</button>' +
        '<button type="button" class="btn btn--sm btn--soft" data-emp-del-page="' + x.user_id + '">' + ic('trash', 'ic--s') + 'Delete</button>');
      html += '<div class="kpis">' +
        '<div class="kpi kpi--stage"><span class="kpi__label">This month</span><span class="kpi__value">' + m.washes + '<small> cleans</small></span><span class="kpi__foot">' + m.days_worked + ' days worked</span></div>' +
        '<div class="kpi"><span class="kpi__label">Rating</span><span class="kpi__value">' + (m.rating_avg ? m.rating_avg.toFixed(2) : '–') + '</span><span class="kpi__foot">' + HX.plural(m.rating_count, 'rating') + '</span></div>' +
        '<div class="kpi"><span class="kpi__label">Deductions so far</span><span class="kpi__value' + (m.deductions ? ' t-stop' : '') + '">' + e(f.money(m.deductions)) + '</span><span class="kpi__foot">' + (m.counts ? HX.plural(m.counts.complaints, 'complaint') + ', ' + m.counts.offs + ' off, ' + m.counts.lates + ' late' : '') + '</span></div>' +
        '<div class="kpi"><span class="kpi__label">Advances</span><span class="kpi__value' + (m.advances ? ' t-amber' : '') + '">' + e(f.money(m.advances)) + '</span><span class="kpi__foot">Deducted this month</span></div>' +
        '<div class="kpi"><span class="kpi__label">Pay so far</span><span class="kpi__value">' + e(f.money(m.net)) + '</span><span class="kpi__foot">' + (m.counts ? m.counts.cars + ' cars, ' + HX.plural(m.counts.reviews, 'positive review') : '') + ' <button type="button" class="link-btn" data-pay-breakdown>Breakdown</button></span></div></div>';
      var police = x.police_status;
      html += '<div class="grid-2"><div>';
      html += '<section class="panel"><div class="panel__head"><h3 class="panel__title">Profile</h3>' + A.policePill(police) + '</div><div class="panel__body"><div style="display:flex;gap:16px;align-items:center;margin-bottom:16px">' + HX.avatar(x.name, x.photo_url, 'avatar--lg', police === 'verified') + '<div><div class="t-h3">' + e(x.name) + '</div><div class="t-sm t-muted">Joined ' + e(x.join_date ? f.dateYear(x.join_date) : 'not set') + '</div></div></div><dl class="kv">' +
        [['Team', (r.teams.filter(function (t) { return +t.id === +x.team_id; })[0] || {}).name], ['Area', (r.sites.filter(function (s) { return +s.id === +x.site_id; })[0] || {}).name], ['CNIC', x.cnic], ['Date of birth', x.dob ? f.dateYear(x.dob) : null], ['Address', x.address], ['Emergency', x.emergency_name ? x.emergency_name + (x.emergency_phone_local ? ', ' + x.emergency_phone_local : '') : null], ['Police certificate', x.police_ref ? x.police_ref + (x.police_date ? ', ' + f.dateYear(x.police_date) : '') : null], ['App', x.status === 'disabled' ? 'Switched off' : x.has_password ? 'Active, last seen ' + (x.last_login ? f.ago(x.last_login) : 'never') : 'Invited']]
          .map(function (row) { return '<dt>' + e(row[0]) + '</dt><dd>' + e(row[1] || 'Not added') + '</dd>'; }).join('') + '</dl>' +
        (x.police_doc_url ? '<p style="margin-top:12px"><a class="btn btn--sm btn--soft" href="' + e(x.police_doc_url) + '" target="_blank" rel="noopener">' + ic('shield-check', 'ic--s') + 'View police certificate</a></p>' : '') +
        (x.notes ? '<p class="t-sm t-2" style="margin-top:14px;white-space:pre-line">' + e(x.notes) + '</p>' : '') +
        '<p style="margin-top:16px"><button type="button" class="link-btn t-sm" data-toggle-user="' + (x.status === 'disabled' ? 'active' : 'disabled') + '">' + (x.status === 'disabled' ? 'Turn this account back on' : 'Switch off this account') + '</button></p></div></section>';
      if (r.supervises) {
        var sv = r.supervises;
        html += '<section class="panel"><div class="panel__head"><h3 class="panel__title">Looks after</h3><a class="btn btn--sm btn--soft" href="#locations">' + ic('pencil', 'ic--s') + 'Change in Areas and teams</a></div><div class="panel__body">' +
          (sv.areas.length || sv.teams.length ? '<dl class="kv"><dt>Areas</dt><dd>' + (sv.areas.length ? sv.areas.map(function (a) { return '<a href="#location/' + a.id + '">' + e(a.name) + '</a>'; }).join(', ') : 'None') + '</dd>' +
            '<dt>Teams</dt><dd>' + (sv.teams.length ? sv.teams.map(function (t) { return e(t.name) + ' <span class="t-muted">(' + e(t.site || 'no area') + ', ' + t.cars + ' cars' + (t.direct ? ', given directly' : '') + ')</span>'; }).join('<br>') : 'None') + '</dd></dl>' :
            '<p class="t-muted">No areas or teams yet. Choose this supervisor on an area or a team in Areas and teams.</p>') + '</div></section>';
      }
      html += '<section class="panel"><div class="panel__head"><h3 class="panel__title">Recent cars</h3></div><div class="panel__body panel__body--flush">' + (r.recent.length ? '<div class="tablewrap"><table class="table"><tbody>' + r.recent.map(function (v) {
        return '<tr data-click data-visit-open="' + v.id + '"><td class="nowrap"><button type="button" class="link-btn" data-visit-open="' + v.id + '">' + e(f.date(v.date)) + '</button></td><td>' + HX.plate(v.plate) + '</td><td>' + A.visitPill(v.status) + '</td><td class="r">' + (v.rating ? HX.stars(v.rating) : '') + '</td></tr>';
      }).join('') + '</tbody></table></div>' : '<p class="t-muted" style="padding:0 20px 20px">No cars yet.</p>') + '</div></section>';
      html += '</div><div>';
      html += '<section class="panel"><div class="panel__head"><h3 class="panel__title">Salary advances</h3><button type="button" class="btn btn--sm btn--soft" data-adv>' + ic('plus', 'ic--s') + 'Add</button></div><div class="panel__body panel__body--flush">' + (r.advances.length ? '<div class="tablewrap"><table class="table"><tbody>' + r.advances.map(function (a) {
        return '<tr><td class="nowrap">' + e(f.date(a.date)) + '</td><td class="r">' + e(f.money(a.amount)) + '</td><td><div class="table__sub">From ' + e(f.month(a.month)) + ' pay</div>' + (a.note ? '<div class="table__sub">' + e(a.note) + '</div>' : '') + '</td><td class="r"><button type="button" class="icon-btn icon-btn--bare" data-adv-del="' + a.id + '" aria-label="Remove advance">' + ic('trash', 'ic--s') + '</button></td></tr>';
      }).join('') + '</tbody></table></div>' : '<p class="t-muted" style="padding:0 20px 20px">No advances recorded.</p>') + '</div></section>';
      html += '<section class="panel"><div class="panel__head"><h3 class="panel__title">Day-off history</h3></div><div class="panel__body"><div class="list">' + (r.leaves.length ? r.leaves.map(function (l) {
        return '<div class="list-row"><span class="list-row__body"><span class="list-row__title" style="display:block">' + e(f.dateLong(l.date)) + '</span><span class="list-row__meta">' + e(l.reason || '') + '</span></span><span class="list-row__end"><span class="pill ' + (l.status === 'approved' ? 'pill--go' : l.status === 'pending' ? 'pill--amber' : '') + '">' + e(l.status) + '</span></span></div>';
      }).join('') : '<p class="t-muted">No requests.</p>') + '</div></div></section>';
      html += '</div></div>';
      $view.html(html);
      $('#bar-title').text(x.name);
      $view.find('[data-edit-e]').on('click', function () { employeeForm(x); });
      $view.find('[data-emp-del-page]').on('click', function () {
        deleteEmployee(+$(this).data('emp-del-page'), x.name, function () { HX.router.go('employees'); });
      });
      $view.find('[data-pay-breakdown]').on('click', function () { A.payBreakdown(m, m.month, function () { A.routes.employee(String(x.user_id), $view); }); });
      $view.find('[data-code]').on('click', function () { A.sendCode(x.user_id, x.name.split(' ')[0]); });
      $view.find('[data-adv]').on('click', function () { A.advanceForm(x.user_id, x.name); });
      $view.find('[data-adv-del]').on('click', function () {
        var id = $(this).data('adv-del');
        HX.confirm({ title: 'Remove this advance?', text: 'It will no longer be deducted from pay.', ok: 'Remove', danger: true }).then(function (yes) {
          if (yes) { HX.post('a.advance_delete', { id: id }).then(function () { HX.toast('Advance removed', { type: 'go' }); HX.router.render(); }); }
        });
      });
      $view.find('[data-toggle-user]').on('click', function () {
        var st = $(this).data('toggle-user');
        HX.confirm({ title: st === 'disabled' ? 'Switch off this account?' : 'Turn this account on?', text: st === 'disabled' ? 'They can’t sign in or clock in. Their records stay.' : 'They can sign in again.', ok: 'Confirm', danger: st === 'disabled' }).then(function (yes) {
          if (yes) { HX.post('a.user_status', { id: x.user_id, status: st }).then(function () { HX.toast('Updated', { type: 'go' }); HX.router.render(); }); }
        });
      });
    }, A.fail($view, function () { A.routes.employee(arg, $view); }));
  };

  /** Record a salary advance. Shared by the employee page and payroll. */
  A.advanceForm = function (empId, name, employees) {
    var month = HX.today().slice(0, 7);
    var next = HX.iso(new Date(+month.slice(0, 4), +month.slice(5) , 1)).slice(0, 7);
    A.formSheet({
      title: name ? 'Advance for ' + name : 'Record an advance',
      body: '<div class="form-grid">' +
        (employees ? A.field('employee_id', 'Employee', { type: 'select', span: true, options: employees.map(function (x) { return [x.employee_id, x.name]; }) }) : '') +
        A.field('amount', 'Amount (Rs)', { type: 'number', mode: 'numeric', min: 1 }) +
        A.field('date', 'Paid on', { type: 'date', value: HX.today() }) +
        A.field('month', 'Deduct from', { type: 'select', value: month, options: [[month, f.month(month) + ' pay'], [next, f.month(next) + ' pay']] }) +
        A.field('note', 'Note', { optional: true, max: 200 }) + '</div>',
      save: 'Record advance',
      action: 'a.advance_add',
      extra: empId ? { employee_id: empId } : {},
      done: function () { HX.toast('Advance recorded', { type: 'go', text: 'The employee was notified.' }); HX.router.render(); }
    });
  };

  /* ============================== LOCATIONS AND TEAMS ============================== */

  A.routes.locations = function (arg, $view) {
    $view.html(A.head('Areas and teams', 'Each area has one team of two. Staff clock in at their area.') + HX.skeleton(4));
    Promise.all([A.get('a.sites'), A.get('a.employees')]).then(function (res) {
      var r = res[0];
      var emps = res[1].items.filter(function (x) { return x.status !== 'disabled'; });
      var html = A.head('Areas and teams', 'A team is always two workers and looks after up to ' + r.team_max_cars + ' cars, one car every ' + r.slot_minutes + ' minutes from ' + r.hours.start + ' to ' + r.hours.end + '. Give each area a supervisor; a team follows its area’s supervisor unless you choose another one for it.', '<button type="button" class="btn btn--sm btn--soft" data-site-new>' + ic('map-pin', 'ic--s') + 'Add area</button><button type="button" class="btn btn--sm" data-team-new>' + ic('users-three', 'ic--s') + 'Add team</button>');
      html += '<h3 class="section__title" style="margin-bottom:12px">Areas</h3>';
      if (!r.sites.length) {
        html += HX.empty({ icon: 'map-pin', title: 'No areas yet', text: 'Add each building your teams work at. Stand there and use “Use my location” to drop the pin.', action: '<button type="button" class="btn" data-site-new>Add area</button>' });
      } else {
        html += '<div class="grid-3" style="margin-bottom:28px">' + r.sites.map(function (s, i) {
          return '<article class="site-card rise' + (+s.active ? '' : ' is-off') + '" style="--i:' + i + '"><div class="site-card__map"><span class="site-card__pin">' + ic('map-pin') + '</span></div><div style="display:flex;justify-content:space-between;gap:8px;align-items:flex-start"><div><a class="t-strong site-card__name" href="#location/' + s.id + '">' + e(s.name) + '</a><p class="t-sm t-muted">' + e(s.address || '') + '</p></div><button type="button" class="btn btn--sm btn--ghost" data-site-edit="' + s.id + '">Edit</button></div>' +
            (+s.active ? '' : '<p class="pill pill--stop" style="justify-self:start">' + ic('prohibit', 'ic--s') + 'Switched off' + (+s.paused ? ', ' + HX.plural(+s.paused, 'customer') + ' off' : '') + '</p>') +
            '<p class="t-sm">' + ic('user', 'ic--s') + ' Supervisor: ' + (s.supervisor ? '<strong>' + e(s.supervisor) + '</strong>' : '<span class="t-amber">not chosen</span>') + '</p>' +
            '<p class="t-sm">Radius ' + s.radius + ' m &middot; ' + HX.plural(+s.staff, 'employee') + ' &middot; ' + HX.plural(+s.customers, 'customer') + ' &middot; ' + HX.plural(+s.cars, 'car') + '</p><a class="btn btn--sm btn--block" href="#location/' + s.id + '">' + ic('clock', 'ic--s') + 'Time slots and customers</a><a class="map-link" href="' + A.mapUrl(s.lat, s.lng) + '" target="_blank" rel="noopener">' + ic('map-trifold', 'ic--s') + 'Open in Google Maps</a></article>';
        }).join('') + '</div>';
      }
      html += '<h3 class="section__title" style="margin-bottom:12px">Teams</h3>';
      if (!r.teams.length) {
        html += HX.empty({ icon: 'users-three', title: 'No teams yet', text: 'A team is the same people who clean the same cars every day.', action: '<button type="button" class="btn" data-team-new>Add team</button>' });
      } else {
        html += '<section class="panel"><div class="tablewrap"><table class="table"><thead><tr><th>Team</th><th>Area</th><th>Members</th><th>Supervisor</th><th class="r">Cars</th><th><span class="sr-only">Actions</span></th></tr></thead><tbody>' + r.teams.map(function (t) {
          return '<tr><td class="table__name">' + e(t.name) + (+t.active ? '' : ' <span class="pill">Off</span>') + '</td><td>' + e(t.site || 'Not set') + '</td><td>' + (t.members.length ? e(t.members.map(function (m) { return m.name; }).join(', ')) : '<span class="t-muted">No one yet</span>') + (+t.active && t.members.length < r.team_size ? ' <span class="pill pill--amber">Needs ' + (r.team_size - t.members.length) + ' more</span>' : '') + '</td><td>' + (t.supervisor ? e(t.supervisor) + (t.supervisor_from_area ? '<div class="table__sub">From the area</div>' : '') : '<span class="t-muted">None</span>') + '</td><td class="r"><span class="t-strong' + (+t.cars >= r.team_max_cars ? ' t-stop' : '') + '">' + t.cars + '</span><span class="t-muted"> / ' + r.team_max_cars + '</span>' + (+t.cars >= r.team_max_cars ? '<div class="table__sub">Full</div>' : '') + '</td><td class="r"><button type="button" class="btn btn--sm btn--ghost" data-team-edit="' + t.id + '">Edit</button></td></tr>';
        }).join('') + '</tbody></table></div></section>';
      }
      $view.html(html);
      $view.find('[data-site-new]').on('click', function () { siteForm(null, r.supervisors); });
      $view.find('[data-site-edit]').on('click', function () { var id = +$(this).data('site-edit'); siteForm(r.sites.filter(function (s) { return +s.id === id; })[0], r.supervisors); });
      var workers = emps.filter(function (x) { return x.kind !== 'supervisor'; });
      $view.find('[data-team-new]').on('click', function () { teamForm(null, r.sites, workers, r); });
      $view.find('[data-team-edit]').on('click', function () { var id = +$(this).data('team-edit'); teamForm(r.teams.filter(function (t) { return +t.id === id; })[0], r.sites, workers, r); });
    }, A.fail($view, function () { A.routes.locations(arg, $view); }));
  };

  /** What switching off or deleting an area does, in words for the confirmation. */
  function areaImpact(s) {
    return HX.plural(+s.customers, 'customer') + ' with cars here will be switched off: they can’t sign in and their cars leave the schedule.';
  }

  /** Supervisor options for the area and team forms. */
  function supOptions(list, empty) {
    return [['', empty]].concat((list || []).map(function (x) { return [x.id, x.name]; }));
  }

  function siteForm(s, supervisors) {
    var isNew = !s;
    s = s || { radius: 150, active: 1 };
    var confirmedOff = false;
    var sh = A.formSheet({
      title: isNew ? 'Add area' : 'Edit ' + s.name,
      extraFoot: isNew ? '' : '<button type="button" class="btn btn--danger" data-site-del style="margin-right:auto">' + ic('trash', 'ic--s') + 'Delete area</button>',
      body: '<div class="form-grid">' + A.field('name', 'Name', { value: s.name, span: true, placeholder: 'Coral Towers, DHA Phase 8' }) +
        A.field('address', 'Address', { value: s.address, span: true, optional: true }) +
        A.field('lat', 'Latitude', { value: s.lat, mode: 'decimal', placeholder: '24.8138' }) + A.field('lng', 'Longitude', { value: s.lng, mode: 'decimal', placeholder: '67.0300' }) +
        '<div class="span-2"><button type="button" class="btn btn--soft btn--sm" data-here>' + ic('crosshair', 'ic--s') + 'Use my location</button> <span class="t-sm t-muted" data-here-msg>Stand at the building entrance for the best pin.</span></div>' +
        A.field('radius', 'Clock-in radius (metres)', { type: 'number', mode: 'numeric', min: 30, value: s.radius, hint: '100 to 250 m suits most buildings. Phones are accurate to about 10 to 50 m outdoors.' }) +
        A.field('supervisor_id', 'Supervisor', { type: 'select', value: s.supervisor_id || '', options: supOptions(supervisors, 'No supervisor'), span: true, hint: (supervisors || []).length ? 'They see this area’s teams, cars, reviews and complaints in their app, and can clock in here.' : 'Add a supervisor under Employees first (Role: Supervisor).' }) +
        '<div class="field"><span class="label">Active</span><button type="button" class="switch" role="switch" aria-label="Area is active" aria-checked="' + (+s.active ? 'true' : 'false') + '" data-name="active"></button>' +
        (isNew ? '' : '<p class="field__hint">Switching an area off also switches off its customers. Switching it back on turns them back on.</p>') + '</div></div>',
      save: isNew ? 'Add area' : 'Save area',
      action: 'a.site_save',
      extra: function ($form) {
        if (isNew) { return {}; }
        var turningOff = +s.active && $form.find('[data-name="active"]').attr('aria-checked') !== 'true';
        if (turningOff && !confirmedOff && +s.customers) {
          HX.confirm({ title: 'Switch off ' + s.name + '?', text: areaImpact(s) + ' Switching the area back on turns them back on.', ok: 'Switch off area', danger: true }).then(function (yes) {
            if (yes) { confirmedOff = true; sh.$foot.find('[data-save]').trigger('click'); }
          });
          return false;
        }
        return { id: s.id };
      },
      ready: function ($form, sheet) {
        sheet.$foot.find('[data-site-del]').on('click', function () {
          var btn = this;
          HX.confirm({ title: 'Delete ' + s.name + '?', text: areaImpact(s) + ' Its ' + HX.plural(+s.cars, 'car') + ', teams and staff keep their links, so the area can be restored later. Past visits and invoices are kept.', ok: 'Delete area', danger: true }).then(function (yes) {
            if (!yes) { return; }
            HX.busy(btn, HX.post('a.site_delete', { id: s.id })).then(function (r) {
              sheet.close();
              HX.toast(s.name + ' deleted', { type: 'go', text: r.paused ? HX.plural(r.paused, 'customer') + ' switched off.' : '' });
              if (+A.area === +s.id) { A.setArea(''); }
              HX.router.go('locations');
            });
          });
        });
        $form.find('[data-here]').on('click', function () {
          var $msg = $form.find('[data-here-msg]').text('Finding your location…');
          if (!navigator.geolocation) { $msg.text('This browser can’t share its location.'); return; }
          navigator.geolocation.getCurrentPosition(function (p) {
            $form.find('[name="lat"]').val(p.coords.latitude.toFixed(6));
            $form.find('[name="lng"]').val(p.coords.longitude.toFixed(6));
            $msg.text('Pin set, accurate to about ' + Math.round(p.coords.accuracy) + ' m.');
          }, function () { $msg.text('Location not available. Allow location access, or paste the numbers from Google Maps.'); }, { enableHighAccuracy: true, timeout: 20000 });
        });
      },
      done: function (r) {
        HX.toast(isNew ? 'Area added' : 'Area saved', { type: 'go', text: r.paused ? HX.plural(r.paused, 'customer') + ' switched off with the area.' : r.resumed ? HX.plural(r.resumed, 'customer') + ' switched back on.' : '' });
        A.loadAreas && A.loadAreas();
        HX.router.render();
      }
    });
  }

  function teamForm(t, sites, emps, r) {
    var isNew = !t;
    t = t || { active: 1, members: [] };
    var memberIds = t.members.map(function (m) { return +m.id; });
    A.formSheet({
      title: isNew ? 'Add team' : 'Edit ' + t.name,
      extraFoot: isNew ? '' : '<button type="button" class="btn btn--danger" data-team-del style="margin-right:auto">' + ic('trash', 'ic--s') + 'Delete team</button>',
      body: '<div class="form-grid">' + A.field('name', 'Team name', { value: t.name, placeholder: 'DHA team' }) +
        A.field('site_id', 'Area', { type: 'select', value: t.site_id || '', options: [['', 'Not set']].concat(sites.map(function (s) { return [s.id, s.name]; })) }) +
        A.field('supervisor_id', 'Supervisor', { type: 'select', value: t.supervisor_id || '', options: supOptions(r.supervisors, 'Same as the area’s supervisor' + (t.area_supervisor_id && !isNew ? ' (' + ((r.supervisors || []).filter(function (x) { return +x.id === +t.area_supervisor_id; })[0] || { name: 'none' }).name + ')' : '')), span: true, hint: 'Leave it on the area’s supervisor unless this team needs a different one.' }) +
        '<div class="field span-2"><span class="label" id="team-members-label">Two workers</span>' + (emps.length ? '<div class="daypick" role="group" aria-labelledby="team-members-label" data-members>' + emps.map(function (x) {
          return '<label><input type="checkbox" name="members[]" value="' + x.id + '"' + (memberIds.indexOf(+x.id) > -1 ? ' checked' : '') + '><span>' + e(x.name) + (x.team && memberIds.indexOf(+x.id) < 0 ? ' (' + e(x.team) + ')' : '') + '</span></label>';
        }).join('') + '</div><p class="field__hint" data-members-hint>A team is always two workers. Ticking someone moves them into this team. Supervisors are not listed because they are not in a team.</p>' : '<p class="t-muted">Add workers first.</p>') + '</div>' +
        (isNew ? '' : '<p class="span-2 t-sm t-muted">' + HX.plural(+t.cars, 'car') + ' of ' + r.team_max_cars + '. A team can’t be given more than ' + r.team_max_cars + ' cars.</p>') +
        '<div class="field"><span class="label">Active</span><button type="button" class="switch" role="switch" aria-label="Team is active" aria-checked="' + (+t.active ? 'true' : 'false') + '" data-name="active"></button></div></div>',
      save: isNew ? 'Add team' : 'Save team',
      action: 'a.team_save',
      ready: function ($form, sheet) {
        sheet.$foot.find('[data-team-del]').on('click', function () {
          var btn = this;
          HX.confirm({
            title: 'Delete ' + t.name + '?',
            text: 'Its ' + HX.plural(+t.cars, 'car') + ' and its workers keep their links, so the team can be restored later. The area, past visits and invoices are kept.',
            ok: 'Delete team',
            danger: true
          }).then(function (yes) {
            if (!yes) { return; }
            HX.busy(btn, HX.post('a.team_delete', { id: t.id })).then(function () {
              sheet.close();
              HX.toast(t.name + ' deleted', { type: 'go' });
              HX.router.go('locations');
            });
          });
        });
        var $boxes = $form.find('[name="members[]"]');
        var sync = function () {
          var n = $boxes.filter(':checked').length;
          $boxes.not(':checked').prop('disabled', n >= r.team_size);
          $form.find('[data-members-hint]').text(n >= r.team_size ? 'Two workers ticked, so the team is full. Untick one to choose someone else.' : 'A team is always two workers. ' + (n === 1 ? 'Tick one more.' : 'Tick two.') + ' Ticking someone moves them into this team. Supervisors are not listed because they are not in a team.');
        };
        $boxes.on('change', sync);
        sync();
      },
      extra: function ($form) {
        var x = isNew ? {} : { id: t.id };
        if (!$form.find('[name="members[]"]:checked').length) { x.members = []; }
        return x;
      },
      done: function () { HX.toast(isNew ? 'Team added' : 'Team saved', { type: 'go' }); HX.router.render(); }
    });
  }
})(window, document, jQuery);
