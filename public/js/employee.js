/* HEXAGON staff app: the day's car list, start and finish with photos, clock in and out, day off, profile. */
(function (w, d, $) {
  'use strict';

  var e = HX.esc;
  var ic = HX.icon;
  var f = HX.fmt;
  var S = { home: null, date: null, filter: 'all', supTeam: +HX.store.get('hx-sup-team', 0) || null, supTab: 'day' };
  var REASONS = ['Keys not available', 'Car was locked', 'Customer asked to skip', 'Not enough time'];

  HX.boot(['employee', 'supervisor']).then(function (me) {
    $('#hello').text(HX.greeting());
    $('#who').text(me.user.name);
    HX.watchTopbar();
    HX.router.start({ today: viewToday, clock: viewClock, leave: viewLeave, profile: viewProfile }, 'today');
    HX.notifs.poll(function () { if (HX.router.current.name === 'today') { loadToday(true); } });
  });

  setInterval(function () {
    $('[data-elapsed]').each(function () { $(this).text(elapsed($(this).data('elapsed'))); });
  }, 20000);

  function elapsed(from) {
    var t = HX.parse(from);
    if (!t) { return ''; }
    var mins = Math.max(0, Math.round((Date.now() - t.getTime()) / 60000));
    return f.minutes(mins);
  }

  function retry($view, fn) {
    return function (err) { $view.html(HX.errorCard(err)); $view.find('[data-retry]').on('click', fn); };
  }

  /* ============================== TODAY: the car list ============================== */

  function viewToday(arg, $view) {
    if (!S.home) { $view.html(HX.skeleton('stage')); }
    loadToday(false);
  }

  function loadToday(quiet) {
    var $view = $('#view');
    var params = {};
    if (S.date) { params.date = S.date; }
    if (S.supTeam) { params.team_id = S.supTeam; }
    return HX.get('e.home', params, { quiet: quiet }).then(function (h) {
      S.home = h;
      HX.notifs.setBadge(h.unread);
      if (HX.router.current.name === 'today') { renderToday(h, $view, quiet); }
      return h;
    }, quiet ? function () {} : retry($view, function () { loadToday(false); }));
  }

  function shiftHtml(h) {
    var c = h.clock;
    var pct = h.counts.total ? Math.round((h.counts.done + h.counts.absent) / h.counts.total * 100) : 0;
    var ring = HX.hexRing(pct, pct === 100 ? 'go' : (pct ? 'go' : 'idle'), '<div class="shift__ring-label"><strong>' + (h.counts.done + h.counts.absent) + '/' + h.counts.total + '</strong><span>cars</span></div>');
    var title;
    var sub;
    var actions = '';
    var pill;
    if (h.on_leave) {
      pill = '<span class="pill"><span class="led led--off"></span>On leave</span>';
      title = 'You’re on leave today';
      sub = 'Enjoy your day off.';
    } else if (!h.service_day) {
      pill = '<span class="pill"><span class="led led--off"></span>Day off</span>';
      title = f.day(HX.today()) === 'Sunday' ? 'Sunday is a day off' : 'No service today';
      sub = 'Your next list appears in the morning.';
    } else if (c.status === 'out') {
      pill = '<span class="pill"><span class="led led--amber"></span>Not clocked in</span>';
      title = 'Clock in to start';
      sub = h.kind === 'supervisor' ? 'Your teams start at ' + e(f.slot(h.shift.start)) + '. Clock in at any of your areas.' : 'First car at ' + (h.items[0] ? e(h.items[0].visit.slot_label) : e(f.slot(h.shift.start))) + '. You need to be at your location.';
      actions = '<button type="button" class="btn btn--go btn--lg" data-clock="in">' + ic('fingerprint') + 'Clock in</button>';
    } else if (c.status === 'in') {
      pill = '<span class="pill"><span class="led led--live"></span>On shift</span>';
      title = 'On shift since ' + e(f.time(c.in_at));
      sub = '<span class="elapsed" data-elapsed="' + e(c.in_at) + '">' + e(elapsed(c.in_at)) + '</span> so far. ' + (h.counts.left ? HX.plural(h.counts.left, 'car') + ' left.' : 'All cars done.');
      actions = '<button type="button" class="btn btn--stage-ghost" data-clock="out">' + ic('sign-out', 'ic--s') + 'Clock out</button>';
    } else {
      pill = '<span class="pill"><span class="led led--off"></span>Shift ended</span>';
      title = 'Shift ended at ' + e(f.time(c.out_at));
      sub = 'You worked ' + e(f.minutes(Math.round((HX.parse(c.out_at) - HX.parse(c.in_at)) / 60000))) + ' today. Well done.';
    }
    return '<div class="stage-shell" data-reveal><section class="stage shift"><div class="shift__top">' + pill +
      (h.site ? '<span class="shift__site">' + ic('map-pin', 'ic--s') + e(h.site.name) + '</span>' : '') + '</div>' +
      '<div class="shift__main"><div><h2 class="shift__title">' + title + '</h2><p class="shift__sub">' + sub + '</p>' +
      (h.team ? '<p class="shift__sub" style="margin-top:8px">' + ic('users-three', 'ic--s') + ' ' + e(h.team) + (h.mates.length ? ' with ' + e(h.mates.join(' and ')) : '') + '</p>' : '') +
      (!h.team && h.areas && h.areas.length > 1 ? '<p class="shift__sub" style="margin-top:8px">' + ic('map-pin', 'ic--s') + ' Your areas: ' + e(h.areas.join(', ')) + '</p>' : '') + '</div>' +
      '<div class="shift__ring">' + ring + '</div></div>' + (actions ? '<div class="shift__actions">' + actions + '</div>' : '') + '</section></div>';
  }

  function interiorTag(it) {
    var i = it.car.interior;
    var v = it.visit;
    if (v.interior_due && v.status !== 'done') { return '<span class="pill pill--amber">' + ic('steering-wheel', 'ic--s') + (S.home && !S.home.is_today ? 'Interior booked' : 'Interior today') + '</span>'; }
    if (v.status === 'done' && v.interior_done) { return '<span class="pill pill--go">' + ic('steering-wheel', 'ic--s') + 'Interior done</span>'; }
    if (v.status === 'done' && v.interior_done === false) { return '<span class="pill pill--line">' + ic('steering-wheel', 'ic--s') + 'Interior skipped</span>'; }
    return '<span class="pill pill--line">Last interior ' + e(f.daysAgo(i.days_since)) + '</span>';
  }

  function statusTag(v) {
    if (v.status === 'in_progress') { return '<span class="job__status job__status--go"><span class="led led--live"></span>Cleaning</span>'; }
    if (v.status === 'done') { return '<span class="job__status job__status--go">' + ic('check-circle', 'ic--s') + e(f.time(v.finished_at)) + '</span>'; }
    if (v.status === 'absent') { return '<span class="job__status job__status--stop">' + ic('prohibit', 'ic--s') + 'Not here</span>'; }
    if (v.status === 'missed') { return '<span class="job__status job__status--stop">Missed</span>'; }
    return '';
  }

  function jobHtml(it, i, mine) {
    var v = it.visit;
    var c = it.car;
    var tp = f.timeParts('2000-01-01 ' + v.slot);
    var tags = interiorTag(it);
    if (c.perfume) { tags += '<span class="pill pill--line"><span class="scent" style="--h:' + (+c.perfume.hue) + '"></span>' + e(c.perfume.name) + '</span>'; }
    if (v.kind === 'night') { tags += '<span class="pill" style="background:var(--stage);color:var(--on-stage)">' + ic('moon', 'ic--s') + 'Night ' + e(it.night ? it.night.window : '') + '</span>'; }
    if (it.pressure_open) { tags += '<span class="pill pill--line">' + ic('shower', 'ic--s') + 'Pressure wash advised</span>'; }
    return '<button type="button" class="job is-' + e(v.status) + (mine ? ' is-mine' : '') + ' rise" style="--i:' + Math.min(i, 10) + '" data-job="' + v.id + '" data-filter-status="' + e(v.status) + '" data-filter-interior="' + (v.interior_due ? 1 : 0) + '">' +
      '<span class="job__time"><span class="job__hm">' + e(tp.hm) + '</span><span class="job__ap">' + tp.ap + '</span>' + (c.photo ? '<img class="job__photo" src="' + e(c.photo) + '" alt="" loading="lazy" decoding="async">' : '') + '</span>' +
      '<span class="job__main"><span class="job__row">' + HX.plate(c.plate) + statusTag(v) + '</span>' +
      '<span class="job__car">' + e(c.name) + ([c.body_label, c.color].filter(Boolean).length ? '<span class="t-muted" style="font-weight:500">, ' + e([c.body_label, c.color].filter(Boolean).join(', ')) + '</span>' : '') + '</span>' +
      '<span class="job__where">' + ic('map-pin', 'ic--s') + e(c.parking || (c.site ? c.site.name : 'Parking not set')) + '</span>' +
      '<span class="job__tags">' + tags + '</span>' +
      (c.instructions ? '<span class="job__note">' + ic('note-pencil', 'ic--s') + '<span>' + e(c.instructions) + '</span></span>' : '') +
      '</span><span class="job__go">' + ic('caret-right', 'ic--s') + '</span></button>';
  }

  function renderToday(h, $view, quiet) {
    if (h.kind === 'supervisor') { renderSupervisor(h, $view, quiet); return; }
    var html = '<h1 class="sr-only">Cars for ' + e(f.dateLong(h.date)) + '</h1>' + shiftHtml(h);
    var t = HX.today();
    html += '<div class="dayswitch" role="group" aria-label="Choose a day">' + [[HX.addDays(t, -1), 'Yesterday'], [t, 'Today'], [HX.addDays(t, 1), 'Tomorrow']].map(function (x) {
      var on = x[0] === h.date;
      return '<button type="button" class="chip' + (on ? ' is-on' : '') + '" aria-pressed="' + on + '" data-day="' + x[0] + '">' + x[1] + '</button>';
    }).join('') + '</div>';
    if (h.counts.interior && h.is_today) {
      html += '<div class="callout callout--amber" data-reveal style="margin-bottom:var(--s3)"><span class="callout__icon">' + ic('steering-wheel') + '</span><div><p class="callout__title">' + HX.plural(h.counts.interior, 'car needs', 'cars need') + ' interior cleaning today</p><p class="callout__text">Polish, vacuum and the customer’s perfume. Ask for keys if they aren’t ready.</p></div></div>';
    }
    if (!h.items.length) {
      html += HX.empty({ icon: 'list-checks', title: h.service_day ? 'No cars on this day' : 'Day off', text: h.team ? 'Cars assigned to ' + h.team + ' will appear here.' : h.kind === 'supervisor' ? 'You are a supervisor, so no cars are on your own list. The teams of two clean them.' : 'You are not in a team yet. Ask your supervisor to add you.' });
    } else {
      var counts = { all: h.items.length, todo: 0, interior: 0, done: 0 };
      h.items.forEach(function (it) {
        var s = it.visit.status;
        if (s === 'scheduled' || s === 'in_progress') { counts.todo++; }
        if (s === 'done' || s === 'absent') { counts.done++; }
        if (it.visit.interior_due) { counts.interior++; }
      });
      html += '<div class="chips" role="group" aria-label="Filter cars" style="margin-bottom:var(--s3)">' + [['all', 'All'], ['todo', 'To do'], ['interior', 'Interior'], ['done', 'Done']].map(function (x) {
        var on = S.filter === x[0];
        return '<button type="button" class="chip' + (on ? ' is-on' : '') + '" aria-pressed="' + on + '" data-jobfilter="' + x[0] + '">' + x[1] + ' <span class="count">' + counts[x[0]] + '</span></button>';
      }).join('') + '</div>';
      html += '<div class="joblist" aria-label="Cars for ' + e(f.dateLong(h.date)) + '">' + h.items.map(function (it, i) { return jobHtml(it, i, it.visit.id === h.active_visit); }).join('') + '</div>';
    }
    html += HX.credit();
    $view.html(html);
    applyFilter($view);
    HX.reveal($view);
    if (quiet) { $view.find('[data-reveal]').addClass('is-in'); $view.find('.rise').removeClass('rise'); }
    HX.animateRings($view);
  }

  function applyFilter($view) {
    $view.find('.job').each(function () {
      var s = $(this).data('filter-status');
      var show = S.filter === 'all' ||
        (S.filter === 'todo' && (s === 'scheduled' || s === 'in_progress')) ||
        (S.filter === 'done' && (s === 'done' || s === 'absent')) ||
        (S.filter === 'interior' && +$(this).data('filter-interior') === 1);
      $(this).prop('hidden', !show);
    });
  }

  $(d).on('click', '[data-jobfilter]', function () {
    S.filter = $(this).data('jobfilter');
    $('[data-jobfilter]').removeClass('is-on').attr('aria-pressed', 'false');
    $(this).addClass('is-on').attr('aria-pressed', 'true');
    applyFilter($('#view'));
  });

  $(d).on('click', '[data-day]', function () {
    S.date = $(this).data('day') === HX.today() ? null : $(this).data('day');
    $('#view .joblist').css('opacity', 0.5);
    loadToday(false);
  });

  $(d).on('click', '[data-job]', function () { openJob(+$(this).data('job')); });
  $(d).on('click', '[data-clock]', function () { openClockSheet($(this).data('clock')); });

  /* ============================== JOB SHEET ============================== */

  function findItem(id) {
    return ((S.home.sup ? S.home.sup.items : S.home.items) || []).filter(function (it) { return it.visit.id === id; })[0];
  }

  /** Recommend pressure wash: each car can be recommended a set number of times a month, one at a time. */
  function pressureBtn(it, gap) {
    var pw = it.pressure || { on: true, left: 1, limit: 2 };
    if (!pw.on) { return ''; }
    var label = it.pressure_open ? 'Pressure wash recommended, waiting for the customer' : pw.left ? 'Recommend pressure wash (' + pw.left + ' of ' + pw.limit + ' left this month)' : 'Pressure wash: ' + pw.limit + ' of ' + pw.limit + ' used this month';
    return '<button type="button" class="btn btn--ghost btn--block btn--sm" style="margin-top:' + gap + 'px;white-space:normal;height:auto;min-height:40px" data-pressure' + (it.pressure_open || !pw.left ? ' disabled' : '') + '>' + ic('shower', 'ic--s') + e(label) + '</button>';
  }

  function factsHtml(it) {
    var c = it.car;
    var v = it.visit;
    var i = c.interior;
    var html = '<div class="facts">';
    html += '<div class="fact fact--wide"><span class="fact__label">' + ic('map-pin', 'ic--s') + 'Parked at</span><div class="fact__value">' + e(c.parking || 'Not set') + (c.site ? '<span class="t-muted" style="font-weight:500">, ' + e(c.site.name) + '</span>' : '') + '</div></div>';
    html += '<div class="fact ' + (v.interior_due ? 'fact--amber' : '') + '"><span class="fact__label">' + ic('steering-wheel', 'ic--s') + 'Interior</span><div class="fact__value">' + (v.interior_due ? 'Booked' : 'Not booked') + '</div><div class="t-sm t-muted">Last: ' + e(f.daysAgo(i.days_since)) + (i.next && !v.interior_due ? ', next ' + e(relMid(i.next)) : '') + '</div></div>';
    html += '<div class="fact"><span class="fact__label">' + ic('perfume', 'ic--s') + 'Perfume</span><div class="fact__value">' + (c.perfume ? '<span class="scent" style="--h:' + (+c.perfume.hue) + '"></span> ' + e(c.perfume.name) : 'None') + '</div></div>';
    html += '<div class="fact"><span class="fact__label">' + ic('user', 'ic--s') + 'Customer</span><div class="fact__value">' + e(it.customer.first) + '</div>' + (it.customer.area ? '<div class="t-sm t-muted">' + e(it.customer.area) + '</div>' : '') + '</div>';
    html += '<div class="fact"><span class="fact__label">' + ic('car', 'ic--s') + 'Car</span><div class="fact__value">' + e(c.name) + '</div><div class="t-sm t-muted">' + e([c.body_label, c.color, c.year].filter(Boolean).join(', ')) + '</div></div>';
    if (c.instructions) { html += '<div class="fact fact--wide fact--amber"><span class="fact__label">' + ic('note-pencil', 'ic--s') + 'Customer’s instructions</span><div class="fact__value">' + e(c.instructions) + '</div></div>'; }
    if (it.night) { html += '<div class="fact fact--wide"><span class="fact__label">' + ic('moon', 'ic--s') + 'Night service</span><div class="fact__value">' + e(it.night.window) + ': ' + (it.night.reason === 'unsatisfied' ? 'redo, customer wasn’t happy' : 'customer has an event') + '</div>' + (it.night.note ? '<div class="t-sm t-muted">' + e(it.night.note) + '</div>' : '') + '</div>'; }
    return html + '</div>';
  }

  function openJob(id) {
    var it = findItem(id);
    if (!it) { return; }
    var sh = HX.sheet({ title: it.car.plate + ', ' + it.car.name, body: '' });
    renderJob(sh, it);
  }

  function renderJob(sh, it) {
    var v = it.visit;
    var c = it.car;
    var h = S.home;
    var tp = f.timeParts('2000-01-01 ' + v.slot);
    var html = '<div class="jobhead">' + HX.plate(c.plate, true) + '<span class="jobhead__time">' + e(tp.hm) + '<span class="t-sm t-muted" style="font-weight:600"> ' + tp.ap + '</span></span>' + statusTag(v) + '</div>';
    if (c.photo) { html += '<figure class="jobphoto"><img src="' + e(c.photo) + '" alt="' + e(c.name + (c.color ? ', ' + c.color : '') + ', plate ' + c.plate) + '" decoding="async"><figcaption>' + HX.plate(c.plate) + '</figcaption></figure>'; }
    html += factsHtml(it);
    if (h.kind === 'supervisor') {
      // Supervisors see the car and what happened; only the team starts and finishes it.
      sh.$body.html(html + supJobStatus(v, c));
      HX.introBA(sh.$body);
      return;
    }
    if (v.status === 'scheduled') {
      if (!h.is_today) {
        html += '<div class="callout"><span class="callout__icon">' + ic('calendar-blank') + '</span><div><p class="callout__title">' + (h.date > HX.today() ? 'Coming up' : 'Not started') + '</p><p class="callout__text">You can start cars on the day only.</p></div></div>';
      } else if (v.kind === 'daily' && h.clock.status !== 'in') {
        html += '<div class="callout callout--amber"><span class="callout__icon">' + ic('fingerprint') + '</span><div><p class="callout__title">Clock in first</p><p class="callout__text">Clock in at your location before you start a car.</p><div class="callout__actions"><button type="button" class="btn btn--sm" data-clock="in">Clock in</button></div></div></div>';
      } else {
        html += '<p class="t-sm t-muted" style="margin-bottom:10px">Slide to start. The camera opens for the before photo.</p><div data-start></div>' +
          '<div class="row-2" style="margin-top:12px"><button type="button" class="btn btn--ghost" data-absent>' + ic('prohibit', 'ic--s') + 'Car not here</button><button type="button" class="btn btn--ghost" data-pressure>' + ic('shower', 'ic--s') + 'Pressure wash</button></div>';
      }
    } else if (v.status === 'in_progress') {
      html += '<div class="callout callout--go" style="margin-bottom:14px"><span class="callout__icon">' + ic('timer') + '</span><div><p class="callout__title">Cleaning since ' + e(f.time(v.started_at)) + '</p><p class="callout__text"><span data-elapsed="' + e(v.started_at) + '">' + e(elapsed(v.started_at)) + '</span> so far. Waterless wash, microfibre, tyre polish' + (v.interior_due ? ', then the interior.' : '.') + '</p></div></div>';
      if (v.before) { html += '<div class="photo-preview" style="margin-bottom:14px"><img src="' + e(v.before) + '" alt="Before photo"></div>'; }
      html += '<form novalidate data-finish>';
      if (v.interior_due) {
        html += '<div class="field" data-field="interior"><span class="label">Interior</span><div class="seg" data-interior-seg><button type="button" class="seg__btn" data-value="done" aria-pressed="false">Cleaned</button><button type="button" class="seg__btn" data-value="skipped" aria-pressed="false">Not cleaned</button></div></div>' +
          '<div class="field" data-skip-reason hidden style="margin-top:14px" data-field="interior_note"><span class="label">Why not?</span><div class="reason-chips">' + REASONS.map(function (r) { return '<button type="button" class="chip" data-reason="' + e(r) + '">' + e(r) + '</button>'; }).join('') + '</div><input class="input" name="interior_note" placeholder="Or type the reason" maxlength="200" style="margin-top:10px"></div>';
      } else {
        html += '<div class="list-row" style="padding:0 0 4px"><span class="list-row__body"><span class="list-row__title" style="display:block">Also cleaned the interior</span><span class="list-row__meta">Only if the customer asked today</span></span><button type="button" class="switch" role="switch" aria-checked="false" aria-label="Also cleaned the interior" data-name="interior_extra"></button></div>';
      }
      html += '<div class="field" style="margin-top:14px"><label class="label" for="jnote">Note for the customer <span class="t-muted">(optional)</span></label><input class="input" id="jnote" name="note" maxlength="300" placeholder="For example: small scratch on rear bumper, not from us"></div>';
      html += '<button type="button" class="btn btn--go btn--lg btn--block" style="margin-top:18px" data-finish-btn>' + ic('camera') + 'Take after photo and finish</button>';
      html += pressureBtn(it, 10) + '</form>';
    } else if (v.status === 'done') {
      html += '<div class="callout callout--go" style="margin-bottom:14px"><span class="callout__icon">' + ic('check') + '</span><div><p class="callout__title">Finished at ' + e(f.time(v.finished_at)) + (v.employee ? ' by ' + e(v.employee) : '') + '</p><p class="callout__text">' + (v.interior_due ? (v.interior_done ? 'Interior cleaned.' : 'Interior not cleaned: ' + e(v.interior_note || '')) : 'Outside clean.') + (v.rating ? ' Customer rating: ' + v.rating + ' of 5.' : '') + '</p></div></div>';
      if (v.before && v.after) { html += HX.beforeAfter(v.before, v.after, c.name); }
      if (h.is_today) { html += pressureBtn(it, 14); }
    } else if (v.status === 'absent') {
      html += '<div class="callout callout--stop" style="margin-bottom:14px"><span class="callout__icon">' + ic('prohibit') + '</span><div><p class="callout__title">Marked not here at ' + e(f.time(v.arrived_at)) + '</p><p class="callout__text">The customer was told, with your photo.</p></div></div>';
      if (v.absent) { html += '<div class="photo-preview"><img src="' + e(v.absent) + '" alt="Empty parking spot"></div>'; }
    } else {
      html += '<p class="t-muted">This car was ' + e(v.status) + '.</p>';
    }
    sh.$body.html(html);

    var $start = sh.$body.find('[data-start]');
    if ($start.length) {
      HX.slider($start, 'Slide to start cleaning', function (reset) {
        capture(sh, 'before', c.plate, 'Before').then(function (fileId) {
          return HX.post('e.visit_start', { visit_id: v.id, photo_id: fileId });
        }).then(function (r) {
          replaceItem(r.item);
          HX.toast('Started ' + c.plate, { type: 'go', text: 'The customer has been told.' });
          renderJob(sh, r.item);
        }, function (err) {
          reset();
          if (err && err.message && err.message !== 'cancelled') { HX.toast(err.message, { type: 'stop' }); }
          renderJob(sh, findItem(v.id) || it);
        });
      });
    }

    var interior = null;
    var $seg = sh.$body.find('[data-interior-seg]');
    if ($seg.length) {
      HX.seg($seg);
      $seg.on('seg:change', function (ev, val) {
        interior = val;
        sh.$body.find('[data-skip-reason]').prop('hidden', val !== 'skipped');
        sh.$body.find('[data-field="interior"]').removeClass('has-error').find('.field__error').remove();
      });
    }
    sh.$body.find('[data-reason]').on('click', function () {
      sh.$body.find('[data-reason]').removeClass('is-on').attr('aria-pressed', 'false');
      $(this).addClass('is-on').attr('aria-pressed', 'true');
      sh.$body.find('[name="interior_note"]').val($(this).data('reason'));
    });

    sh.$body.find('[data-finish-btn]').on('click', function () {
      var $form = sh.$body.find('[data-finish]');
      HX.clearErrors($form);
      if (v.interior_due && !interior) { HX.showError($form, { field: 'interior', message: 'Choose whether the interior was cleaned.' }); return; }
      if (interior === 'skipped' && !$form.find('[name="interior_note"]').val().trim()) { HX.showError($form, { field: 'interior_note', message: 'Say why the interior was not cleaned. The customer will see this.' }); return; }
      var body = HX.formData($form);
      body.visit_id = v.id;
      if (interior) { body.interior = interior; }
      capture(sh, 'after', c.plate, 'After').then(function (fileId) {
        body.photo_id = fileId;
        return HX.post('e.visit_finish', body);
      }).then(function (r) {
        replaceItem(r.item);
        celebrate(sh, r.item);
      }, function (err) {
        if (err && err.message && err.message !== 'cancelled') { HX.toast(err.message, { type: 'stop' }); }
        renderJob(sh, findItem(v.id) || it);
      });
    });

    sh.$body.find('[data-absent]').on('click', function () { markAbsent(sh, it); });
    sh.$body.find('[data-pressure]').on('click', function () { recommendPressure(it); });
    HX.introBA(sh.$body);
    HX.keepFocus(sh);
  }

  /* ============================== SUPERVISOR: TEAMS ============================== */

  function supJobStatus(v, c) {
    var by = v.employee ? ' by ' + e(v.employee) : '';
    if (v.status === 'done') {
      return '<div class="callout callout--go" style="margin-bottom:14px"><span class="callout__icon">' + ic('check') + '</span><div><p class="callout__title">Finished at ' + e(f.time(v.finished_at)) + by + '</p><p class="callout__text">' +
        (v.interior_due ? (v.interior_done ? 'Interior cleaned.' : 'Interior not cleaned: ' + e(v.interior_note || '')) : 'Outside clean.') +
        (v.rating ? ' Customer rating: ' + v.rating + ' of 5.' + (v.rating_note ? ' “' + e(v.rating_note) + '”' : '') : '') + '</p></div></div>' +
        (v.before && v.after ? HX.beforeAfter(v.before, v.after, c.name) : '');
    }
    if (v.status === 'in_progress') {
      return '<div class="callout callout--go"><span class="callout__icon">' + ic('timer') + '</span><div><p class="callout__title">Cleaning since ' + e(f.time(v.started_at)) + by + '</p><p class="callout__text"><span data-elapsed="' + e(v.started_at) + '">' + e(elapsed(v.started_at)) + '</span> so far.</p></div></div>';
    }
    if (v.status === 'absent') {
      return '<div class="callout callout--stop" style="margin-bottom:14px"><span class="callout__icon">' + ic('prohibit') + '</span><div><p class="callout__title">Car not here at ' + e(f.time(v.arrived_at)) + '</p><p class="callout__text">Marked' + by + '. The customer was told, with a photo.</p></div></div>' +
        (v.absent ? '<div class="photo-preview"><img src="' + e(v.absent) + '" alt="Empty parking spot"></div>' : '');
    }
    if (v.status === 'missed') {
      return '<div class="callout callout--stop"><span class="callout__icon">' + ic('warning') + '</span><div><p class="callout__title">Missed</p><p class="callout__text">The team didn’t get to this car.</p></div></div>';
    }
    return '<div class="callout"><span class="callout__icon">' + ic('clock') + '</span><div><p class="callout__title">Planned for ' + e(v.slot_label) + '</p><p class="callout__text">' + (v.interior_due ? 'Outside and interior. ' : 'Outside clean. ') + 'The team starts it from their app.</p></div></div>';
  }

  /** 'Today' and 'Tomorrow' in the middle of a sentence. */
  function relMid(s) {
    var r = f.relDay(s);
    return r === 'Today' || r === 'Tomorrow' ? r.toLowerCase() : r;
  }

  function supStat(value, label) {
    return '<div class="supsum__stat"><span class="supsum__num">' + value + '</span><span class="supsum__label">' + e(label) + '</span></div>';
  }

  function supMembersHtml(list) {
    if (!list.length) { return '<p class="t-sm t-muted" style="margin-top:14px">No workers in this team yet.</p>'; }
    return '<ul class="supteam" aria-label="Workers">' + list.map(function (m) {
      var st = m.on_leave ? '<span class="pill">On leave</span>' : m.in_at ? (m.out_at ? '<span class="pill">Out ' + e(f.time(m.out_at)) + '</span>' : '<span class="pill pill--go"><span class="led led--live"></span>In since ' + e(f.time(m.in_at)) + '</span>') : '<span class="pill pill--amber">Not clocked in</span>';
      return '<li class="supteam__row">' + HX.avatar(m.name, m.photo, 'avatar--sm', m.verified) + '<span class="supteam__body"><span class="supteam__name">' + e(m.name) + '</span><span class="supteam__meta">' + st + (m.busy ? '<span class="t-sm t-muted">Cleaning ' + e(m.busy) + '</span>' : '') + '</span></span>' +
        '<a class="icon-btn" href="' + HX.wa('Hi ' + m.name.split(' ')[0] + ', ', m.phone) + '" target="_blank" rel="noopener" aria-label="WhatsApp ' + e(m.name) + '">' + ic('whatsapp-logo') + '</a></li>';
    }).join('') + '</ul>';
  }

  function supDayHtml(h) {
    var sp = h.sup;
    var t = HX.today();
    var html = '<div class="dayswitch" role="group" aria-label="Choose a day">' + [[HX.addDays(t, -1), 'Yesterday'], [t, 'Today'], [HX.addDays(t, 1), 'Tomorrow']].map(function (x) {
      var on = x[0] === h.date;
      return '<button type="button" class="chip' + (on ? ' is-on' : '') + '" aria-pressed="' + on + '" data-day="' + x[0] + '">' + x[1] + '</button>';
    }).join('') + '</div>';
    if (!sp.items.length) {
      return html + HX.empty({ icon: 'list-checks', title: h.service_day ? 'No cars on this day' : 'Day off', text: 'The team’s cars for the day appear here.' });
    }
    var counts = { all: sp.items.length, todo: 0, interior: 0, done: 0 };
    sp.items.forEach(function (it) {
      var s = it.visit.status;
      if (s === 'scheduled' || s === 'in_progress') { counts.todo++; }
      if (s === 'done' || s === 'absent') { counts.done++; }
      if (it.visit.interior_due) { counts.interior++; }
    });
    html += '<div class="chips" role="group" aria-label="Filter cars" style="margin-bottom:var(--s3)">' + [['all', 'All'], ['todo', 'To do'], ['interior', 'Interior'], ['done', 'Done']].map(function (x) {
      var on = S.filter === x[0];
      return '<button type="button" class="chip' + (on ? ' is-on' : '') + '" aria-pressed="' + on + '" data-jobfilter="' + x[0] + '">' + x[1] + ' <span class="count">' + counts[x[0]] + '</span></button>';
    }).join('') + '</div>';
    return html + '<div class="joblist" aria-label="Cars for ' + e(f.dateLong(h.date)) + '">' + sp.items.map(function (it, i) { return jobHtml(it, i, false); }).join('') + '</div>';
  }

  function supCarsHtml(sp) {
    if (!sp.cars.length) { return HX.empty({ icon: 'car', title: 'No cars yet', text: 'Cars the office gives this team appear here.' }); }
    return '<label class="supsearch"><span class="sr-only">Find a car</span>' + ic('magnifying-glass', 'ic--s') + '<input class="input" type="search" placeholder="Plate, car or customer" data-sup-q></label>' +
      '<ul class="supcars" aria-label="All cars of the team">' + sp.cars.map(function (c) {
        return '<li class="supcar" data-q="' + e((c.plate + ' ' + c.name + ' ' + c.customer).toLowerCase()) + '"><span class="supcar__time">' + e(c.slot_label) + '</span>' +
          '<span class="supcar__body"><span class="supcar__top">' + HX.plate(c.plate) + '<span class="t-strong">' + e(c.name) + '</span></span>' +
          '<span class="supcar__meta">' + e([c.details, c.customer, c.parking].filter(Boolean).join(', ')) + '</span>' +
          '<span class="supcar__meta">' + ic('steering-wheel', 'ic--s') + ' Interior: ' + c.interior_used + ' of ' + c.interior_quota + ' this month' + (c.interior_next ? ', next ' + e(relMid(c.interior_next)) : '') + '</span></span></li>';
      }).join('') + '</ul><p class="t-sm t-muted" data-sup-none hidden>No car matches.</p>';
  }

  function supReviewsHtml(sp, t) {
    var html = '<p class="t-sm t-muted" style="margin-bottom:12px">Last 30 days: ' + (t.rating ? t.rating.toFixed(1) + ' average from ' + HX.plural(t.ratings, 'rating') + (t.ratings > sp.reviews.length ? '. The newest ' + sp.reviews.length + ' are below' : '') : 'no ratings yet') + '.</p>';
    if (!sp.reviews.length) { return html; }
    return html + '<ul class="suplist" aria-label="Reviews">' + sp.reviews.map(function (r) {
      return '<li class="suplist__row' + (r.rating <= 2 ? ' is-low' : '') + '"><div class="suplist__head">' + HX.stars(r.rating) + '<span class="t-sm t-muted">' + e(f.relDay(r.date)) + '</span></div>' +
        '<p class="suplist__title">' + HX.plate(r.plate) + (r.by ? '<span class="t-sm t-muted">Cleaned by ' + e(r.by) + '</span>' : '') + '</p>' + (r.note ? '<p class="suplist__text">“' + e(r.note) + '”</p>' : '') + '</li>';
    }).join('') + '</ul>';
  }

  function supComplaintsHtml(sp) {
    if (!sp.complaints.length) { return '<p class="t-sm t-muted">No complaints about this team in the last 60 days.</p>'; }
    return '<ul class="suplist" aria-label="Complaints">' + sp.complaints.map(function (k) {
      var open = k.status === 'open';
      return '<li class="suplist__row' + (open ? ' is-low' : '') + '"><div class="suplist__head"><span class="pill ' + (open ? 'pill--stop' : 'pill--go') + '">' + (open ? 'Open' : 'Resolved') + '</span><span class="t-sm t-muted">' + e(f.ago(k.created_at)) + '</span></div>' +
        '<p class="suplist__title">' + HX.plate(k.plate) + '<span class="t-sm t-muted">' + e(k.customer) + (k.clean_date ? ', clean on ' + e(f.date(k.clean_date)) : '') + '</span></p>' +
        '<p class="suplist__text">' + e(k.text) + '</p>' + (k.employee ? '<p class="t-sm t-muted">About ' + e(k.employee) + '</p>' : '') +
        (!open ? '<p class="t-sm t-muted">Resolved ' + e(f.ago(k.resolved_at)) + (k.resolved_by === 'admin' ? ' by HEXAGON' : ' by the customer') + (k.resolution_note ? ': ' + e(k.resolution_note) : '') + '</p>' : '') + '</li>';
    }).join('') + '</ul>';
  }

  function supPanelHtml(h) {
    var sp = h.sup;
    var t = sp.teams.filter(function (x) { return x.id === sp.team_id; })[0];
    if (S.supTab === 'cars') { return supCarsHtml(sp); }
    if (S.supTab === 'reviews') { return supReviewsHtml(sp, t); }
    if (S.supTab === 'complaints') { return supComplaintsHtml(sp); }
    return supDayHtml(h);
  }

  /** The supervisor's Teams screen: their own shift, a team picker, then the chosen team. */
  function renderSupervisor(h, $view, quiet) {
    var sp = h.sup;
    var $tab = $('[data-tab="today"]');
    $tab.find('use').attr('href', '#i-users-three');
    $tab.contents().filter(function () { return this.nodeType === 3 && this.nodeValue.trim(); }).last().replaceWith('Teams');
    var tot = { total: 0, done: 0, absent: 0, left: 0, interior: 0 };
    sp.teams.forEach(function (x) { Object.keys(tot).forEach(function (k) { tot[k] += x.day[k]; }); });
    h.counts = tot;
    var html = '<h1 class="sr-only">Your teams</h1>' + shiftHtml(h);
    if (!sp.teams.length) {
      html += '<div style="margin-top:var(--s5)">' + HX.empty({ icon: 'users-three', title: 'No teams under you yet', text: 'HEXAGON chooses which areas and teams you look after. They appear here once they are set.' }) + '</div>' + HX.credit();
      $view.html(html);
      HX.reveal($view);
      HX.animateRings($view);
      return;
    }
    var t = sp.teams.filter(function (x) { return x.id === sp.team_id; })[0] || sp.teams[0];
    S.supTeam = t.id;
    html += '<section class="supteams" aria-labelledby="supteams-t"><h2 class="section__title" id="supteams-t">Your teams</h2><div class="supteams__list" role="group" aria-label="Choose a team">' + sp.teams.map(function (x) {
      var on = x.id === t.id;
      return '<button type="button" class="supchip' + (on ? ' is-on' : '') + '" aria-pressed="' + on + '" data-sup-team="' + x.id + '"><span class="supchip__name">' + e(x.name) + '</span><span class="supchip__meta">' + e((x.site || 'No area') + ', ' + x.cars + ' cars') + '</span>' +
        (x.open_complaints ? '<span class="supchip__flag">' + HX.plural(x.open_complaints, 'complaint') + '</span>' : '') + '</button>';
    }).join('') + '</div></section>';
    var dayWord = h.is_today ? 'done today' : 'done ' + f.relDay(h.date).toLowerCase();
    html += '<section class="card supsum" data-reveal aria-labelledby="supsum-t"><div class="card__head"><h2 class="card__title" id="supsum-t">' + e(t.name) + '</h2>' + (t.site ? '<span class="pill pill--line">' + ic('map-pin', 'ic--s') + e(t.site) + '</span>' : '') + '</div>' +
      '<div class="supsum__stats">' + supStat(t.cars + '<small> / ' + sp.max_cars + '</small>', 'cars') + supStat((t.day.done + t.day.absent) + '<small> / ' + t.day.total + '</small>', dayWord) +
      supStat(String(t.day.interior), 'interior') + supStat(t.rating ? t.rating.toFixed(1) : '–', 'rating, 30 days') + '</div>' + supMembersHtml(sp.members) + '</section>';
    var openK = sp.complaints.filter(function (k) { return k.status === 'open'; }).length;
    var tabs = [['day', 'Cars by day', ''], ['cars', 'All cars', sp.cars.length], ['reviews', 'Reviews', t.ratings], ['complaints', 'Complaints', openK || '']];
    html += '<div class="chips suptabs" role="group" aria-label="Show">' + tabs.map(function (x) {
      var on = S.supTab === x[0];
      return '<button type="button" class="chip' + (on ? ' is-on' : '') + '" aria-pressed="' + on + '" data-sup-tab="' + x[0] + '">' + x[1] + (x[2] !== '' ? ' <span class="count">' + x[2] + '</span>' : '') + '</button>';
    }).join('') + '</div>';
    html += '<div class="suppanel" data-sup-panel>' + supPanelHtml(h) + '</div>' + HX.credit();
    $view.html(html);
    applyFilter($view);
    HX.reveal($view);
    if (quiet) { $view.find('[data-reveal]').addClass('is-in'); $view.find('.rise').removeClass('rise'); }
    HX.animateRings($view);
  }

  $(d).on('click', '[data-sup-team]', function () {
    var id = +$(this).data('sup-team');
    if (id === S.supTeam) { return; }
    S.supTeam = id;
    HX.store.set('hx-sup-team', String(id));
    $('#view [data-sup-panel], #view .supsum').css('opacity', 0.5);
    loadToday(false);
  });

  $(d).on('click', '[data-sup-tab]', function () {
    S.supTab = $(this).data('sup-tab');
    $('[data-sup-tab]').removeClass('is-on').attr('aria-pressed', 'false');
    $(this).addClass('is-on').attr('aria-pressed', 'true');
    var $p = $('#view [data-sup-panel]').html(supPanelHtml(S.home));
    applyFilter($('#view'));
    $p.find('.rise').removeClass('rise');
  });

  $(d).on('input', '[data-sup-q]', function () {
    var q = this.value.trim().toLowerCase();
    var shown = 0;
    $('#view .supcar').each(function () {
      var hit = !q || String($(this).data('q')).indexOf(q) > -1;
      $(this).prop('hidden', !hit);
      if (hit) { shown++; }
    });
    $('#view [data-sup-none]').prop('hidden', shown > 0);
  });

  function replaceItem(item) {
    S.home.items = S.home.items.map(function (x) { return x.visit.id === item.visit.id ? item : x; });
    if (item.visit.status === 'in_progress') { S.home.active_visit = item.visit.id; } else if (S.home.active_visit === item.visit.id) { S.home.active_visit = null; }
    loadToday(true);
  }

  function celebrate(sh, item) {
    var left = S.home.items.filter(function (x) { return (x.visit.status === 'scheduled' || x.visit.status === 'in_progress') && x.visit.id !== item.visit.id; });
    var next = left[0];
    sh.$body.html('<div class="burst"><span class="burst__icon">' + ic('check-bold') + '</span><h3 class="t-h2">' + e(item.car.plate) + ' is done</h3><p class="t-2">The customer now has the before and after photos.</p></div>' +
      (next ? '<div class="card card--flat" style="margin-top:18px"><p class="t-sm t-muted">Next car</p><div style="display:flex;align-items:center;gap:10px;margin-top:6px">' + HX.plate(next.car.plate) + '<strong style="white-space:nowrap">' + e(next.visit.slot_label) + '</strong><span class="t-muted truncate">' + e(next.car.parking || '') + '</span></div><button type="button" class="btn btn--block" style="margin-top:14px" data-next="' + next.visit.id + '">Open next car<span class="btn__end">' + ic('arrow-right', 'ic--s') + '</span></button></div>' :
        '<p class="t-strong t-go" style="text-align:center;margin-top:12px">That was the last car on today’s list.</p>'));
    if (navigator.vibrate) { try { navigator.vibrate([20, 60, 30]); } catch (ex) { /* no-op */ } }
    HX.keepFocus(sh);
    sh.$body.find('[data-next]').on('click', function () {
      var nid = +$(this).data('next');
      sh.close();
      setTimeout(function () { openJob(nid); }, 460);
    });
  }

  /** Take a photo, show it for a check, then upload it. Resolves with the file id. */
  function capture(sh, kind, plate, label) {
    return HX.photo.take(HX.photo.stamp(plate, label)).then(function (shot) {
      return new Promise(function (resolve, reject) {
        var $body = sh.$body;
        var saved = $body.children().detach();
        $body.html('<p class="t-strong" style="margin-bottom:10px">' + e(label) + ' photo</p><div class="photo-preview"><img src="' + shot.url + '" alt="' + e(label) + ' photo preview"></div>' +
          '<div class="progress" style="margin-top:14px" hidden><div class="progress__bar"></div></div><p class="t-sm t-muted" data-upmsg style="margin-top:8px"></p>' +
          '<div class="row-2" style="margin-top:14px"><button type="button" class="btn btn--ghost" data-retake>' + ic('camera', 'ic--s') + 'Retake</button><button type="button" class="btn btn--go" data-use>' + ic('check', 'ic--s') + 'Use photo</button></div>');
        $body.find('[data-retake]').on('click', function () {
          $body.empty().append(saved);
          capture(sh, kind, plate, label).then(resolve, reject);
        });
        $body.find('[data-use]').on('click', function () {
          var $btn = $(this);
          $body.find('.progress').prop('hidden', false);
          $body.find('[data-retake]').prop('disabled', true);
          var p = HX.upload(kind, shot.blob, function (pct) {
            $body.find('.progress__bar').css('transform', 'scaleX(' + pct + ')');
            $body.find('[data-upmsg]').text(pct < 1 ? 'Sending photo… ' + Math.round(pct * 100) + '%' : 'Saving…');
          });
          HX.busy($btn, p).then(function (r) { URL.revokeObjectURL(shot.url); resolve(r.id); }, function (err) {
            $body.find('[data-upmsg]').addClass('t-stop').text(err.message);
            $body.find('[data-retake]').prop('disabled', false);
          });
        });
      });
    }, function () { return Promise.reject(new Error('cancelled')); });
  }

  /* The camera must open straight from the tap (phones block it otherwise), so the photo check screen is the confirmation. */
  function markAbsent(sh, it) {
    capture(sh, 'absent', it.car.plate, 'Car not here').then(function (fileId) {
      return HX.post('e.visit_absent', { visit_id: it.visit.id, photo_id: fileId });
    }).then(function (r) {
      replaceItem(r.item);
      HX.toast(it.car.plate + ' marked not here', { type: 'go', text: 'The customer has been told.' });
      renderJob(sh, r.item);
    }, function (err) {
      if (err && err.message && err.message !== 'cancelled') { HX.toast(err.message, { type: 'stop' }); }
      renderJob(sh, findItem(it.visit.id) || it);
    });
  }

  function recommendPressure(it) {
    var photoId = null;
    var sh = HX.sheet({
      title: 'Recommend a pressure wash',
      body: '<form novalidate><p class="t-2" style="margin-bottom:14px">For heavy mud or dirt a daily wipe can’t remove safely. The customer gets your note and our partner discounts.</p>' +
        '<div class="field"><span class="label">What did you see?</span><div class="reason-chips">' + ['Heavy mud after rain', 'Mud on the lower doors and wheel arches', 'Thick dust layer', 'Bird droppings dried hard'].map(function (r) { return '<button type="button" class="chip" data-note="' + e(r) + '">' + e(r) + '</button>'; }).join('') + '</div>' +
        '<textarea class="textarea" name="note" maxlength="300" style="margin-top:10px" placeholder="Describe it in a few words"></textarea></div>' +
        '<div class="field" style="margin-top:14px"><span class="label">Photo <span class="t-muted">(optional)</span></span><div data-photo-slot><button type="button" class="btn btn--soft btn--block" data-pphoto>' + ic('camera', 'ic--s') + 'Add a photo</button></div></div></form>',
      foot: '<button type="button" class="btn btn--ghost" data-close>Cancel</button><button type="button" class="btn" data-send>Send to customer</button>'
    });
    sh.$el.on('click', '[data-note]', function () { sh.$el.find('[name="note"]').val($(this).data('note')); sh.$el.find('[data-note]').removeClass('is-on'); $(this).addClass('is-on'); });
    sh.$el.on('click', '[data-pphoto]', function () {
      HX.photo.take(HX.photo.stamp(it.car.plate, 'Pressure wash')).then(function (shot) {
        var $slot = sh.$el.find('[data-photo-slot]').html('<div class="photo-preview"><img src="' + shot.url + '" alt="Photo of the dirt"></div><div class="progress" style="margin-top:10px"><div class="progress__bar"></div></div>');
        return HX.upload('pressure', shot.blob, function (pct) { $slot.find('.progress__bar').css('transform', 'scaleX(' + pct + ')'); });
      }).then(function (r) { photoId = r.id; sh.$el.find('.progress').fadeOut(); }, function (err) { if (err && err.message !== 'No photo taken.') { HX.toast(err.message, { type: 'stop' }); } });
    });
    sh.$el.on('click', '[data-send]', function () {
      var $form = sh.$body.find('form');
      HX.clearErrors($form);
      var p = HX.post('e.pressure', { visit_id: it.visit.id, note: $form.find('[name="note"]').val(), photo_id: photoId }, { quiet: true });
      HX.busy(this, p).then(function (r) { sh.close(); HX.toast('Recommendation sent', { type: 'go', text: r.message }); loadToday(true); }, function (err) { HX.showError($form, err); });
    });
  }

  /* ============================== CLOCK ============================== */

  function locate() {
    return new Promise(function (resolve, reject) {
      if (!navigator.geolocation) { reject(new Error('This phone can’t share its location with the app.')); return; }
      navigator.geolocation.getCurrentPosition(function (pos) {
        resolve({ lat: pos.coords.latitude, lng: pos.coords.longitude, acc: pos.coords.accuracy });
      }, function (err) {
        var msg = err.code === 1 ? 'Location is blocked. Allow location for this app in your phone settings, then try again.' :
          err.code === 3 ? 'Finding your location took too long. Step into the open and try again.' : 'Your location isn’t available right now. Turn on location and try again.';
        reject(new Error(msg));
      }, { enableHighAccuracy: true, timeout: 20000, maximumAge: 0 });
    });
  }

  function clockPanelHtml(type, site) {
    return '<div class="radar" data-radar><span class="radar__ring"></span><span class="radar__ring"></span><span class="radar__ring"></span><span class="radar__sweep"></span>' +
      '<button type="button" class="radar__btn' + (type === 'out' ? ' radar__btn--out' : '') + '" data-clock-go="' + type + '">' + ic(type === 'in' ? 'fingerprint' : 'sign-out') + '<span>' + (type === 'in' ? 'Clock in' : 'Clock out') + '</span></button></div>' +
      '<p class="clockcard__title">' + (site ? e(site.name) : 'No location allotted') + '</p>' +
      '<p class="clockcard__sub">' + (site ? 'Be within ' + (+site.radius) + ' m of this location.' : 'Ask your supervisor to allot your location.') + '</p>' +
      '<p class="clockcard__msg" data-clock-msg aria-live="polite"></p>';
  }

  function runClock($root, type, onDone) {
    var $radar = $root.find('[data-radar]').addClass('is-scanning');
    var $msg = $root.find('[data-clock-msg]').removeClass('is-stop is-go').text('Checking your location…');
    var $btn = $root.find('[data-clock-go]').prop('disabled', true);
    locate().then(function (pos) {
      $msg.text('Location found (about ' + Math.round(pos.acc) + ' m). Confirming…');
      return HX.post('e.clock', { type: type, lat: pos.lat, lng: pos.lng, acc: pos.acc }, { quiet: true });
    }).then(function (r) {
      $radar.removeClass('is-scanning');
      $msg.addClass('is-go').text(r.message);
      if (navigator.vibrate) { try { navigator.vibrate([15, 40, 25]); } catch (ex) { /* no-op */ } }
      HX.toast(type === 'in' ? 'Clocked in' : 'Clocked out', { type: 'go', text: r.message });
      setTimeout(onDone, 900);
    }, function (err) {
      $radar.removeClass('is-scanning');
      $btn.prop('disabled', false);
      $msg.addClass('is-stop').text(err.message);
    });
  }

  function openClockSheet(type) {
    var site = S.home && S.home.site;
    var sh = HX.sheet({ title: type === 'in' ? 'Clock in' : 'Clock out', body: '<div class="stage clockcard">' + clockPanelHtml(type, site) + '</div>' });
    sh.$el.on('click', '[data-clock-go]', function () {
      runClock(sh.$el, type, function () { sh.close(); loadToday(true); });
    });
  }

  function viewClock(arg, $view) {
    $view.html('<div class="view-head"><h1 class="t-h1">Clock</h1><p>Clock in and out from your allotted location.</p></div>' + HX.skeleton('stage'));
    Promise.all([S.home && S.home.is_today ? Promise.resolve(S.home) : HX.get('e.home'), HX.get('e.attendance', { month: S.attMonth || '' })]).then(function (res) {
      var h = res[0];
      var a = res[1];
      if (h.is_today) { S.home = h; }
      var c = h.clock;
      var html = '<div class="view-head"><h1 class="t-h1">Clock</h1><p>Clock in and out from your allotted location.</p></div><div class="stack-lg">';
      if (c.status === 'done') {
        html += '<div class="stage-shell" data-reveal><section class="stage clockcard"><span class="burst__icon" style="margin:0 auto;width:64px;height:64px">' + ic('check-bold') + '</span><p class="clockcard__title">Shift complete</p><p class="clockcard__sub">' + e(f.time(c.in_at)) + ' to ' + e(f.time(c.out_at)) + '</p></section></div>';
      } else {
        html += '<div class="stage-shell" data-reveal><section class="stage clockcard" data-clockpanel>' + clockPanelHtml(c.status === 'in' ? 'out' : 'in', h.site) + (c.status === 'in' ? '<p class="clockcard__sub">On shift since ' + e(f.time(c.in_at)) + '</p>' : '') + '</section></div>';
      }
      html += '<div class="metrics" data-reveal><div class="metric"><span class="metric__value" data-count="' + a.days + '">0</span><span class="metric__label">Days this month</span></div><div class="metric"><span class="metric__value" data-count="' + a.washes + '">0</span><span class="metric__label">Cars cleaned</span></div><div class="metric"><span class="metric__value">' + (a.rating_avg ? a.rating_avg.toFixed(1) : '–') + '</span><span class="metric__label">Rating (' + a.rating_count + ')</span></div></div>';
      html += '<section data-reveal><div class="section__head"><h2 class="section__title">' + e(f.month(a.month)) + '</h2><span class="t-sm t-muted">' + e(f.minutes(a.minutes)) + ' in total</span></div>';
      if (!a.items.length) {
        html += HX.empty({ icon: 'clock', title: 'No clock-ins yet this month', text: 'Your times will show here after you clock in.' });
      } else {
        html += '<div class="card" style="padding:4px 16px"><div class="list">' + a.items.map(function (r) {
          return '<div class="list-row att-row"><span class="list-row__icon">' + ic(r.late ? 'warning' : 'calendar-check') + '</span><span class="list-row__body"><span class="list-row__title" style="display:block">' + e(f.relDay(r.date)) + '</span><span class="list-row__meta">' + e(r.site || '') + (r.late ? ' &middot; <span class="t-amber">Late start</span>' : '') + '</span></span><span class="list-row__end att-row__end"><span class="att-row__times">' + e(f.time(r.in_at)) + ' to ' + (r.out_at ? e(f.time(r.out_at)) : '…') + '</span><span class="t-xs">' + e(r.minutes ? f.minutes(r.minutes) : 'Open') + '</span></span></div>';
        }).join('') + '</div></div>';
      }
      html += '</section></div>' + HX.credit();
      $view.html(html);
      HX.reveal($view);
      HX.countUp($view);
      $view.find('[data-clock-go]').on('click', function () {
        runClock($view.find('[data-clockpanel]'), $(this).data('clock-go'), function () { S.home = null; viewClock(arg, $view); });
      });
    }, retry($view, function () { viewClock(arg, $view); }));
  }

  /* ============================== DAY OFF ============================== */

  function viewLeave(arg, $view) {
    $view.html('<div class="view-head"><h1 class="t-h1">Day off</h1><p>Ask at least a week ahead.</p></div>' + HX.skeleton(3));
    HX.get('e.leave_list').then(function (r) {
      var html = '<div class="view-head"><h1 class="t-h1">Day off</h1><p>Requests need ' + r.notice_days + ' days’ notice, so your team can be covered.</p></div><div class="stack-lg">';
      html += '<form class="card" data-reveal novalidate id="leave-form"><h2 class="card__title" style="margin-bottom:14px">Request a day off</h2>' +
        '<div class="field"><label class="label" for="lv-date">Date</label><input class="input" id="lv-date" name="date" type="date" min="' + e(r.earliest) + '" value="' + e(r.earliest) + '" required><p class="field__hint">Earliest: ' + e(f.dateLong(r.earliest)) + '. Sundays are already off.</p></div>' +
        '<div class="field"><label class="label" for="lv-reason">Reason <span class="t-muted">(optional)</span></label><input class="input" id="lv-reason" name="reason" maxlength="300" placeholder="For example: family wedding"></div>' +
        '<button type="submit" class="btn btn--block" style="margin-top:18px">' + ic('paper-plane-tilt', 'ic--s') + 'Send request</button></form>';
      html += '<section data-reveal><div class="section__head"><h2 class="section__title">Your requests</h2></div>';
      if (!r.items.length) {
        html += HX.empty({ icon: 'calendar-x', title: 'No requests yet', text: 'Requests you send show up here with their status.' });
      } else {
        var pills = { pending: '<span class="pill pill--amber">Waiting</span>', approved: '<span class="pill pill--go">Approved</span>', declined: '<span class="pill pill--stop">Declined</span>', withdrawn: '<span class="pill">Withdrawn</span>' };
        html += '<div class="card" style="padding:4px 16px"><div class="list">' + r.items.map(function (l) {
          return '<div class="list-row"><span class="list-row__icon">' + ic('calendar-x') + '</span><span class="list-row__body"><span class="list-row__title" style="display:block">' + e(f.dateLong(l.date)) + '</span><span class="list-row__meta">' + e(l.reason || 'No reason given') + (l.admin_note ? '<br>Supervisor: ' + e(l.admin_note) : '') + '</span></span><span class="list-row__end">' + (pills[l.status] || '') +
            (l.status === 'pending' ? '<button type="button" class="icon-btn icon-btn--bare" data-withdraw="' + l.id + '" aria-label="Withdraw request for ' + e(f.date(l.date)) + '">' + ic('x', 'ic--s') + '</button>' : '') + '</span></div>';
        }).join('') + '</div></div>';
      }
      html += '</section></div>' + HX.credit();
      $view.html(html);
      HX.reveal($view);
      $view.find('#leave-form').on('submit', function (ev) {
        ev.preventDefault();
        HX.submit($(this), 'e.leave_create').then(function (res) { HX.toast('Request sent', { type: 'go', text: res.message }); viewLeave(arg, $view); }, function () {});
      });
      $view.find('[data-withdraw]').on('click', function () {
        var id = $(this).data('withdraw');
        HX.confirm({ title: 'Withdraw this request?', text: 'You can send a new one later.', ok: 'Withdraw', danger: true }).then(function (yes) {
          if (yes) { HX.post('e.leave_cancel', { id: id }).then(function () { HX.toast('Request withdrawn', { type: 'go' }); viewLeave(arg, $view); }); }
        });
      });
    }, retry($view, function () { viewLeave(arg, $view); }));
  }

  /* ============================== PROFILE ============================== */

  function viewProfile(arg, $view) {
    $view.html('<div class="view-head"><h1 class="t-h1">Profile</h1></div>' + HX.skeleton(4));
    HX.get('e.profile').then(function (p) {
      var u = p.user;
      var police = {
        verified: ['police--verified', 'shield-check', 'Police-verified', p.police.date ? 'Verified on ' + f.dateYear(p.police.date) + (p.police.ref ? ', certificate ' + p.police.ref : '') : 'Background check complete'],
        pending: ['police--pending', 'clock-countdown', 'Verification in progress', 'HEXAGON is completing your police verification.'],
        expired: ['police--expired', 'warning', 'Verification expired', 'Please renew your police certificate with your supervisor.']
      }[p.police.status] || ['police--pending', 'clock-countdown', 'Verification in progress', ''];
      var html = '<div class="view-head"><h1 class="t-h1">Profile</h1></div><div class="stack-lg">';
      html += '<div class="card" data-reveal><div style="display:flex;gap:16px;align-items:center">' + HX.avatar(u.name, p.photo, 'avatar--lg', p.police.status === 'verified') + '<div style="min-width:0"><div class="t-h3">' + e(u.name) + '</div><div class="t-sm t-muted">' + e(p.title) + (p.code ? ' &middot; ' + e(p.code) : '') + '</div><div class="t-sm t-muted">' + e(u.phone_local) + '</div></div></div></div>';
      html += '<div class="police ' + police[0] + '" data-reveal><span class="police__icon">' + ic(police[1], 'ic--l') + '</span><div><p class="t-strong">' + e(police[2]) + '</p><p class="t-sm t-2">' + e(police[3]) + '</p>' + (p.police.doc ? '<a class="t-sm t-strong" href="' + e(p.police.doc) + '" target="_blank" rel="noopener">View certificate</a>' : '') + '</div></div>';
      html += '<div class="card" data-reveal><h2 class="card__title" style="margin-bottom:14px">Personal details</h2><dl class="kv">' +
        [['Staff ID', p.code], [p.kind === 'supervisor' ? 'Teams you look after' : 'Team', p.team], [p.kind === 'supervisor' ? 'Your areas' : 'Location', p.site], ['Joined', p.join_date ? f.dateYear(p.join_date) : null], ['CNIC', p.cnic], ['Date of birth', p.dob ? f.dateYear(p.dob) : null], ['Address', p.address], ['Emergency contact', p.emergency.name ? p.emergency.name + (p.emergency.phone ? ', ' + p.emergency.phone : '') : null]]
          .map(function (r) { return '<dt>' + e(r[0]) + '</dt><dd>' + e(r[1] || 'Not added') + '</dd>'; }).join('') +
        '</dl><p class="t-sm t-muted" style="margin-top:14px">Something wrong? Tell your supervisor and they’ll update it.</p></div>';
      html += '<div class="card" data-reveal><div class="card__head"><h2 class="card__title">Pay</h2>' + (p.advances_total ? '<span class="pill pill--amber">Advances ' + e(f.money(p.advances_total)) + '</span>' : '') + '</div>';
      if (p.pay && p.pay.breakdown) {
        var pb = p.pay.breakdown;
        html += '<div class="paysum"><div><p class="paysum__label">' + e(f.month(p.pay.month)) + (p.pay.status === 'paid' ? ', paid' : ', so far') + '</p><p class="paysum__net">' + e(f.money(p.pay.net)) + '</p></div></div>' +
          '<p class="t-sm t-muted" style="margin-bottom:10px">' + pb.counts.cars + ' cars and ' + HX.plural(pb.counts.reviews, 'positive review') + (pb.deductions ? ', less ' + e(f.money(pb.deductions)) + ' in deductions' : '') + '.</p>' +
          '<details class="paydetails"><summary>See the breakdown</summary>' + HX.payLinesHtml(pb) + '</details><hr class="divider">';
      }
      if (p.pay && p.pay.breakdown) {
        // Advances are in the breakdown above.
      } else if (p.advances.length) {
        html += '<p class="t-sm t-muted" style="margin-bottom:6px">Advances this month, deducted from this month’s pay:</p><div class="list">' + p.advances.map(function (a) { return '<div class="list-row" style="min-height:48px"><span class="list-row__body"><span class="list-row__title" style="display:block">' + e(f.money(a.amount)) + '</span><span class="list-row__meta">' + e(f.date(a.date)) + (a.note ? ', ' + e(a.note) : '') + '</span></span></div>'; }).join('') + '</div>';
      } else {
        html += '<p class="t-sm t-muted">No advances this month.</p>';
      }
      if (p.payslips.length) {
        html += '<hr class="divider"><p class="t-sm t-strong" style="margin-bottom:4px">Recent pay</p><div class="list">' + p.payslips.map(function (s) {
          return '<div class="list-row" style="min-height:52px"><span class="list-row__body"><span class="list-row__title" style="display:block">' + e(f.month(s.month)) + '</span><span class="list-row__meta">Earned ' + e(f.money(+s.salary + +s.bonus)) + (+s.advances ? ' - advances ' + e(f.money(s.advances)) : '') + '</span></span><span class="list-row__end"><strong style="color:var(--ink)">' + e(f.money(s.net)) + '</strong></span></div>';
        }).join('') + '</div>';
      }
      html += '</div>';
      html += '<section data-reveal><div class="section__head"><h2 class="section__title">Settings</h2></div><div class="card" style="padding:4px 16px"><div class="list">' +
        '<div class="list-row"><span class="list-row__icon">' + ic('bell') + '</span><span class="list-row__body"><span class="list-row__title" style="display:block">Phone notifications</span><span class="list-row__meta" data-push-meta>Morning list, schedule changes, day-off replies</span></span><button type="button" class="switch" role="switch" aria-checked="false" aria-label="Phone notifications" data-push-switch></button></div>' +
        '<div class="list-row"><span class="list-row__icon">' + ic('moon') + '</span><span class="list-row__body"><span class="list-row__title">Appearance</span></span></div>' +
        '<div style="padding:0 0 14px"><div class="seg" data-theme-seg><button type="button" class="seg__btn" data-value="auto" aria-pressed="' + (HX.theme.get() === 'auto') + '">Automatic</button><button type="button" class="seg__btn" data-value="light" aria-pressed="' + (HX.theme.get() === 'light') + '">Light</button><button type="button" class="seg__btn" data-value="dark" aria-pressed="' + (HX.theme.get() === 'dark') + '">Dark</button></div></div>' +
        '<button type="button" class="list-row" data-password><span class="list-row__icon">' + ic('lock-key') + '</span><span class="list-row__body"><span class="list-row__title">Change password</span></span><span class="list-row__end">' + ic('caret-right', 'ic--s') + '</span></button>' +
        '<a class="list-row" href="' + HX.wa('Hi, this is ' + u.name + ' (' + (p.code || 'staff') + '). I need help.') + '" target="_blank" rel="noopener"><span class="list-row__icon">' + ic('whatsapp-logo') + '</span><span class="list-row__body"><span class="list-row__title" style="display:block">Message the office</span><span class="list-row__meta">' + e(p.business.phone) + '</span></span><span class="list-row__end">' + ic('arrow-up-right', 'ic--s') + '</span></a>' +
        '</div></div></section>';
      html += '<button type="button" class="btn btn--danger btn--block" data-signout>' + ic('sign-out') + 'Sign out</button></div>' + HX.credit();
      $view.html(html);
      HX.reveal($view);
      var $seg = $view.find('[data-theme-seg]');
      HX.seg($seg);
      $seg.on('seg:change', function (ev, v) { HX.theme.set(v); });
      var $sw = $view.find('[data-push-switch]');
      HX.push.status().then(function (st) {
        $sw.attr('aria-checked', st === 'on' ? 'true' : 'false');
        if (st === 'unsupported') { $view.find('[data-push-meta]').text('This browser can’t show phone notifications. On iPhone, add HEXAGON to your Home Screen first.'); $sw.prop('disabled', true).css('opacity', 0.4); }
        if (st === 'denied') { $view.find('[data-push-meta]').text('Blocked in browser settings. Allow notifications for this site.'); }
      });
      $sw.on('switch:change', function (ev, on) {
        (on ? HX.push.enable() : HX.push.disable()).then(function () { HX.toast(on ? 'Notifications are on' : 'Notifications are off', { type: 'go' }); }, function (err) {
          $sw.attr('aria-checked', on ? 'false' : 'true');
          HX.toast(err.message, { type: 'stop' });
        });
      });
    }, retry($view, function () { viewProfile(arg, $view); }));
  }

  $(d).on('click', '[data-signout]', function () {
    HX.confirm({ title: 'Sign out?', text: 'Clock out first if your shift is over.', ok: 'Sign out', danger: true }).then(function (yes) { if (yes) { HX.signOut(); } });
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
      HX.busy(sh.$foot.find('[data-save]'), HX.submit(sh.$body.find('form'), 'auth.password')).then(function () { sh.close(); HX.toast('Password changed', { type: 'go' }); }, function () {});
    };
    sh.$el.on('click', '[data-save]', save).on('submit', 'form', function (ev) { ev.preventDefault(); save(); });
  });
})(window, document, jQuery);
