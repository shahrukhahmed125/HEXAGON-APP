/* HEXAGON customer app: Today, Calendar, Perks, Billing, More. */
(function (w, d, $) {
  'use strict';

  var e = HX.esc;
  var ic = HX.icon;
  var f = HX.fmt;
  var DOW = ['', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
  var S = { home: null, carId: +HX.store.get('hx-car', '0') || null, calMonth: null, calDay: null, perksFilter: 'all' };

  HX.boot('customer').then(function (me) {
    $('#hello').text(HX.greeting());
    $('#who').text(me.user.name);
    HX.watchTopbar();
    HX.router.start({ today: viewToday, visit: viewVisit, calendar: viewCalendar, perks: viewPerks, pass: viewPass, billing: viewBilling, more: viewMore }, 'today');
    HX.notifs.poll(function () {
      var r = HX.router.current && HX.router.current.name;
      if (r === 'today') { loadToday(true); }
    });
  });

  /* Countdown chips refresh every 30 seconds while visible. */
  setInterval(function () {
    $('[data-countdown]').each(function () { $(this).text(countdown($(this).data('countdown'))); });
  }, 30000);

  function countdown(dt) {
    var t = HX.parse(dt);
    if (!t) { return ''; }
    var mins = Math.round((t.getTime() - Date.now()) / 60000);
    if (mins <= 0) { return 'Your team is on the way'; }
    if (mins < 60) { return 'In about ' + mins + ' min'; }
    return 'In about ' + Math.floor(mins / 60) + ' h ' + (mins % 60) + ' min';
  }

  function car() { return S.home && S.home.car; }

  function retry($view, fn) {
    return function (err) {
      $view.html(HX.errorCard(err));
      $view.find('[data-retry]').on('click', fn);
    };
  }

  /* ============================== TODAY ============================== */

  function viewToday(arg, $view) {
    if (!S.home) { $view.html(HX.skeleton('stage')); }
    loadToday(false);
  }

  function loadToday(quiet) {
    var $view = $('#view');
    return HX.get('c.home', S.carId ? { car_id: S.carId } : null, { quiet: quiet }).then(function (h) {
      S.home = h;
      if (h.car) { S.carId = h.car.id; HX.store.set('hx-car', String(h.car.id)); }
      HX.notifs.setBadge(h.unread);
      if (HX.router.current.name === 'today') { renderToday(h, $view, quiet); }
      return h;
    }, quiet ? function () {} : retry($view, function () { loadToday(false); }));
  }

  function stageModel(h) {
    var v = h.today;
    var c = h.car;
    var sub = h.subscription;
    var m = { ring: 'idle', pct: 0, cls: '', led: 'led--off', ledLive: false, pill: '', kicker: '', time: null, headline: '', sub: '', art: 'dusty', sparkle: false, cta: '', countdownTo: null };

    if (sub.status === 'none' || sub.status === 'expired') {
      m.pill = 'No active plan';
      m.led = 'led--stop';
      m.headline = sub.status === 'expired' ? 'Your plan ended ' + f.date(sub.sub_end) : 'Your plan hasn’t started';
      m.sub = 'Renew to bring back your daily clean, with the same team and time.';
      m.cta = '<a class="btn btn--light" href="#billing">See billing<span class="btn__end">' + ic('arrow-right', 'ic--s') + '</span></a>';
      m.art = 'plain';
      return m;
    }
    if (sub.status === 'suspended') {
      m.pill = 'Service suspended';
      m.led = 'led--stop';
      m.headline = 'Your daily service is paused';
      m.sub = 'Pay your overdue invoice and late fines in full to bring back your daily clean, with the same team and time.';
      m.cta = '<a class="btn btn--light" href="#billing">Pay now<span class="btn__end">' + ic('arrow-right', 'ic--s') + '</span></a>';
      m.art = 'plain';
      return m;
    }
    if (sub.status === 'upcoming') {
      m.pill = 'Starting soon';
      m.headline = 'Your plan starts ' + f.dateLong(sub.sub_start);
      m.sub = 'Your team will come daily at ' + c.slot_label + ', Monday to Saturday.';
      m.art = 'plain';
      return m;
    }
    if (!v) {
      m.pill = 'Day off';
      m.headline = h.service_today ? 'No clean scheduled today' : (f.day(HX.today()) === 'Sunday' ? 'Sunday is our day off' : 'No clean today');
      if (h.next) {
        m.sub = 'Next clean: <strong>' + e(f.relDay(h.next.date)) + ' at ' + e(h.next.slot_label) + '</strong>' + (h.next.interior ? ', inside and out.' : '.');
      }
      m.art = 'plain';
      return m;
    }
    var by = v.employee ? ' by <strong>' + e(v.employee.split(' ')[0]) + '</strong>' : '';
    switch (v.status) {
      case 'in_progress':
        m.ring = 'work';
        m.pct = 30;
        m.led = '';
        m.ledLive = true;
        m.pill = 'Cleaning now';
        m.kicker = 'Started';
        m.time = v.started_at;
        m.sub = 'Your car is being cleaned' + by + (v.interior_due ? ', inside and out.' : '.');
        m.art = 'plain';
        break;
      case 'done':
        m.ring = 'go';
        m.pct = 100;
        m.cls = 'is-done';
        m.led = '';
        m.pill = 'Cleaned';
        m.kicker = 'Finished';
        m.time = v.finished_at;
        m.sub = (v.interior_done ? 'Inside and out' : 'Outside') + by + '.';
        if (v.interior_due && v.interior_done === false) { m.sub = 'Outside only today' + by + '.'; }
        m.art = 'clean';
        m.sparkle = true;
        break;
      case 'absent':
        m.ring = 'stop';
        m.pct = 100;
        m.cls = 'is-stop';
        m.led = 'led--stop';
        m.pill = 'Car not found';
        m.kicker = 'Team visited';
        m.time = v.arrived_at;
        m.sub = 'Your car wasn’t at ' + e(c.parking || 'the usual spot') + '. Next visit: ' + e(h.next ? f.relDay(h.next.date).replace(/^Tomorrow$/, 'tomorrow') + ' at ' + h.next.slot_label : 'the next working day') + '.';
        m.art = 'plain';
        break;
      case 'cancelled':
        m.pill = 'No clean today';
        m.headline = 'Today’s clean was cancelled';
        m.sub = 'Message us on WhatsApp if this isn’t right.';
        m.art = 'plain';
        break;
      default:
        m.ring = 'idle';
        m.led = 'led--amber';
        m.pill = 'Scheduled';
        m.kicker = 'Your team comes at';
        m.time = HX.today() + ' ' + v.slot;
        m.sub = v.interior_due ? 'Inside and out today. Please keep your keys available.' : 'Outside clean and tyre polish.';
        m.countdownTo = HX.today() + ' ' + v.slot;
    }
    return m;
  }

  function stageHtml(h) {
    var m = stageModel(h);
    var c = h.car;
    var inner = '<span class="today-stage__glow"></span><div class="today-stage__car">' + HX.carArt(m.art) + '</div>' + (m.sparkle ? HX.sparkles() : '');
    var timeHtml = '';
    if (m.time) {
      var tp = f.timeParts(m.time);
      timeHtml = '<div class="today-stage__kicker">' + e(m.kicker) + '</div><div class="today-stage__time"><span class="t-num">' + e(tp.hm) + '</span><span class="ap">' + tp.ap + '</span></div>';
    } else {
      timeHtml = '<h2 class="today-stage__headline">' + e(m.headline) + '</h2>';
    }
    return '<div class="stage-shell" data-reveal><section class="stage today-stage ' + m.cls + '" aria-label="Today for ' + e(c.plate) + '">' +
      '<div class="today-stage__top">' + HX.plate(c.plate) + '<span class="pill"><span class="led ' + m.led + (m.ledLive ? ' led--live' : '') + '"></span>' + e(m.pill) + '</span></div>' +
      '<div class="today-stage__visual">' + HX.hexRing(m.pct, m.ring, inner) + '</div>' +
      '<div class="today-stage__status" aria-live="polite">' + timeHtml +
        (m.sub ? '<p class="today-stage__sub">' + m.sub + '</p>' : '') +
        (m.countdownTo ? '<span class="countdown" data-countdown="' + e(m.countdownTo) + '">' + e(countdown(m.countdownTo)) + '</span>' : '') +
        (m.cta ? '<div class="today-stage__cta">' + m.cta + '</div>' : '') +
      '</div></section></div>';
  }

  function stepsHtml(v) {
    var steps;
    if (v.status === 'absent') {
      steps = [
        { label: 'Scheduled', time: v.slot_label, cls: 'is-done' },
        { label: 'Team visited', time: f.time(v.arrived_at), cls: 'is-done' },
        { label: 'Car not found', time: '', cls: 'is-stop' }
      ];
    } else {
      steps = [
        { label: 'Scheduled', time: v.slot_label, cls: 'is-done' },
        { label: 'Started', time: v.started_at ? f.time(v.started_at) : 'Not yet', cls: v.status === 'in_progress' ? 'is-current' : (v.started_at ? 'is-done' : '') },
        { label: 'Finished', time: v.finished_at ? f.time(v.finished_at) : 'Not yet', cls: v.status === 'done' ? 'is-done' : '' }
      ];
    }
    return '<ol class="steps" aria-label="Today’s progress" style="list-style:none;margin:0;padding:0">' + steps.map(function (s) {
      return '<li class="step ' + s.cls + '"><span class="step__dot"></span><span class="step__label">' + e(s.label) + '</span><span class="step__time">' + e(s.time) + '</span></li>';
    }).join('') + '</ol>';
  }

  function photosHtml(v, c) {
    var label = c.name + ' ' + c.plate;
    if (v.before && v.after) {
      return '<div class="card" data-reveal><div class="card__head"><h2 class="card__title">Before and after</h2><span class="t-sm t-muted">Drag to compare</span></div>' + HX.beforeAfter(v.before, v.after, label) + '</div>';
    }
    if (v.status === 'in_progress' && v.before) {
      return '<div class="card" data-reveal><div class="card__head"><h2 class="card__title">Before photo</h2></div><div class="thumb"><img src="' + e(v.before) + '" alt="Before cleaning, ' + e(label) + '" loading="lazy"></div><p class="t-sm t-muted" style="margin-top:10px">The after photo appears here when your team finishes.</p></div>';
    }
    if (v.status === 'absent' && v.absent) {
      return '<div class="card" data-reveal><div class="card__head"><h2 class="card__title">Parking spot at ' + e(f.time(v.arrived_at)) + '</h2></div><div class="thumb"><img src="' + e(v.absent) + '" alt="Photo of the empty parking spot" loading="lazy"></div></div>';
    }
    return '';
  }

  function rateCardHtml(v, title) {
    return '<div class="card" data-reveal data-rate-card="' + v.id + '"><div class="card__head" style="margin-bottom:8px"><h2 class="card__title">' + e(title) + '</h2></div>' +
      '<p class="t-sm t-muted" style="margin-bottom:10px">Your rating goes straight to your team and decides their monthly bonus.</p>' +
      '<div data-rater></div><div data-rate-after hidden style="margin-top:12px"></div></div>';
  }

  function bindRater($card, visitId, onDone) {
    HX.rater($card.find('[data-rater]'), 0, function (val) {
      HX.post('c.rate', { visit_id: visitId, rating: val }).then(function () {
        var $after = $card.find('[data-rate-after]').prop('hidden', false);
        $after.html('<p class="t-go t-strong" style="display:flex;gap:8px;align-items:center">' + ic('check-circle', 'ic--s') + (val >= 4 ? 'Thank you! Your team will see this.' : 'Thanks for telling us. We’ll put it right.') + '</p>' +
          '<button type="button" class="link-btn t-sm" data-add-comment style="margin-top:6px">Add a comment</button>' +
          (val <= 3 ? ' <span class="t-muted t-sm">or</span> <button type="button" class="link-btn t-sm" data-complain="' + visitId + '" data-about="this clean">make a complaint</button>' : '') +
          (val <= 3 && S.home && S.home.night_enabled ? ' <span class="t-muted t-sm">or</span> <button type="button" class="link-btn t-sm" data-night-unsat>ask for a night re-clean</button>' : ''));
        $after.find('[data-add-comment]').on('click', function () { openCommentSheet(visitId, val); });
        $after.find('[data-night-unsat]').on('click', function () { openNightSheet('unsatisfied'); });
        if (onDone) { onDone(val); }
      });
    });
  }

  /** Payment overdue or service suspended: first thing on Today, with what happens next and a way to pay. */
  function lateHtml(h) {
    var o = h.subscription.overdue;
    if (!o) { return ''; }
    var fines = o.fines ? ', including ' + f.money(o.fines) + ' in late fines' : '';
    var text = o.suspended_at
      ? 'Invoice ' + o.number + ' has been overdue since ' + f.dateLong(o.due_date) + '. Pay ' + f.money(o.total) + fines + ', in full to turn your daily clean back on.'
      : 'Invoice ' + o.number + ' for ' + f.money(o.total) + fines + ' was due ' + f.dateLong(o.due_date) + '.' + (o.next_fine ? ' A ' + f.money(o.fee) + ' fine is added every ' + o.every + ' days, next on ' + f.date(o.next_fine) + '.' : '') + ' Daily service is suspended on ' + f.dateLong(o.suspend_on) + ' unless it’s paid.';
    return '<section class="late' + (o.suspended_at ? ' is-suspended' : '') + '" aria-labelledby="late-t"><span class="late__icon">' + ic(o.suspended_at ? 'prohibit' : 'warning') + '</span><div class="late__body">' +
      '<h2 class="late__title" id="late-t">' + (o.suspended_at ? 'Daily service suspended' : 'Payment overdue, ' + HX.plural(o.days, 'day')) + '</h2><p class="late__text">' + e(text) + '</p>' +
      '<a class="btn btn--sm late__btn" href="#billing/' + o.invoice_id + '">' + ic('receipt', 'ic--s') + 'Pay ' + e(f.money(o.total)) + '</a></div></section>';
  }

  /** Complaints the customer made: open ones can be marked resolved here. */
  function complaintsHtml(h) {
    return (h.complaints || []).map(function (k) {
      var open = k.status === 'open';
      return '<section class="complaint' + (open ? '' : ' is-resolved') + '" aria-label="Complaint about ' + e(k.plate + (k.clean_date ? ', clean on ' + f.date(k.clean_date) : ' ' + k.id)) + '"><span class="complaint__icon">' + ic(open ? 'chat-text' : 'check-circle') + '</span><div class="complaint__body">' +
        '<p class="complaint__title">' + (open ? 'Complaint open' : 'Complaint resolved') + '<span>' + e(k.plate) + (k.clean_date ? ', clean on ' + e(f.date(k.clean_date)) : '') + '</span></p><p class="complaint__text">“' + e(k.text) + '”</p>' +
        (open ? '<p class="complaint__meta">Your team and HEXAGON have been told. Mark it resolved once it’s sorted.</p><button type="button" class="btn btn--sm" data-complaint-done="' + k.id + '">' + ic('check', 'ic--s') + 'Mark resolved</button>' : '<p class="complaint__meta">' + (k.resolved_by === 'admin' ? 'Resolved by HEXAGON' : 'You marked it resolved') + (k.resolution_note ? ': ' + e(k.resolution_note) : '.') + '</p>') +
        '</div></section>';
    }).join('');
  }

  /** What went wrong with a clean. The cleaner and HEXAGON are told straight away. */
  function openComplaintSheet(visitId, about) {
    var sh = HX.sheet({
      title: 'Make a complaint',
      body: '<form novalidate><p class="t-2" style="margin-bottom:14px">About ' + e(about) + '. Tell us what wasn’t right; your team and HEXAGON see it straight away.</p>' +
        '<div class="field"><label class="label" for="complaint-text">What went wrong?</label><textarea class="textarea" id="complaint-text" name="text" rows="4" maxlength="500" placeholder="The rims were still dusty." required></textarea></div></form>',
      foot: '<button type="button" class="btn btn--ghost" data-close>Cancel</button><button type="button" class="btn" data-save>Send complaint</button>'
    });
    var send = function () {
      var $form = sh.$body.find('form');
      HX.busy(sh.$foot.find('[data-save]'), HX.submit($form, 'c.complaint_create', { visit_id: visitId })).then(function (r) {
        sh.close();
        HX.toast('Complaint sent', { type: 'go', text: r.message });
        if (HX.router.current && HX.router.current.name === 'visit') { HX.router.render(); } else { loadToday(true); }
      }, function () {});
    };
    sh.$el.on('click', '[data-save]', send).on('submit', 'form', function (ev) { ev.preventDefault(); send(); });
  }

  $(d).on('click', '[data-complain]', function () { openComplaintSheet(+$(this).data('complain'), $(this).data('about')); });
  $(d).on('click', '[data-complaint-done]', function () {
    var id = $(this).data('complaint-done');
    HX.confirm({ title: 'Mark this complaint resolved?', text: 'Do this once it has been sorted out. HEXAGON and your team are told.', ok: 'Mark resolved' }).then(function (yes) {
      if (yes) { HX.post('c.complaint_resolve', { id: id }).then(function () { HX.toast('Complaint resolved', { type: 'go', text: 'Thank you for letting us know.' }); loadToday(true); }); }
    });
  });

  /** Pressure wash recommended by the team: shown first on Today, with a switch to mark it done. */
  function pressureHtml(h) {
    return (h.pressure || []).map(function (p) {
      var lid = 'pw-' + p.id;
      return '<section class="pwash' + (p.done ? ' is-done' : '') + '" aria-labelledby="' + lid + '-t"><span class="pwash__icon">' + ic(p.done ? 'check-circle' : 'shower') + '</span><div class="pwash__body">' +
        '<h2 class="pwash__title" id="' + lid + '-t">' + (p.done ? 'Pressure wash done' : 'Pressure wash recommended') + '</h2>' +
        '<p class="pwash__text">' + e(p.note) + '</p><p class="pwash__meta">' + e((p.by ? p.by + ' from your team' : 'Your team') + ', ' + f.ago(p.created_at)) + '</p>' +
        (p.photo ? '<a class="pwash__photo" href="' + e(p.photo) + '" target="_blank" rel="noopener"><img src="' + e(p.photo) + '" alt="Photo of the car from your team" loading="lazy"></a>' : '') +
        '<div class="pwash__switch"><span id="' + lid + '-l">' + (p.done ? 'Done' : 'Mark as done when it’s pressure washed') + '</span><button type="button" class="switch" role="switch" aria-checked="' + (p.done ? 'true' : 'false') + '" aria-labelledby="' + lid + '-l" data-pwash="' + p.id + '"></button></div>' +
        (h.has_partners && !p.done ? '<a class="btn btn--sm btn--soft" style="margin-top:12px" href="#perks">' + ic('tag', 'ic--s') + 'Partner discounts</a>' : '') +
        '</div></section>';
    }).join('');
  }

  function calloutsHtml(h) {
    var out = '';
    var v = h.today;
    var sub = h.subscription;
    if (sub.overdue) {
      // Shown at the top of Today instead (lateHtml).
    } else if (sub.status === 'ending') {
      out += '<div class="callout callout--amber" data-reveal><span class="callout__icon">' + ic('calendar-check') + '</span><div><p class="callout__title">Your plan ends ' + e(f.dateLong(sub.sub_end)) + '</p><p class="callout__text">Pay in advance and your car stays on the schedule, same team, same time.</p><div class="callout__actions"><a class="btn btn--sm" href="#billing">Pay now</a></div></div></div>';
    }
    if (v && v.interior_due && v.interior_done === false) {
      out += '<div class="callout callout--amber" data-reveal><span class="callout__icon">' + ic('steering-wheel') + '</span><div><p class="callout__title">Interior not cleaned today</p><p class="callout__text">' + e(v.interior_note || 'Your team couldn’t get inside the car.') + '. It doesn’t count toward your interior cleans this month. Book another day and keep your keys available.</p><div class="callout__actions"><button type="button" class="btn btn--sm" data-interior>Book interior</button></div></div></div>';
    }
    (h.night_requests || []).forEach(function (n) {
      var ok = n.status === 'confirmed';
      out += '<div class="callout ' + (ok ? 'callout--go' : '') + '" data-reveal><span class="callout__icon">' + ic('moon') + '</span><div><p class="callout__title">' + (ok ? 'Night service confirmed' : 'Night service requested') + '</p><p class="callout__text">' + e(f.relDay(n.date)) + ', ' + e(n.window_label) + '.' +
        (ok ? (n.price ? ' Price: ' + e(f.money(n.price)) + '.' : ' No charge.') + (n.admin_note ? ' ' + e(n.admin_note) : '') : ' We’ll confirm shortly on WhatsApp and here.') + '</p>' +
        '<div class="callout__actions"><button type="button" class="btn btn--sm btn--ghost" data-night-cancel="' + n.id + '">Cancel request</button></div></div></div>';
    });
    return out;
  }

  function quickHtml(c) {
    var timeMeta = c.today_slot !== c.slot ? 'Today at ' + f.slot(c.today_slot) : 'Daily at ' + c.slot_label;
    return '<div class="quick" data-reveal>' +
      '<button type="button" class="quick__btn" data-act="time"><span class="quick__icon">' + ic('clock') + '</span><span class="quick__label">Change time</span><span class="quick__meta">' + e(timeMeta) + '</span></button>' +
      (S.home && S.home.night_enabled ?
        '<button type="button" class="quick__btn quick__btn--stage" data-act="night"><span class="quick__icon">' + ic('moon') + '</span><span class="quick__label">Night service</span><span class="quick__meta">A fresh clean tonight</span></button>' :
        '<div class="quick__btn quick__btn--stage quick__btn--soon"><span class="quick__soon">Coming soon</span><span class="quick__icon">' + ic('moon') + '</span><span class="quick__label">Night service</span><span class="quick__meta">A fresh clean at night, on request</span></div>') +
      '<button type="button" class="quick__btn" data-act="perfume"><span class="quick__icon">' + ic('perfume') + '</span><span class="quick__label">Perfume</span><span class="quick__meta">' + e(c.perfume ? c.perfume.name : 'Choose a scent') + '</span></button>' +
      '<button type="button" class="quick__btn" data-act="notes"><span class="quick__icon">' + ic('note-pencil') + '</span><span class="quick__label">Instructions</span><span class="quick__meta quick__meta--clamp">' + e(c.instructions || 'Add a note for your team') + '</span></button>' +
      '</div>';
  }

  /** Interior care: the customer books each interior clean, up to the monthly allowance for the car. */
  function interiorHtml(c) {
    var i = c.interior;
    var q = i.quota;
    var booked = i.booked || [];
    var dots = '';
    for (var n = 0; n < q.quota; n++) { dots += '<span class="quota-dot' + (n < q.used ? ' is-used' : '') + '"></span>'; }
    var list = booked.length ? '<ul class="ibook" aria-label="Booked interior cleans">' + booked.map(function (b) {
      var rel = f.relDay(b.date);
      var label = rel === 'Today' || rel === 'Tomorrow' ? rel + ', ' + f.dateShort(b.date) : f.dateLong(b.date);
      return '<li class="ibook__row"><span class="ibook__icon">' + ic('calendar-check', 'ic--s') + '</span><span class="ibook__day">' + e(label) + '</span>' +
        (b.cancellable ? '<button type="button" class="link-btn ibook__cancel" data-interior-cancel="' + b.date + '">Cancel<span class="sr-only"> the interior clean on ' + e(f.dateLong(b.date)) + '</span></button>' : '<span class="t-sm t-muted">Under way</span>') + '</li>';
    }).join('') + '</ul>' : '';
    var last = i.last ? 'Last interior clean ' + f.daysAgo(i.days_since) + '.' : 'No interior clean recorded yet.';
    return '<div class="card" data-reveal><div class="card__head" style="margin-bottom:6px"><h2 class="card__title">Interior care</h2>' +
      (i.due_today ? '<span class="pill pill--amber">Today</span>' : (i.next ? '<span class="pill">Next: ' + e(f.relDay(i.next)) + '</span>' : '')) + '</div>' +
      '<p class="t-2 t-sm">Polish, vacuum and perfume, ' + q.quota + ' times a month on days you choose. Please keep your keys available that day.</p>' +
      '<div class="quota"><div><p class="t-strong t-sm">' + q.left + ' of ' + q.quota + ' left this month</p><p class="t-sm t-muted"><span class="quota-dots" aria-hidden="true">' + dots + '</span>Starts again ' + e(f.dateShort(q.resets)) + '</p></div>' +
      '<button type="button" class="btn btn--sm" data-interior>' + ic('calendar-plus', 'ic--s') + 'Book interior</button></div>' +
      list + '<p class="t-sm ' + (i.overdue && !booked.length ? 't-amber t-strong' : 't-muted') + '" style="margin-top:12px">' + e(last) + '</p></div>';
  }

  function teamHtml(team) {
    if (!team || !team.length) { return ''; }
    var all = team.every(function (m) { return m.verified; });
    return '<div class="card" data-reveal><div class="card__head"><h2 class="card__title">Your team</h2>' + (all ? '<span class="pill pill--go">' + ic('shield-check', 'ic--s') + 'Police-verified</span>' : '') + '</div>' +
      '<div class="team">' + team.map(function (m) {
        return '<button type="button" class="team__member" data-member="' + m.id + '">' + HX.avatar(m.name, m.photo, '', m.verified) + '<span><span class="team__name">' + e(m.name) + '</span><span class="team__role">' + e(m.title) + '</span><span class="sr-only">, view profile and police verification</span></span>' + ic('caret-right', 'ic--s') + '</button>';
      }).join('') + '</div><p class="t-sm t-muted" style="margin-top:14px">The same two people look after every car in your building, Monday to Saturday. Tap a name to see their profile and police verification. HEXAGON staff never drive or move your car.</p></div>';
  }

  /** A team member's profile: who they are, their police verification and certificate. */
  function openMember(id) {
    var sh = HX.sheet({ title: 'Team member', body: HX.skeleton(3) });
    HX.get('c.team_member', { id: id }).then(function (p) {
      sh.setTitle(p.name);
      var pv = p.police;
      var ok = pv.status === 'verified';
      var rows = [['Area', p.area], ['Team', p.team], ['With HEXAGON since', p.joined ? f.dateYear(p.joined) : null], ['CNIC', p.cnic], ['Cars cleaned', p.washes ? p.washes.toLocaleString('en-US') : '0'], ['Customer rating, 90 days', p.rating ? p.rating.toFixed(1) + ' of 5 from ' + p.ratings + ' ratings' : 'Not rated yet']];
      sh.$body.html('<div style="display:flex;gap:16px;align-items:center;margin-bottom:18px">' + HX.avatar(p.name, p.photo, 'avatar--lg', ok) + '<div><p class="t-h3">' + e(p.name) + '</p><p class="t-sm t-muted">' + e(p.title) + (p.code ? ' &middot; ' + e(p.code) : '') + '</p></div></div>' +
        '<div class="police ' + (ok ? 'police--verified' : pv.status === 'expired' ? 'police--expired' : 'police--pending') + '" style="margin-bottom:16px"><span class="police__icon">' + ic(ok ? 'shield-check' : 'clock-countdown', 'ic--l') + '</span><div><p class="t-strong">' + (ok ? 'Police-verified' : pv.status === 'expired' ? 'Verification being renewed' : 'Verification in progress') + '</p>' +
        '<p class="t-sm t-2">' + (ok ? 'Certificate ' + e(pv.ref || '') + (pv.date ? ', verified ' + e(f.dateYear(pv.date)) : '') : 'HEXAGON is completing the police check.') + '</p>' +
        (pv.doc ? '<a class="btn btn--sm btn--soft" style="margin-top:10px" href="' + e(pv.doc) + '" target="_blank" rel="noopener">' + ic('notebook', 'ic--s') + 'View certificate</a>' : '') + '</div></div>' +
        '<dl class="kv">' + rows.filter(function (r) { return r[1]; }).map(function (r) { return '<dt>' + e(r[0]) + '</dt><dd>' + e(r[1]) + '</dd>'; }).join('') + '</dl>' +
        '<p class="t-sm t-muted" style="margin-top:16px">Every HEXAGON cleaner passes a background check and police verification, and trains with our managers for a month before joining a team.</p>');
    }, function (err) { sh.$body.html(HX.errorCard(err)); });
  }

  $(d).on('click', '[data-member]', function () { openMember(+$(this).data('member')); });

  function recentHtml(list) {
    if (!list || !list.length) { return ''; }
    return '<section class="section" data-reveal><div class="section__head"><h2 class="section__title">Recent washes</h2><a class="t-sm t-strong" href="#calendar">See calendar</a></div><div class="hscroll">' +
      list.map(function (v) {
        var led = v.status === 'done' ? '' : (v.status === 'absent' || v.status === 'missed' ? 'led--stop' : 'led--off');
        var img = v.after || v.absent;
        return '<button type="button" class="wash-card" data-visit="' + v.id + '"><span class="thumb">' + (img ? '<img src="' + e(img) + '" alt="" loading="lazy" decoding="async">' : ic('car-profile', 'ic--xl')) + '<span class="led ' + led + '"></span></span>' +
          '<span class="wash-card__date">' + e(f.relDay(v.date)) + '</span><span class="wash-card__meta"><span>' + e(statusWord(v)) + '</span>' + (v.rating ? HX.stars(v.rating) : '') + '</span></button>';
      }).join('') + '</div></section>';
  }

  function statusWord(v) {
    return { done: v.finished_at ? 'Cleaned ' + f.time(v.finished_at) : 'Cleaned', absent: 'Car not found', missed: 'Missed', scheduled: 'Scheduled ' + v.slot_label, in_progress: 'Cleaning now', cancelled: 'Cancelled' }[v.status] || v.status;
  }

  function renderToday(h, $view, quiet) {
    if (!h.cars.length) {
      $view.html('<div class="view-head"><h1 class="t-h1">Welcome to HEXAGON</h1></div>' + HX.empty({ icon: 'car', title: 'No car on your account yet', text: 'Message us on WhatsApp with your car details and we’ll add it for you.', action: '<a class="btn btn--wa" href="' + HX.wa('Hi HEXAGON! Please add my car to the app.') + '" target="_blank" rel="noopener">' + ic('whatsapp-logo') + 'Message us</a>' }) + HX.credit());
      return;
    }
    var c = h.car;
    var html = '<h1 class="sr-only">Today for ' + e(c.plate) + '</h1>';
    if (h.cars.length > 1) {
      html += '<div class="chips carswitch" role="group" aria-label="Choose a car">' + h.cars.map(function (x) {
        return '<button type="button" class="chip' + (x.id === c.id ? ' is-on' : '') + '" aria-pressed="' + (x.id === c.id) + '" data-car="' + x.id + '">' + HX.plate(x.plate) + '<span>' + e(x.model || x.name) + '</span></button>';
      }).join('') + '</div>';
    }
    html += '<div class="stack-lg">';
    html += lateHtml(h);
    html += pressureHtml(h);
    html += complaintsHtml(h);
    html += stageHtml(h);
    if (h.today && h.today.status !== 'scheduled') { html += '<div class="card" data-reveal>' + stepsHtml(h.today) + '</div>'; }
    if (h.today) { html += photosHtml(h.today, c); }
    if (h.today && ['done', 'absent', 'in_progress'].indexOf(h.today.status) > -1 && !(h.complaints || []).some(function (k) { return k.visit_id === h.today.id; })) {
      html += '<p class="t-sm" style="text-align:center"><button type="button" class="link-btn" data-complain="' + h.today.id + '" data-about="' + e('today’s clean of ' + c.plate) + '">Something not right with today’s clean? Make a complaint</button></p>';
    }
    if (h.today && h.today.rateable) { html += rateCardHtml(h.today, 'How was today’s wash?'); } else if (h.to_rate) { html += rateCardHtml(h.to_rate, 'How was ' + (f.relDay(h.to_rate.date) === 'Yesterday' ? 'yesterday' : f.day(h.to_rate.date)) + '’s wash?'); }
    html += calloutsHtml(h);
    html += quickHtml(c);
    html += interiorHtml(c);
    html += teamHtml(h.team);
    html += '</div>';
    html += recentHtml(h.recent);
    html += HX.credit();
    $view.html(html);

    var rateVisit = h.today && h.today.rateable ? h.today : h.to_rate;
    if (rateVisit) {
      var $rc = $view.find('[data-rate-card]');
      bindRater($rc, rateVisit.id);
    }
    HX.reveal($view);
    if (quiet) { $view.find('[data-reveal]').addClass('is-in'); }
    HX.animateRings($view);
    HX.introBA($view);
  }

  /* Today actions (delegated once) */
  $(d).on('click', '[data-car]', function () {
    S.carId = +$(this).data('car');
    HX.store.set('hx-car', String(S.carId));
    $('#view').find('.stack-lg').css('opacity', 0.5);
    loadToday(false);
  });

  $(d).on('click', '[data-act]', function () {
    var act = $(this).data('act');
    if (!car()) { return; }
    if (act === 'time') { openTimeSheet(); }
    if (act === 'night' && S.home.night_enabled) { openNightSheet(); }
    if (act === 'perfume') { openPerfumeSheet(); }
    if (act === 'notes') { openNotesSheet(); }
  });

  $(d).on('click', '[data-interior]', function () { openInteriorSheet($(this).attr('data-interior') || null); });
  $(d).on('click', '[data-interior-cancel]', function () {
    var dt = $(this).attr('data-interior-cancel');
    var c = car();
    if (!c) { return; }
    HX.confirm({ title: 'Cancel the interior clean on ' + f.dateLong(dt) + '?', text: 'It goes back into your interior cleans for that month. The outside clean still happens.', ok: 'Cancel interior', cancel: 'Keep it', danger: true }).then(function (yes) {
      if (!yes) { return; }
      HX.post('c.interior_cancel', { car_id: c.id, date: dt }).then(function (r) { HX.toast('Interior clean cancelled', { type: 'go', text: r.message }); afterInterior(); });
    });
  });
  $(d).on('click', '[data-visit]', function () { HX.router.go('visit/' + $(this).data('visit')); });

  /* Pressure wash: the customer switches it to done once the car has been pressure washed (and can undo it). */
  $(d).on('switch:change', '[data-pwash]', function (ev, on) {
    var $sw = $(this);
    HX.post('c.pressure_done', { id: $sw.data('pwash'), done: on ? 1 : 0 }).then(function () {
      HX.toast(on ? 'Marked as done' : 'Marked as not done yet', { type: 'go', text: on ? 'Thanks! Your team can see it.' : '' });
      loadToday(true);
    }, function () { $sw.attr('aria-checked', on ? 'false' : 'true'); });
  });

  $(d).on('click', '[data-night-cancel]', function () {
    var id = $(this).data('night-cancel');
    HX.confirm({ title: 'Cancel night service?', text: 'Your request will be withdrawn. You can ask again any time.', ok: 'Cancel request', cancel: 'Keep it', danger: true }).then(function (yes) {
      if (!yes) { return; }
      HX.post('c.night_cancel', { id: id }).then(function () { HX.toast('Night request cancelled', { type: 'go' }); loadToday(true); });
    });
  });

  /* ============================== SHEETS ============================== */

  function dateChips(dates, selected) {
    return '<div class="chips datechips" role="group" aria-label="Choose a day">' + dates.map(function (dt) {
      var rel = f.relDay(dt);
      var top = rel === 'Today' || rel === 'Tomorrow' ? rel : f.dayShort(dt);
      return '<button type="button" class="chip' + (dt === selected ? ' is-on' : '') + '" aria-pressed="' + (dt === selected) + '" data-date="' + dt + '"><span>' + e(top) + '</span><small>' + e(f.dateShort(dt)) + '</small></button>';
    }).join('') + '</div>';
  }

  function openTimeSheet(presetDate) {
    var c = car();
    var state = { date: presetDate || null, slot: null, scope: 'day' };
    var sh = HX.sheet({
      title: 'Change cleaning time',
      body: HX.skeleton(3),
      foot: '<button type="button" class="btn btn--ghost" data-close>Cancel</button><button type="button" class="btn" data-save disabled>Save time</button>'
    });
    function load(dt) {
      HX.get('c.slots', { car_id: c.id, date: dt || '' }).then(function (r) {
        state.date = r.date;
        state.slot = null;
        var cur = r.slots.filter(function (s) { return s.current; })[0];
        var body = '<p class="t-2 t-sm" style="margin-bottom:14px">' + HX.plate(c.plate) + ' &nbsp;Your usual time is <strong>' + e(r.regular_label) + '</strong>. Your team cleans one car every 10 minutes, between 5 am and 2 pm, so pick a free time.</p>' +
          dateChips(r.dates, r.date) +
          '<div style="margin-top:18px">' + (r.locked ? '<div class="callout"><span class="callout__icon">' + ic('check-circle') + '</span><div><p class="callout__title">Already visited</p><p class="callout__text">Your team has been to your car on this day. Choose another day.</p></div></div>' :
          slotHours(r)) + '</div>' +
          '<div class="field" style="margin-top:20px"><span class="label">Apply to</span><div class="seg" data-scope><button type="button" class="seg__btn" data-value="day" aria-pressed="' + (state.scope === 'day') + '">Just ' + e(f.relDay(r.date) === 'Today' || f.relDay(r.date) === 'Tomorrow' ? f.relDay(r.date).toLowerCase() : f.date(r.date)) + '</button><button type="button" class="seg__btn" data-value="always" aria-pressed="' + (state.scope === 'always') + '">Every day from then</button></div></div>';
        sh.$body.html(body);
        HX.seg(sh.$body.find('[data-scope]'));
        sh.$body.find('[data-scope]').on('seg:change', function (ev, v) { state.scope = v; });
        sh.$foot.find('[data-save]').prop('disabled', true);
        var curEl = sh.$body.find('.slot.is-current')[0];
        if (cur && curEl) { curEl.scrollIntoView({ block: 'nearest' }); }
      }, function (err) { sh.$body.html(HX.errorCard(err)); });
    }
    sh.$el.on('click', '[data-date]', function () { load($(this).data('date')); });
    sh.$el.on('click', '.slot:not([disabled])', function () {
      sh.$el.find('.slot').attr('aria-pressed', 'false');
      $(this).attr('aria-pressed', 'true');
      state.slot = $(this).data('slot');
      sh.$foot.find('[data-save]').prop('disabled', $(this).hasClass('is-current') && state.scope === 'day');
    });
    sh.$el.on('click', '[data-save]', function () {
      if (!state.slot) { return; }
      HX.busy(this, HX.post('c.slot_change', { car_id: c.id, date: state.date, slot: state.slot, scope: state.scope })).then(function (r) {
        sh.close();
        HX.toast('Time changed', { type: 'go', text: r.message });
        loadToday(true);
        if (HX.router.current.name === 'calendar') { viewCalendar(null, $('#view')); }
      }, function (err) { if (err.status === 409) { load(state.date); } });
    });
    load(presetDate);
  }

  /** The day's 10-minute times, one row of six for each hour, each marked free, taken or passed. */
  function slotHours(r) {
    var groups = [];
    r.slots.forEach(function (s) {
      var h = s.slot.slice(0, 2);
      if (!groups.length || groups[groups.length - 1].h !== h) { groups.push({ h: h, items: [] }); }
      groups[groups.length - 1].items.push(s);
    });
    return '<div class="slothours" role="group" aria-label="Times on ' + e(f.dateLong(r.date)) + '">' + groups.map(function (g) {
      var hr = +g.h;
      var free = g.items.filter(function (s) { return !s.full && !s.past && !s.current; }).length;
      return '<div class="slothour"><p class="slothour__label" id="sh-' + g.h + '">' + (hr % 12 || 12) + (hr < 12 ? ' am' : ' pm') + '<span>' + (free ? free + ' free' : 'None free') + '</span></p>' +
        '<div class="slots" role="group" aria-labelledby="sh-' + g.h + '">' + g.items.map(function (s) {
          var dis = (s.full || s.past) && !s.current;
          var note = s.current ? 'Current' : s.past ? 'Passed' : s.full ? 'Taken' : 'Free';
          return '<button type="button" class="slot' + (s.current ? ' is-current' : '') + '" data-slot="' + s.slot + '" aria-pressed="false"' + (dis ? ' disabled' : '') + '>' + e(s.label) + '<small>' + note + '</small></button>';
        }).join('') + '</div></div>';
    }).join('') + '</div>';
  }

  function openNightSheet(presetReason) {
    var c = car();
    var state = { reason: presetReason || null, date: HX.today(), window: null };
    var sh = HX.sheet({
      title: 'Night service',
      body: HX.skeleton(3),
      foot: '<button type="button" class="btn btn--ghost" data-close>Cancel</button><button type="button" class="btn" data-send>Send request</button>'
    });
    HX.get('c.night_options').then(function (o) {
      var body = '<p class="t-2" style="margin-bottom:16px">Need a fresh clean tonight? Choose a reason and a time window. ' + e(o.note) + '</p>' +
        '<form novalidate><div class="field" data-field="reason"><span class="label">Why do you need it?</span><div class="options" role="radiogroup">' +
        '<button type="button" class="option" role="radio" aria-checked="' + (state.reason === 'unsatisfied') + '" data-reason="unsatisfied"><span class="list-row__icon">' + ic('thumbs-up') + '</span><span><span class="t-strong" style="display:block">Today’s clean wasn’t right</span><span class="t-sm t-muted">We’ll fix it at no charge</span></span><span class="option__tick">' + ic('check-bold') + '</span></button>' +
        '<button type="button" class="option" role="radio" aria-checked="' + (state.reason === 'event') + '" data-reason="event"><span class="list-row__icon">' + ic('sparkle') + '</span><span><span class="t-strong" style="display:block">I’m going to an event</span><span class="t-sm t-muted">A fresh clean before you leave</span></span><span class="option__tick">' + ic('check-bold') + '</span></button>' +
        '</div></div>' +
        '<div class="field" style="margin-top:20px"><span class="label">Day</span>' + dateChips(o.dates, state.date) + '</div>' +
        '<div class="field" data-field="window" style="margin-top:20px"><span class="label">Time window</span><div class="options" role="radiogroup" data-windows></div></div>' +
        '<div class="field" style="margin-top:20px"><label class="label" for="night-note">Anything we should know? <span class="t-muted">(optional)</span></label><textarea class="textarea" id="night-note" name="note" maxlength="400" placeholder="For example: parked at the visitor bay tonight"></textarea></div></form>';
      sh.$body.html(body);
      var windows = function () {
        var html = o.windows.map(function (wd) {
          var past = state.date === HX.today() && wd.past_today;
          return '<button type="button" class="option" role="radio" aria-checked="' + (state.window === wd.value) + '" data-window="' + wd.value + '"' + (past ? ' disabled style="opacity:.45"' : '') + '><span class="list-row__icon">' + ic('moon') + '</span><span class="t-strong">' + e(wd.label) + '</span>' + (past ? '<span class="t-sm t-muted" style="margin-left:auto">Too soon</span>' : '<span class="option__tick">' + ic('check-bold') + '</span>') + '</button>';
        }).join('');
        sh.$body.find('[data-windows]').html(html);
      };
      windows();
      sh.$el.on('click', '[data-reason]', function () { state.reason = $(this).data('reason'); sh.$el.find('[data-reason]').attr('aria-checked', 'false'); $(this).attr('aria-checked', 'true'); });
      sh.$el.on('click', '[data-date]', function () {
        state.date = $(this).data('date');
        sh.$el.find('[data-date]').removeClass('is-on').attr('aria-pressed', 'false');
        $(this).addClass('is-on').attr('aria-pressed', 'true');
        if (state.window && state.date === HX.today()) { state.window = null; }
        windows();
      });
      sh.$el.on('click', '[data-window]:not([disabled])', function () { state.window = $(this).data('window'); sh.$el.find('[data-window]').attr('aria-checked', 'false'); $(this).attr('aria-checked', 'true'); });
    }, function (err) { sh.$body.html(HX.errorCard(err)); });

    sh.$el.on('click', '[data-send]', function () {
      var $form = sh.$body.find('form');
      HX.clearErrors($form);
      if (!state.reason) { HX.showError($form, { field: 'reason', message: 'Choose why you need night service.' }); return; }
      if (!state.window) { HX.showError($form, { field: 'window', message: 'Choose a time window.' }); return; }
      var p = HX.post('c.night_create', { car_id: c.id, date: state.date, window: state.window, reason: state.reason, note: $form.find('[name="note"]').val() }, { quiet: true });
      HX.busy(this, p).then(function (r) {
        sh.close();
        HX.toast('Night service requested', { type: 'go', text: r.message });
        loadToday(true);
      }, function (err) { HX.showError($form, err); });
    });
  }

  function openPerfumeSheet() {
    var c = car();
    var chosen = c.perfume ? c.perfume.id : 0;
    var sh = HX.sheet({ title: 'Interior perfume', body: HX.skeleton(4), foot: '<button type="button" class="btn btn--ghost" data-close>Cancel</button><button type="button" class="btn" data-save>Save perfume</button>' });
    HX.get('c.perfumes').then(function (r) {
      var opts = r.items.map(function (p) {
        return '<button type="button" class="option" role="radio" aria-checked="' + (+p.id === +chosen) + '" data-perfume="' + p.id + '"><span class="scent-dot" style="--h:' + (+p.hue) + '"></span><span><span class="t-strong" style="display:block">' + e(p.name) + '</span><span class="t-sm t-muted">' + e(p.note || '') + '</span></span><span class="option__tick">' + ic('check-bold') + '</span></button>';
      }).join('');
      opts += '<button type="button" class="option" role="radio" aria-checked="' + (!chosen) + '" data-perfume="0"><span class="scent-dot scent-dot--none">' + ic('prohibit', 'ic--s') + '</span><span><span class="t-strong" style="display:block">No perfume</span><span class="t-sm t-muted">Just a fresh, clean cabin</span></span><span class="option__tick">' + ic('check-bold') + '</span></button>';
      sh.$body.html('<p class="t-2" style="margin-bottom:16px">Your team uses this scent for the interior cleans you book for ' + HX.plate(c.plate) + '.</p><div class="options" role="radiogroup" aria-label="Perfumes">' + opts + '</div>');
    }, function (err) { sh.$body.html(HX.errorCard(err)); });
    sh.$el.on('click', '[data-perfume]', function () { chosen = +$(this).data('perfume'); sh.$el.find('[data-perfume]').attr('aria-checked', 'false'); $(this).attr('aria-checked', 'true'); });
    sh.$el.on('click', '[data-save]', function () {
      HX.busy(this, HX.post('c.car_update', { car_id: c.id, perfume_id: chosen || null })).then(function (r) {
        sh.close();
        HX.toast(r.car.perfume ? r.car.perfume.name + ' it is' : 'No perfume from now on', { type: 'go' });
        loadToday(true);
      });
    });
  }

  function openNotesSheet() {
    var c = car();
    var ideas = ['Extra clean mufflers, please', 'Clean the rims properly', 'Wipe the door sills', 'No polish on the steering wheel', 'Clean the inside of the windscreen'];
    var sh = HX.sheet({
      title: 'Special instructions',
      body: '<form novalidate><p class="t-2" style="margin-bottom:14px">Your team sees this on every visit to ' + HX.plate(c.plate) + '.</p>' +
        '<div class="field"><label class="label" for="notes">Instructions</label><textarea class="textarea" id="notes" name="instructions" maxlength="400" rows="4" placeholder="For example: I need the mufflers extra clean">' + e(c.instructions || '') + '</textarea><p class="field__hint">Up to 400 characters.</p></div>' +
        '<div class="field" style="margin-top:14px"><span class="label">Quick add</span><div class="chips" style="flex-wrap:wrap">' + ideas.map(function (t) { return '<button type="button" class="chip" data-idea="' + e(t) + '">' + ic('plus', 'ic--s') + e(t) + '</button>'; }).join('') + '</div></div></form>',
      foot: '<button type="button" class="btn btn--ghost" data-close>Cancel</button><button type="button" class="btn" data-save>Save instructions</button>'
    });
    sh.$el.on('click', '[data-idea]', function () {
      var $t = sh.$el.find('textarea');
      var v = $t.val().trim();
      $t.val((v ? v.replace(/[.\s]*$/, '. ') : '') + $(this).data('idea')).trigger('focus');
      $(this).remove();
    });
    sh.$el.on('click', '[data-save]', function () {
      var $form = sh.$body.find('form');
      var p = HX.post('c.car_update', { car_id: c.id, instructions: $form.find('textarea').val() }, { quiet: true });
      HX.busy(this, p).then(function () {
        sh.close();
        HX.toast('Instructions saved', { type: 'go', text: 'Your team will see them on the next visit.' });
        loadToday(true);
      }, function (err) { HX.showError($form, err); });
    });
  }

  /** Book an interior clean: the next four weeks of working days, each with how many are left in its billing month. */
  function openInteriorSheet(presetDate) {
    var c = car();
    if (!c) { return; }
    var state = { date: null, opts: null };
    var sh = HX.sheet({
      title: 'Book an interior clean',
      body: HX.skeleton(3),
      foot: '<button type="button" class="btn btn--ghost" data-close>Cancel</button><button type="button" class="btn" data-save disabled>Book interior</button>'
    });
    var chosen = function () { return (state.opts.dates || []).filter(function (x) { return x.date === state.date; })[0]; };
    var note = function () {
      var x = chosen();
      if (!x) { return 'Choose a day.'; }
      return 'Uses 1 of your ' + state.opts.quota + ' interior cleans for ' + f.dateShort(x.start) + ' to ' + f.dateShort(x.end) + '. ' + (x.left > 1 ? (x.left - 1) + ' left after this.' : 'This is the last one for that month.');
    };
    var load = function () {
      HX.get('c.interior_options', { car_id: c.id }).then(function (o) {
        state.opts = o;
        var open = o.dates.filter(function (x) { return !x.booked && x.left > 0; });
        var pre = presetDate && open.filter(function (x) { return x.date === presetDate; })[0];
        state.date = (pre || open[0] || {}).date || null;
        var n = o.now;
        var html = '<p class="t-2" style="margin-bottom:10px">Polish, vacuum and perfume for ' + HX.plate(c.plate) + ', done at its usual time on the day you choose. Please keep your keys available for the team.</p>' +
          '<p class="pill ' + (n.left ? 'pill--go' : 'pill--stop') + '" style="margin-bottom:16px">' + n.left + ' of ' + n.quota + ' left until ' + e(f.dateShort(n.end)) + '</p>';
        if (o.suspended) {
          html += '<div class="callout callout--stop"><span class="callout__icon">' + ic('prohibit') + '</span><div><p class="callout__title">Service paused</p><p class="callout__text">Interior cleans can be booked again once the overdue invoice is paid.</p></div></div>';
        } else if (!o.dates.length) {
          html += '<p class="t-muted">There are no days to book right now. Days in your next month open once its invoice is ready.</p>';
        } else {
          html += '<div class="chips datechips" role="group" aria-label="Choose a day">' + o.dates.map(function (x) {
            var rel = f.relDay(x.date);
            var top = rel === 'Today' || rel === 'Tomorrow' ? rel : f.dayShort(x.date);
            var dis = x.booked || !x.left;
            var on = x.date === state.date;
            return '<button type="button" class="chip' + (on ? ' is-on' : '') + '" aria-pressed="' + on + '" data-idate="' + x.date + '"' + (dis ? ' disabled' : '') + '><span>' + e(top) + '</span><small>' + e(x.booked ? 'Booked' : !x.left ? 'None left' : f.dateShort(x.date)) + '</small></button>';
          }).join('') + '</div><p class="t-sm t-muted" style="margin-top:12px" data-inote aria-live="polite">' + e(note()) + '</p>';
        }
        sh.$body.html(html);
        sh.$foot.find('[data-save]').prop('disabled', !state.date || o.suspended);
        var on = sh.$body.find('.chip.is-on')[0];
        if (on && on.scrollIntoView) { on.scrollIntoView({ block: 'nearest', inline: 'nearest' }); }
      }, function (err) { sh.$body.html(HX.errorCard(err)); });
    };
    sh.$el.on('click', '[data-idate]:not([disabled])', function () {
      state.date = $(this).attr('data-idate');
      sh.$el.find('[data-idate]').removeClass('is-on').attr('aria-pressed', 'false');
      $(this).addClass('is-on').attr('aria-pressed', 'true');
      sh.$el.find('[data-inote]').text(note());
      sh.$foot.find('[data-save]').prop('disabled', false);
    });
    sh.$el.on('click', '[data-save]', function () {
      if (!state.date) { return; }
      HX.busy(this, HX.post('c.interior_request', { car_id: c.id, date: state.date })).then(function (r) {
        sh.close();
        HX.toast('Interior clean booked', { type: 'go', text: r.message });
        afterInterior();
      }, function (err) { if (err.status === 409 || err.status === 422) { load(); } });
    });
    load();
  }

  /** After booking or cancelling: refresh Today, and the calendar if it is open. */
  function afterInterior() {
    loadToday(true);
    if (HX.router.current.name === 'calendar') { viewCalendar(null, $('#view')); }
  }

  function openCommentSheet(visitId, rating) {
    var sh = HX.sheet({
      title: 'Tell us more',
      body: '<form novalidate><div class="field"><label class="label" for="cmt">Your comment</label><textarea class="textarea" id="cmt" name="note" maxlength="400" rows="4" placeholder="What went well, or what should we fix?"></textarea></div></form>',
      foot: '<button type="button" class="btn btn--ghost" data-close>Cancel</button><button type="button" class="btn" data-save>Send comment</button>'
    });
    sh.$el.on('click', '[data-save]', function () {
      var $form = sh.$body.find('form');
      HX.busy(this, HX.post('c.rate', { visit_id: visitId, rating: rating, note: $form.find('textarea').val() }, { quiet: true })).then(function () {
        sh.close();
        HX.toast('Thanks, comment sent', { type: 'go' });
      }, function (err) { HX.showError($form, err); });
    });
  }

  /* ============================== VISIT DETAIL ============================== */

  function viewVisit(id, $view) {
    $view.html(HX.skeleton('stage'));
    HX.get('c.visit', { id: id }).then(function (r) {
      var v = r.visit;
      var c = r.car;
      var html = '<div class="view-head" style="display:flex;align-items:center;gap:12px"><button type="button" class="icon-btn" data-back aria-label="Back">' + ic('arrow-left') + '</button><div><h1 class="t-h2">' + e(f.relDay(v.date) === 'Today' ? 'Today' : f.dateLong(v.date)) + '</h1><p class="t-sm t-muted" style="margin:2px 0 0">' + HX.plate(c.plate) + ' &nbsp;' + e(c.name) + (v.kind === 'night' ? ', night service' : '') + '</p></div></div>';
      html += '<div class="stack-lg">';
      html += '<div class="card" data-reveal><div class="card__head"><h2 class="card__title">' + e(statusWord(v)) + '</h2>' + (v.employee ? '<span class="pill">' + ic('user', 'ic--s') + e(v.employee) + '</span>' : '') + '</div>' + stepsHtml(v) + '</div>';
      html += photosHtml(v, c);
      if (v.interior_due) {
        html += '<div class="callout ' + (v.interior_done === false ? 'callout--amber' : v.interior_done ? 'callout--go' : '') + '" data-reveal><span class="callout__icon">' + ic('steering-wheel') + '</span><div><p class="callout__title">' + (v.interior_done ? 'Interior cleaned' : v.interior_done === false ? 'Interior not cleaned' : 'Interior booked') + '</p><p class="callout__text">' + e(v.interior_done === false ? (v.interior_note || '') : 'Polish, vacuum and perfume' + (c.perfume ? ' (' + c.perfume.name + ')' : '') + '.') + '</p></div></div>';
      }
      if (v.note) { html += '<div class="callout" data-reveal><span class="callout__icon">' + ic('chat-text') + '</span><div><p class="callout__title">Note from your team</p><p class="callout__text">' + e(v.note) + '</p></div></div>'; }
      if (v.rateable) {
        html += rateCardHtml(v, 'Rate this wash');
      } else if (v.rating) {
        html += '<div class="card" data-reveal><div class="card__head" style="margin:0"><h2 class="card__title">Your rating</h2>' + HX.stars(v.rating) + '</div>' + (v.rating_note ? '<p class="t-2" style="margin-top:10px">“' + e(v.rating_note) + '”</p>' : '') + '</div>';
      }
      if (r.complaint) {
        html += complaintsHtml({ complaints: [r.complaint] });
      } else if (r.can_complain) {
        html += '<button type="button" class="btn btn--ghost btn--block" data-complain="' + v.id + '" data-about="' + e('the clean on ' + f.date(v.date) + ', ' + c.plate) + '">' + ic('chat-text') + 'Make a complaint</button>';
      }
      if (v.status === 'done' && HX.today() <= HX.addDays(v.date, 1) && S.home && S.home.night_enabled) {
        html += '<button type="button" class="btn btn--ghost btn--block" data-night-unsat>' + ic('moon') + 'Not happy? Ask for a night re-clean</button>';
      }
      html += '</div>';
      $view.html(html);
      if (v.rateable) { bindRater($view.find('[data-rate-card]'), v.id); }
      $view.find('[data-back]').on('click', function () { if (w.history.length > 1) { w.history.back(); } else { HX.router.go('today'); } });
      $view.find('[data-night-unsat]').on('click', function () {
        if (!S.home) { loadToday(true).then(function () { openNightSheet('unsatisfied'); }); } else { openNightSheet('unsatisfied'); }
      });
      HX.reveal($view);
      HX.introBA($view);
    }, retry($view, function () { viewVisit(id, $view); }));
  }

  /* ============================== CALENDAR ============================== */

  function viewCalendar(arg, $view) {
    if (!S.home) {
      $view.html(HX.skeleton(5));
      loadToday(true).then(function () { if (HX.router.current.name === 'calendar') { viewCalendar(arg, $view); } });
      return;
    }
    if (!car()) { $view.html(HX.empty({ icon: 'calendar-blank', title: 'No car yet', text: 'Your calendar appears once a car is on your account.' })); return; }
    S.calMonth = S.calMonth || HX.today().slice(0, 7);
    S.calDay = S.calDay || HX.today();
    $view.html('<div class="view-head"><h1 class="t-h1">Calendar</h1><p>Every wash for ' + HX.plate(car().plate) + ', with photos and ratings.</p></div>' + HX.skeleton(4));
    HX.get('c.calendar', { car_id: car().id, month: S.calMonth }).then(function (r) { renderCalendar(r, $view); }, retry($view, function () { viewCalendar(arg, $view); }));
  }

  function dayLed(day) {
    var v = day.visits.filter(function (x) { return x.kind === 'daily'; })[0] || day.visits[0];
    if (v) {
      if (v.status === 'done') { return 'led'; }
      if (v.status === 'in_progress') { return 'led led--live'; }
      if (v.status === 'absent' || v.status === 'missed') { return 'led led--stop'; }
      return 'led led--off';
    }
    if (day.planned) { return 'led led--off'; }
    return '';
  }

  function renderCalendar(r, $view) {
    var first = HX.parse(r.month + '-01');
    var offset = (first.getDay() + 6) % 7;
    var nowMonth = HX.today().slice(0, 7);
    var nextMonth = HX.iso(new Date(first.getFullYear(), first.getMonth() + 1, 1)).slice(0, 7);
    var prevMonth = HX.iso(new Date(first.getFullYear(), first.getMonth() - 1, 1)).slice(0, 7);
    var canNext = nextMonth <= HX.iso(new Date(new Date().getFullYear(), new Date().getMonth() + 1, 1)).slice(0, 7);
    var html = '<div class="view-head"><h1 class="t-h1">Calendar</h1><p>Every wash for ' + HX.plate(car().plate) + ', with photos and ratings.</p></div>';
    html += '<div class="metrics" data-reveal style="margin-bottom:var(--s5)">' +
      '<div class="metric"><span class="metric__value" data-count="' + r.stats.done + '">0</span><span class="metric__label">Washes this month</span></div>' +
      '<div class="metric"><span class="metric__value">' + (r.stats.avg ? r.stats.avg.toFixed(1) : '–') + '</span><span class="metric__label">Your average rating</span></div>' +
      '<div class="metric"><span class="metric__value" style="font-size:1.15rem;line-height:1.5">' + e(r.sub_end ? f.dateShort(r.sub_end) : '–') + '</span><span class="metric__label">Paid until</span></div></div>';
    html += '<div class="card" data-reveal><div class="monthbar"><button type="button" class="icon-btn" data-month="' + prevMonth + '" aria-label="Previous month">' + ic('caret-left') + '</button><h2 class="monthbar__title" aria-live="polite">' + e(f.month(r.month)) + '</h2><button type="button" class="icon-btn" data-month="' + nextMonth + '" aria-label="Next month"' + (canNext ? '' : ' disabled style="opacity:.35"') + '>' + ic('caret-right') + '</button></div>';
    html += '<div class="cal" role="group" aria-label="Days in ' + e(f.month(r.month)) + '">';
    ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'].forEach(function (x) { html += '<span class="cal__dow" aria-hidden="true">' + x + '</span>'; });
    for (var i = 0; i < offset; i++) { html += '<span class="cal__day is-blank" aria-hidden="true"></span>'; }
    r.days.forEach(function (day) {
      var n = +day.date.slice(8);
      var led = dayLed(day);
      var rated = day.visits.filter(function (v) { return v.rating; })[0];
      var cls = 'cal__day' + (!day.service ? ' is-off' : '') + (day.date === HX.today() ? ' is-today' : '') + (day.date === S.calDay ? ' is-selected' : '');
      html += '<button type="button" class="' + cls + '" data-day="' + day.date + '" aria-label="' + e(f.dateLong(day.date)) + (day.visits[0] ? ', ' + e(statusWord(day.visits[0])) : '') + '" aria-pressed="' + (day.date === S.calDay) + '">' +
        n + (rated ? '<span class="cal__stars" aria-hidden="true">' + rated.rating + '★</span>' : (led ? '<span class="' + led + '"></span>' : '')) + '</button>';
    });
    html += '</div><div class="legend" style="margin-top:14px"><span><span class="led"></span>Cleaned</span><span><span class="led led--stop"></span>Car not found or missed</span><span><span class="led led--off"></span>Scheduled</span><span><span class="cal__stars" style="line-height:1">5★</span>Your rating</span></div></div>';
    html += '<div class="cal-detail" id="cal-detail"></div>';
    html += HX.credit();
    $view.html(html);
    S.calData = r;
    renderDay($view);
    HX.reveal($view);
    HX.countUp($view);
    $view.find('[data-month]').on('click', function () {
      if (this.disabled) { return; }
      S.calMonth = $(this).data('month');
      S.calDay = S.calMonth === nowMonth ? HX.today() : S.calMonth + '-01';
      viewCalendar(null, $view);
    });
    $view.find('[data-day]').on('click', function () {
      S.calDay = $(this).data('day');
      $view.find('.cal__day').removeClass('is-selected').attr('aria-pressed', 'false');
      $(this).addClass('is-selected').attr('aria-pressed', 'true');
      renderDay($view);
    });
  }

  function renderDay($view) {
    var day = (S.calData.days || []).filter(function (x) { return x.date === S.calDay; })[0];
    var $d = $view.find('#cal-detail');
    if (!day) { $d.empty(); return; }
    var html = '<h2 class="section__title" style="margin-bottom:12px">' + e(f.dateLong(day.date)) + '</h2>';
    if (day.visits.length) {
      day.visits.forEach(function (v) {
        html += '<div class="card rise" style="margin-bottom:12px"><div class="card__head"><h3 class="card__title">' + (v.kind === 'night' ? 'Night service: ' : '') + e(statusWord(v)) + '</h3>' + (v.rating ? HX.stars(v.rating) : '') + '</div>';
        html += stepsHtml(v);
        if (v.before && v.after) { html += '<div style="margin-top:16px">' + HX.beforeAfter(v.before, v.after, car().name) + '</div>'; } else if (v.absent) { html += '<div class="thumb" style="margin-top:16px"><img src="' + e(v.absent) + '" alt="Photo of the empty parking spot" loading="lazy"></div>'; }
        if (v.interior_due) { html += '<p class="t-sm ' + (v.interior_done === false ? 't-amber' : 't-muted') + '" style="margin-top:12px">' + ic('steering-wheel', 'ic--s') + ' ' + (v.interior_done ? 'Interior cleaned' : v.interior_done === false ? 'Interior not cleaned: ' + e(v.interior_note || '') : 'Interior booked') + '</p>'; }
        if (v.rateable) { html += '<div style="margin-top:14px" data-rate-card="' + v.id + '"><p class="t-strong" style="margin-bottom:6px">Rate this wash</p><div data-rater></div><div data-rate-after hidden style="margin-top:10px"></div></div>'; }
        html += '<div style="margin-top:14px"><a class="btn btn--sm btn--soft" href="#visit/' + v.id + '">Open details</a></div></div>';
      });
    } else if (day.planned) {
      html += '<div class="card rise"><div class="card__head"><h3 class="card__title">Planned for ' + e(day.planned.slot_label) + '</h3><span class="pill"><span class="led led--off"></span>Scheduled</span></div><p class="t-2 t-sm">' + (day.planned.interior ? 'Inside and out. Please keep your keys available.' : 'Outside clean and tyre polish.') + '</p>' +
        '<div class="callout__actions"><button type="button" class="btn btn--sm" data-cal-time="' + day.date + '">' + ic('clock', 'ic--s') + 'Change time</button>' + (day.planned.interior ? '<button type="button" class="btn btn--sm btn--ghost" data-interior-cancel="' + day.date + '">Cancel interior</button>' : '<button type="button" class="btn btn--sm btn--soft" data-interior="' + day.date + '">' + ic('steering-wheel', 'ic--s') + 'Book interior</button>') + '</div></div>';
    } else if (!day.service) {
      html += '<p class="t-muted">' + (f.day(day.date) === 'Sunday' ? 'Sunday is our day off.' : 'No service on this day.') + '</p>';
    } else {
      html += '<p class="t-muted">' + (day.date < HX.today() ? 'No wash recorded on this day.' : 'Not in your paid period yet.') + '</p>';
    }
    $d.html(html);
    $d.find('[data-rate-card]').each(function () {
      var $c = $(this);
      bindRater($c, +$c.data('rate-card'), function (val) {
        var vv = day.visits.filter(function (x) { return x.id === +$c.data('rate-card'); })[0];
        if (vv) { vv.rating = val; vv.rateable = false; }
      });
    });
    $d.find('[data-cal-time]').on('click', function () { openTimeSheet($(this).data('cal-time')); });
  }

  /* ============================== PERKS ============================== */

  /* ============================== PARTNER DISCOUNTS ============================== */

  var KIND_ICON = { pressure: 'shower', mechanic: 'wrench', other: 'tag' };

  /** A drawing of a phone scanning a QR code, for the "coming soon" card (decorative). */
  function qrArt() {
    var cells = '';
    var seed = 7;
    for (var y = 0; y < 21; y++) {
      for (var x = 0; x < 21; x++) {
        var finder = (x < 7 && y < 7) || (x > 13 && y < 7) || (x < 7 && y > 13);
        seed = (seed * 37 + 11) % 101;
        if (!finder && seed % 3 === 0) { cells += '<rect x="' + x + '" y="' + y + '" width="1" height="1"/>'; }
      }
    }
    var finder = function (x, y) { return '<rect x="' + x + '" y="' + y + '" width="7" height="7"/><rect x="' + (x + 1) + '" y="' + (y + 1) + '" width="5" height="5" fill="#ffffff"/><rect x="' + (x + 2) + '" y="' + (y + 2) + '" width="3" height="3"/>'; };
    return '<div class="qrsoon__art" aria-hidden="true"><svg viewBox="-2 -2 25 25"><rect x="-2" y="-2" width="25" height="25" rx="2" fill="#ffffff"/><g fill="#0a0b0d">' + finder(0, 0) + finder(14, 0) + finder(0, 14) + cells + '</g></svg><span class="qrsoon__scan"></span></div>';
  }

  function viewPerks(arg, $view) {
    $view.html('<div class="view-head"><h1 class="t-h1">Partner discounts</h1><p>Member-only discounts at service stations and workshops.</p></div>' + HX.skeleton(3));
    HX.get('c.partners').then(function (r) {
      if (!r.enabled) { renderPerksSoon(r, $view); } else { renderPerks(r, $view); }
    }, retry($view, function () { viewPerks(arg, $view); }));
  }

  function renderPerksSoon(r, $view) {
    var html = '<div class="view-head"><h1 class="t-h1">Partner discounts</h1><p>Member-only discounts at service stations and workshops.</p></div><div class="stack-lg">';
    html += '<div class="stage-shell" data-reveal><section class="stage qrsoon"><span class="qrsoon__badge">Coming soon</span>' + qrArt() +
      '<h2 class="qrsoon__title">Scan. Show. Save.</h2><p class="qrsoon__text">Soon you’ll scan the HEXAGON QR code at our partners, show your member pass at the counter and get your discount. Every visit, as many times as you like.</p></section></div>';
    html += '<section class="card" data-reveal><h2 class="card__title" style="margin-bottom:14px">How it will work</h2><ol class="steps3">' +
      '<li><span class="steps3__n">1</span><span><b>Visit a HEXAGON partner</b><br>Service stations and workshops across Karachi.</span></li>' +
      '<li><span class="steps3__n">2</span><span><b>Scan our QR code</b><br>It’s at the counter. Your phone camera opens your pass in this app.</span></li>' +
      '<li><span class="steps3__n">3</span><span><b>Show your pass and save</b><br>Staff see your live member pass and apply the discount.</span></li></ol></section>';
    if (r.items.length) {
      html += '<section data-reveal><div class="section__head"><h2 class="section__title">Partners joining</h2></div><div class="stack">' + r.items.map(function (p, i) {
        return '<article class="perk perk--soon rise" style="--i:' + i + '"><div class="perk__top"><span class="perk__icon">' + ic(KIND_ICON[p.kind] || 'tag') + '</span><div><div class="perk__name">' + e(p.name) + '</div><div class="perk__area">' + e([p.kind === 'pressure' ? 'Service station' : p.kind === 'mechanic' ? 'Workshop' : 'Partner', p.area].filter(Boolean).join(', ')) + '</div></div><span class="pill pill--amber">Coming soon</span></div>' +
          '<p class="perk__offer">' + e(p.offer) + '</p></article>';
      }).join('') + '</div></section>';
    }
    html += '</div>' + HX.credit();
    $view.html(html);
    HX.reveal($view);
  }

  function renderPerks(r, $view) {
    var kinds = { pressure: 'Car wash', mechanic: 'Workshops', other: 'Other' };
    var counts = { all: r.items.length, pressure: 0, mechanic: 0, other: 0 };
    r.items.forEach(function (p) { counts[p.kind] = (counts[p.kind] || 0) + 1; });
    var html = '<div class="view-head"><h1 class="t-h1">Partner discounts</h1><p>Scan the HEXAGON QR code at the counter, or open the partner here, and show your member pass. Use it every visit.</p></div>';
    if (!r.items.length) {
      $view.html(html + HX.empty({ icon: 'tag', title: 'Partners are on the way', text: 'We’re lining up service stations and workshops with member-only offers. We’ll let you know here.' }));
      return;
    }
    html += '<div class="chips" role="group" aria-label="Filter partners" style="margin-bottom:var(--s5)">';
    ['all', 'pressure', 'mechanic', 'other'].forEach(function (k) {
      if (k !== 'all' && !counts[k]) { return; }
      html += '<button type="button" class="chip' + (S.perksFilter === k ? ' is-on' : '') + '" aria-pressed="' + (S.perksFilter === k) + '" data-filter="' + k + '">' + (k === 'all' ? 'All' : kinds[k]) + ' <span class="chip__count">' + counts[k] + '</span></button>';
    });
    html += '</div><div class="stack" data-perks>';
    r.items.forEach(function (p, i) {
      var waText = 'Hi! I’m a HEXAGON member and I’d like to use your offer: ' + p.offer + '.';
      html += '<article class="perk rise" style="--i:' + i + '" data-kind="' + e(p.kind) + '"' + (S.perksFilter !== 'all' && S.perksFilter !== p.kind ? ' hidden' : '') + '>' +
        '<div class="perk__top"><span class="perk__icon">' + ic(KIND_ICON[p.kind] || 'tag') + '</span><div><div class="perk__name">' + e(p.name) + '</div><div class="perk__area">' + e(p.area || '') + '</div></div></div>' +
        '<p class="perk__offer">' + e(p.offer) + '</p>' + (p.details ? '<p class="perk__details">' + e(p.details) + '</p>' : '') +
        '<div class="perk__actions"><a class="btn btn--sm" href="#pass/' + p.id + '">' + ic('seal-check', 'ic--s') + 'Show my pass</a>' +
          (p.phone ? '<a class="btn btn--sm btn--soft" href="tel:+' + e(p.phone) + '">' + ic('phone', 'ic--s') + 'Call</a><a class="btn btn--sm btn--soft" href="' + HX.wa(waText, p.phone) + '" target="_blank" rel="noopener">' + ic('whatsapp-logo', 'ic--s') + 'WhatsApp</a>' : '') +
          (p.map_url ? '<a class="btn btn--sm btn--soft" href="' + e(p.map_url) + '" target="_blank" rel="noopener">' + ic('map-pin', 'ic--s') + 'Directions</a>' : '') +
        '</div></article>';
    });
    html += '</div>' + HX.credit();
    $view.html(html);
    $view.find('[data-filter]').on('click', function () {
      S.perksFilter = $(this).data('filter');
      $view.find('[data-filter]').removeClass('is-on').attr('aria-pressed', 'false');
      $(this).addClass('is-on').attr('aria-pressed', 'true');
      $view.find('.perk').each(function () { $(this).prop('hidden', S.perksFilter !== 'all' && $(this).data('kind') !== S.perksFilter); });
    });
  }

  /**
   * The member pass a customer shows at the counter after scanning HEXAGON's QR code there.
   * A ticking clock and a turning ring show staff it is live, not a screenshot.
   */
  var passTimer = null;
  function viewPass(arg, $view) {
    clearInterval(passTimer);
    var back = '<div class="view-head" style="display:flex;align-items:center;gap:12px"><a class="icon-btn" href="#perks" aria-label="Back to partner discounts">' + ic('arrow-left') + '</a><h1 class="t-h2">Member pass</h1></div>';
    $view.html(back + HX.skeleton(2));
    HX.get('c.pass', { id: arg }, { quiet: true }).then(function (r) {
      var p = r.partner;
      var m = r.member;
      var html = back + '<div class="pass-shell"><section class="pass' + (m.valid ? '' : ' is-invalid') + '" aria-label="HEXAGON member pass for ' + e(p.name) + '">' +
        '<div class="pass__top"><span class="logo-mark" aria-hidden="true"></span><span class="pass__brand">HEXAGON member</span><span class="pass__live"><span class="led led--live"></span>Live</span></div>' +
        '<p class="pass__partner">' + e(p.name) + (p.area ? '<span>, ' + e(p.area) + '</span>' : '') + '</p>' +
        '<p class="pass__offer">' + e(p.offer) + '</p>' +
        '<div class="pass__ring" aria-hidden="true"><svg viewBox="0 0 120 120"><polygon points="60,6 107,33 107,87 60,114 13,87 13,33" /></svg><span class="pass__check">' + ic(m.valid ? 'check-bold' : 'x-bold') + '</span></div>' +
        '<p class="pass__clock" data-pass-clock aria-live="off"></p>' +
        '<p class="pass__member">' + e(m.name) + '</p><div class="pass__plates">' + m.plates.map(function (pl) { return HX.plate(pl); }).join('') + '</div>' +
        '<p class="pass__status">' + (m.valid ? ic('seal-check', 'ic--s') + 'Active member until ' + e(f.dateLong(m.sub_end)) : ic('warning', 'ic--s') + 'Plan not active. Renew to use partner discounts.') + '</p></section></div>' +
        (m.valid ? '<p class="t-sm t-muted" style="text-align:center;margin-top:14px">Use it every visit, as many times as you like. Opened ' + HX.plural(r.uses, 'time') + ' so far.</p>' : '<a class="btn btn--block" style="margin-top:16px" href="#billing">Renew my plan</a>') +
        HX.credit();
      $view.html(html);
      var $clock = $view.find('[data-pass-clock]');
      var tick = function () {
        if (!d.body.contains($clock[0])) { clearInterval(passTimer); return; }
        var now = new Date();
        $clock.text(now.toLocaleTimeString('en-GB', { hour: '2-digit', minute: '2-digit', second: '2-digit' }) + ' · ' + now.toLocaleDateString('en-GB', { weekday: 'short', day: 'numeric', month: 'short' }));
      };
      tick();
      passTimer = setInterval(tick, 1000);
    }, function (err) {
      if (err.status === 409) {
        $view.html(back + '<div class="stage-shell"><section class="stage qrsoon"><span class="qrsoon__badge">Coming soon</span>' + qrArt() + '<h2 class="qrsoon__title">Partner discounts are coming soon</h2><p class="qrsoon__text">When they start, scanning the HEXAGON QR code at a partner opens your member pass right here.</p></section></div>' + HX.credit());
      } else {
        $view.html(back + HX.errorCard(err));
      }
    });
  }

  $(d).on('click', '[data-copy]', function () {
    var text = String($(this).data('copy'));
    var done = function () { HX.toast('Copied: ' + text, { type: 'go' }); };
    if (navigator.clipboard && w.isSecureContext) {
      navigator.clipboard.writeText(text).then(done, function () { HX.toast('Copy didn’t work. Press and hold to copy instead.'); });
    } else {
      var t = d.createElement('textarea');
      t.value = text;
      d.body.appendChild(t);
      t.select();
      try { d.execCommand('copy'); done(); } catch (ex) { HX.toast('Copy didn’t work. Press and hold to copy instead.'); }
      t.remove();
    }
  });

  /* ============================== BILLING ============================== */

  function viewBilling(arg, $view) {
    $view.html('<div class="view-head"><h1 class="t-h1">Billing</h1><p>Your plan, invoices and receipts.</p></div>' + HX.skeleton(3));
    HX.get('c.billing').then(function (r) {
      S.billing = r;
      renderBilling(r, $view);
      if (arg) { openInvoiceSheet(+arg); }
    }, retry($view, function () { viewBilling(arg, $view); }));
  }

  function payBoxHtml(b, inv) {
    var items = [];
    if (b.pay_bank) { items.push(['Bank transfer', b.pay_bank, 'buildings']); }
    if (b.pay_jazzcash) { items.push(['JazzCash', b.pay_jazzcash, 'wallet']); }
    if (b.pay_easypaisa) { items.push(['Easypaisa', b.pay_easypaisa, 'wallet']); }
    var html = '<div class="paybox">' + items.map(function (it) {
      return '<div class="paybox__item"><span class="list-row__icon">' + ic(it[2]) + '</span><div style="flex:1;min-width:0"><div class="paybox__label">' + e(it[0]) + '</div><div class="paybox__value">' + e(it[1]) + '</div></div><button type="button" class="icon-btn icon-btn--bare" data-copy="' + e(it[1]) + '" aria-label="Copy ' + e(it[0]) + ' details">' + ic('copy', 'ic--s') + '</button></div>';
    }).join('') + '<div class="paybox__item"><span class="list-row__icon">' + ic('coins') + '</span><div><div class="paybox__label">Cash</div><div class="paybox__value">Hand it to your supervisor or at the office</div></div></div></div>';
    var waText = 'Hi HEXAGON! I’ve paid ' + (inv ? 'invoice ' + inv.number + ' (' + f.money(inv.total).replace(' ', ' ') + ')' : 'my subscription') + '. Here is the payment screenshot.';
    html += '<a class="btn btn--wa btn--block" style="margin-top:14px" href="' + HX.wa(waText) + '" target="_blank" rel="noopener">' + ic('whatsapp-logo') + 'Send payment screenshot</a>';
    return html;
  }

  function renderBilling(r, $view) {
    var s = r.subscription;
    var b = r.business;
    var unpaid = r.invoices.filter(function (i) { return i.status === 'unpaid'; });
    var left = s.days_left === null ? 0 : Math.max(0, s.days_left + 1);
    var meter = '';
    for (var i = 0; i < 30; i++) { meter += '<span class="' + (i < Math.min(30, left) ? 'is-on' : '') + '"></span>'; }
    var statusText = s.status === 'none' ? 'No paid period yet' : s.status === 'suspended' ? 'Suspended for late payment' : s.status === 'overdue' ? 'Payment overdue' : s.status === 'expired' ? 'Ended ' + f.date(s.sub_end) : 'Paid until ' + f.dateLong(s.sub_end);
    var html = '<div class="view-head"><h1 class="t-h1">Billing</h1><p>Your plan, invoices and receipts.</p></div><div class="stack-lg">';
    html += '<div class="stage-shell" data-reveal><section class="stage plan-stage"><div class="plan-stage__row"><div><span class="pill"><span class="led ' + (s.status === 'active' ? '' : s.status === 'ending' ? 'led--amber' : 'led--stop') + '"></span>' + e(s.plan) + '</span>' +
      '<div style="margin-top:14px"><span class="plan-stage__price" data-count="' + s.price + '" data-prefix="Rs ">' + e(f.money(s.price)) + '</span> <span class="plan-stage__per">a month</span></div></div>' +
      '<div style="text-align:right"><div class="t-strong">' + e(statusText) + '</div>' + (s.days_left !== null && s.days_left >= 0 ? '<div class="t-sm t-2">' + HX.plural(left, 'day') + ' left</div>' : '') + '</div></div>' +
      '<div class="days-meter' + (s.status === 'ending' ? ' is-ending' : '') + '" aria-hidden="true">' + meter + '</div>' +
      '<p class="t-sm t-muted" style="margin-top:14px">Monday to Saturday between 5 am and 2 pm: waterless wash and tyre polish, 4 interior cleans a month for each car on days you choose, and a free ceramic coat every two months. ' + (s.auto_renew ? 'Renews every month until you ask us to stop; your invoice arrives 3 days before each renewal.' : 'Your plan is set to stop at the end of this period. Message us to keep it running.') + '</p></section></div>';
    if (unpaid.length) {
      var u = unpaid[unpaid.length - 1];
      html += '<div class="card" data-reveal><div class="card__head"><h2 class="card__title">Pay ' + e(f.money(u.total)) + '</h2><span class="pill ' + (u.overdue ? 'pill--stop' : 'pill--amber') + '">' + (u.overdue ? 'Overdue' : 'Due ' + e(f.date(u.due_date))) + '</span></div>' +
        '<p class="t-2 t-sm">Invoice ' + e(u.number) + (u.period_start ? ' for ' + e(f.dateShort(u.period_start)) + ' to ' + e(f.dateShort(u.period_end)) : '') + '. Pay in advance by any of these, then send us the screenshot.</p>' + payBoxHtml(b, u) +
        '<button type="button" class="btn btn--ghost btn--block btn--sm" style="margin-top:10px" data-invoice="' + u.id + '">View invoice</button></div>';
    }
    html += '<section data-reveal><div class="section__head"><h2 class="section__title">Invoices and receipts</h2></div>';
    if (!r.invoices.length) {
      html += HX.empty({ icon: 'receipt', title: 'No invoices yet', text: 'Your first invoice will appear here and in your email.' });
    } else {
      html += '<div class="card" style="padding:4px 16px"><div class="list">' + r.invoices.map(function (inv) {
        var pill = inv.status === 'paid' ? '<span class="pill pill--go">Paid</span>' : inv.overdue ? '<span class="pill pill--stop">Overdue</span>' : '<span class="pill pill--amber">Due</span>';
        return '<button type="button" class="list-row inv-row" data-invoice="' + inv.id + '"><span class="list-row__icon">' + ic(inv.status === 'paid' ? 'seal-check' : 'receipt') + '</span><span class="list-row__body"><span class="list-row__title" style="display:block">' + e(inv.period_start ? f.dateShort(inv.period_start) + ' to ' + f.dateShort(inv.period_end) : inv.items[0] ? inv.items[0].label : inv.number) + '</span><span class="list-row__meta">' + e(inv.number) + ', ' + e(inv.status === 'paid' ? 'paid ' + f.dateShort(inv.paid_at) : 'due ' + f.dateShort(inv.due_date)) + '</span></span><span class="list-row__end"><span class="invoice-row__amount">' + e(f.money(inv.total)) + '</span>' + pill + '</span></button>';
      }).join('') + '</div></div>';
    }
    html += '</section>';
    var shareText = 'I use HEXAGON for daily car care in Karachi: trained, police-verified teams, waterless wash and a free ceramic coat. Use my code ' + r.referral_code + ' when you sign up. ' + (b.website || '');
    html += '<div class="refer" data-reveal><div style="display:flex;gap:14px;align-items:flex-start"><span class="callout__icon" style="background:var(--go);color:#04170c;border-radius:12px;width:40px;height:40px;display:grid;place-items:center;flex:none">' + ic('gift') + '</span><div><p class="t-strong">Refer a friend, get 50% off a month</p><p class="t-sm t-2" style="margin-top:2px">For every friend who subscribes with your code.' + (r.referrals ? ' ' + HX.plural(r.referrals, 'friend has', 'friends have') + ' joined so far.' : '') + '</p>' +
      '<span class="refer__code">' + e(r.referral_code) + '</span><div class="callout__actions"><a class="btn btn--sm btn--wa" href="https://wa.me/?text=' + encodeURIComponent(shareText) + '" target="_blank" rel="noopener">' + ic('whatsapp-logo', 'ic--s') + 'Share on WhatsApp</a><button type="button" class="btn btn--sm btn--soft" data-copy="' + e(r.referral_code) + '">' + ic('copy', 'ic--s') + 'Copy code</button></div></div></div></div>';
    html += '</div>' + HX.credit();
    $view.html(html);
    HX.reveal($view);
    HX.countUp($view);
  }

  $(d).on('click', '[data-invoice]', function () { openInvoiceSheet(+$(this).data('invoice')); });

  function openInvoiceSheet(id) {
    var sh = HX.sheet({ title: 'Invoice', wide: true, body: HX.skeleton(3), foot: '<button type="button" class="btn btn--ghost" data-close>Close</button><button type="button" class="btn" data-print>' + ic('printer', 'ic--s') + 'Print or save PDF</button>' });
    HX.get('c.invoice', { id: id }).then(function (r) {
      var inv = r.invoice;
      sh.setTitle((inv.status === 'paid' ? 'Receipt ' : 'Invoice ') + inv.number);
      var html = '<div class="doc-frame">' + HX.invoiceDoc(inv, r.business, r.methods) + '</div>';
      if (inv.status === 'unpaid') { html += '<h3 class="section__title" style="margin:22px 0 4px">How to pay</h3>' + payBoxHtml(r.business, inv); }
      sh.$body.html(html);
      sh.$el.on('click', '[data-print]', function () { HX.print(HX.invoiceDoc(inv, r.business, r.methods)); });
    }, function (err) { sh.$body.html(HX.errorCard(err)); });
  }

  /* ============================== MORE ============================== */

  function viewMore(arg, $view) {
    $view.html('<div class="view-head"><h1 class="t-h1">More</h1></div>' + HX.skeleton(4));
    Promise.all([HX.get('c.profile'), S.home ? Promise.resolve(S.home) : HX.get('c.home', null, { quiet: true })]).then(function (res) {
      if (res[1] && res[1].cars) { S.home = S.home || res[1]; }
      renderMore(res[0], $view);
    }, retry($view, function () { viewMore(arg, $view); }));
  }

  function renderMore(p, $view) {
    var u = p.user;
    var b = p.business;
    var cars = (S.home && S.home.cars) || [];
    var html = '<div class="view-head"><h1 class="t-h1">More</h1></div><div class="stack-lg">';
    html += '<div class="card" data-reveal><div class="profile-card">' + HX.avatar(u.name, null, 'avatar--lg') + '<div class="profile-card__text"><div class="t-h3">' + e(u.name) + '</div><div class="t-sm t-muted">' + e(u.phone_local) + (u.email ? '<br>' + e(u.email) : '<br><span class="t-amber">Add an email to get invoices and receipts</span>') + '</div></div><button type="button" class="btn btn--sm btn--soft" data-edit-profile>Edit</button></div>' +
      (p.member_since ? '<p class="t-sm t-muted" style="margin-top:14px">Member since ' + e(f.dateYear(p.member_since)) + '</p>' : '') + '</div>';
    if (cars.length) {
      html += '<section data-reveal><div class="section__head"><h2 class="section__title">Your cars</h2></div><div class="card" style="padding:4px 16px"><div class="list">' + cars.map(function (c) {
        return '<div class="list-row">' + HX.plate(c.plate) + '<span class="list-row__body"><span class="list-row__title" style="display:block">' + e(c.name) + '</span><span class="list-row__meta">' + e([c.body_label, c.color, c.year].filter(Boolean).join(', ')) + ' &middot; daily at ' + e(c.slot_label) + '</span></span></div>';
      }).join('') + '</div></div><p class="t-sm t-muted" style="margin-top:8px">To add or remove a car, <a href="' + HX.wa('Hi HEXAGON! I’d like to add or remove a car on my plan.') + '" target="_blank" rel="noopener">message us on WhatsApp</a>.</p></section>';
    }
    html += '<section data-reveal><div class="section__head"><h2 class="section__title">Settings</h2></div><div class="card" style="padding:4px 16px"><div class="list">' +
      '<div class="list-row"><span class="list-row__icon">' + ic('bell') + '</span><span class="list-row__body"><span class="list-row__title" style="display:block">Phone notifications</span><span class="list-row__meta" data-push-meta>When your team starts, finishes, or can’t find your car</span></span><button type="button" class="switch" role="switch" aria-checked="false" aria-label="Phone notifications" data-push-switch></button></div>' +
      '<div class="list-row"><span class="list-row__icon">' + ic('moon') + '</span><span class="list-row__body"><span class="list-row__title" style="display:block">Appearance</span></span></div>' +
      '<div style="padding:0 0 14px"><div class="seg" data-theme-seg><button type="button" class="seg__btn" data-value="auto" aria-pressed="' + (HX.theme.get() === 'auto') + '">Automatic</button><button type="button" class="seg__btn" data-value="light" aria-pressed="' + (HX.theme.get() === 'light') + '">Light</button><button type="button" class="seg__btn" data-value="dark" aria-pressed="' + (HX.theme.get() === 'dark') + '">Dark</button></div></div>' +
      '<button type="button" class="list-row" data-password><span class="list-row__icon">' + ic('lock-key') + '</span><span class="list-row__body"><span class="list-row__title">Change password</span></span><span class="list-row__end">' + ic('caret-right', 'ic--s') + '</span></button>' +
      '</div></div></section>';
    html += '<section data-reveal><div class="section__head"><h2 class="section__title">Help</h2></div><div class="card" style="padding:4px 16px"><div class="list">' +
      '<a class="list-row" href="' + HX.wa('Hi HEXAGON! I need help with my car care.') + '" target="_blank" rel="noopener"><span class="list-row__icon">' + ic('whatsapp-logo') + '</span><span class="list-row__body"><span class="list-row__title" style="display:block">WhatsApp support</span><span class="list-row__meta">' + e(b.support_hours) + ', Monday to Saturday</span></span><span class="list-row__end">' + ic('arrow-up-right', 'ic--s') + '</span></a>' +
      '<a class="list-row" href="' + HX.tel(b.whatsapp) + '"><span class="list-row__icon">' + ic('phone') + '</span><span class="list-row__body"><span class="list-row__title" style="display:block">Call us</span><span class="list-row__meta">' + e(b.phone) + '</span></span><span class="list-row__end">' + ic('caret-right', 'ic--s') + '</span></a>' +
      (b.website ? '<a class="list-row" href="' + e(b.website) + '" target="_blank" rel="noopener"><span class="list-row__icon">' + ic('hexagon') + '</span><span class="list-row__body"><span class="list-row__title">HEXAGON website</span></span><span class="list-row__end">' + ic('arrow-up-right', 'ic--s') + '</span></a>' : '') +
      '<a class="list-row" href="/privacy.html"><span class="list-row__icon">' + ic('shield-check') + '</span><span class="list-row__body"><span class="list-row__title">Privacy policy</span></span><span class="list-row__end">' + ic('caret-right', 'ic--s') + '</span></a>' +
      '<a class="list-row" href="/terms.html"><span class="list-row__icon">' + ic('notebook') + '</span><span class="list-row__body"><span class="list-row__title">Terms of service</span></span><span class="list-row__end">' + ic('caret-right', 'ic--s') + '</span></a>' +
      '</div></div></section>';
    html += '<button type="button" class="btn btn--danger btn--block" data-signout>' + ic('sign-out') + 'Sign out</button>';
    html += '</div>' + HX.credit();
    $view.html(html);
    HX.reveal($view);
    var $seg = $view.find('[data-theme-seg]');
    HX.seg($seg);
    $seg.on('seg:change', function (ev, v) { HX.theme.set(v); });
    bindPushSwitch($view);
  }

  function bindPushSwitch($view) {
    var $sw = $view.find('[data-push-switch]');
    var $meta = $view.find('[data-push-meta]');
    HX.push.status().then(function (st) {
      $sw.attr('aria-checked', st === 'on' ? 'true' : 'false');
      if (st === 'unsupported') { $meta.text(/iphone|ipad/i.test(navigator.userAgent) ? 'On iPhone: tap Share, then Add to Home Screen, then turn this on.' : 'This browser can’t show phone notifications.'); $sw.prop('disabled', true).css('opacity', 0.4); }
      if (st === 'denied') { $meta.text('Blocked in your browser settings. Allow notifications for this site to turn them on.'); }
    });
    $sw.on('switch:change', function (ev, on) {
      var p = on ? HX.push.enable() : HX.push.disable();
      p.then(function () { HX.toast(on ? 'Notifications are on' : 'Notifications are off', { type: 'go' }); }, function (err) {
        $sw.attr('aria-checked', on ? 'false' : 'true');
        HX.toast(err.message, { type: 'stop' });
      });
    });
  }

  $(d).on('click', '[data-signout]', function () {
    HX.confirm({ title: 'Sign out?', text: 'You’ll need your mobile number and password to sign back in.', ok: 'Sign out', danger: true }).then(function (yes) { if (yes) { HX.signOut(); } });
  });

  $(d).on('click', '[data-edit-profile]', function () {
    var u = HX.state.me;
    var sh = HX.sheet({
      title: 'Your details',
      body: '<form novalidate><div class="field"><label class="label" for="pf-name">Full name</label><input class="input" id="pf-name" name="name" autocomplete="name" value="' + e(u.name) + '" required></div>' +
        '<div class="field"><label class="label" for="pf-email">Email</label><input class="input" id="pf-email" name="email" type="email" autocomplete="email" inputmode="email" spellcheck="false" value="' + e(u.email || '') + '" required><p class="field__hint">Invoices and receipts are sent here.</p></div>' +
        '<p class="t-sm t-muted" style="margin-top:16px">To change your mobile number, message HEXAGON support.</p><button type="submit" hidden></button></form>',
      foot: '<button type="button" class="btn btn--ghost" data-close>Cancel</button><button type="button" class="btn" data-save>Save</button>'
    });
    var save = function () {
      var $form = sh.$body.find('form');
      HX.busy(sh.$foot.find('[data-save]'), HX.submit($form, 'auth.profile')).then(function (r) {
        HX.state.me = r.user;
        $('#who').text(r.user.name);
        sh.close();
        HX.toast('Details saved', { type: 'go' });
        viewMore(null, $('#view'));
      }, function () {});
    };
    sh.$el.on('click', '[data-save]', save).on('submit', 'form', function (ev) { ev.preventDefault(); save(); });
  });

  $(d).on('click', '[data-password]', function () {
    var sh = HX.sheet({
      title: 'Change password',
      body: '<form novalidate><input type="text" name="username" autocomplete="username" value="' + e(HX.state.me.phone_local) + '" hidden>' +
        '<div class="field"><label class="label" for="pw-cur">Current password</label><input class="input" id="pw-cur" name="current" type="password" autocomplete="current-password" required></div>' +
        '<div class="field"><label class="label" for="pw-new">New password</label><input class="input" id="pw-new" name="password" type="password" autocomplete="new-password" minlength="8" required><p class="field__hint">At least 8 characters.</p></div><button type="submit" hidden></button></form>',
      foot: '<button type="button" class="btn btn--ghost" data-close>Cancel</button><button type="button" class="btn" data-save>Change password</button>'
    });
    var save = function () {
      var $form = sh.$body.find('form');
      HX.busy(sh.$foot.find('[data-save]'), HX.submit($form, 'auth.password')).then(function () { sh.close(); HX.toast('Password changed', { type: 'go' }); }, function () {});
    };
    sh.$el.on('click', '[data-save]', save).on('submit', 'form', function (ev) { ev.preventDefault(); save(); });
  });
})(window, document, jQuery);
