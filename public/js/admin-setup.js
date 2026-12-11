/* HEXAGON admin: partner discounts, perfumes, settings, admins, announcements and maintenance. */
(function (w, d, $) {
  'use strict';

  var e = HX.esc;
  var ic = HX.icon;
  var f = HX.fmt;
  var A = w.HXA;
  var KINDS = { pressure: 'Pressure wash', mechanic: 'Mechanic', other: 'Other' };

  /* ============================== PERKS AND PERFUMES ============================== */

  A.routes.catalog = function (arg, $view) {
    $view.html(A.head('Perks and perfumes', 'Partner discounts customers see under Perks, and the scents they can choose.') + HX.skeleton(4));
    Promise.all([A.get('a.partners'), A.get('a.perfumes')]).then(function (res) {
      var partners = res[0].items;
      var perfumes = res[1].items;
      var html = A.head('Perks and perfumes', 'Partner discounts customers see under Perks, and the scents they can choose.');
      var qrOn = !!res[0].qr_enabled;
      html += '<section class="panel qr-switch" style="margin-bottom:20px"><div class="panel__body" style="padding-top:18px"><div class="qr-switch__row"><span class="qr-switch__icon">' + ic('cursor-tap') + '</span><div class="qr-switch__text"><p class="t-strong" id="qr-switch-label">QR partner discounts ' + (qrOn ? '<span class="pill pill--go">Live</span>' : '<span class="pill pill--amber">Coming soon</span>') + '</p>' +
        '<p class="t-sm t-muted">Customers scan HEXAGON’s QR code at a partner and show their live member pass. They can use it every visit. Print each partner’s code with the QR button. While this is off, customers see the page as coming soon.</p></div>' +
        '<button type="button" class="switch" role="switch" aria-labelledby="qr-switch-label" aria-checked="' + (qrOn ? 'true' : 'false') + '" data-qr-switch></button></div></div></section>';
      html += '<div class="grid-2"><section class="panel"><div class="panel__head"><h3 class="panel__title">Partner discounts</h3><button type="button" class="btn btn--sm" data-partner-new>' + ic('plus', 'ic--s') + 'Add partner</button></div><div class="panel__body panel__body--flush">';
      if (!partners.length) {
        html += '<div style="padding:0 20px 20px">' + HX.empty({ icon: 'tag', title: 'No partners yet', text: 'Add pressure wash stations and mechanics that give HEXAGON members a discount.' }) + '</div>';
      } else {
        html += '<div class="tablewrap"><table class="table"><thead><tr><th>Partner</th><th>Offer</th><th class="r">Used</th><th><span class="sr-only">Actions</span></th></tr></thead><tbody>' + partners.map(function (p) {
          return '<tr' + (+p.active ? '' : ' style="opacity:.5"') + '><td><div class="table__name">' + e(p.name) + '</div><div class="table__sub">' + e(KINDS[p.kind] || p.kind) + (p.area ? ', ' + e(p.area) : '') + '</div></td><td>' + e(p.offer) + '</td><td class="r">' + (+p.uses ? HX.plural(+p.uses, 'time') + '<div class="table__sub">' + (+p.uses_month) + ' this month</div>' : '<span class="t-muted">Not yet</span>') + '</td><td class="r nowrap"><button type="button" class="btn btn--sm btn--soft" data-partner-qr="' + p.id + '">' + ic('cursor-tap', 'ic--s') + 'QR code</button> <button type="button" class="btn btn--sm btn--ghost" data-partner-edit="' + p.id + '">Edit</button> <button type="button" class="icon-btn icon-btn--bare" data-partner-del="' + p.id + '" aria-label="Delete ' + e(p.name) + '">' + ic('trash', 'ic--s') + '</button></td></tr>';
        }).join('') + '</tbody></table></div>';
      }
      html += '</div></section>';
      html += '<section class="panel"><div class="panel__head"><h3 class="panel__title">Perfumes</h3><button type="button" class="btn btn--sm" data-perfume-new>' + ic('plus', 'ic--s') + 'Add perfume</button></div><div class="panel__body"><div class="list">' + (perfumes.length ? perfumes.map(function (p) {
        return '<div class="list-row"' + (+p.active ? '' : ' style="opacity:.5"') + '><span class="list-row__icon" style="background:radial-gradient(circle at 30% 30%, hsl(' + (+p.hue) + ' 90% 82%), hsl(' + (+p.hue) + ' 60% 48%))"></span><span class="list-row__body"><span class="list-row__title" style="display:block">' + e(p.name) + (+p.active ? '' : ' (hidden)') + '</span><span class="list-row__meta">' + e(p.note || '') + ' &middot; ' + HX.plural(+p.cars, 'car') + '</span></span><button type="button" class="btn btn--sm btn--ghost" data-perfume-edit="' + p.id + '">Edit</button> <button type="button" class="icon-btn icon-btn--bare" data-perfume-rm="' + p.id + '" aria-label="Delete ' + e(p.name) + '">' + ic('trash', 'ic--s') + '</button></div>';
      }).join('') : '<p class="t-muted">No perfumes yet.</p>') + '</div></div></section></div>';
      $view.html(html);
      $view.find('[data-partner-new]').on('click', function () { partnerForm(null); });
      $view.find('[data-partner-qr]').on('click', function () { var id = +$(this).data('partner-qr'); qrSheet(partners.filter(function (p) { return +p.id === id; })[0], res[0].app_url, qrOn); });
      $view.find('[data-qr-switch]').on('switch:change', function (ev, on) {
        var $sw = $(this);
        var go = function () {
          HX.post('a.settings_save', { settings: { qr_discounts: on ? 1 : 0 } }).then(function () {
            HX.toast(on ? 'QR partner discounts are live' : 'QR partner discounts set to coming soon', { type: 'go' });
            A.routes.catalog(arg, $view);
          }, function () { $sw.attr('aria-checked', on ? 'false' : 'true'); });
        };
        if (!on) { go(); return; }
        HX.confirm({ title: 'Make partner discounts live?', text: 'Customers will see the offers and can open their member pass. Print and place each partner’s QR code first.', ok: 'Make it live' }).then(function (yes) {
          if (yes) { go(); } else { $sw.attr('aria-checked', 'false'); }
        });
      });
      $view.find('[data-partner-edit]').on('click', function () { var id = +$(this).data('partner-edit'); partnerForm(partners.filter(function (p) { return +p.id === id; })[0]); });
      $view.find('[data-partner-del]').on('click', function () {
        var id = $(this).data('partner-del');
        HX.confirm({ title: 'Delete this partner?', text: 'Customers will no longer see this offer. To hide it for a while, edit it and switch it off instead.', ok: 'Delete', danger: true }).then(function (yes) {
          if (yes) { HX.post('a.partner_delete', { id: id }).then(function () { HX.toast('Partner deleted', { type: 'go' }); HX.router.render(); }); }
        });
      });
      $view.find('[data-perfume-new]').on('click', function () { perfumeForm(null); });
      $view.find('[data-perfume-edit]').on('click', function () { var id = +$(this).data('perfume-edit'); perfumeForm(perfumes.filter(function (p) { return +p.id === id; })[0]); });
      $view.find('[data-perfume-rm]').on('click', function () {
        var id = +$(this).data('perfume-rm');
        var p = perfumes.filter(function (x) { return +x.id === id; })[0] || {};
        HX.confirm({
          title: 'Delete ' + (p.name || 'this perfume') + '?',
          text: 'Customers will no longer see or be able to choose this perfume. Cars already using it simply show no perfume.',
          ok: 'Delete perfume',
          danger: true
        }).then(function (yes) {
          if (yes) { HX.post('a.perfume_delete', { id: id }).then(function () { HX.toast('Perfume deleted', { type: 'go' }); HX.router.render(); }); }
        });
      });
    }, A.fail($view, function () { A.routes.catalog(arg, $view); }));
  };

  /** The QR code a partner keeps at the counter. Members scan it to open their pass for this partner. */
  function qrSheet(p, base, live) {
    var url = base + 'customer/dashboard#/pass/' + p.id;
    var card = function () {
      return '<div class="qr-card"><div class="qr-card__brand"><span class="logo-mark" aria-hidden="true"></span><span class="logo-word" role="img" aria-label="HEXAGON"></span></div>' +
        '<p class="qr-card__offer">' + e(p.offer) + '</p><p class="qr-card__for">for HEXAGON members at ' + e(p.name) + '</p>' +
        '<div class="qr-card__code">' + HXQR.svg(url, { label: 'QR code: HEXAGON member pass for ' + p.name }) + '</div>' +
        '<p class="qr-card__how">Scan with your phone camera and show your member pass at the counter. Every visit, as many times as you like.</p></div>';
    };
    var sh = HX.sheet({
      title: 'QR code for ' + p.name,
      body: (live ? '' : '<div class="callout callout--amber" style="margin-bottom:16px"><span class="callout__icon">' + ic('clock') + '</span><div><p class="callout__title">Coming soon for customers</p><p class="callout__text">You can print and place the code now. Until you switch QR partner discounts on, scanning it shows customers a coming-soon page.</p></div></div>') +
        card() + '<p class="t-sm t-muted" style="margin-top:14px;overflow-wrap:anywhere">Opens <a href="' + e(url) + '" target="_blank" rel="noopener">' + e(url) + '</a></p>' +
        '<p class="t-sm" style="margin-top:6px">Used ' + HX.plural(+p.uses || 0, 'time') + ', ' + (+p.uses_month || 0) + ' this month.</p>',
      foot: '<button type="button" class="btn btn--ghost" data-close>Close</button><button type="button" class="btn" data-print>' + ic('printer', 'ic--s') + 'Print</button>'
    });
    sh.$el.on('click', '[data-print]', function () { HX.print('<div class="qr-print">' + card() + '</div>'); });
  }

  function partnerForm(p) {
    var isNew = !p;
    p = p || { kind: 'pressure', active: 1, sort: 0 };
    A.formSheet({
      title: isNew ? 'Add partner' : 'Edit ' + p.name,
      wide: true,
      body: '<div class="form-grid">' + A.field('name', 'Business name', { value: p.name }) +
        A.field('kind', 'Type', { type: 'select', value: p.kind, options: [['pressure', 'Pressure wash station'], ['mechanic', 'Mechanic'], ['other', 'Other']] }) +
        A.field('offer', 'Offer', { value: p.offer, placeholder: '20% off any pressure wash', hint: 'Short and clear, it is the headline customers see.' }) +
        A.field('area', 'Area', { value: p.area, optional: true }) +
        A.field('details', 'Details', { type: 'textarea', value: p.details, optional: true, span: true, max: 400, placeholder: 'Valid Monday to Saturday. Show the HEXAGON app at the counter.' }) +
        A.field('code', 'Discount code', { value: p.code, optional: true }) +
        A.field('phone', 'Phone or WhatsApp', { type: 'tel', value: p.phone ? '0' + String(p.phone).slice(2) : '', optional: true }) +
        A.field('map_url', 'Google Maps link', { type: 'url', value: p.map_url, optional: true, span: true, placeholder: 'https://maps.app.goo.gl/…' }) +
        A.field('sort', 'Order', { type: 'number', value: p.sort, optional: true, hint: 'Lower numbers show first.' }) +
        '<div class="field"><span class="label">Visible to customers</span><button type="button" class="switch" role="switch" aria-label="Visible to customers" aria-checked="' + (+p.active ? 'true' : 'false') + '" data-name="active"></button></div></div>',
      save: isNew ? 'Add partner' : 'Save partner',
      action: 'a.partner_save',
      extra: isNew ? {} : { id: p.id },
      extraFoot: isNew ? '' : '<button type="button" class="btn btn--danger" data-partner-del>' + ic('trash', 'ic--s') + 'Delete partner</button>',
      ready: function ($form, sh) {
        if (!isNew) {
          sh.$el.on('click', '[data-partner-del]', function () {
            HX.confirm({
              title: 'Delete ' + p.name + '?',
              text: 'Customers will no longer see this offer. Pass history is kept, and you can add the partner again later.',
              ok: 'Delete partner',
              danger: true
            }).then(function (yes) {
              if (yes) {
                HX.post('a.partner_delete', { id: p.id }).then(function () {
                  sh.close();
                  HX.toast(p.name + ' deleted', { type: 'go' });
                  HX.router.render();
                });
              }
            });
          });
        }
      },
      done: function () { HX.toast('Saved', { type: 'go' }); HX.router.render(); }
    });
  }

  function perfumeForm(p) {
    var isNew = !p;
    p = p || { hue: 150, active: 1, sort: 0 };
    A.formSheet({
      title: isNew ? 'Add perfume' : 'Edit ' + p.name,
      body: '<div class="form-grid">' + A.field('name', 'Name', { value: p.name, placeholder: 'Fresh Linen' }) + A.field('note', 'Description', { value: p.note, optional: true, placeholder: 'Clean cotton, light and airy' }) +
        '<div class="field span-2"><label class="label" for="hue">Colour on the app</label><div style="display:flex;gap:14px;align-items:center"><span data-hue-dot style="width:44px;height:44px;border-radius:14px;flex:none;background:radial-gradient(circle at 30% 30%, hsl(' + (+p.hue) + ' 90% 82%), hsl(' + (+p.hue) + ' 60% 48%))"></span><input class="hue" id="hue" type="range" name="hue" min="0" max="360" value="' + (+p.hue) + '"></div></div>' +
        A.field('sort', 'Order', { type: 'number', value: p.sort, optional: true }) +
        '<div class="field"><span class="label">Offered to customers</span><button type="button" class="switch" role="switch" aria-label="Offered to customers" aria-checked="' + (+p.active ? 'true' : 'false') + '" data-name="active"></button></div></div>',
      save: isNew ? 'Add perfume' : 'Save perfume',
      action: 'a.perfume_save',
      extra: isNew ? {} : { id: p.id },
      extraFoot: isNew ? '' : '<button type="button" class="btn btn--danger" data-perfume-del>' + ic('trash', 'ic--s') + 'Delete perfume</button>',
      ready: function ($form, sh) {
        $form.find('[name="hue"]').on('input', function () {
          $form.find('[data-hue-dot]').css('background', 'radial-gradient(circle at 30% 30%, hsl(' + this.value + ' 90% 82%), hsl(' + this.value + ' 60% 48%))');
        });
        if (!isNew) {
          sh.$el.on('click', '[data-perfume-del]', function () {
            HX.confirm({
              title: 'Delete ' + p.name + '?',
              text: 'Customers will no longer see or be able to choose this perfume. Cars already using it simply show no perfume.',
              ok: 'Delete perfume',
              danger: true
            }).then(function (yes) {
              if (yes) {
                HX.post('a.perfume_delete', { id: p.id }).then(function () {
                  sh.close();
                  HX.toast(p.name + ' deleted', { type: 'go' });
                  HX.router.render();
                });
              }
            });
          });
        }
      },
      done: function () { HX.toast('Saved', { type: 'go' }); HX.router.render(); }
    });
  }

  /* ============================== SETTINGS ============================== */

  A.routes.settings = function (arg, $view) {
    $view.html(A.head('Settings', 'Business details, prices, schedule, bonuses and email.') + HX.skeleton(5));
    Promise.all([A.get('a.settings'), A.get('a.admins')]).then(function (res) { renderSettings(res[0], res[1], $view, arg); }, A.fail($view, function () { A.routes.settings(arg, $view); }));
  };

  function panel(id, title, body, note) {
    return '<form class="panel" id="set-' + id + '" data-settings novalidate><div class="panel__head"><h3 class="panel__title">' + e(title) + '</h3></div><div class="panel__body">' + (note ? '<p class="t-sm t-muted" style="margin-bottom:14px">' + note + '</p>' : '') + body +
      '<div style="display:flex;justify-content:flex-end;margin-top:18px"><button type="submit" class="btn btn--sm">Save ' + e(title.toLowerCase()) + '</button></div></div></form>';
  }

  function renderSettings(r, admins, $view, arg) {
    var s = r.settings;
    var p = s.plan_prices;
    var days = String(s.service_days).split(',').map(Number);
    var dayBoxes = [[1, 'Mon'], [2, 'Tue'], [3, 'Wed'], [4, 'Thu'], [5, 'Fri'], [6, 'Sat'], [7, 'Sun']].map(function (x) {
      return '<label><input type="checkbox" name="service_days[]" value="' + x[0] + '"' + (days.indexOf(x[0]) > -1 ? ' checked' : '') + '><span>' + x[1] + '</span></label>';
    }).join('');
    var html = A.head('Settings', 'Business details, prices, schedule, bonuses and email. Version ' + e(r.version) + ', PHP ' + e(r.php) + '.');
    html += '<div class="settings-layout"><nav class="settings-nav" aria-label="Settings sections">' + [['business', 'Business'], ['billing', 'Prices and billing'], ['schedule', 'Schedule'], ['staff', 'Staff and bonuses'], ['email', 'Email'], ['admins', 'Admin accounts'], ['announce', 'Announcements'], ['maintenance', 'Maintenance']].map(function (x) {
      return '<a href="#settings/' + x[0] + '" data-jump="' + x[0] + '">' + x[1] + '</a>';
    }).join('') + '</nav><div class="stack-lg">';

    html += panel('business', 'Business', '<div class="form-grid">' +
      A.field('business_name', 'Business name', { value: s.business_name }) + A.field('business_tagline', 'Tagline', { value: s.business_tagline }) +
      A.field('business_phone', 'Phone (as shown)', { value: s.business_phone }) + A.field('whatsapp', 'WhatsApp number', { value: s.whatsapp, hint: 'International format without +, e.g. 923399111297' }) +
      A.field('business_email', 'Business email', { type: 'email', value: s.business_email, optional: true, hint: 'Replies to invoices go here.' }) + A.field('support_hours', 'Support hours', { value: s.support_hours }) +
      A.field('business_address', 'Address on invoices', { value: s.business_address, span: true }) +
      A.field('website', 'Website', { type: 'url', value: s.website }) + A.field('app_url', 'App address', { type: 'url', value: s.app_url, optional: true, hint: 'Used in emails. Leave empty to detect it.' }) + '</div>');

    html += panel('billing', 'Prices and billing', '<div class="form-grid">' +
      A.field('plan_1', '1 car (Rs a month)', { type: 'number', value: p['1'], mode: 'numeric' }) + A.field('plan_2', '2 cars (Rs a month)', { type: 'number', value: p['2'], mode: 'numeric' }) +
      A.field('plan_3', '3 cars (Rs a month)', { type: 'number', value: p['3'], mode: 'numeric' }) + A.field('extra_car_price', 'Each car after 3 (Rs)', { type: 'number', value: s.extra_car_price, mode: 'numeric', hint: 'Used only when a customer with 4 or more cars has no custom price.' }) +
      A.field('invoice_prefix', 'Invoice number prefix', { value: s.invoice_prefix, hint: 'Invoices look like ' + e((s.invoice_prefix || 'HX') + '-' + HX.today().slice(0, 4) + '-0001') + '.' }) +
      A.field('invoice_lead_days', 'Send next invoice (days before period ends)', { type: 'number', value: s.invoice_lead_days, mode: 'numeric' }) +
      A.field('reminder_days', 'Renewal reminder (days before)', { type: 'number', value: s.reminder_days, mode: 'numeric' }) + '<div></div>' +
      '<p class="form-section__title span-2" style="margin:10px 0 0">Late payment</p>' +
      A.field('late_fee', 'Late fine (Rs)', { type: 'number', value: s.late_fee, mode: 'numeric', hint: '0 turns fines off.' }) +
      A.field('late_fee_days', 'Add a fine every (days)', { type: 'number', value: s.late_fee_days, mode: 'numeric', hint: 'Counted from the overdue notice, sent the day after the due date.' }) +
      A.field('suspend_after_days', 'Suspend service after (days overdue)', { type: 'number', value: s.suspend_after_days, mode: 'numeric', hint: 'Cleaning carries on until then. Paying in full turns it back on.' }) + '<div></div>' +
      A.field('pay_bank', 'Bank transfer details', { type: 'textarea', value: s.pay_bank, span: true, rows: 3, placeholder: 'Bank name\nAccount title\nIBAN', hint: 'Shown on invoices and in the app.' }) +
      A.field('pay_jazzcash', 'JazzCash', { value: s.pay_jazzcash, optional: true, placeholder: '0300-1234567, Account title' }) + A.field('pay_easypaisa', 'Easypaisa', { value: s.pay_easypaisa, optional: true }) +
      A.field('invoice_terms', 'Terms printed on invoices and receipts (one per line)', { type: 'textarea', value: s.invoice_terms, span: true, rows: 8, hint: 'Start a line with a short title and a colon, like “Late Payment Penalty:”, to print the title in bold.' }) + '</div>');

    html += panel('schedule', 'Schedule', '<div class="form-grid">' +
      '<div class="field span-2"><span class="label">Working hours</span><p class="t-2" style="margin:0">' + e(r.hours.start + ' to ' + r.hours.end) + ', ' + r.hours.per_hour + ' times an hour of ' + r.hours.minutes + ' minutes. Each team cleans one car in each time, so a team has ' + r.hours.slots + ' times a day for its ' + r.hours.team_max_cars + ' cars at most.</p></div>' +
      A.field('interior_quota', 'Interior cleans per car, each billing month', { type: 'number', value: s.interior_quota, mode: 'numeric', min: 1, hint: 'Customers book them in the app on days they choose. The count starts again with each monthly renewal.' }) +
      '<div class="field span-2" data-field="service_days"><span class="label">Working days</span><div class="daypick">' + dayBoxes + '</div></div>' +
      A.field('holidays', 'Holidays, no service (dates)', { type: 'textarea', value: s.holidays, span: true, rows: 2, placeholder: '2027-03-10, 2027-03-11', hint: 'Use YYYY-MM-DD, separated by commas.' }) +
      '<div class="field span-2"><span class="label" id="night-switch-label">Night service for customers</span><div style="display:flex;gap:12px;align-items:center"><button type="button" class="switch" role="switch" aria-labelledby="night-switch-label" aria-checked="' + (s.night_service === '1' ? 'true' : 'false') + '" data-name="night_service"></button><span class="t-sm t-muted">Off shows “Coming soon” in the customer app.</span></div></div>' +
      A.field('night_windows', 'Night service windows', { value: s.night_windows, span: true, hint: 'Comma separated, 24-hour, like 20:00-21:00,21:00-22:00' }) +
      A.field('night_note', 'Night service note for customers', { type: 'textarea', value: s.night_note, span: true, rows: 2 }) +
      A.field('interior_overdue_days', 'Remind customers to book an interior after (days without one)', { type: 'number', value: s.interior_overdue_days, mode: 'numeric' }) + '</div>');

    html += panel('staff', 'Staff and bonuses', '<div class="form-grid">' +
      '<div class="field"><span class="label" id="pw-switch-label">Pressure wash recommendations</span><div style="display:flex;gap:12px;align-items:center"><button type="button" class="switch" role="switch" aria-labelledby="pw-switch-label" aria-checked="' + (s.pressure_recs_on === '0' ? 'false' : 'true') + '" data-name="pressure_recs_on"></button><span class="t-sm t-muted">Off hides the button for teams and the banner for customers.</span></div></div>' +
      A.field('pressure_monthly', 'Pressure wash recommendations per car, per month', { type: 'number', value: s.pressure_monthly, mode: 'numeric' }) +
      '<p class="form-section__title span-2" style="margin:10px 0 0">Pay</p>' +
      A.field('pay_per_car', 'Per car on the team list (Rs)', { type: 'number', value: s.pay_per_car, mode: 'numeric' }) +
      A.field('pay_per_review', 'Per positive review (Rs)', { type: 'number', value: s.pay_per_review, mode: 'numeric' }) +
      A.field('pay_review_min', 'A positive review is at least (stars)', { type: 'number', value: s.pay_review_min, mode: 'numeric' }) +
      A.field('deduct_complaint', 'Complaint (Rs off)', { type: 'number', value: s.deduct_complaint, mode: 'numeric' }) +
      A.field('deduct_repeat_complaint', '2nd complaint from the same customer in a month (Rs off)', { type: 'number', value: s.deduct_repeat_complaint, mode: 'numeric' }) +
      A.field('deduct_off', 'Day off or absent (Rs off)', { type: 'number', value: s.deduct_off, mode: 'numeric' }) +
      A.field('deduct_late', 'Late clock-in (Rs off)', { type: 'number', value: s.deduct_late, mode: 'numeric' }) +
      A.field('late_grace_minutes', 'Late after first slot plus (minutes)', { type: 'number', value: s.late_grace_minutes, mode: 'numeric' }) +
      '<p class="form-section__title span-2" style="margin:10px 0 0">Staff</p>' +
      A.field('leave_notice_days', 'Day-off notice (days)', { type: 'number', value: s.leave_notice_days, mode: 'numeric' }) +
      A.field('geo_max_accuracy', 'Clock-in GPS accuracy needed (metres)', { type: 'number', value: s.geo_max_accuracy, mode: 'numeric', hint: 'Phones further off than this are asked to try again.' }) + '</div>');

    html += panel('email', 'Email', '<div class="form-grid">' +
      A.field('mail_mode', 'Delivery', { type: 'select', value: s.mail_mode, options: [['mail', 'Send through this hosting account'], ['log', 'Save to the outbox folder (testing)']] }) +
      A.field('mail_from', 'Send from', { type: 'email', value: s.mail_from, optional: true, hint: 'Use an address on your own domain, e.g. billing@hexagon.pk, created in cPanel > Email Accounts.' }) + '</div>' +
      '<div class="form-section"><p class="form-section__title">Send a test</p><div style="display:flex;gap:10px;flex-wrap:wrap"><input class="input" type="email" placeholder="you@example.com" data-test-to style="max-width:320px" aria-label="Test email address"><button type="button" class="btn btn--sm btn--soft" data-test-mail>' + ic('paper-plane-tilt', 'ic--s') + 'Send test email</button></div></div>');

    html += '<section class="panel" id="set-admins"><div class="panel__head"><h3 class="panel__title">Admin accounts</h3><button type="button" class="btn btn--sm" data-admin-new>' + ic('user-plus', 'ic--s') + 'Add admin</button></div><div class="panel__body panel__body--flush"><div class="tablewrap"><table class="table"><tbody>' + admins.items.map(function (a) {
      return '<tr><td><div class="table__name">' + e(a.name) + (a.me ? ' (you)' : '') + '</div><div class="table__sub">' + e(a.phone_local) + (a.email ? ', ' + e(a.email) : '') + '</div></td><td>' + (a.status === 'disabled' ? '<span class="pill">Off</span>' : a.status === 'invited' ? '<span class="pill pill--amber">Invited</span>' : '<span class="t-sm t-muted">' + (a.last_login ? 'Seen ' + e(f.ago(a.last_login)) : 'Active') + '</span>') + '</td>' +
        '<td class="r nowrap">' + (a.me ? '' : '<button type="button" class="btn btn--sm btn--ghost" data-admin-code="' + a.id + '" data-name="' + e(a.name) + '">Setup code</button> <button type="button" class="btn btn--sm btn--ghost" data-admin-toggle="' + a.id + '" data-status="' + (a.status === 'disabled' ? 'active' : 'disabled') + '">' + (a.status === 'disabled' ? 'Turn on' : 'Switch off') + '</button>') + '</td></tr>';
    }).join('') + '</tbody></table></div></div></section>';

    html += '<form class="panel" id="set-announce" data-broadcast novalidate><div class="panel__head"><h3 class="panel__title">Announcements</h3></div><div class="panel__body"><p class="t-sm t-muted" style="margin-bottom:14px">Send a message to everyone’s app and phone, for example a holiday closure.</p><div class="form-grid">' +
      A.field('audience', 'Send to', { type: 'select', options: [['customers', 'All customers'], ['employees', 'All employees'], ['everyone', 'Everyone']] }) + A.field('title', 'Title', { placeholder: 'Closed on Eid', max: 80 }) +
      A.field('body', 'Message', { type: 'textarea', span: true, max: 400, placeholder: 'No service on Wednesday and Thursday. Your plan is extended by two days.' }) + '</div>' +
      '<div style="display:flex;justify-content:flex-end;margin-top:18px"><button type="submit" class="btn btn--sm">' + ic('megaphone', 'ic--s') + 'Send announcement</button></div></div></form>';

    html += '<section class="panel" id="set-maintenance"><div class="panel__head"><h3 class="panel__title">Maintenance</h3></div><div class="panel__body">' +
      '<div class="field" style="margin-bottom:16px"><span class="label" id="maint-switch-label">Maintenance mode</span><div style="display:flex;gap:12px;align-items:center;flex-wrap:wrap"><button type="button" class="switch" role="switch" aria-labelledby="maint-switch-label" aria-checked="' + (String(s.maintenance_mode) === '1' ? 'true' : 'false') + '" data-maintenance></button><span class="t-sm t-muted">On blocks customers, workers and supervisors with a maintenance screen. Admins keep full access.</span></div></div>' +
      '<dl class="kv" style="margin-bottom:16px"><dt>Phone notifications</dt><dd>' + (r.push_ready ? '<span class="pill pill--go">Ready</span>' : '<span class="pill pill--amber">Keys not created</span>') + '</dd><dt>Scheduled tasks last ran</dt><dd>' + e(r.cron_last ? f.ago(r.cron_last) : 'Never') + '</dd></dl>' +
      '<div class="callout__actions" style="margin-top:16px"><button type="button" class="btn btn--sm btn--soft" data-cron>' + ic('refresh', 'ic--s') + 'Run tasks now</button><a class="btn btn--sm btn--soft" href="' + HX.getRouteUrl('a.backup') + '" download>' + ic('database', 'ic--s') + 'Download backup</a>' +
      '<button type="button" class="btn btn--sm btn--soft" data-export="visits" data-month="' + HX.today().slice(0, 7) + '">' + ic('download', 'ic--s') + 'Export this month’s visits</button><button type="button" class="btn btn--sm btn--soft" data-audit>' + ic('list-bullets', 'ic--s') + 'Activity log</button>' +
      (r.has_sample ? '<button type="button" class="btn btn--sm btn--danger" data-sample-clear>' + ic('trash', 'ic--s') + 'Remove sample data</button>' : '') + '</div>' +
      (r.has_sample ? '<p class="t-sm t-amber" style="margin-top:12px">Sample customers, staff and partners are loaded. Remove them before you launch.</p>' : '') + '</div></section>';

    html += '</div></div>';
    $view.html(html);
    if (arg) { var $t = $('#set-' + arg); if ($t.length) { setTimeout(function () { $t[0].scrollIntoView({ block: 'start' }); }, 60); } }

    $view.find('[data-jump]').on('click', function (ev) {
      ev.preventDefault();
      var $t = $('#set-' + $(this).data('jump'));
      if ($t.length) { $t[0].scrollIntoView({ behavior: HX.reduced() ? 'auto' : 'smooth', block: 'start' }); }
    });

    $view.find('form[data-settings]').on('submit', function (ev) {
      ev.preventDefault();
      var $form = $(this);
      HX.clearErrors($form);
      var data = HX.formData($form);
      var body = { settings: {} };
      Object.keys(data).forEach(function (k) {
        if (/^plan_\d$/.test(k)) { body.plan_prices = body.plan_prices || {}; body.plan_prices[k.slice(5)] = data[k]; } else { body.settings[k] = data[k]; }
      });
      if ($form.find('[name="service_days[]"]').length && !data.service_days) { body.settings.service_days = []; }
      var p = HX.post('a.settings_save', body, { quiet: true });
      HX.busy($form.find('[type="submit"]'), p).then(function () { HX.toast('Settings saved', { type: 'go' }); }, function (err) {
        if (err.field && err.field.indexOf('plan_') === 0) { HX.showError($form, err); } else { HX.showError($form, err); }
      });
    });

    $view.find('[data-maintenance]').on('switch:change', function (ev, on) {
      var $sw = $(this);
      HX.post('a.settings_save', { settings: { maintenance_mode: on ? 1 : 0 } }).then(function () {
        HX.toast(on ? 'Maintenance mode is on — other roles are blocked' : 'Maintenance mode is off', { type: 'go' });
      }, function () { $sw.attr('aria-checked', on ? 'false' : 'true'); });
    });

    $view.find('[data-test-mail]').on('click', function () {
      var to = $view.find('[data-test-to]').val();
      HX.busy(this, HX.post('a.test_email', { to: to })).then(function (res) { HX.toast('Test email', { type: 'go', text: res.message }); });
    });

    $view.find('[data-admin-new]').on('click', function () {
      A.formSheet({
        title: 'Add admin',
        body: '<p class="t-2 t-sm" style="margin-bottom:14px">Admins can see and change everything, including payroll.</p><div class="form-grid">' + A.field('name', 'Full name') + A.field('phone', 'Mobile number', { type: 'tel', mode: 'tel' }) + A.field('email', 'Email', { type: 'email', optional: true, span: true }) + '</div>',
        save: 'Add admin',
        action: 'a.admin_save',
        done: function (res) { HX.router.render(); setTimeout(function () { A.invite(res.invite, 'The new admin'); }, 300); }
      });
    });
    $view.find('[data-admin-code]').on('click', function () { A.sendCode(+$(this).data('admin-code'), String($(this).data('name')).split(' ')[0]); });
    $view.find('[data-admin-toggle]').on('click', function () {
      var id = $(this).data('admin-toggle');
      var st = $(this).data('status');
      HX.confirm({ title: st === 'disabled' ? 'Switch off this admin?' : 'Turn this admin on?', text: st === 'disabled' ? 'They won’t be able to sign in.' : 'They can sign in again.', ok: 'Confirm', danger: st === 'disabled' }).then(function (yes) {
        if (yes) { HX.post('a.user_status', { id: id, status: st }).then(function () { HX.router.render(); }); }
      });
    });

    $view.find('[data-broadcast]').on('submit', function (ev) {
      ev.preventDefault();
      var $form = $(this);
      HX.confirm({ title: 'Send this announcement?', text: 'It goes to every app in the group right away.', ok: 'Send' }).then(function (yes) {
        if (!yes) { return; }
        HX.submit($form, 'a.broadcast').then(function (res) { HX.toast('Announcement sent', { type: 'go', text: HX.plural(res.sent, 'person', 'people') + ' notified.' }); $form[0].reset(); }, function () {});
      });
    });

    $view.find('[data-cron]').on('click', function () {
      HX.busy(this, HX.post('a.cron_run')).then(function (res) { HX.toast('Tasks ran', { type: 'go', text: (res.log || []).join(', ') }); });
    });

    $view.find('[data-sample-clear]').on('click', function () {
      HX.confirm({ title: 'Remove all sample data?', text: 'Sample customers, cars, staff, invoices, partners, locations and teams are deleted. Anything you added yourself stays.', ok: 'Remove sample data', danger: true }).then(function (yes) {
        if (yes) { HX.post('a.sample_clear').then(function (res) { HX.toast('Done', { type: 'go', text: res.message }); HX.router.render(); }); }
      });
    });

    $view.find('[data-audit]').on('click', function () {
      var sh = HX.sheet({ title: 'Activity log', wide: true, body: HX.skeleton(4) });
      A.get('a.audit').then(function (res) {
        sh.$body.html(res.items.length ? '<div class="tablewrap"><table class="table"><tbody>' + res.items.map(function (a) {
          return '<tr><td class="nowrap t-sm">' + e(f.ago(a.created_at)) + '</td><td class="t-sm">' + e(a.name || 'System') + '</td><td><div class="table__name t-sm">' + e(a.action) + '</div><div class="table__sub">' + e(a.detail || '') + '</div></td></tr>';
        }).join('') + '</tbody></table></div>' : HX.empty({ icon: 'list-bullets', title: 'Nothing logged yet' }));
      }, function (err) { sh.$body.html(HX.errorCard(err)); });
    });
  }
})(window, document, jQuery);
