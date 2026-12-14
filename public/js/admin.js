/* HEXAGON admin console: shell, shared helpers, Overview, Live board, Attendance, Requests. */
(function (w, d, $) {
  'use strict';

  var e = HX.esc;
  var ic = HX.icon;
  var f = HX.fmt;
  var A = (w.HXA = { routes: {}, area: HX.store.get('hx-area', ''), areas: [] });

  /** Every admin read goes through here so the chosen area filters the whole console. */
  A.get = function (action, params, opts) {
    return HX.get(action, $.extend({ area: A.area || '' }, params || {}), opts);
  };

  A.areaName = function () {
    var a = A.areas.filter(function (x) { return String(x.id) === String(A.area); })[0];
    return a ? a.name : '';
  };

  A.setArea = function (id) {
    A.area = id ? String(id) : '';
    HX.store.set('hx-area', A.area);
    $('#area-select').val(A.area);
    $('.areapick').toggleClass('is-on', !!A.area);
    A.refreshCounts();
    HX.router.render();
  };

  A.loadAreas = function () { return loadAreas(); };
  function loadAreas() {
    return HX.get('a.areas', null, { quiet: true }).then(function (r) {
      A.areas = r.items;
      var $s = $('#area-select');
      $s.find('option:not(:first)').remove();
      r.items.forEach(function (a) { $s.append($('<option>').val(a.id).text(a.name + ', ' + a.cars + ' cars')); });
      if (A.area && !r.items.some(function (a) { return String(a.id) === String(A.area); })) { A.area = ''; HX.store.set('hx-area', ''); }
      $s.val(A.area);
      $('.areapick').toggleClass('is-on', !!A.area);
    }, function () {});
  }

  $('#area-select').on('change', function () { A.setArea(this.value); });

  /** Open WhatsApp with the invoice message and remember it was sent. */
  A.sendWa = function (inv, done) {
    var phone = String(inv.wa || '').replace(/\D/g, '');
    w.open(HX.wa(inv.wa_text, phone), '_blank', 'noopener');
    HX.post('a.invoice_wa_sent', { id: inv.id }, { quiet: true }).then(function () { if (done) { done(); } }, function () {});
  };

  /* ---------- Shell ---------- */
  HX.boot('admin').then(function (me) {
    $('#me-name').text(me.user.name);
    $('#me-avatar').text(HX.initials(me.user.name));
    $('#bar-date').text(f.dateLong(HX.today()));
    return loadAreas();
  }).then(function () {
    HX.router.start(A.routes, 'overview');
    HX.notifs.poll(function (latest) {
      A.refreshCounts();
      var r = HX.router.current && HX.router.current.name;
      if (r === 'overview' || r === 'requests' || r === 'board') { HX.router.render(); }
    });
    A.refreshCounts();
    watchBar();
  });

  function watchBar() {
    var s = d.createElement('div');
    s.style.cssText = 'position:absolute;top:0;height:1px;width:1px;';
    d.body.prepend(s);
    if ('IntersectionObserver' in w) { new IntersectionObserver(function (en) { $('.adminbar').toggleClass('is-scrolled', !en[0].isIntersecting); }).observe(s); }
  }

  var $side = $('#side');
  var $sideScrim = $('#side-scrim');
  function setDrawer(open) {
    $side.toggleClass('is-open', open);
    $sideScrim.toggleClass('is-open', open);
    $('#menu-btn').attr('aria-expanded', open ? 'true' : 'false');
    if (open) { $side.find('a').first().trigger('focus'); }
  }
  $('#menu-btn').on('click', function () { setDrawer(!$side.hasClass('is-open')); });
  $sideScrim.on('click', function () { setDrawer(false); });
  $side.on('click', 'a', function () { setDrawer(false); });
  $(d).on('keydown', function (ev) { if (ev.key === 'Escape' && $side.hasClass('is-open')) { setDrawer(false); } });

  $(w).on('hashchange', function () {
    var t = $('.side__link[aria-current="page"]').first().text().trim();
    $('#bar-title').text(t || 'HEXAGON');
  });

  $(d).on('click', '[data-area-clear]', function () { A.setArea(''); });

  $(d).on('click', '[data-signout]', function () {
    HX.confirm({ title: 'Sign out?', text: 'You’ll need your password to sign back in.', ok: 'Sign out', danger: true }).then(function (yes) { if (yes) { HX.signOut(); } });
  });

  /* ---------- Account: name/email + password (sidebar profile block) ---------- */
  function openAccount() {
    var u = HX.state.me || {};
    var sh = HX.sheet({
      title: 'Your account',
      body: '<form novalidate id="acct-form"><div class="field"><label class="label" for="ac-name">Full name</label><input class="input" id="ac-name" name="name" autocomplete="name" value="' + e(u.name || '') + '" required></div>' +
        '<div class="field"><label class="label" for="ac-email">Email</label><input class="input" id="ac-email" name="email" type="email" autocomplete="email" inputmode="email" spellcheck="false" value="' + e(u.email || '') + '"><p class="field__hint">Receipts and alerts can be sent here.</p></div>' +
        '<p class="t-sm t-muted" style="margin-top:6px">Mobile number: ' + e(u.phone_local || u.phone || '') + '</p><button type="submit" hidden></button></form>',
      foot: '<button type="button" class="btn btn--ghost" data-acct-pass>Change password</button><button type="button" class="btn" data-save>Save</button>'
    });
    var save = function () {
      var $form = sh.$body.find('#acct-form');
      HX.busy(sh.$foot.find('[data-save]'), HX.submit($form, 'auth.profile')).then(function (r) {
        HX.state.me = r.user;
        $('#me-name').text(r.user.name);
        sh.close();
        HX.toast('Account updated', { type: 'go' });
      }, function () {});
    };
    sh.$el.on('click', '[data-save]', save).on('submit', '#acct-form', function (ev) { ev.preventDefault(); save(); });
    sh.$el.on('click', '[data-acct-pass]', function () {
      sh.close();
      var p = HX.sheet({
        title: 'Change password',
        body: '<form novalidate><input type="text" name="username" autocomplete="username" value="' + e(u.phone_local || u.phone || '') + '" hidden>' +
          '<div class="field"><label class="label" for="pw-cur">Current password</label><input class="input" id="pw-cur" name="current" type="password" autocomplete="current-password" required></div>' +
          '<div class="field"><label class="label" for="pw-new">New password</label><input class="input" id="pw-new" name="password" type="password" autocomplete="new-password" minlength="8" required><p class="field__hint">At least 8 characters.</p></div><button type="submit" hidden></button></form>',
        foot: '<button type="button" class="btn btn--ghost" data-close>Cancel</button><button type="button" class="btn" data-save>Change password</button>'
      });
      var psave = function () {
        var $form = p.$body.find('form');
        HX.busy(p.$foot.find('[data-save]'), HX.submit($form, 'auth.password')).then(function () { p.close(); HX.toast('Password changed', { type: 'go' }); }, function () {});
      };
      p.$el.on('click', '[data-save]', psave).on('submit', 'form', function (ev) { ev.preventDefault(); psave(); });
    });
  }
  $(d).on('click', '[data-admin-profile]', function (ev) {
    if ($(ev.target).closest('button').length) { return; }
    openAccount();
  });
  $(d).on('keydown', '[data-admin-profile]', function (ev) {
    if (ev.key === 'Enter' || ev.key === ' ') { ev.preventDefault(); openAccount(); }
  });

  $(d).on('click', 'tr[data-href], [data-href]', function (ev) {
    if ($(ev.target).closest('a, button, input, select, label').length) { return; }
    HX.router.go($(this).data('href'));
  });

  /* ---------- Phone tables: each cell carries its column name, shown when rows become cards ---------- */
  function labelTables() {
    $('table.table').each(function () {
      var heads = $(this).children('thead').find('th').map(function () {
        var $th = $(this).clone();
        $th.find('.sr-only').remove();
        return $th.text().trim();
      }).get();
      if (!heads.length) { return; }
      $(this).children('tbody').children('tr').children('td:not([data-label])').each(function () {
        this.setAttribute('data-label', heads[$(this).index()] || '');
      });
    });
  }
  var labelQueued = false;
  new MutationObserver(function () {
    if (labelQueued) { return; }
    labelQueued = true;
    requestAnimationFrame(function () { labelQueued = false; labelTables(); });
  }).observe(d.body, { childList: true, subtree: true });

  /* ---------- Shared helpers ---------- */
  A.head = function (title, sub, actions) {
    $('#bar-title').text(title);
    d.title = title + ' | HEXAGON admin';
    var areaChip = A.area && A.areaName() ? '<button type="button" class="pill pill--go area-chip" data-area-clear title="Show all areas">' + ic('map-pin', 'ic--s') + e(A.areaName()) + ic('x', 'ic--s') + '</button>' : '';
    return '<div class="page-head"><div><h2 class="page-head__title">' + e(title) + '</h2>' + (sub || areaChip ? '<p class="page-head__sub">' + areaChip + (sub || '') + '</p>' : '') + '</div>' + (actions ? '<div class="page-head__actions">' + actions + '</div>' : '') + '</div>';
  };

  A.fail = function ($view, fn) {
    return function (err) { $view.html(HX.errorCard(err)); $view.find('[data-retry]').on('click', fn); };
  };

  A.visitPill = function (s) {
    var map = {
      scheduled: ['', 'led--off', 'Scheduled'],
      in_progress: ['pill--go', 'led--live', 'Cleaning'],
      done: ['pill--go', '', 'Done'],
      absent: ['pill--stop', 'led--stop', 'Car not found'],
      missed: ['pill--stop', 'led--stop', 'Missed'],
      cancelled: ['', 'led--off', 'Cancelled']
    }[s] || ['', 'led--off', s];
    return '<span class="pill ' + map[0] + '"><span class="led ' + map[1] + '"></span>' + map[2] + '</span>';
  };

  A.subPill = function (sub) {
    if (!sub || sub.status === 'none') { return '<span class="pill">No plan</span>'; }
    if (sub.status === 'suspended') { return '<span class="pill pill--stop">' + ic('prohibit', 'ic--s') + 'Suspended</span>'; }
    if (sub.status === 'overdue') { return '<span class="pill pill--stop">Overdue, in grace</span>'; }
    if (sub.status === 'expired') { return '<span class="pill pill--stop">Ended ' + e(f.dateShort(sub.sub_end)) + '</span>'; }
    if (sub.status === 'ending') { return '<span class="pill pill--amber">Ends ' + e(f.dateShort(sub.sub_end)) + '</span>'; }
    if (sub.status === 'upcoming') { return '<span class="pill">Starts ' + e(f.dateShort(sub.sub_start)) + '</span>'; }
    return '<span class="pill pill--go">Until ' + e(f.dateShort(sub.sub_end)) + '</span>';
  };

  A.policePill = function (s) {
    return { verified: '<span class="pill pill--go">' + ic('shield-check', 'ic--s') + 'Verified</span>', pending: '<span class="pill pill--amber">Pending</span>', expired: '<span class="pill pill--stop">Expired</span>' }[s] || '';
  };

  A.mapUrl = function (lat, lng) { return 'https://www.google.com/maps?q=' + (+lat).toFixed(6) + ',' + (+lng).toFixed(6); };

  A.datenav = function (date, onChange) {
    var html = '<div class="datenav"><button type="button" class="icon-btn" data-dn="-1" aria-label="Previous day">' + ic('caret-left', 'ic--s') + '</button><input type="date" value="' + e(date) + '" aria-label="Date"><button type="button" class="icon-btn" data-dn="1" aria-label="Next day">' + ic('caret-right', 'ic--s') + '</button>' +
      (date !== HX.today() ? '<button type="button" class="btn btn--sm btn--soft" data-dn="0">Today</button>' : '') + '</div>';
    setTimeout(function () {
      var $dn = $('.datenav').last();
      $dn.on('click', '[data-dn]', function () {
        var step = +$(this).data('dn');
        onChange(step === 0 ? HX.today() : HX.addDays(date, step));
      });
      $dn.on('change', 'input', function () { if (this.value) { onChange(this.value); } });
    }, 0);
    return html;
  };

  A.refreshCounts = function () {
    A.get('a.dashboard', null, { quiet: true }).then(function (r) {
      var n = r.requests.leave + r.requests.night + r.requests.complaints;
      $('[data-req-count]').prop('hidden', !n).text(n);
    }, function () {});
  };

  /** A sheet that holds a form and submits it to an action. */
  A.formSheet = function (o) {
    var sh = HX.sheet({
      title: o.title,
      wide: o.wide,
      body: '<form novalidate>' + o.body + '<button type="submit" hidden></button></form>',
      foot: (o.extraFoot || '') + '<button type="button" class="btn btn--ghost" data-close>Cancel</button><button type="button" class="btn" data-save>' + e(o.save || 'Save') + '</button>'
    });
    var $form = sh.$body.find('form');
    var submit = function () {
      if (typeof A.uploadsPending === 'function' && A.uploadsPending() > 0) {
        HX.toast('Please wait for the upload to finish, then save.', { type: 'stop' });
        return;
      }
      var extra = typeof o.extra === 'function' ? o.extra($form) : (o.extra || {});
      if (extra === false) { return; }
      var p = HX.submit($form, o.action, extra);
      HX.busy(sh.$foot.find('[data-save]'), p).then(function (r) { sh.close(); if (o.done) { o.done(r); } }, function () {});
    };
    sh.$el.on('click', '[data-save]', submit).on('submit', 'form', function (ev) { ev.preventDefault(); submit(); });
    if (o.ready) { o.ready($form, sh); }
    return sh;
  };

  A.field = function (name, label, opts) {
    opts = opts || {};
    var id = 'f-' + name + '-' + Math.random().toString(36).slice(2, 6);
    var val = opts.value === null || opts.value === undefined ? '' : opts.value;
    var input;
    if (opts.type === 'select') {
      input = '<select class="select" id="' + id + '" name="' + name + '">' + opts.options.map(function (o) {
        return '<option value="' + e(o[0]) + '"' + (String(o[0]) === String(val) ? ' selected' : '') + '>' + e(o[1]) + '</option>';
      }).join('') + '</select>';
    } else if (opts.type === 'textarea') {
      input = '<textarea class="textarea" id="' + id + '" name="' + name + '" rows="' + (opts.rows || 3) + '"' + (opts.max ? ' maxlength="' + opts.max + '"' : '') + (opts.placeholder ? ' placeholder="' + e(opts.placeholder) + '"' : '') + '>' + e(val) + '</textarea>';
    } else {
      input = '<input class="input" id="' + id + '" name="' + name + '" type="' + (opts.type || 'text') + '" value="' + e(val) + '"' + (opts.placeholder ? ' placeholder="' + e(opts.placeholder) + '"' : '') + (opts.auto ? ' autocomplete="' + opts.auto + '"' : ' autocomplete="off"') + (opts.mode ? ' inputmode="' + opts.mode + '"' : '') + (opts.min !== undefined ? ' min="' + opts.min + '"' : '') + (opts.max ? ' maxlength="' + opts.max + '"' : '') + (opts.step ? ' step="' + opts.step + '"' : '') + '>';
    }
    return '<div class="field' + (opts.span ? ' span-2' : '') + '"><label class="label" for="' + id + '">' + e(label) + (opts.optional ? ' <span class="t-muted" style="font-weight:500">(optional)</span>' : '') + '</label>' + input + (opts.hint ? '<p class="field__hint">' + opts.hint + '</p>' : '') + '</div>';
  };

  /** After creating an account: the setup code and a WhatsApp message to send it. */
  A.invite = function (inv, who) {
    if (!inv) { return; }
    var sh = HX.sheet({
      title: 'Send the setup code',
      body: '<p class="t-2">' + e(who) + ' signs in for the first time with this code and chooses a password. It works for 7 days.</p>' +
        '<p style="margin:18px 0;font-size:2.6rem;font-weight:600;letter-spacing:0.25em;text-align:center;font-variant-numeric:tabular-nums">' + e(inv.code) + '</p>' +
        '<div class="card card--flat" style="white-space:pre-line;font-size:var(--fs-sm)">' + e(inv.message) + '</div>',
      foot: '<button type="button" class="btn btn--ghost" data-copy-msg>' + ic('copy', 'ic--s') + 'Copy message</button><a class="btn btn--wa" href="' + e(inv.wa) + '" target="_blank" rel="noopener">' + ic('whatsapp-logo', 'ic--s') + 'Send on WhatsApp</a>'
    });
    sh.$el.on('click', '[data-copy-msg]', function () {
      if (navigator.clipboard && w.isSecureContext) {
        navigator.clipboard.writeText(inv.message).then(function () { HX.toast('Message copied', { type: 'go' }); });
      } else {
        HX.toast('Select the message and copy it.');
      }
    });
  };

  A.sendCode = function (userId, who) {
    HX.post('a.user_invite', { id: userId }).then(function (inv) { A.invite(inv, who); });
  };

  /* ---------- Visit sheet (used by Overview, Board, Customers) ---------- */
  A.openVisit = function (id, onChange) {
    var sh = HX.sheet({ title: 'Visit', wide: true, body: HX.skeleton(3) });
    A.get('a.visit', { id: id }).then(function (r) {
      var v = r.visit;
      var c = r.car;
      sh.setTitle(c.plate + ', ' + f.relDay(v.date));
      var html = '<div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;margin-bottom:16px">' + HX.plate(c.plate, true) + '<strong>' + e(c.name) + '</strong>' + A.visitPill(v.status) + (v.kind === 'night' ? '<span class="pill">' + ic('moon', 'ic--s') + 'Night</span>' : '') + '</div>';
      html += '<dl class="kv" style="margin-bottom:18px">' +
        '<dt>Customer</dt><dd><a href="#customer/' + r.customer.id + '">' + e(r.customer.name) + '</a></dd>' +
        '<dt>Scheduled</dt><dd>' + e(v.slot_label) + (c.team ? ', ' + e(c.team) : '') + '</dd>' +
        (v.employee ? '<dt>Cleaner</dt><dd>' + e(v.employee) + '</dd>' : '') +
        (v.started_at ? '<dt>Started</dt><dd>' + e(f.time(v.started_at)) + '</dd>' : '') +
        (v.finished_at ? '<dt>Finished</dt><dd>' + e(f.time(v.finished_at)) + ' (' + e(f.minutes(Math.round((HX.parse(v.finished_at) - HX.parse(v.started_at)) / 60000))) + ')</dd>' : '') +
        (v.status === 'absent' ? '<dt>Visited</dt><dd>' + e(f.time(v.arrived_at)) + '</dd>' : '') +
        '<dt>Interior</dt><dd>' + (v.interior_due ? (v.interior_done ? 'Cleaned' : v.interior_done === false ? 'Not cleaned: ' + e(v.interior_note || '') : 'Due') : 'Not due') + '</dd>' +
        '<dt>Parking</dt><dd>' + e(c.parking || 'Not set') + '</dd>' +
        (v.rating ? '<dt>Rating</dt><dd>' + HX.stars(v.rating) + (v.rating_note ? '<br><span class="t-sm">“' + e(v.rating_note) + '”</span>' : '') + '</dd>' : '') +
        (v.note ? '<dt>Cleaner’s note</dt><dd>' + e(v.note) + '</dd>' : '') + '</dl>';
      if (v.before && v.after) { html += HX.beforeAfter(v.before, v.after, c.name); } else if (v.before) { html += '<div class="thumb"><img src="' + e(v.before) + '" alt="Before photo"></div>'; } else if (v.absent) { html += '<div class="thumb"><img src="' + e(v.absent) + '" alt="Photo of the empty parking spot"></div>'; }
      html += '<div class="callout__actions" style="margin-top:18px"><a class="btn btn--sm btn--wa" href="' + HX.wa('Hi ' + r.customer.name.split(' ')[0] + ', this is HEXAGON about ' + c.plate + '.', r.customer.wa) + '" target="_blank" rel="noopener">' + ic('whatsapp-logo', 'ic--s') + 'WhatsApp customer</a>' +
        (v.status !== 'scheduled' ? '<button type="button" class="btn btn--sm btn--soft" data-vstatus="scheduled">' + ic('refresh', 'ic--s') + 'Reopen</button>' : '') +
        (v.status === 'scheduled' ? '<button type="button" class="btn btn--sm btn--soft" data-vstatus="cancelled">Cancel this visit</button>' : '') +
        (v.status === 'scheduled' && v.date < HX.today() ? '<button type="button" class="btn btn--sm btn--danger" data-vstatus="missed">Mark missed</button>' : '') + '</div>';
      sh.$body.html(html);
      HX.introBA(sh.$body);
      sh.$el.on('click', '[data-vstatus]', function () {
        var st = $(this).data('vstatus');
        HX.confirm({ title: { scheduled: 'Reopen this visit?', cancelled: 'Cancel this visit?', missed: 'Mark as missed?' }[st], text: st === 'scheduled' ? 'Photos stay saved, but the visit goes back to the team’s list.' : 'The visit stays in the record with this status.', ok: 'Confirm', danger: st !== 'scheduled' }).then(function (yes) {
          if (!yes) { return; }
          HX.post('a.visit_status', { id: v.id, status: st }).then(function () { sh.close(); HX.toast('Visit updated', { type: 'go' }); if (onChange) { onChange(); } });
        });
      });
    }, function (err) { sh.$body.html(HX.errorCard(err)); });
  };

  $(d).on('click', '[data-visit-open]', function (ev) {
    var ctl = $(ev.target).closest('button, a')[0];
    if (ctl && ctl !== this && !$(ctl).is('[data-visit-open]')) { return; }
    ev.stopPropagation();
    A.openVisit(+$(this).data('visit-open'), function () { HX.router.render(); });
  });

  /* ============================== OVERVIEW ============================== */

  A.routes.overview = function (arg, $view) {
    $view.html(A.head(HX.greeting() + ', ' + HX.state.me.first, e(f.dateLong(HX.today()))) + HX.skeleton(4));
    A.get('a.dashboard').then(function (r) { renderOverview(r, $view); }, A.fail($view, function () { A.routes.overview(arg, $view); }));
  };

  function renderOverview(r, $view) {
    var s = r.status;
    var total = s.scheduled + s.in_progress + s.done + s.absent + s.missed;
    var on = r.staff.filter(function (x) { return x.in_at && !x.out_at; }).length;
    var reqs = r.requests.leave + r.requests.night + r.requests.complaints;
    var html = A.head(HX.greeting() + ', ' + HX.state.me.first, e(f.dateLong(HX.today())) + (r.service_day ? '' : ', a day off'),
      '<a class="btn btn--soft btn--sm" href="#customers/new">' + ic('user-plus', 'ic--s') + 'New customer</a><a class="btn btn--soft btn--sm" href="#invoices/new">' + ic('receipt', 'ic--s') + 'New invoice</a><a class="btn btn--sm" href="#board">' + ic('car', 'ic--s') + 'Live board</a>');
    html += '<div class="kpis">' +
      '<div class="kpi kpi--stage rise" style="--i:0"><span class="kpi__label"><span class="led ' + (s.in_progress ? 'led--live' : '') + '"></span>Cars cleaned today</span><span class="kpi__value"><span data-count="' + s.done + '">0</span><small> / ' + total + '</small></span><span class="kpi__foot">' + s.in_progress + ' cleaning now, ' + s.scheduled + ' waiting</span><div class="kpi__spark">' + HX.hexRing(total ? s.done / total * 100 : 0, 'go') + '</div></div>' +
      '<div class="kpi rise" style="--i:1"><span class="kpi__label">' + ic('prohibit', 'ic--s') + 'Not found or missed</span><span class="kpi__value' + (s.absent + s.missed ? ' t-stop' : '') + '" data-count="' + (s.absent + s.missed) + '">0</span><span class="kpi__foot">Customers were told automatically</span></div>' +
      '<div class="kpi rise" style="--i:2"><span class="kpi__label">' + ic('fingerprint', 'ic--s') + 'Staff on shift</span><span class="kpi__value"><span data-count="' + on + '">0</span><small> / ' + r.counts.employees + '</small></span><span class="kpi__foot"><a href="#attendance">See attendance</a></span></div>' +
      '<div class="kpi rise" style="--i:3"><span class="kpi__label">' + ic('seal-check', 'ic--s') + 'Collected this month</span><span class="kpi__value" data-count="' + r.money.collected + '" data-prefix="Rs ">0</span><span class="kpi__foot">' + r.counts.customers + ' active customers, ' + r.counts.cars + ' cars</span></div>' +
      '<div class="kpi rise" style="--i:4"><span class="kpi__label">' + ic('receipt', 'ic--s') + 'Unpaid invoices</span><span class="kpi__value" data-count="' + r.money.unpaid + '" data-prefix="Rs ">0</span><span class="kpi__foot"><a href="#invoices/unpaid">' + HX.plural(r.money.unpaid_count, 'invoice') + '</a>' + (r.money.overdue_count ? ', <span class="t-stop">' + r.money.overdue_count + ' overdue</span>' : '') + '</span></div>' +
      '<div class="kpi rise" style="--i:5"><span class="kpi__label">' + ic('star', 'ic--s') + 'Rating this month</span><span class="kpi__value">' + (r.counts.rating_month ? r.counts.rating_month.toFixed(2) : '–') + '<small> / 5</small></span><span class="kpi__foot">' + r.counts.washes_month + ' washes done</span></div>' +
      '</div>';

    html += areasHtml(r);
    html += '<div class="grid-2"><div>';

    html += '<section class="panel rise" style="--i:3"><div class="panel__head"><h3 class="panel__title">Last 7 days</h3><span class="t-sm t-muted">Cars cleaned of cars scheduled</span></div><div class="panel__body"><div class="bars">' + r.week.map(function (x, i) {
      var pct = x.total ? x.done / x.total * 100 : 0;
      return '<div class="bars__col"><span class="bars__num">' + x.done + '</span><div class="bars__track" title="' + e(f.date(x.date) + ': ' + x.done + ' of ' + x.total) + '"><div class="bars__fill' + (x.date === HX.today() ? ' is-today' : '') + '" style="height:' + pct + '%;--i:' + i + '"></div></div><span class="bars__label">' + e(f.dayShort(x.date)) + '</span></div>';
    }).join('') + '</div></div></section>';

    if (r.low_ratings.length) {
      html += '<section class="panel rise" style="--i:4"><div class="panel__head"><h3 class="panel__title">Low ratings, last 14 days</h3></div><div class="panel__body panel__body--flush"><div class="tablewrap"><table class="table"><tbody>' + r.low_ratings.map(function (x) {
        return '<tr data-click data-visit-open="' + x.id + '"><td>' + HX.stars(x.rating) + '</td><td><button type="button" class="link-btn table__name" data-visit-open="' + x.id + '">' + e(x.customer) + '</button><div class="table__sub">' + e(x.plate) + ', ' + e(f.date(x.date)) + (x.employee ? ', ' + e(x.employee) : '') + '</div></td><td class="t-sm">' + e(x.rating_note || '') + '</td></tr>';
      }).join('') + '</tbody></table></div></div></section>';
    }
    html += '</div><div>';

    html += waQueueHtml(r);
    html += '<section class="panel rise" style="--i:3"><div class="panel__head"><h3 class="panel__title">Needs your attention</h3><a class="t-sm t-strong" href="#requests">Open requests</a></div><div class="panel__body"><div class="list">' +
      (r.suspended ? '<a class="list-row" href="#customers/suspended"><span class="list-row__icon">' + ic('prohibit') + '</span><span class="list-row__body"><span class="list-row__title">Suspended for late payment</span></span><span class="list-row__end"><span class="pill pill--stop">' + HX.plural(r.suspended, 'customer') + '</span></span></a>' : '') +
      reqRow('chat-text', 'Complaints', r.requests.complaints, 'open') +
      reqRow('calendar-x', 'Day-off requests', r.requests.leave) + (r.night_enabled || r.requests.night ? reqRow('moon', 'Night service requests', r.requests.night) : '') + reqRow('shower', 'Pressure wash recommendations', r.requests.pressure, 'open') +
      '</div>' + (reqs ? '' : '<p class="t-sm t-muted" style="margin-top:8px">Nothing waiting. Nice.</p>') + '</div></section>';

    html += '<section class="panel rise" style="--i:4"><div class="panel__head"><h3 class="panel__title">Staff today</h3><a class="t-sm t-strong" href="#attendance">Attendance</a></div><div class="panel__body"><div class="list">' + (r.staff.length ? r.staff.map(function (x) {
      var st = x.on_leave ? '<span class="pill">On leave</span>' : !x.in_at ? '<span class="pill pill--amber">Not in</span>' : x.out_at ? '<span class="pill">Out ' + e(f.time(x.out_at)) + '</span>' : '<span class="pill pill--go"><span class="led led--live"></span>In ' + e(f.time(x.in_at)) + '</span>';
      return '<a class="list-row" href="#employee/' + x.id + '">' + HX.avatar(x.name, null, 'avatar--sm') + '<span class="list-row__body"><span class="list-row__title" style="display:block">' + e(x.name) + '</span><span class="list-row__meta">' + e([x.team, x.site].filter(Boolean).join(', ') || 'No team') + '</span></span><span class="list-row__end">' + st + '</span></a>';
    }).join('') : '<p class="t-muted">No employees yet. <a href="#employees">Add your team</a>.</p>') + '</div></div></section>';

    html += '<section class="panel rise" style="--i:5"><div class="panel__head"><h3 class="panel__title">Plans ending this week</h3></div><div class="panel__body"><div class="list">' + (r.ending.length ? r.ending.map(function (x) {
      return '<a class="list-row" href="#customer/' + x.id + '"><span class="list-row__icon">' + ic('calendar-check') + '</span><span class="list-row__body"><span class="list-row__title" style="display:block">' + e(x.name) + '</span><span class="list-row__meta">Paid until ' + e(f.date(x.sub_end)) + '</span></span><span class="list-row__end">' + (+x.auto_renew === 0 ? '<span class="pill">Stopping</span>' : x.paid_ahead ? '<span class="pill pill--go">Paid ahead</span>' : '<span class="pill pill--amber">Awaiting</span>') + '</span></a>';
    }).join('') : '<p class="t-muted">No plans end in the next 7 days.</p>') + '</div><p class="t-sm t-muted" style="margin-top:10px">Next month’s invoice and reminder go out together ' + r.lead_days + ' days before, automatically, until a subscription is stopped.</p></div></section>';

    html += '</div></div>';
    $view.html(html);
    HX.countUp($view);
    HX.animateRings($view);
    $view.find('[data-area-card]').on('click', function () {
      var id = String($(this).data('area-card'));
      A.setArea(A.area === id ? '' : id);
    });
    $view.find('[data-wa-send]').on('click', function () {
      var inv = r.to_send.filter(function (x) { return x.id === +$(this).data('wa-send'); }.bind(this))[0];
      var $row = $(this).closest('.list-row');
      A.sendWa(inv, function () { $row.slideUp(200); });
    });
  }

  /* One card per area: today's progress, the team on shift, interior jobs. Tap to focus the console on it. */
  function areasHtml(r) {
    if (!r.areas || !r.areas.length) { return ''; }
    return '<section class="areas rise" style="--i:1" aria-label="Areas">' + r.areas.map(function (a) {
      var pct = a.total ? a.done / a.total * 100 : 0;
      var on = String(a.id) === String(A.area);
      return '<button type="button" class="area-card' + (on ? ' is-on' : '') + '" data-area-card="' + a.id + '" aria-pressed="' + on + '">' +
        '<span class="area-card__ring">' + HX.hexRing(pct, a.in_progress ? 'go' : (pct ? 'go' : 'idle'), '<span class="area-card__num">' + a.done + '<small>/' + a.total + '</small></span>') + '</span>' +
        '<span class="area-card__body"><span class="area-card__name">' + e(a.name) + '</span>' +
        '<span class="area-card__meta">' + a.cars + ' cars &middot; ' + a.interior + ' interior today' + (a.absent ? ' &middot; <span class="t-stop">' + a.absent + ' not found</span>' : '') + '</span>' +
        '<span class="area-card__staff">' + a.staff.map(function (m) { return '<span><span class="led ' + (m.state === 'in' ? 'led--live' : m.state === 'done' ? 'led--off' : 'led--amber') + '"></span>' + e(m.name.split(' ')[0]) + '</span>'; }).join('') + (a.rating ? '<span>' + ic('star-fill', 'ic--s') + a.rating.toFixed(1) + '</span>' : '') + '</span></span></button>';
    }).join('') + '</section>';
  }

  function waQueueHtml(r) {
    if (!r.to_send || !r.to_send.length) { return ''; }
    return '<section class="panel rise" style="--i:2"><div class="panel__head"><h3 class="panel__title">Send on WhatsApp</h3><a class="t-sm t-strong" href="#invoices/unpaid">All unpaid</a></div><div class="panel__body"><p class="t-sm t-muted" style="margin-bottom:6px">New invoices not yet sent on WhatsApp. Each opens WhatsApp with the invoice and link ready.</p><div class="list">' + r.to_send.map(function (inv) {
      return '<div class="list-row"><span class="list-row__body"><span class="list-row__title" style="display:block">' + e(inv.customer.name) + '</span><span class="list-row__meta">' + e(inv.number) + ', ' + e(f.money(inv.total)) + ', due ' + e(f.dateShort(inv.due_date)) + '</span></span><button type="button" class="btn btn--sm btn--wa" data-wa-send="' + inv.id + '">' + ic('whatsapp-logo', 'ic--s') + 'Send</button></div>';
    }).join('') + '</div></div></section>';
  }

  function reqRow(icon, label, n, word) {
    return '<a class="list-row" href="#requests"><span class="list-row__icon">' + ic(icon) + '</span><span class="list-row__body"><span class="list-row__title">' + e(label) + '</span></span><span class="list-row__end">' + (n ? '<span class="pill ' + (word ? '' : 'pill--amber') + '">' + n + ' ' + (word || 'waiting') + '</span>' : '<span class="t-sm">None</span>') + '</span></a>';
  }

  /* ============================== LIVE BOARD ============================== */

  A.routes.board = function (arg, $view) {
    var date = arg && /^\d{4}-\d{2}-\d{2}$/.test(arg) ? arg : HX.today();
    var head = A.head('Live board', 'Every car for the day, by team, with photos.', A.datenav(date, function (dt) { HX.router.go('board/' + dt); }));
    $view.html(head + HX.skeleton(5));
    A.get('a.board', { date: date }).then(function (r) {
      var html = A.head('Live board', 'Every car for ' + e(f.relDay(date) === 'Today' ? 'today' : f.dateLong(date)) + ', by team, with photos.', A.datenav(date, function (dt) { HX.router.go('board/' + dt); }));
      if (!r.teams.length) {
        html += HX.empty({ icon: 'car', title: r.service_day ? (date > HX.today() ? 'Nothing scheduled yet' : 'No cars on this day') : 'Day off', text: r.planned ? r.planned + ' cars are expected. The list is created on the morning of the day.' : 'Cars appear here once customers have an active plan and a team.' });
      }
      r.teams.forEach(function (t, ti) {
        var done = t.items.filter(function (x) { return x.status === 'done'; }).length;
        html += '<section class="panel board-team rise" style="--i:' + ti + '"><div class="panel__head"><h3 class="panel__title">' + e(t.team) + '</h3><span class="pill">' + done + ' of ' + t.items.length + ' done</span></div>' + t.items.map(function (v) {
          var thumbs = [v.before, v.after, v.absent].filter(Boolean).map(function (u) { return '<img src="' + e(u) + '" alt="" loading="lazy">'; }).join('');
          return '<div class="board-row" data-visit-open="' + v.id + '" role="button" tabindex="0"><span class="board-row__time">' + e(v.slot_label.replace(' ', ' ')) + '</span>' +
            '<span><span style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">' + HX.plate(v.plate) + (v.kind === 'night' ? '<span class="pill">' + ic('moon', 'ic--s') + 'Night</span>' : '') + (v.interior_due ? '<span class="pill pill--amber">Interior</span>' : '') + '</span><span class="table__sub" style="display:block;margin-top:4px">' + e(v.car) + ', ' + e(v.customer) + '</span></span>' +
            '<span class="t-sm t-2">' + (v.employee ? e(v.employee) + '<br>' : '') + (v.started_at ? e(f.time(v.started_at)) + (v.finished_at ? ' to ' + e(f.time(v.finished_at)) : '') : e(v.parking || '')) + '</span>' +
            '<span class="board-row__thumbs">' + thumbs + (v.rating ? HX.stars(v.rating) : '') + '</span>' +
            '<span>' + A.visitPill(v.status) + '</span></div>';
        }).join('') + '</section>';
      });
      $view.html(html);
    }, A.fail($view, function () { A.routes.board(arg, $view); }));
  };

  $(d).on('keydown', '.board-row', function (ev) { if (ev.key === 'Enter' || ev.key === ' ') { ev.preventDefault(); $(this).trigger('click'); } });

  /* ============================== ATTENDANCE ============================== */

  A.routes.attendance = function (arg, $view) {
    var date = arg && /^\d{4}-\d{2}-\d{2}$/.test(arg) ? arg : HX.today();
    var nav = function () { return A.datenav(date, function (dt) { HX.router.go('attendance/' + dt); }); };
    $view.html(A.head('Attendance', 'Clock-ins at each employee’s allotted location.', nav()) + HX.skeleton(5));
    A.get('a.attendance', { date: date }).then(function (r) {
      var html = A.head('Attendance', 'Clock-ins at each employee’s allotted location. Late means after ' + e(f.slot(r.late_after)) + '.', nav() + '<button type="button" class="btn btn--sm btn--soft" data-export="attendance" data-month="' + date.slice(0, 7) + '">' + ic('download', 'ic--s') + 'Export ' + e(f.monthShort(date.slice(0, 7))) + '</button>');
      if (!r.items.length) {
        html += HX.empty({ icon: 'fingerprint', title: 'No employees yet', text: 'Add employees and give each one a location to clock in from.', action: '<a class="btn" href="#employees">Add employees</a>' });
        $view.html(html);
        return;
      }
      html += '<section class="panel"><div class="tablewrap"><table class="table"><thead><tr><th>Employee</th><th class="hide-sm">Location</th><th>Clock in</th><th>Clock out</th><th class="r">Hours</th><th class="r">Actions</th></tr></thead><tbody>' + r.items.map(function (x) {
        var inCell = x.on_leave ? '<span class="pill">On leave</span>' : x.in_at ? '<span class="t-strong">' + e(f.time(x.in_at)) + '</span>' + (x.late ? ' <span class="pill pill--amber">Late</span>' : '') + (x.in_lat ? '<br><a class="map-link" href="' + A.mapUrl(x.in_lat, x.in_lng) + '" target="_blank" rel="noopener">' + ic('map-pin', 'ic--s') + Math.round(x.in_dist) + ' m from site</a>' : '') : (r.service_day && date <= HX.today() ? '<span class="pill pill--stop">Not in</span>' : '<span class="t-muted">–</span>');
        var outCell = x.out_at ? '<span class="t-strong">' + e(f.time(x.out_at)) + '</span>' + (x.out_lat ? '<br><a class="map-link" href="' + A.mapUrl(x.out_lat, x.out_lng) + '" target="_blank" rel="noopener">' + ic('map-pin', 'ic--s') + Math.round(x.out_dist) + ' m</a>' : '') : (x.in_at ? '<span class="pill pill--go"><span class="led led--live"></span>On shift</span>' : '<span class="t-muted">–</span>');
        return '<tr><td><div class="cell-person">' + HX.avatar(x.name, null, 'avatar--sm') + '<div><a class="table__name" href="#employee/' + x.id + '">' + e(x.name) + '</a><div class="table__sub">' + e(x.code || '') + (x.team ? ', ' + e(x.team) : '') + '</div></div></div></td>' +
          '<td class="hide-sm">' + e(x.site || 'Not allotted') + (x.note ? '<div class="table__sub">' + e(x.note) + '</div>' : '') + '</td><td>' + inCell + '</td><td>' + outCell + '</td><td class="r">' + e(x.minutes ? f.minutes(x.minutes) : '') + '</td>' +
          '<td class="r"><button type="button" class="btn btn--sm btn--soft" data-att-edit="' + x.id + '" data-in="' + e(x.in_at ? x.in_at.slice(11, 16) : '') + '" data-out="' + e(x.out_at ? x.out_at.slice(11, 16) : '') + '" data-name="' + e(x.name) + '">Edit</button> <button type="button" class="btn btn--sm btn--ghost" data-att-month="' + x.id + '">Month</button></td></tr>';
      }).join('') + '</tbody></table></div></section>';
      $view.html(html);
      $view.find('[data-att-edit]').on('click', function () {
        var $b = $(this);
        A.formSheet({
          title: 'Edit times: ' + $b.data('name'),
          body: '<p class="t-2 t-sm" style="margin-bottom:14px">' + e(f.dateLong(date)) + '. Use this for a forgotten clock-out or a phone problem. The change is marked as edited.</p><div class="form-grid">' +
            A.field('in_time', 'Clock in', { type: 'time', value: $b.data('in') }) + A.field('out_time', 'Clock out', { type: 'time', value: $b.data('out'), optional: true }) +
            A.field('note', 'Reason', { span: true, placeholder: 'For example: phone battery died', max: 200 }) + '</div>',
          action: 'a.attendance_edit',
          extra: { employee_id: $b.data('att-edit'), date: date },
          done: function () { HX.toast('Times updated', { type: 'go' }); A.routes.attendance(arg, $view); }
        });
      });
      $view.find('[data-att-month]').on('click', function () { openAttMonth(+$(this).data('att-month'), date.slice(0, 7)); });
    }, A.fail($view, function () { A.routes.attendance(arg, $view); }));
  };

  function openAttMonth(empId, month) {
    var sh = HX.sheet({ title: 'Attendance', wide: true, body: HX.skeleton(4) });
    A.get('a.attendance_month', { employee_id: empId, month: month }).then(function (r) {
      sh.setTitle(r.employee.name + ', ' + f.month(r.month));
      var mins = 0;
      r.items.forEach(function (x) { if (x.in_at && x.out_at) { mins += Math.round((HX.parse(x.out_at) - HX.parse(x.in_at)) / 60000); } });
      sh.$body.html('<div class="metrics" style="margin-bottom:16px"><div class="metric"><span class="metric__value">' + r.items.length + '</span><span class="metric__label">Days</span></div><div class="metric"><span class="metric__value">' + Math.round(mins / 60) + '</span><span class="metric__label">Hours</span></div><div class="metric"><span class="metric__value">' + (r.items.length ? f.minutes(Math.round(mins / r.items.length)).replace(' min', 'm') : '–') + '</span><span class="metric__label">Average day</span></div></div>' +
        (r.items.length ? '<div class="tablewrap"><table class="table"><thead><tr><th>Date</th><th>In</th><th>Out</th><th>Location</th><th class="r">Distance</th></tr></thead><tbody>' + r.items.map(function (x) {
          return '<tr><td class="nowrap">' + e(f.date(x.date)) + '</td><td>' + e(f.time(x.in_at)) + '</td><td>' + e(f.time(x.out_at)) + '</td><td>' + e(x.site || '') + (x.note ? '<div class="table__sub">' + e(x.note) + '</div>' : '') + '</td><td class="r">' + (x.in_lat ? '<a class="map-link" href="' + A.mapUrl(x.in_lat, x.in_lng) + '" target="_blank" rel="noopener">' + Math.round(x.in_dist) + ' m</a>' : '') + '</td></tr>';
        }).join('') + '</tbody></table></div>' : HX.empty({ icon: 'clock', title: 'No clock-ins this month' })));
    }, function (err) { sh.$body.html(HX.errorCard(err)); });
  }

  $(d).on('click', '[data-export]', function () {
    var kind = $(this).data('export');
    var month = $(this).data('month') || '';
    HX.busy(this, HX.get('a.export', { kind: kind, month: month })).then(function (r) {
      HX.download(r.filename, r.csv);
      HX.toast('Downloaded ' + r.filename, { type: 'go' });
    });
  });

  /* ============================== REQUESTS ============================== */

  A.routes.requests = function (arg, $view) {
    $view.html(A.head('Requests', 'Day-off requests, night service and pressure wash advice from your teams.') + HX.skeleton(4));
    A.get('a.requests').then(function (r) { renderRequests(r, $view); }, A.fail($view, function () { A.routes.requests(arg, $view); }));
  };

  function renderRequests(r, $view) {
    var html = A.head('Requests', 'Complaints, day-off requests, night service and pressure wash advice.');
    html += '<section class="panel" style="margin-bottom:20px"><div class="panel__head"><h3 class="panel__title">Complaints</h3></div><div class="panel__body">';
    if (!r.complaints.length) { html += '<p class="t-muted">No complaints in the last 30 days.</p>'; }
    html += '<div class="stack">' + r.complaints.map(function (k) {
      var open = k.status === 'open';
      return '<div class="card card--flat"><div class="card__head" style="margin-bottom:8px"><div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">' + HX.plate(k.plate) + '<strong>' + e(k.customer) + '</strong></div>' + (open ? '<span class="pill pill--stop">Open</span>' : '<span class="pill pill--go">Resolved by ' + e(k.resolved_by === 'admin' ? 'HEXAGON' : 'customer') + '</span>') + '</div>' +
        '<p>“' + e(k.text) + '”</p><p class="t-sm t-muted" style="margin-top:6px">' + (k.clean_date ? 'Clean on ' + e(f.date(k.clean_date)) + ', ' : '') + 'made ' + e(f.ago(k.created_at)) + (k.employee ? '. ' + e(k.employee) + (k.cost ? ': ' + e(f.money(k.cost)) + ' off their pay' : '') : '') + (k.resolution_note ? '. Note: ' + e(k.resolution_note) : '') + '</p>' +
        (open ? '<div class="callout__actions"><button type="button" class="btn btn--sm" data-complaint-resolve="' + k.id + '">Mark resolved</button></div>' : '') + '</div>';
    }).join('') + '</div></div></section>';
    html += '<div class="grid-2--even grid-2">';
    html += '<section class="panel"><div class="panel__head"><h3 class="panel__title">Night service</h3>' + (r.night_enabled ? '' : '<span class="pill pill--amber">Coming soon</span>') + '</div><div class="panel__body">';
    if (!r.nights.length) { html += '<p class="t-muted">' + (r.night_enabled ? 'No night requests.' : 'Customers see night service as coming soon. Turn it on in <a href="#settings/schedule">Settings, Schedule</a> when you’re ready.') + '</p>'; }
    r.nights.forEach(function (n) {
      html += '<div class="card card--flat" style="margin-bottom:12px"><div class="card__head" style="margin-bottom:8px"><div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">' + HX.plate(n.plate) + '<strong>' + e(n.customer) + '</strong></div>' + (n.status === 'confirmed' ? '<span class="pill pill--go">Confirmed</span>' : '<span class="pill pill--amber">New</span>') + '</div>' +
        '<p class="t-strong">' + e(f.relDay(n.date)) + ', ' + e(n.window_label) + '</p><p class="t-sm t-2">' + (n.reason === 'unsatisfied' ? 'Not happy with the clean' : 'Event, needs a fresh clean') + (n.note ? ': “' + e(n.note) + '”' : '') + '</p><p class="t-sm t-muted">' + e(n.car) + ', ' + e(n.parking || 'parking not set') + '</p>' +
        (n.status === 'pending' ? '<div class="callout__actions"><button type="button" class="btn btn--sm" data-night-ok="' + n.id + '">Confirm</button><button type="button" class="btn btn--sm btn--danger" data-night-no="' + n.id + '">Decline</button><a class="btn btn--sm btn--soft" href="' + HX.wa('Hi ' + n.customer.split(' ')[0] + ', HEXAGON here about your night service request for ' + n.plate + '.', n.wa) + '" target="_blank" rel="noopener">' + ic('whatsapp-logo', 'ic--s') + 'WhatsApp</a></div>' : (n.price ? '<p class="t-sm">Price: ' + e(f.money(n.price)) + '</p>' : '<p class="t-sm">No charge</p>')) + '</div>';
    });
    html += '</div></section>';

    html += '<section class="panel"><div class="panel__head"><h3 class="panel__title">Day-off requests</h3></div><div class="panel__body">';
    if (!r.leaves.length) { html += '<p class="t-muted">No day-off requests.</p>'; }
    r.leaves.forEach(function (l) {
      html += '<div class="card card--flat" style="margin-bottom:12px"><div class="card__head" style="margin-bottom:6px"><strong>' + e(l.name) + '</strong>' + (l.status === 'approved' ? '<span class="pill pill--go">Approved</span>' : '<span class="pill pill--amber">New</span>') + '</div>' +
        '<p class="t-strong">' + e(f.dateLong(l.date)) + '</p><p class="t-sm t-2">' + e(l.reason || 'No reason given') + '</p>' +
        (l.others_off.length ? '<p class="t-sm t-amber">Also off that day: ' + e(l.others_off.map(function (o) { return o.name; }).join(', ')) + '</p>' : '') +
        (l.status === 'pending' ? '<div class="callout__actions"><button type="button" class="btn btn--sm" data-leave="' + l.id + '" data-status="approved">Approve</button><button type="button" class="btn btn--sm btn--danger" data-leave="' + l.id + '" data-status="declined">Decline</button></div>' : '') + '</div>';
    });
    html += '</div></section></div>';

    html += '<div class="grid-2" style="margin-top:20px"><section class="panel"><div class="panel__head"><h3 class="panel__title">Pressure wash recommendations</h3>' + (r.pressure_enabled ? '' : '<span class="pill">Switched off</span>') + '</div><div class="panel__body panel__body--flush">' +
      '<p class="t-sm t-muted" style="padding:0 20px 12px">No approval needed: the customer sees it straight away at the top of their app and marks it done. Teams can recommend each car ' + HX.plural(r.pressure_limit, 'time') + ' a month. Turn one off if it shouldn’t show. <a href="#settings/staff">Change in Settings</a></p>';
    if (!r.pressure.length) { html += '<p class="t-muted" style="padding:0 20px 20px">None in the last 30 days.</p>'; } else {
      html += '<div class="tablewrap"><table class="table"><tbody>' + r.pressure.map(function (p) {
        return '<tr><td class="nowrap">' + HX.plate(p.plate) + '</td><td><div class="table__name">' + e(p.customer) + '</div><div class="table__sub">' + e(p.note) + '</div><div class="table__sub">By ' + e(p.employee || 'staff') + ', ' + e(f.ago(p.created_at)) + '</div></td><td>' + (p.photo ? '<a href="' + e(p.photo) + '" target="_blank" rel="noopener"><img src="' + e(p.photo) + '" alt="Photo" style="width:56px;height:44px;border-radius:8px;object-fit:cover"></a>' : '') + '</td>' +
          '<td>' + ({ open: '<span class="pill pill--amber">Waiting for the customer</span>', done: '<span class="pill pill--go">' + ic('check', 'ic--s') + 'Done by customer' + (p.done_at ? ', ' + e(f.dateShort(p.done_at)) : '') + '</span>', off: '<span class="pill">Turned off</span>' }[p.status] || '') + '</td>' +
          '<td class="r">' + (p.status === 'off' ? '<button type="button" class="btn btn--sm btn--ghost" data-pressure="' + p.id + '" data-status="open">Turn on</button>' : '<button type="button" class="btn btn--sm btn--soft" data-pressure="' + p.id + '" data-status="off">Turn off</button>') + '</td></tr>';
      }).join('') + '</tbody></table></div>';
    }
    html += '</div></section>';
    html += '<section class="panel"><div class="panel__head"><h3 class="panel__title">Time changes, last 7 days</h3></div><div class="panel__body"><div class="list">' + (r.changes.length ? r.changes.map(function (c) {
      return '<div class="list-row"><span class="list-row__icon">' + ic('clock') + '</span><span class="list-row__body"><span class="list-row__title" style="display:block">' + e(c.customer) + ' ' + HX.plate(c.plate) + '</span><span class="list-row__meta">' + e(c.old_label) + ' to ' + e(c.new_label) + ', ' + (c.scope === 'always' ? 'every day from ' + e(f.date(c.date)) : 'on ' + e(f.date(c.date))) + '</span></span></div>';
    }).join('') : '<p class="t-muted">No changes.</p>') + '</div></div></section></div>';
    $view.html(html);

    $view.find('[data-leave]').on('click', function () {
      var id = $(this).data('leave');
      var status = $(this).data('status');
      A.formSheet({
        title: status === 'approved' ? 'Approve day off' : 'Decline day off',
        body: A.field('note', 'Message to the employee', { type: 'textarea', optional: true, max: 200, placeholder: status === 'approved' ? 'Enjoy your day.' : 'We’re short that day. Can you pick another date?' }),
        save: status === 'approved' ? 'Approve' : 'Decline',
        action: 'a.leave_decide',
        extra: { id: id, status: status },
        done: function () { HX.toast(status === 'approved' ? 'Approved' : 'Declined', { type: 'go' }); A.refreshCounts(); A.routes.requests(null, $view); }
      });
    });
    $view.find('[data-night-ok]').on('click', function () {
      var n = r.nights.filter(function (x) { return x.id === +$(this).data('night-ok'); }.bind(this))[0];
      A.formSheet({
        title: 'Confirm night service',
        body: '<p class="t-2" style="margin-bottom:14px">' + HX.plate(n.plate) + ' ' + e(f.relDay(n.date)) + ', ' + e(n.window_label) + '. The team gets it on their list and the customer is told.</p><div class="form-grid">' +
          A.field('team_id', 'Team', { type: 'select', value: n.team_id, options: r.teams.map(function (t) { return [t.id, t.name]; }) }) +
          A.field('price', 'Price (Rs)', { type: 'number', mode: 'numeric', min: 0, value: n.reason === 'unsatisfied' ? 0 : '', hint: n.reason === 'unsatisfied' ? 'Redo for an unhappy customer: free.' : '0 means no charge. A price creates an invoice.' }) +
          A.field('admin_note', 'Note for the customer', { type: 'textarea', optional: true, span: true, max: 300 }) + '</div>',
        save: 'Confirm',
        action: 'a.night_decide',
        extra: { id: n.id, status: 'confirmed' },
        done: function () { HX.toast('Night service confirmed', { type: 'go' }); A.refreshCounts(); A.routes.requests(null, $view); }
      });
    });
    $view.find('[data-night-no]').on('click', function () {
      A.formSheet({
        title: 'Decline night service',
        body: A.field('admin_note', 'Message to the customer', { type: 'textarea', max: 300, value: 'Sorry, we can’t make that time. Message us on WhatsApp and we’ll find another slot.' }),
        save: 'Decline',
        action: 'a.night_decide',
        extra: { id: $(this).data('night-no'), status: 'declined' },
        done: function () { HX.toast('Declined, customer told', { type: 'go' }); A.refreshCounts(); A.routes.requests(null, $view); }
      });
    });
    $view.find('[data-complaint-resolve]').on('click', function () {
      var id = $(this).data('complaint-resolve');
      A.formSheet({
        title: 'Mark complaint resolved',
        body: A.field('note', 'Note for the customer', { type: 'textarea', optional: true, max: 300, rows: 3, placeholder: 'We re-cleaned the rims on Saturday.' }),
        save: 'Mark resolved',
        action: 'a.complaint_resolve',
        extra: { id: id },
        done: function () { HX.toast('Complaint resolved', { type: 'go', text: 'The customer and the cleaner were told.' }); A.refreshCounts(); A.routes.requests(null, $view); }
      });
    });
    $view.find('[data-pressure]').on('click', function () {
      var st = $(this).data('status');
      HX.busy(this, HX.post('a.pressure_update', { id: $(this).data('pressure'), status: st })).then(function () {
        HX.toast(st === 'off' ? 'Recommendation turned off' : 'Recommendation turned on', { type: 'go', text: st === 'off' ? 'The customer no longer sees it.' : 'The customer sees it again.' });
        A.routes.requests(null, $view);
      });
    });
  }
})(window, document, jQuery);
