/* HEXAGON admin: one area's daily timetable. Free places per time, assigning cars, adding customers there. */
(function (w, d, $) {
  'use strict';

  var e = HX.esc;
  var ic = HX.icon;
  var A = w.HXA;
  var S = { freeOnly: false };

  function timeParts(label) {
    var m = /^(\d+:\d+)\s*(am|pm)$/.exec(label);
    return m ? '<span class="slotrow__hm">' + m[1] + '</span><span class="slotrow__ap">' + m[2] + '</span>' : e(label);
  }

  function meter(used, cap) {
    var out = '';
    for (var i = 0; i < cap; i++) { out += '<span class="slotrow__dot' + (i < used ? ' is-used' : '') + '"></span>'; }
    return '<span class="slotrow__dots" aria-hidden="true">' + out + '</span>';
  }

  /** A car in the timetable: plate and first name; screen readers also hear the full name and what the button does. */
  function carChip(c) {
    var parts = c.customer.split(' ');
    return '<button type="button" class="slotcar" data-slot-car="' + c.id + '">' + e(c.plate) + '<span class="slotcar__who">' + e(parts[0]) + '<span class="sr-only">' + e(parts.length > 1 ? ' ' + parts.slice(1).join(' ') : '') + ', change time</span></span></button>';
  }

  A.routes.location = function (arg, $view) {
    $view.html(A.head('Area', 'Loading the timetable…') + HX.skeleton(5));
    A.get('a.site_slots', { id: arg }).then(function (r) { render(r, $view); }, A.fail($view, function () { A.routes.location(arg, $view); }));
  };

  function render(r, $view) {
    var s = r.site;
    var team = r.teams[0];
    var html = A.head(s.name, (s.address ? e(s.address.replace(/[.\s]+$/, '')) + '. ' : '') + 'Pick a free time to give a customer their daily cleaning slot.',
      '<button type="button" class="btn btn--sm" data-quick="">' + ic('user-plus', 'ic--s') + 'Add customer here</button><a class="btn btn--sm btn--soft" href="#locations">' + ic('arrow-left', 'ic--s') + 'All areas</a>');
    html += '<div class="area-sum">' +
      '<div class="area-sum__item"><span class="area-sum__num">' + r.totals.cars + '</span><span class="area-sum__label">cars</span></div>' +
      '<div class="area-sum__item"><span class="area-sum__num">' + r.totals.free + '</span><span class="area-sum__label">free places</span></div>' +
      '<div class="area-sum__item"><span class="area-sum__num">' + r.slots.length + '</span><span class="area-sum__label">times a day</span></div></div>';
    html += '<section class="panel area-team"><div class="panel__body">' + (team ? '<p class="t-sm t-muted">' + r.teams.map(function (t) { return e(t.name) + ', ' + t.cars + ' of ' + r.team_max_cars + ' cars' + (+t.cars >= r.team_max_cars ? ' (full)' : '') + (t.supervisor ? ', supervisor ' + e(t.supervisor) : ''); }).join('; ') + '. One car every ' + r.slot_minutes + ' minutes for each team.</p><div class="area-team__people">' + (team.members.length ? team.members.map(function (m) {
      return '<a class="area-team__member" href="#employee/' + m.id + '">' + HX.avatar(m.name, m.photo, 'avatar--sm', m.police_status === 'verified') + '<span>' + e(m.name) + '</span></a>';
    }).join('') : '<span class="t-muted">No one in this team yet.</span>') + '</div>' : '<p class="t-sm">No team works here yet. <a href="#locations">Add a team</a> so cars in this area get cleaned.</p>') + '</div></section>';
    html += '<div class="toolbar"><div class="chips" role="group" aria-label="Show times">' +
      '<button type="button" class="chip' + (S.freeOnly ? '' : ' is-on') + '" aria-pressed="' + !S.freeOnly + '" data-free="0">All times</button>' +
      '<button type="button" class="chip' + (S.freeOnly ? ' is-on' : '') + '" aria-pressed="' + S.freeOnly + '" data-free="1">With free places</button></div></div>';
    var rows = r.slots.filter(function (x) { return !S.freeOnly || x.left > 0; });
    // One list per hour: six 10-minute times each.
    var hours = [];
    rows.forEach(function (x) {
      var h = x.slot.slice(0, 2);
      if (!hours.length || hours[hours.length - 1].h !== h) { hours.push({ h: h, rows: [] }); }
      hours[hours.length - 1].rows.push(x);
    });
    var n = 0;
    html += rows.length ? hours.map(function (g) {
      var hr = +g.h;
      var free = g.rows.reduce(function (sum, x) { return sum + x.left; }, 0);
      return '<section class="slothour" aria-labelledby="sh-' + g.h + '"><h3 class="slothour__title" id="sh-' + g.h + '">' + (hr % 12 || 12) + (hr < 12 ? ' am' : ' pm') + '<span>' + (free ? HX.plural(free, 'free place') : 'Full') + '</span></h3><ol class="slots">' + g.rows.map(function (x) {
        return '<li class="slotrow rise' + (x.left ? '' : ' is-full') + '" style="--i:' + Math.min(n++, 12) + '">' +
          '<div class="slotrow__time">' + timeParts(x.label) + '</div>' +
          '<p class="slotrow__state">' + meter(x.used, x.capacity) + '<span>' + (x.capacity > 1 ? (x.left ? x.left + ' of ' + x.capacity + ' free' : 'Full') : (x.left ? 'Free' : 'Taken')) + '</span></p>' +
          (x.cars.length ? '<div class="slotrow__cars">' + x.cars.map(function (c) {
            return carChip(c);
          }).join('') + '</div>' : '') +
          (x.left ? '<button type="button" class="btn btn--sm btn--soft slotrow__add" data-slot-free="' + x.slot + '">' + ic('plus', 'ic--s') + 'Assign<span class="sr-only"> ' + e(x.label) + '</span></button>' : '') + '</li>';
      }).join('') + '</ol></section>';
    }).join('') : HX.empty({ icon: 'clock', title: 'Every time is taken', text: 'A team has one car in each 10-minute time. Add a second team of two to this area for more cars.' });
    if (r.unslotted.length) {
      html += '<section class="panel"><div class="panel__head"><h3 class="panel__title">Cars outside the timetable</h3></div><div class="panel__body"><div class="slotrow__cars">' + r.unslotted.map(function (c) {
        return carChip(c);
      }).join('') + '</div></div></section>';
    }
    $view.html(html);

    var cars = [];
    r.slots.forEach(function (x) { cars = cars.concat(x.cars); });
    cars = cars.concat(r.unslotted);
    var byId = function (id) { return cars.filter(function (c) { return c.id === id; })[0]; };
    $view.find('[data-free]').on('click', function () { S.freeOnly = $(this).data('free') === 1; render(r, $view); });
    $view.find('[data-slot-car]').on('click', function () { carSheet(byId(+$(this).data('slot-car')), r); });
    $view.find('[data-slot-free]').on('click', function () { assignSheet($(this).data('slot-free'), r, cars); });
    $view.find('[data-quick]').on('click', function () { quickAdd(r, ''); });
  }

  /** Time picker for one car: every time with its free places. */
  function slotGrid(r, current, name) {
    return '<div class="slotpick" role="radiogroup" aria-label="Daily time">' + r.slots.map(function (x) {
      var mine = x.slot === current;
      var full = !mine && x.left <= 0;
      return '<label class="slotpick__opt' + (full ? ' is-full' : '') + '"><input type="radio" name="' + name + '" value="' + x.slot + '"' + (mine ? ' checked' : '') + (full ? ' disabled' : '') + '><span><b>' + e(x.label) + '</b><small>' + (mine ? 'Now' : full ? 'Taken' : x.capacity > 1 ? x.left + ' free' : 'Free') + '</small></span></label>';
    }).join('') + '</div>';
  }

  function carSheet(c, r) {
    if (!c) { return; }
    var sh = HX.sheet({
      title: c.plate,
      body: '<div class="slotcar-head">' + (c.photo ? '<img src="' + e(c.photo) + '" alt="" class="slotcar-head__img">' : '') + '<div>' + HX.plate(c.plate) + '<p class="t-strong" style="margin-top:8px">' + e(c.model) + (c.body_label ? '<span class="t-muted" style="font-weight:500">, ' + e(c.body_label) + '</span>' : '') + '</p><p class="t-sm t-muted"><a href="#customer/' + c.customer_id + '">' + e(c.customer) + '</a>' + (c.parking ? ', ' + e(c.parking) : '') + '</p></div></div>' +
        '<p class="label" style="margin:18px 0 10px">Daily cleaning time</p>' + slotGrid(r, c.slot, 'slot') +
        '<p class="field__hint" style="margin-top:10px">The customer and the team are told, and both apps show the new time.</p>',
      foot: '<button type="button" class="btn btn--ghost" data-close>Cancel</button><button type="button" class="btn" data-save>Save time</button>'
    });
    sh.$el.on('click', '[data-save]', function () {
      var slot = sh.$el.find('[name="slot"]:checked').val();
      if (!slot || slot === c.slot) { sh.close(); return; }
      HX.busy(this, HX.post('a.car_slot', { car_id: c.id, slot: slot })).then(function (res) {
        sh.close();
        HX.toast(c.plate + ' moved to ' + res.car.slot_label, { type: 'go', text: 'The customer and the team were told.' });
        HX.router.render();
      });
    });
  }

  /** A free time: give it to a car already in this area, or add a new customer there. */
  function assignSheet(slot, r, cars) {
    var x = r.slots.filter(function (s) { return s.slot === slot; })[0];
    var others = cars.filter(function (c) { return c.slot !== slot; });
    var list = function (q) {
      q = (q || '').toLowerCase().replace(/[\s-]/g, '');
      var hits = others.filter(function (c) { return !q || (c.plate + c.customer).toLowerCase().replace(/[\s-]/g, '').indexOf(q) > -1; }).slice(0, 40);
      return hits.length ? hits.map(function (c) {
        return '<button type="button" class="list-row" data-move="' + c.id + '"><span class="list-row__icon">' + ic('car', 'ic--s') + '</span><span class="list-row__body"><span class="list-row__title" style="display:block">' + e(c.plate) + ', ' + e(c.customer) + '</span><span class="list-row__meta">Now at ' + e((r.slots.filter(function (s) { return s.slot === c.slot; })[0] || {}).label || c.slot) + '</span></span>' + ic('caret-right', 'ic--s') + '</button>';
      }).join('') : '<p class="t-muted t-sm" style="padding:12px 0">No car matches.</p>';
    };
    var sh = HX.sheet({
      title: 'Assign ' + x.label,
      body: '<p class="t-2" style="margin-bottom:14px">' + (x.capacity > 1 ? x.left + ' of ' + x.capacity + ' places free at ' + e(x.label) + '.' : e(x.label) + ' is free.') + '</p>' +
        '<button type="button" class="btn btn--block" data-new>' + ic('user-plus', 'ic--s') + 'New customer at ' + e(x.label) + '</button>' +
        '<p class="label" style="margin:22px 0 8px">Or move a car already in ' + e(r.site.name) + '</p>' +
        '<label class="search" style="margin-bottom:6px"><span class="sr-only">Search cars</span>' + ic('magnifying-glass', 'ic--s') + '<input class="input" type="search" placeholder="Plate or name" data-q></label>' +
        '<div class="list" data-list>' + list('') + '</div>'
    });
    sh.$el.on('input', '[data-q]', function () { sh.$el.find('[data-list]').html(list(this.value)); });
    sh.$el.on('click', '[data-new]', function () { sh.close(); setTimeout(function () { quickAdd(r, slot); }, 300); });
    sh.$el.on('click', '[data-move]', function () {
      var c = others.filter(function (o) { return o.id === +$(this).data('move'); }.bind(this))[0];
      HX.busy(this, HX.post('a.car_slot', { car_id: c.id, slot: slot })).then(function () {
        sh.close();
        HX.toast(c.plate + ' moved to ' + x.label, { type: 'go', text: 'The customer and the team were told.' });
        HX.router.render();
      });
    });
  }

  /** New customer and their car in this area, at a chosen time, in one form. */
  function quickAdd(r, slot) {
    var paidSet = false;
    var first = slot || (r.slots.filter(function (s) { return s.left > 0; })[0] || r.slots[0]).slot;
    A.formSheet({
      title: 'Add customer to ' + r.site.name,
      wide: true,
      body: '<div class="form-grid">' +
        A.field('name', 'Full name', { auto: 'off' }) +
        A.field('phone', 'Mobile number', { type: 'tel', mode: 'tel', placeholder: '0300-1234567', hint: 'They sign in with this number.' }) +
        A.field('email', 'Email', { type: 'email', mode: 'email', optional: true, hint: 'Invoices are emailed here.' }) +
        A.field('sub_start', 'Start date', { type: 'date', value: HX.today(), optional: true }) +
        A.field('sub_end', 'Paid until', { type: 'date', optional: true, span: true, hint: 'Set it if they have paid. The car joins the team’s daily list once a paid-until date is set, or when you mark their first invoice paid.' }) +
        '</div><div class="form-section"><p class="form-section__title">Car</p><div class="form-grid">' +
        A.field('plate', 'Number plate', { placeholder: 'BRT-482' }) +
        A.field('model', 'Make and model', { placeholder: 'Toyota Corolla' }) +
        A.bodyPick('') +
        A.field('color', 'Colour', { optional: true }) +
        A.field('parking', 'Parking spot', { placeholder: 'Basement 2, bay 14', optional: true }) +
        A.field('perfume_id', 'Perfume', { type: 'select', options: [['', 'None']].concat(r.perfumes.map(function (p) { return [p.id, p.name]; })) }) +
        '<div class="span-2">' + A.uploadField('photo', 'Car photo (shown on the cleaners’ list)', null, 'car', 'image/*') + '</div>' +
        '</div></div><div class="form-section"><p class="form-section__title">Daily cleaning time</p><div class="field" data-field="slot">' + slotGrid(r, first, 'slot') +
        '</div><p class="field__hint" style="margin-top:10px">Each 10-minute time takes one car. The customer books their interior cleans in the app, within their monthly allowance.</p></div>',
      save: 'Add customer',
      action: 'a.customer_quick',
      extra: function ($form) {
        var x = { site_id: r.site.id, slot: $form.find('[name="slot"]:checked').val() || '' };
        paidSet = !!$form.find('[name="sub_end"]').val();
        var ph = $form.find('[name="_up_photo"]').val();
        if (ph) { x.photo = +ph; }
        return x;
      },
      done: function (res) {
        HX.toast('Customer added', { type: 'go', text: res.car.plate + ' at ' + res.car.slot_label + ' every day.' + (paidSet ? '' : ' The car joins the team’s list once their first invoice is paid.') });
        HX.router.render();
        setTimeout(function () { A.invite(res.invite, 'Your customer'); }, 300);
      }
    });
  }
})(window, document, jQuery);
