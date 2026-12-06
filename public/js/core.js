/*!
 * HEXAGON app core (jQuery 3.7.1): API calls, formatting, icons, sheets, toasts,
 * photos, router, notifications and push. Shared by every screen.
 */
(function (w, d, $) {
  'use strict';

  var HX = (w.HX = w.HX || {});
  var motionQuery = w.matchMedia('(prefers-reduced-motion: reduce)');

  HX.state = { me: null, csrf: '', business: {}, pushKey: null, today: null, routes: {} };
  HX.reduced = function () { return motionQuery.matches; };
  
  // Load routes immediately at file initialization (not in boot)
  if (w.LARAVEL_ROUTES) {
    HX.state.routes = w.LARAVEL_ROUTES;
  }

  /* ---------- Storage that never throws (private windows, blocked storage) ---------- */
  HX.store = {
    get: function (k, fallback) {
      try { var v = w.localStorage.getItem(k); return v === null ? fallback : v; } catch (e) { return fallback; }
    },
    set: function (k, v) {
      try { w.localStorage.setItem(k, v); } catch (e) { /* storage unavailable */ }
    }
  };

  /* ---------- Text ---------- */
  HX.esc = function (s) {
    return String(s === null || s === undefined ? '' : s).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  };

  HX.initials = function (name) {
    var p = String(name || '').trim().split(/\s+/);
    return ((p[0] || '')[0] || '').toUpperCase() + ((p.length > 1 ? p[p.length - 1][0] : '') || '').toUpperCase();
  };

  HX.plural = function (n, one, many) { return n + ' ' + (Number(n) === 1 ? one : (many || one + 's')); };

  /* ---------- Dates and money (server sends Karachi local time as text) ---------- */
  var DAYS = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
  var DAYS_LONG = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
  var MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
  var MONTHS_LONG = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];

  HX.parse = function (s) {
    if (!s) { return null; }
    var m = String(s).match(/^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}):(\d{2})(?::(\d{2}))?)?/);
    if (!m) { return null; }
    return new Date(+m[1], +m[2] - 1, +m[3], +(m[4] || 0), +(m[5] || 0), +(m[6] || 0));
  };

  HX.iso = function (dt) {
    var p = function (n) { return (n < 10 ? '0' : '') + n; };
    return dt.getFullYear() + '-' + p(dt.getMonth() + 1) + '-' + p(dt.getDate());
  };

  HX.today = function () { return HX.state.today || HX.iso(new Date()); };

  HX.addDays = function (s, n) {
    var dt = HX.parse(s);
    dt.setDate(dt.getDate() + n);
    return HX.iso(dt);
  };

  HX.fmt = {
    money: function (n) { return 'Rs ' + Math.round(Number(n) || 0).toLocaleString('en-US'); },
    date: function (s) { var d0 = HX.parse(s); return d0 ? DAYS[d0.getDay()] + ' ' + d0.getDate() + ' ' + MONTHS[d0.getMonth()] : ''; },
    dateShort: function (s) { var d0 = HX.parse(s); return d0 ? d0.getDate() + ' ' + MONTHS[d0.getMonth()] : ''; },
    dateLong: function (s) { var d0 = HX.parse(s); return d0 ? DAYS_LONG[d0.getDay()] + ' ' + d0.getDate() + ' ' + MONTHS_LONG[d0.getMonth()] : ''; },
    dateYear: function (s) { var d0 = HX.parse(s); return d0 ? d0.getDate() + ' ' + MONTHS[d0.getMonth()] + ' ' + d0.getFullYear() : ''; },
    day: function (s) { var d0 = HX.parse(s); return d0 ? DAYS_LONG[d0.getDay()] : ''; },
    dayShort: function (s) { var d0 = HX.parse(s); return d0 ? DAYS[d0.getDay()] : ''; },
    month: function (ym) { var p = String(ym).split('-'); return MONTHS_LONG[+p[1] - 1] + ' ' + p[0]; },
    monthShort: function (ym) { var p = String(ym).split('-'); return MONTHS[+p[1] - 1]; },
    time: function (s) {
      var d0 = HX.parse(s);
      if (!d0) { return ''; }
      var h = d0.getHours();
      var m = d0.getMinutes();
      return (h % 12 || 12) + ':' + (m < 10 ? '0' : '') + m + ' ' + (h < 12 ? 'am' : 'pm');
    },
    timeParts: function (s) {
      var d0 = HX.parse(s);
      if (!d0) { return { hm: '', ap: '' }; }
      var h = d0.getHours();
      var m = d0.getMinutes();
      return { hm: (h % 12 || 12) + ':' + (m < 10 ? '0' : '') + m, ap: h < 12 ? 'am' : 'pm' };
    },
    slot: function (hm) { return HX.fmt.time('2000-01-01 ' + hm); },
    relDay: function (s) {
      var t = HX.today();
      if (s === t) { return 'Today'; }
      if (s === HX.addDays(t, 1)) { return 'Tomorrow'; }
      if (s === HX.addDays(t, -1)) { return 'Yesterday'; }
      return HX.fmt.date(s);
    },
    ago: function (s) {
      var d0 = HX.parse(s);
      if (!d0) { return ''; }
      var sec = Math.max(0, (Date.now() - d0.getTime()) / 1000);
      if (sec < 60) { return 'just now'; }
      if (sec < 3600) { return Math.round(sec / 60) + ' min ago'; }
      if (sec < 86400 && d0.getDate() === new Date().getDate()) { return HX.fmt.time(s); }
      if (sec < 172800) { return 'yesterday, ' + HX.fmt.time(s); }
      if (sec < 7 * 86400) { return HX.fmt.date(s); }
      return HX.fmt.dateYear(s);
    },
    minutes: function (mins) {
      if (mins === null || mins === undefined) { return ''; }
      var h = Math.floor(mins / 60);
      var m = mins % 60;
      return h ? h + ' h ' + m + ' min' : m + ' min';
    },
    daysAgo: function (n) {
      if (n === null || n === undefined) { return 'not yet'; }
      if (n <= 0) { return 'today'; }
      if (n === 1) { return 'yesterday'; }
      return n + ' days ago';
    }
  };

  HX.greeting = function () {
    var h = new Date().getHours();
    if (h < 12) { return 'Good morning'; }
    if (h < 17) { return 'Good afternoon'; }
    return 'Good evening';
  };

  /* ---------- Icons ---------- */
  HX.icon = function (name, cls) {
    return '<svg class="ic ' + (cls || '') + '" aria-hidden="true" focusable="false"><use href="#i-' + name + '"></use></svg>';
  };

  HX.injectIcons = function () {
    if (d.getElementById('hx-sprite') || !w.HX_ICONS) { return; }
    var out = '<svg id="hx-sprite" xmlns="http://www.w3.org/2000/svg" style="position:absolute;width:0;height:0;overflow:hidden" aria-hidden="true">';
    $.each(w.HX_ICONS, function (name, def) {
      out += '<symbol id="i-' + name + '" viewBox="0 0 256 256">';
      out += def[0] === 'p' ? '<path d="' + def[1] + '"/>' : '<g fill="none" stroke="currentColor" stroke-width="12" stroke-linecap="round" stroke-linejoin="round">' + def[1] + '</g>';
      out += '</symbol>';
    });
    out += '</svg>';
    d.body.insertAdjacentHTML('afterbegin', out);
  };

  HX.heart = '<svg viewBox="0 0 256 256" aria-hidden="true" focusable="false"><path d="M178 40c-20.6 0-38.5 9.5-50 25.3C116.5 49.5 98.6 40 78 40a62 62 0 0 0-62 62c0 70 103.6 126.9 108 129.3a8 8 0 0 0 8 0C136.4 228.9 240 172 240 102a62 62 0 0 0-62-62Z"/></svg>';

  HX.credit = function () {
    return '<p class="credit">Designed &amp; Developed with ' + HX.heart + '<span class="sr-only">love</span> by Fast Webs</p>';
  };

  /* ---------- API ---------- */
  function apiError(message, status, field) {
    var e = new Error(message || 'Something went wrong. Try again.');
    e.status = status || 0;
    e.field = field || null;
    return e;
  }

  function handleAuthRedirects(err) {
    if (err.status === 401 && !/login|\/customer|\/employee|\/admin|\/supervisor/.test(w.location.pathname)) {
      w.location.replace('/?next=' + encodeURIComponent(w.location.pathname + w.location.hash));
      return true;
    }
    return false;
  }

  /* ---------- Route Mapping ---------- */
  var ROUTE_MAP = {
    // Auth routes
    'auth.me': 'auth.me',
    'auth.login': 'auth.login',
    'auth.logout': 'auth.logout',
    'auth.setup': 'auth.setup',
    'auth.profile': 'auth.profile',
    'auth.password': 'auth.password',
    
    // Customer routes
    'c.home': 'customer.data.home',
    'c.visit': 'customer.data.visit',
    'c.calendar': 'customer.data.calendar',
    'c.rate': 'customer.data.rate',
    'c.complaint_create': 'customer.data.complaints.store',
    'c.complaint_resolve': 'customer.data.complaints.resolve',
    'c.team_member': 'customer.data.team.member',
    'c.interior_cancel': 'customer.data.interior.cancel',
    'c.pressure_done': 'customer.data.pressure.done',
    'c.night_cancel': 'customer.data.night.cancel',
    'c.slots': 'customer.data.slots',
    'c.slot_change': 'customer.data.slot.change',
    'c.night_options': 'customer.data.night.options',
    'c.night_create': 'customer.data.night.create',
    'c.perfumes': 'customer.data.perfumes',
    'c.car_update': 'customer.data.car.update',
    'c.interior_options': 'customer.data.interior.options',
    'c.interior_request': 'customer.data.interior.request',
    'c.partners': 'customer.data.partners',
    'c.pass': 'customer.data.pass',
    'c.billing': 'customer.data.billing',
    'c.invoice': 'customer.data.invoice',
    'c.profile': 'customer.data.profile',
    
    // Employee routes
    'e.home': 'employee.data.home',
    'e.clock': 'employee.data.clock',
    'e.attendance': 'employee.data.attendance',
    'e.leave_list': 'employee.data.leave.index',
    'e.leave_create': 'employee.data.leave.store',
    'e.leave_cancel': 'employee.data.leave.cancel',
    'e.profile': 'employee.data.profile',
    'e.visit_start': 'employee.data.visit.start',
    'e.visit_finish': 'employee.data.visit.finish',
    'e.visit_absent': 'employee.data.visit.absent',
    'e.pressure': 'employee.data.pressure',
    
    // Admin routes
    'a.dashboard': 'admin.data.dashboard',
    'a.board': 'admin.data.board',
    'a.areas': 'admin.data.areas',
    'a.requests': 'admin.data.requests',
    'a.leave_decide': 'admin.data.leave.decide',
    'a.night_decide': 'admin.data.night.decide',
    'a.complaint_resolve': 'admin.data.complaints.resolve',
    'a.attendance': 'admin.data.attendance',
    'a.attendance_month': 'admin.data.attendance.month',
    'a.attendance_edit': 'admin.data.attendance.edit',
    'a.employees': 'admin.data.employees.index',
    'a.employee': 'admin.data.employees.show',
    'a.employee_save': 'admin.data.employees.store',
    'a.employee_delete': 'admin.data.employees.delete',
    'a.sites': 'admin.data.sites.index',
    'a.site_save': 'admin.data.sites.store',
    'a.team_save': 'admin.data.teams.store',
    'a.team_delete': 'admin.data.teams.delete',
    'a.visit': 'admin.data.visits.show',
    'a.car_save': 'admin.data.cars.store',
    'a.car_delete': 'admin.data.cars.delete',
    'a.customer_quick': 'admin.data.customers.quick',
    'a.partners': 'admin.data.partners.index',
    'a.partner_save': 'admin.data.partners.store',
    'a.perfumes': 'admin.data.perfumes.index',
    'a.perfume_save': 'admin.data.perfumes.store',
    'a.perfume_delete': 'admin.data.perfumes.delete',
    'a.admins': 'admin.data.admins.index',
    'a.admin_save': 'admin.data.admins.store',
    'a.audit': 'admin.data.audit',
    'a.advance_add': 'admin.data.advances.store',
    'a.payroll_pay': 'admin.data.payroll.pay',
    'a.customers': 'admin.data.customers.index',
    'a.customer': 'admin.data.customers.show',
    'a.customer_save': 'admin.data.customers.store',
    'a.customer_renew': 'admin.data.customers.renew',
    'a.customer_unsuspend': 'admin.data.customers.unsuspend',
    'a.customer_delete': 'admin.data.customers.delete',
    'a.user_status': 'admin.data.users.status',
    'a.user_invite': 'admin.data.users.invite',
    'a.visit_status': 'admin.data.visits.status',
    'a.car_slot': 'admin.data.cars.slot',
    'a.site_slots': 'admin.data.sites.slots',
    'a.site_delete': 'admin.data.sites.delete',
    'a.invoice': 'admin.data.invoices.show',
    'a.invoices': 'admin.data.invoices.index',
    'a.invoice_create': 'admin.data.invoices.store',
    'a.invoice_pay': 'admin.data.invoices.pay',
    'a.invoice_email': 'admin.data.invoices.email',
    'a.invoice_wa_sent': 'admin.data.invoices.wa_sent',
    'a.invoice_waive_fees': 'admin.data.invoices.waive_fees',
    'a.invoice_void': 'admin.data.invoices.void',
    'a.invoice_prefill': 'admin.data.invoices.prefill',
    'a.payroll': 'admin.data.payroll',
    'a.pay_adjust': 'admin.data.payroll.adjust',
    'a.payroll_reopen': 'admin.data.payroll.reopen',
    'a.advance_delete': 'admin.data.advances.delete',
    'a.settings': 'admin.data.settings',
    'a.settings_save': 'admin.data.settings.save',
    'a.partner_delete': 'admin.data.partners.delete',
    'a.broadcast': 'admin.data.broadcast',
    'a.cron_run': 'admin.data.cron.run',
    'a.sample_clear': 'admin.data.sample.clear',
    'a.export': 'admin.data.export',
    'a.pressure_update': 'admin.data.pressure.update',
    'a.test_email': 'admin.data.test_email',
    'a.backup': 'admin.data.backup',
    
    // Notification routes
    'notif.list': 'notifications.index',
    'notif.read': 'notifications.read',
    'notif.count': 'notifications.count',
    
    // Push routes
    'push.key': 'push.key',
    'push.subscribe': 'push.subscribe',
    'push.unsubscribe': 'push.unsubscribe',
    
    // Upload route
    'upload': 'upload'
  };

  function getRouteUrl(action, params) {
    var routeName = ROUTE_MAP[action];
    if (!routeName) {
      throw new Error('Unknown action: ' + action);
    }
    
    // Get route URL from Laravel routes injected in Blade
    var routeUrl = HX.state.routes && HX.state.routes[routeName];
    if (!routeUrl) {
      console.error('Missing route mapping for action:', action, '→ route:', routeName);
      throw new Error('Route not found: ' + routeName + ' (action: ' + action + ')');
    }
    
    // Replace route parameters
    if (params) {
      Object.keys(params).forEach(function(key) {
        routeUrl = routeUrl.replace(':' + key, params[key]);
      });
    }
    
    return routeUrl;
  }

  function request(action, method, data, opts) {
    opts = opts || {};
    return new Promise(function (resolve, reject) {
      var url = getRouteUrl(action, data);
      if (method === 'GET' && data) {
        // Remove route parameters from query string
        var queryParams = {};
        Object.keys(data).forEach(function(key) {
          if (!url.includes(':' + key)) {
            queryParams[key] = data[key];
          }
        });
        if (Object.keys(queryParams).length > 0) {
          url += (url.includes('?') ? '&' : '?') + $.param(queryParams);
        }
      }
      $.ajax({
        url: url,
        method: method,
        contentType: method === 'POST' ? 'application/json' : undefined,
        data: method === 'POST' ? JSON.stringify(data || {}) : undefined,
        dataType: 'json',
        cache: false,
        timeout: opts.timeout || 25000,
        headers: { 
          'X-Requested-With': 'XMLHttpRequest', 
          'X-CSRF-Token': HX.state.csrf || '',
          'Accept': 'application/json'
        }
      }).done(function (res) {
        if (res && res.ok) { resolve(res.data); return; }
        reject(apiError(res && res.error, 200, res && res.field));
      }).fail(function (xhr, status) {
        var res = xhr.responseJSON;
        var err;
        if (status === 'timeout') {
          err = apiError('The server is taking too long. Check your connection and try again.', 0);
        } else if (xhr.status === 0) {
          err = apiError(navigator.onLine === false ? 'You are offline. Connect to the internet and try again.' : 'Could not reach HEXAGON. Try again in a moment.', 0);
        } else {
          err = apiError(res && res.error ? res.error : 'Something went wrong on the server. Try again in a moment.', xhr.status, res && res.field);
        }
        if (handleAuthRedirects(err)) { return; }
        if (!opts.quiet && !err.field) { HX.toast(err.message, { type: 'stop' }); }
        reject(err);
      });
    });
  }

  HX.get = function (action, params, opts) { return request(action, 'GET', params, opts); };
  HX.post = function (action, body, opts) { return request(action, 'POST', body, opts); };
  HX.getRouteUrl = function (action, params) { return getRouteUrl(action, params); };

  HX.upload = function (kind, blob, onProgress) {
    return new Promise(function (resolve, reject) {
      var fd = new FormData();
      fd.append('kind', kind);
      fd.append('file', blob, kind + '.jpg');
      fd.append('a', 'upload');
      var uploadUrl = getRouteUrl('upload');
      $.ajax({
        url: uploadUrl,
        method: 'POST',
        data: fd,
        processData: false,
        contentType: false,
        dataType: 'json',
        timeout: 120000,
        headers: { 
          'X-Requested-With': 'XMLHttpRequest', 
          'X-CSRF-Token': HX.state.csrf || '',
          'Accept': 'application/json'
        },
        xhr: function () {
          var x = new w.XMLHttpRequest();
          if (x.upload && onProgress) {
            x.upload.addEventListener('progress', function (e) { if (e.lengthComputable) { onProgress(e.loaded / e.total); } });
          }
          return x;
        }
      }).done(function (res) {
        if (res && res.ok) { resolve(res.data); } else { reject(apiError(res && res.error)); }
      }).fail(function (xhr) {
        var res = xhr.responseJSON;
        var err = apiError(res && res.error ? res.error : (xhr.status === 0 ? 'The photo could not be sent. Check your connection and try again.' : 'The photo could not be saved.'), xhr.status);
        if (handleAuthRedirects(err)) { return; }
        reject(err);
      });
    });
  };

  /* ---------- Boot ---------- */
  HX.boot = function (role) {
    HX.injectIcons();
    HX.theme.apply();
    HX.offline();
    HX.ripples();
    HX.registerSW();
    
    // Load routes from Blade-injected configuration
    if (w.LARAVEL_ROUTES) {
      HX.state.routes = w.LARAVEL_ROUTES;
    }
    
    return HX.get('auth.me', null, { quiet: true }).then(function (me) {
      HX.state.csrf = me.csrf;
      HX.state.business = me.business || {};
      HX.state.pushKey = me.push_key;
      HX.state.today = me.today;
      HX.state.me = me.user;
      if (role) {
        if (!me.user) {
          w.location.replace('/?next=' + encodeURIComponent(w.location.pathname + w.location.hash));
          return new Promise(function () {});
        }
        var allowed = Array.isArray(role) ? role : [role];
        if (allowed.indexOf(me.user.role) === -1) {
          // Redirect to appropriate dashboard based on role
          var roleMap = {
            'admin': '/admin/dashboard',
            'customer': '/customer/dashboard',
            'employee': '/employee/dashboard',
            'supervisor': '/supervisor/dashboard'
          };
          w.location.replace(roleMap[me.user.role] || '/');
          return new Promise(function () {});
        }
      }
      return me;
    });
  };

  HX.signOut = function () {
    var done = function (endpoint) {
      HX.post('auth.logout', endpoint ? { endpoint: endpoint } : {}, { quiet: true }).finally(function () {
        w.location.replace('/');
      });
    };
    HX.push.endpoint().then(done, function () { done(null); });
  };

  HX.registerSW = function () {
    if (!('serviceWorker' in navigator) || w.location.protocol === 'file:') { return; }
    w.addEventListener('load', function () {
      navigator.serviceWorker.register('sw.js').catch(function () { /* offline support is optional */ });
    });
  };

  /* ---------- Theme ---------- */
  HX.theme = {
    get: function () { return HX.store.get('hx-theme', 'auto'); },
    set: function (v) { HX.store.set('hx-theme', v); HX.theme.apply(); },
    apply: function () {
      var v = HX.theme.get();
      if (v === 'light' || v === 'dark') { d.documentElement.setAttribute('data-theme', v); } else { d.documentElement.removeAttribute('data-theme'); }
      var dark = v === 'dark' || (v === 'auto' && w.matchMedia('(prefers-color-scheme: dark)').matches);
      $('meta[name="theme-color"]').attr('content', dark ? '#07080a' : '#f2f3f5');
    }
  };

  /* ---------- Offline banner ---------- */
  HX.offline = function () {
    if ($('.offline-bar').length) { return; }
    var $bar = $('<div class="offline-bar" role="status" aria-live="polite"></div>').appendTo(d.body);
    // The banner holds text only while offline, so screen readers announce it once and it stays out of the page otherwise.
    var update = function () {
      var off = navigator.onLine === false;
      $bar.toggleClass('is-on', off).html(off ? HX.icon('wifi-slash', 'ic--s') + '<span>You are offline. Changes will need a connection.</span>' : '');
    };
    w.addEventListener('online', function () { update(); HX.toast('Back online', { type: 'go' }); });
    w.addEventListener('offline', update);
    update();
  };

  /* ---------- Toasts ---------- */
  HX.toast = function (title, opts) {
    opts = opts || {};
    var $wrap = $('.toasts');
    if (!$wrap.length) { $wrap = $('<div class="toasts" role="status" aria-live="polite"></div>').appendTo(d.body); }
    var type = opts.type || 'info';
    var ic = opts.icon || (type === 'go' ? 'check' : type === 'stop' ? 'warning' : 'bell');
    var $t = $('<div class="toast toast--' + type + '"><span class="toast__icon">' + HX.icon(ic, 'ic--s') + '</span><div class="toast__body"><div class="toast__title"></div>' + (opts.text ? '<div class="toast__text"></div>' : '') + '</div></div>');
    $t.find('.toast__title').text(title);
    if (opts.text) { $t.find('.toast__text').text(opts.text); }
    if (opts.onClick) { $t.css('cursor', 'pointer').on('click', function () { opts.onClick(); dismiss(); }); }
    $wrap.append($t);
    if ($wrap.children().length > 3) { $wrap.children().first().remove(); }
    var dismiss = function () {
      $t.addClass('is-leaving');
      setTimeout(function () { $t.remove(); }, 280);
    };
    setTimeout(dismiss, opts.timeout || (type === 'stop' ? 6000 : 3800));
    if (opts.haptic !== false && navigator.vibrate && type !== 'info') { try { navigator.vibrate(type === 'stop' ? [30, 40, 30] : 18); } catch (e) { /* not supported */ } }
    return $t;
  };

  /* ---------- Ripples and press feedback ---------- */
  HX.ripples = function () {
    if (HX._ripples) { return; }
    HX._ripples = true;
    $(d).on('pointerdown', '.btn, .chip, .quick__btn, .option', function (e) {
      if (HX.reduced()) { return; }
      var rect = this.getBoundingClientRect();
      var size = Math.max(rect.width, rect.height) * 2.2;
      $('<span class="ripple"></span>').css({ width: size, height: size, left: e.clientX - rect.left - size / 2, top: e.clientY - rect.top - size / 2 }).appendTo(this);
      var el = this;
      setTimeout(function () { $(el).children('.ripple').first().remove(); }, 600);
    });
  };

  /* ---------- Sheets (bottom sheet on phones, dialog on wide screens) ---------- */
  var sheetStack = [];
  var sheetSeq = 0;

  // A sheet that closes itself steps back once to drop its history entry; that step must not close the sheet below it.
  var skipPop = 0;
  w.addEventListener('popstate', function () {
    if (skipPop) { skipPop--; return; }
    var top = sheetStack[sheetStack.length - 1];
    if (top && !top.closing) { top.close(true); }
  });

  HX.sheet = function (opts) {
    var id = 'sheet' + (++sheetSeq);
    var opener = d.activeElement;
    var $scrim = $('<div class="scrim"></div>');
    var $s = $(
      '<div class="sheet' + (opts.wide ? ' sheet--wide' : '') + '" role="dialog" aria-modal="true" aria-labelledby="' + id + '-t" tabindex="-1">' +
        '<div class="sheet__grab" aria-hidden="true"></div>' +
        '<div class="sheet__head"><h2 class="sheet__title" id="' + id + '-t"></h2>' +
        '<button type="button" class="icon-btn icon-btn--bare" data-close aria-label="Close">' + HX.icon('x') + '</button></div>' +
        '<div class="sheet__body"></div>' +
        (opts.foot ? '<div class="sheet__foot"></div>' : '') +
      '</div>'
    );
    $s.find('.sheet__title').text(opts.title || '');
    $s.find('.sheet__body').html(opts.body || '');
    if (opts.foot) { $s.find('.sheet__foot').html(opts.foot); }
    // Open sheets live in their own labelled region, so no content sits outside a landmark.
    var $layer = $('#sheet-layer');
    if (!$layer.length) { $layer = $('<section id="sheet-layer" aria-label="Open panel"></section>').appendTo('body'); }
    $layer.append($scrim, $s);
    d.body.style.overflow = 'hidden';

    var api = {
      $el: $s,
      $body: $s.find('.sheet__body'),
      $foot: $s.find('.sheet__foot'),
      closing: false,
      setTitle: function (t) { $s.find('.sheet__title').text(t); },
      close: function (fromPop) {
        if (api.closing) { return; }
        api.closing = true;
        sheetStack.splice(sheetStack.indexOf(api), 1);
        $s.removeClass('is-open');
        $scrim.removeClass('is-open');
        setTimeout(function () {
          $s.remove();
          $scrim.remove();
          if (!sheetStack.length) { d.body.style.overflow = ''; }
          if (!$layer.children().length) { $layer.remove(); }
          if (opener && d.body.contains(opener)) {
            try { opener.focus({ preventScroll: true }); } catch (e) { /* element gone */ }
          } else if (!sheetStack.length && d.getElementById('view')) {
            d.getElementById('view').focus({ preventScroll: true });
          }
        }, 440);
        if (!fromPop && w.history.state && w.history.state.hxSheet === id) { skipPop++; w.history.back(); }
        if (opts.onClose) { opts.onClose(); }
      }
    };
    sheetStack.push(api);
    try { w.history.pushState({ hxSheet: id }, ''); } catch (e) { /* history unavailable */ }

    requestAnimationFrame(function () {
      requestAnimationFrame(function () {
        $s.addClass('is-open');
        $scrim.addClass('is-open');
        var $f = $s.find('[autofocus]').first();
        ($f.length ? $f : $s)[0].focus({ preventScroll: true });
      });
    });

    $scrim.on('click', function () { api.close(); });
    $s.on('click', '[data-close]', function () { api.close(); });
    $s.on('keydown', function (e) {
      if (e.key === 'Escape') { e.stopPropagation(); api.close(); return; }
      if (e.key !== 'Tab') { return; }
      var f = $s.find('a[href], button:not([disabled]), input:not([disabled]):not([type="hidden"]), select, textarea, [tabindex]:not([tabindex="-1"])').filter(':visible');
      if (!f.length) { return; }
      var first = f[0];
      var last = f[f.length - 1];
      if (e.shiftKey && d.activeElement === first) { e.preventDefault(); last.focus(); } else if (!e.shiftKey && d.activeElement === last) { e.preventDefault(); first.focus(); }
    });

    // Drag the handle down to close on phones.
    var startY = null;
    var dy = 0;
    $s.find('.sheet__grab, .sheet__head').on('pointerdown', function (e) {
      if (w.innerWidth >= 720 || $(e.target).closest('button').length) { return; }
      startY = e.clientY;
      dy = 0;
      $s.addClass('is-dragging');
      this.setPointerCapture(e.pointerId);
    }).on('pointermove', function (e) {
      if (startY === null) { return; }
      dy = Math.max(0, e.clientY - startY);
      $s.css('transform', 'translate(-50%, ' + dy + 'px)');
    }).on('pointerup pointercancel', function () {
      if (startY === null) { return; }
      startY = null;
      $s.removeClass('is-dragging').css('transform', '');
      if (dy > 110) { api.close(); }
    });

    if (opts.onOpen) { opts.onOpen(api); }
    return api;
  };

  // Escape closes the top sheet even when focus has drifted out of it (for example after its content re-renders).
  $(d).on('keydown', function (e) {
    if (e.key !== 'Escape' || !sheetStack.length || $(e.target).closest('.sheet').length) { return; }
    sheetStack[sheetStack.length - 1].close();
  });

  /** After replacing a sheet's content, keep keyboard and screen-reader focus inside it. */
  HX.keepFocus = function (sh) {
    var el = sh.$el[0];
    if (el && !el.contains(d.activeElement)) { el.focus({ preventScroll: true }); }
  };

  HX.closeSheets = function () {
    sheetStack.slice().forEach(function (s) { s.close(); });
  };

  HX.confirm = function (opts) {
    return new Promise(function (resolve) {
      var answered = false;
      var sh = HX.sheet({
        title: opts.title,
        body: '<p class="t-2">' + HX.esc(opts.text || '') + '</p>',
        foot: '<button type="button" class="btn btn--ghost" data-close>' + HX.esc(opts.cancel || 'Cancel') + '</button>' +
          '<button type="button" class="btn ' + (opts.danger ? 'btn--danger' : '') + '" data-ok>' + HX.esc(opts.ok || 'Confirm') + '</button>',
        onClose: function () { if (!answered) { resolve(false); } }
      });
      sh.$el.on('click', '[data-ok]', function () { answered = true; resolve(true); sh.close(); });
    });
  };

  /* ---------- Buttons and forms ---------- */
  HX.busy = function (btn, promise) {
    var $b = $(btn);
    if (!$b.find('.spin').length) { $b.append('<span class="spin" aria-hidden="true"></span>'); }
    $b.addClass('is-busy').attr('aria-busy', 'true');
    var done = function () { $b.removeClass('is-busy').removeAttr('aria-busy'); };
    promise.then(done, done);
    return promise;
  };

  HX.formData = function ($form) {
    var out = {};
    $.each($form.serializeArray(), function (_, f) {
      if (/\[\]$/.test(f.name)) {
        var k = f.name.slice(0, -2);
        (out[k] = out[k] || []).push(f.value);
      } else {
        out[f.name] = f.value;
      }
    });
    $form.find('input[type="checkbox"]:not([name$="[]"])').each(function () { out[this.name] = this.checked ? 1 : 0; });
    $form.find('[role="switch"][data-name]').each(function () { out[$(this).data('name')] = $(this).attr('aria-checked') === 'true' ? 1 : 0; });
    return out;
  };

  HX.clearErrors = function ($form) {
    $form.find('.field.has-error').removeClass('has-error').find('.field__error').remove();
    $form.find('[aria-invalid]').removeAttr('aria-invalid');
    $form.find('.form-error').remove();
  };

  HX.showError = function ($form, err) {
    HX.clearErrors($form);
    var $input = err.field ? $form.find('[name="' + err.field + '"], [name="' + err.field + '[]"], [data-field="' + err.field + '"]').first() : $();
    if ($input.length) {
      var $field = $input.closest('.field');
      var eid = 'err-' + Math.random().toString(36).slice(2, 8);
      $field.addClass('has-error').append('<p class="field__error" id="' + eid + '">' + HX.icon('warning', 'ic--s') + '<span></span></p>');
      $field.find('.field__error span').text(err.message);
      $input.attr({ 'aria-invalid': 'true', 'aria-describedby': eid });
      try { $input[0].focus({ preventScroll: false }); } catch (e) { /* not focusable */ }
    } else {
      var $e = $('<div class="form-error" role="alert">' + HX.icon('warning', 'ic--s') + '<span></span></div>');
      $e.find('span').text(err.message);
      $form.prepend($e);
    }
  };

  $(d).on('input change', '.field.has-error :input', function () {
    var $f = $(this).closest('.field');
    $f.removeClass('has-error').find('.field__error').remove();
    $(this).removeAttr('aria-invalid');
  });

  /** Submit a form to an action with field-level errors and a busy button. */
  HX.submit = function ($form, action, extra, opts) {
    opts = opts || {};
    HX.clearErrors($form);
    var body = $.extend(HX.formData($form), extra || {});
    var p = HX.post(action, body, { quiet: true });
    HX.busy($form.find('[type="submit"]').first(), p);
    return p.catch(function (err) {
      HX.showError($form, err);
      if (opts.toast !== false && !err.field) { /* message already shown inline */ }
      throw err;
    });
  };

  HX.seg = function ($seg) {
    var $thumb = $seg.find('.seg__thumb');
    if (!$thumb.length) { $thumb = $('<span class="seg__thumb" aria-hidden="true"></span>').prependTo($seg); }
    var place = function () {
      var $on = $seg.find('.seg__btn[aria-pressed="true"]');
      if (!$on.length) { return; }
      $thumb.css({ width: $on.outerWidth(), transform: 'translateX(' + $on.position().left + 'px)' });
    };
    $seg.on('click', '.seg__btn', function () {
      $seg.find('.seg__btn').attr('aria-pressed', 'false');
      $(this).attr('aria-pressed', 'true');
      place();
      $seg.trigger('seg:change', [$(this).data('value')]);
    });
    requestAnimationFrame(place);
    $(w).on('resize', place);
  };

  $(d).on('click', '.switch', function () {
    var on = $(this).attr('aria-checked') === 'true';
    $(this).attr('aria-checked', on ? 'false' : 'true').trigger('switch:change', [!on]);
  });

  /* ---------- Small renderers ---------- */
  HX.plate = function (plate, lg) {
    return '<span class="plate' + (lg ? ' plate--lg' : '') + '" translate="no" aria-label="Number plate ' + HX.esc(plate) + '">' + HX.esc(plate) + '</span>';
  };

  HX.empty = function (o) {
    return '<div class="empty"><div class="empty__icon">' + HX.icon(o.icon || 'sparkle') + '</div><p class="empty__title">' + HX.esc(o.title) + '</p>' +
      (o.text ? '<p class="empty__text">' + HX.esc(o.text) + '</p>' : '') + (o.action || '') + '</div>';
  };

  HX.errorCard = function (err, retryAttr) {
    return '<div class="error-card" role="alert"><strong>That didn’t load.</strong><span>' + HX.esc(err && err.message ? err.message : 'Check your connection and try again.') + '</span>' +
      '<button type="button" class="btn btn--sm btn--danger" ' + (retryAttr || 'data-retry') + '>' + HX.icon('refresh', 'ic--s') + 'Try again</button></div>';
  };

  HX.skeleton = function (kind) {
    if (kind === 'stage') {
      return '<div class="stack-lg" aria-busy="true" aria-label="Loading"><div class="skel skel--stage"></div><div class="skel skel--card"></div><div class="row-2"><div class="skel skel--card"></div><div class="skel skel--card"></div></div></div>';
    }
    var out = '<div class="stack" aria-busy="true" aria-label="Loading">';
    for (var i = 0; i < (kind || 4); i++) { out += '<div class="skel skel--card"></div>'; }
    return out + '</div>';
  };

  HX.avatar = function (name, photo, cls, verified) {
    return '<span class="avatar ' + (cls || '') + '">' + (photo ? '<img src="' + HX.esc(photo) + '" alt="" loading="lazy">' : HX.esc(HX.initials(name))) +
      (verified ? '<span class="avatar__check" title="Police-verified">' + HX.icon('check-bold') + '</span>' : '') + '</span>';
  };

  HX.stars = function (n, max) {
    var out = '<span class="stars stars--sm stars--static" aria-label="' + n + ' out of 5 stars">';
    for (var i = 1; i <= (max || 5); i++) { out += '<span class="star' + (i <= n ? ' is-on' : '') + '">' + HX.icon('star-fill') + '</span>'; }
    return out + '</span>';
  };

  /** Interactive 1-5 rating. Calls onRate(value). */
  HX.rater = function ($root, value, onRate) {
    var html = '<div class="stars" role="radiogroup" aria-label="Rate this wash">';
    for (var i = 1; i <= 5; i++) {
      html += '<button type="button" class="star' + (i <= value ? ' is-on' : '') + '" role="radio" aria-checked="' + (i === value) + '" aria-label="' + i + ' star' + (i > 1 ? 's' : '') + '" data-v="' + i + '">' + HX.icon('star-fill') + '</button>';
    }
    $root.html(html + '</div>');
    var paint = function (v) { $root.find('.star').each(function () { $(this).toggleClass('is-on', +$(this).data('v') <= v); }); };
    $root.on('mouseenter', '.star', function () { paint(+$(this).data('v')); })
      .on('mouseleave', '.stars', function () { paint(value); })
      .on('click', '.star', function () {
        value = +$(this).data('v');
        paint(value);
        $root.find('.star').attr('aria-checked', 'false');
        $(this).attr('aria-checked', 'true');
        $root.find('.star').each(function (i) {
          var $st = $(this);
          if (i < value) { setTimeout(function () { $st.removeClass('is-burst'); void $st[0].offsetWidth; $st.addClass('is-burst'); }, i * 60); }
        });
        onRate(value);
      })
      .on('keydown', '.star', function (e) {
        var v = +$(this).data('v');
        if (e.key === 'ArrowRight' || e.key === 'ArrowUp') { e.preventDefault(); $root.find('.star').eq(Math.min(4, v)).focus().click(); }
        if (e.key === 'ArrowLeft' || e.key === 'ArrowDown') { e.preventDefault(); $root.find('.star').eq(Math.max(0, v - 2)).focus().click(); }
      });
  };

  /** Hexagon progress ring. state: go | amber | stop | work | idle */
  HX.hexRing = function (pct, state, inner) {
    var pts = [];
    for (var i = 0; i < 6; i++) {
      var a = Math.PI / 180 * (60 * i - 90);
      pts.push((100 + 86 * Math.cos(a)).toFixed(2) + ',' + (100 + 86 * Math.sin(a)).toFixed(2));
    }
    var path = 'M' + pts.join(' L') + ' Z';
    var dash = state === 'work' ? '24 76' : '100 100';
    var off = state === 'work' ? 0 : 100 - Math.max(0, Math.min(100, pct));
    return '<div class="hexring hexring--' + state + '"><svg class="hexring__svg" viewBox="0 0 200 200" aria-hidden="true">' +
      '<path class="hexring__track" d="' + path + '" pathLength="100"/>' +
      '<path class="hexring__bar" d="' + path + '" pathLength="100" stroke-dasharray="' + dash + '" stroke-dashoffset="100" data-offset="' + off + '"' + (state === 'idle' ? ' style="opacity:0"' : '') + '/>' +
      '</svg>' + (inner || '') + '</div>';
  };

  HX.animateRings = function ($root) {
    $root.find('.hexring__bar').each(function () {
      var bar = this;
      var off = $(bar).data('offset');
      if (HX.reduced()) { bar.style.strokeDashoffset = off; return; }
      requestAnimationFrame(function () { requestAnimationFrame(function () { bar.style.strokeDashoffset = off; }); });
    });
  };

  var carSeq = 0;
  /** Side-profile car drawn in SVG. state: clean | dusty | plain */
  HX.carArt = function (state, cls) {
    var id = 'car' + (++carSeq);
    var body = 'M14 92c0-12 7-20 22-23l44-8c15-17 34-28 66-30h48c26 0 44 10 62 27l34 6c13 2 20 10 20 21v9c0 4-3 7-7 7h-24a28 28 0 0 0-56 0H106a28 28 0 0 0-56 0H21c-4 0-7-3-7-7z';
    return '<svg class="carart ' + (state === 'clean' ? 'is-clean' : state === 'dusty' ? 'is-dusty' : '') + ' ' + (cls || '') + '" viewBox="0 0 330 140" role="img" aria-label="Car illustration">' +
      '<defs>' +
        '<linearGradient id="' + id + 'b" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#2b3038"/><stop offset=".45" stop-color="#0d0f12"/><stop offset="1" stop-color="#050608"/></linearGradient>' +
        '<linearGradient id="' + id + 'g" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#5a6370" stop-opacity=".9"/><stop offset="1" stop-color="#14171c" stop-opacity=".95"/></linearGradient>' +
        '<linearGradient id="' + id + 's" x1="0" y1="0" x2="1" y2="0"><stop offset="0" stop-color="#fff" stop-opacity="0"/><stop offset=".5" stop-color="#fff" stop-opacity=".55"/><stop offset="1" stop-color="#fff" stop-opacity="0"/></linearGradient>' +
        '<radialGradient id="' + id + 'w"><stop offset=".55" stop-color="#2a2e35"/><stop offset=".62" stop-color="#9aa3ad"/><stop offset=".7" stop-color="#1a1d22"/><stop offset="1" stop-color="#050608"/></radialGradient>' +
        '<clipPath id="' + id + 'c"><path d="' + body + '"/></clipPath>' +
      '</defs>' +
      '<ellipse cx="165" cy="124" rx="150" ry="7" fill="#000" opacity=".55"/>' +
      '<path d="' + body + '" fill="url(#' + id + 'b)" stroke="rgba(255,255,255,.22)" stroke-width="1"/>' +
      '<path d="M98 60c13-14 29-21 52-22h22v24H96z" fill="url(#' + id + 'g)"/>' +
      '<path d="M182 38h12c20 0 35 8 48 22l2 2h-62z" fill="url(#' + id + 'g)"/>' +
      '<path d="M30 78h272" stroke="rgba(255,255,255,.14)" stroke-width="1.5"/>' +
      '<path d="M296 74l14 3" stroke="#e8f4ff" stroke-width="3" stroke-linecap="round" opacity=".85"/>' +
      '<path d="M18 80h10" stroke="#ff3b30" stroke-width="3" stroke-linecap="round" opacity=".9"/>' +
      '<g clip-path="url(#' + id + 'c)"><g class="carart__shine"><rect x="-60" y="0" width="90" height="140" fill="url(#' + id + 's)" transform="skewX(-18)"/></g>' +
        '<g class="carart__dust" fill="#c9b79a" opacity=".5"><circle cx="60" cy="96" r="1.6"/><circle cx="90" cy="88" r="1.2"/><circle cx="130" cy="98" r="1.8"/><circle cx="170" cy="86" r="1.3"/><circle cx="210" cy="96" r="1.6"/><circle cx="250" cy="90" r="1.1"/><circle cx="290" cy="94" r="1.5"/><circle cx="150" cy="70" r="1"/><circle cx="230" cy="72" r="1.2"/><rect x="40" y="100" width="260" height="8" opacity=".35"/></g>' +
      '</g>' +
      '<g class="carart__wheel"><circle cx="78" cy="103" r="23" fill="url(#' + id + 'w)"/><path d="M78 87v32M62 103h32M67 92l22 22M89 92l-22 22" stroke="#3a4048" stroke-width="2"/><circle cx="78" cy="103" r="5" fill="#9aa3ad"/></g>' +
      '<g class="carart__wheel"><circle cx="251" cy="103" r="23" fill="url(#' + id + 'w)"/><path d="M251 87v32M235 103h32M240 92l22 22M262 92l-22 22" stroke="#3a4048" stroke-width="2"/><circle cx="251" cy="103" r="5" fill="#9aa3ad"/></g>' +
    '</svg>';
  };

  HX.sparkles = function () {
    var spots = [[18, 30, 0], [70, 18, 0.25], [86, 52, 0.5], [40, 60, 0.7], [58, 36, 0.95]];
    return spots.map(function (s) {
      return '<svg class="sparkle" viewBox="0 0 24 24" style="left:' + s[0] + '%;top:' + s[1] + '%;--d:' + s[2] + 's" aria-hidden="true"><path fill="currentColor" d="M12 0l2.4 9.6L24 12l-9.6 2.4L12 24l-2.4-9.6L0 12l9.6-2.4z"/></svg>';
    }).join('');
  };

  /** Before/after photo comparison with a draggable divider and keyboard support. */
  HX.beforeAfter = function (before, after, label) {
    return '<div class="ba" data-ba>' +
      '<img src="' + HX.esc(before) + '" alt="Before: ' + HX.esc(label || 'car before cleaning') + '" loading="lazy" decoding="async">' +
      '<img class="ba__after" src="' + HX.esc(after) + '" alt="After: ' + HX.esc(label || 'car after cleaning') + '" loading="lazy" decoding="async">' +
      '<span class="ba__line"></span>' +
      '<input class="ba__range" type="range" min="0" max="100" value="50" aria-label="Compare before and after">' +
      '<span class="ba__knob">' + HX.icon('arrows-down-up', 'ic--s') + '</span>' +
      '<span class="ba__tag ba__tag--before">Before</span><span class="ba__tag ba__tag--after">After</span></div>';
  };

  $(d).on('input', '[data-ba] .ba__range', function () {
    $(this).closest('[data-ba]')[0].style.setProperty('--pos', this.value + '%');
  }).on('pointerdown', '[data-ba] .ba__range', function () {
    $(this).closest('[data-ba]').addClass('is-dragging');
  }).on('pointerup pointercancel', '[data-ba] .ba__range', function () {
    $(this).closest('[data-ba]').removeClass('is-dragging');
  });

  HX.introBA = function ($root) {
    if (HX.reduced()) { return; }
    $root.find('[data-ba]').each(function () {
      var el = this;
      var t0 = null;
      var step = function (t) {
        if (t0 === null) { t0 = t; }
        var p = Math.min(1, (t - t0) / 1600);
        var v = 50 + Math.sin(p * Math.PI * 2) * 28 * (1 - p);
        el.style.setProperty('--pos', v + '%');
        if (p < 1) { requestAnimationFrame(step); }
      };
      var io = new IntersectionObserver(function (entries) {
        if (entries[0].isIntersecting) { io.disconnect(); setTimeout(function () { requestAnimationFrame(step); }, 300); }
      }, { threshold: 0.6 });
      io.observe(el);
    });
  };

  /** Slide-to-confirm. The thumb is also a button: Enter or Space confirms for keyboard users. */
  HX.slider = function ($el, label, onConfirm) {
    $el.addClass('slide').html('<span class="slide__fill"></span><span class="slide__label"></span><button type="button" class="slide__thumb" aria-label="' + HX.esc(label) + '">' + HX.icon('arrow-right') + '</button>');
    $el.find('.slide__label').text(label);
    var $t = $el.find('.slide__thumb');
    var startX = null;
    var x = 0;
    var max = function () { return $el.innerWidth() - $t.outerWidth() - 12; };
    var set = function (v) { x = v; $el[0].style.setProperty('--x', v + 'px'); };
    var fire = function () {
      $el.addClass('is-done is-snapping');
      set(max());
      $el.find('.slide__label').text('Starting…');
      if (navigator.vibrate) { try { navigator.vibrate(20); } catch (e) { /* no-op */ } }
      onConfirm(function reset() { $el.removeClass('is-done'); set(0); $el.find('.slide__label').text(label); });
    };
    $t.on('pointerdown', function (e) {
      startX = e.clientX - x;
      $el.removeClass('is-snapping');
      this.setPointerCapture(e.pointerId);
    }).on('pointermove', function (e) {
      if (startX === null) { return; }
      set(Math.max(0, Math.min(max(), e.clientX - startX)));
    }).on('pointerup pointercancel', function () {
      if (startX === null) { return; }
      startX = null;
      if (x > max() * 0.82) { fire(); } else { $el.addClass('is-snapping'); set(0); }
    }).on('keydown', function (e) {
      if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); fire(); }
    });
  };

  /* ---------- Reveal and counters ---------- */
  HX.reveal = function ($root) {
    var $els = ($root || $(d)).find('[data-reveal]:not(.is-in)');
    if (HX.reduced() || !('IntersectionObserver' in w)) { $els.addClass('is-in'); return; }
    var io = new IntersectionObserver(function (entries) {
      entries.forEach(function (en) {
        if (en.isIntersecting) { en.target.classList.add('is-in'); io.unobserve(en.target); }
      });
    }, { rootMargin: '0px 0px -8% 0px' });
    $els.each(function (i) { this.style.setProperty('--i', Math.min(i, 8)); io.observe(this); });
  };

  HX.countUp = function ($root) {
    ($root || $(d)).find('[data-count]').each(function () {
      var el = this;
      var target = parseFloat($(el).data('count')) || 0;
      var dec = String($(el).data('count')).split('.')[1];
      var places = dec ? dec.length : 0;
      var prefix = $(el).data('prefix') || '';
      var fmt = function (v) { return prefix + (places ? v.toFixed(places) : Math.round(v).toLocaleString('en-US')); };
      if (HX.reduced()) { el.textContent = fmt(target); return; }
      var t0 = null;
      var dur = 900;
      var step = function (t) {
        if (t0 === null) { t0 = t; }
        var p = Math.min(1, (t - t0) / dur);
        el.textContent = fmt(target * (1 - Math.pow(1 - p, 3)));
        if (p < 1) { requestAnimationFrame(step); }
      };
      requestAnimationFrame(step);
    });
  };

  /* ---------- Photos: camera, resize, timestamp ---------- */
  HX.photo = {
    /** Opens the camera (or gallery on desktop). Resolves with { blob, url }. */
    take: function (stamp) {
      return new Promise(function (resolve, reject) {
        var input = d.createElement('input');
        input.type = 'file';
        input.accept = 'image/*';
        input.setAttribute('capture', 'environment');
        input.style.display = 'none';
        d.body.appendChild(input);
        var settled = false;
        var cancel = function () {
          if (settled) { return; }
          settled = true;
          input.remove();
          reject(new Error('No photo taken.'));
        };
        input.addEventListener('change', function () {
          var file = input.files && input.files[0];
          if (!file) { cancel(); return; }
          settled = true;
          input.remove();
          HX.photo.process(file, stamp).then(resolve, reject);
        });
        input.addEventListener('cancel', cancel);
        // Older browsers don't fire "cancel": when the page gets focus back with no file, treat it as cancelled.
        w.addEventListener('focus', function onFocus() {
          w.removeEventListener('focus', onFocus);
          setTimeout(function () { if (!settled && !(input.files && input.files.length)) { cancel(); } }, 1500);
        });
        input.click();
      });
    },

    process: function (file, stamp) {
      return new Promise(function (resolve, reject) {
        var url = URL.createObjectURL(file);
        var img = new Image();
        img.onload = function () {
          var max = 1600;
          var scale = Math.min(1, max / Math.max(img.naturalWidth, img.naturalHeight));
          var cw = Math.round(img.naturalWidth * scale);
          var ch = Math.round(img.naturalHeight * scale);
          var c = d.createElement('canvas');
          c.width = cw;
          c.height = ch;
          var ctx = c.getContext('2d');
          ctx.drawImage(img, 0, 0, cw, ch);
          if (stamp) {
            var band = Math.max(34, Math.round(ch * 0.055));
            var g = ctx.createLinearGradient(0, ch - band * 1.6, 0, ch);
            g.addColorStop(0, 'rgba(7,8,10,0)');
            g.addColorStop(1, 'rgba(7,8,10,0.78)');
            ctx.fillStyle = g;
            ctx.fillRect(0, ch - band * 1.6, cw, band * 1.6);
            ctx.font = '600 ' + Math.round(band * 0.42) + 'px "Instrument Sans", system-ui, sans-serif';
            ctx.fillStyle = '#19d36e';
            ctx.beginPath();
            ctx.arc(band * 0.5, ch - band * 0.5, band * 0.13, 0, Math.PI * 2);
            ctx.fill();
            ctx.fillStyle = '#ffffff';
            ctx.textBaseline = 'middle';
            ctx.fillText(stamp, band * 0.85, ch - band * 0.5);
          }
          URL.revokeObjectURL(url);
          c.toBlob(function (blob) {
            if (!blob) { reject(new Error('This photo could not be read. Try again.')); return; }
            resolve({ blob: blob, url: URL.createObjectURL(blob) });
          }, 'image/jpeg', 0.82);
        };
        img.onerror = function () { URL.revokeObjectURL(url); reject(new Error('This photo could not be read. Try another one.')); };
        img.src = url;
      });
    },

    stamp: function (plate, kind) {
      var n = new Date();
      var hm = ('0' + n.getHours()).slice(-2) + ':' + ('0' + n.getMinutes()).slice(-2);
      return 'HEXAGON  ' + plate + '  ' + HX.fmt.dateYear(HX.iso(n)) + ', ' + HX.fmt.time(HX.iso(n) + ' ' + hm).replace(' ', ' ') + '  ' + kind;
    }
  };

  /* ---------- Router (hash based, with view transitions) ---------- */
  HX.router = {
    routes: {},
    fallback: null,
    current: null,
    start: function (routes, fallback) {
      HX.router.routes = routes;
      HX.router.fallback = fallback;
      w.addEventListener('hashchange', HX.router.render);
      HX.router.render();
    },
    parse: function () {
      var h = w.location.hash.replace(/^#\/?/, '');
      var parts = h.split('/');
      return { name: parts[0] || HX.router.fallback, arg: parts.slice(1).join('/') || null };
    },
    go: function (hash) {
      if (w.location.hash === '#' + hash) { HX.router.render(); } else { w.location.hash = hash; }
    },
    render: function () {
      var r = HX.router.parse();
      var fn = HX.router.routes[r.name];
      if (!fn) { r = { name: HX.router.fallback, arg: null }; fn = HX.router.routes[r.name]; }
      var changed = !HX.router.current || HX.router.current.name !== r.name;
      HX.router.current = r;
      $('[data-tab]').each(function () {
        var on = $(this).data('tab') === r.name || ($(this).data('also') || '').split(' ').indexOf(r.name) > -1;
        if (on) { $(this).attr('aria-current', 'page'); } else { $(this).removeAttr('aria-current'); }
      });
      HX.router.moveThumb();
      var run = function () { fn(r.arg, $('#view')); };
      if (changed && d.startViewTransition && !HX.reduced()) {
        d.startViewTransition(run);
      } else {
        run();
      }
      if (changed) { w.scrollTo(0, 0); }
      var title = $('[data-tab][aria-current="page"]').first().text().trim();
      if (title) { d.title = title + ' | HEXAGON'; }
    },
    moveThumb: function () {
      var $bar = $('.tabbar');
      if (!$bar.length) { return; }
      var $on = $bar.find('[aria-current="page"]');
      var $thumb = $bar.find('.tabbar__thumb');
      if (!$on.length) { $thumb.css('opacity', 0); return; }
      $thumb.css({ opacity: 1, width: $on.outerWidth(), transform: 'translateX(' + ($on.position().left - 6) + 'px)' });
    }
  };

  $(w).on('resize', function () { HX.router.moveThumb(); });

  /* ---------- Topbar shadow without scroll listeners ---------- */
  HX.watchTopbar = function () {
    var $bar = $('.topbar');
    if (!$bar.length || !('IntersectionObserver' in w)) { return; }
    var s = d.createElement('div');
    s.style.cssText = 'position:absolute;top:0;height:1px;width:1px;';
    d.body.prepend(s);
    new IntersectionObserver(function (en) { $bar.toggleClass('is-scrolled', !en[0].isIntersecting); }).observe(s);
  };

  /* ---------- Notifications ---------- */
  var NOTIF_ICONS = {
    started: 'play', done: 'check-circle', absent: 'warning', interior_skipped: 'steering-wheel', renewal: 'calendar-check', invoice: 'receipt',
    receipt: 'seal-check', pressure: 'shower', night: 'moon', schedule: 'clock', briefing: 'sun-horizon', leave: 'calendar-x', payroll: 'hand-coins',
    advance: 'coins', instructions: 'note-pencil', interior: 'steering-wheel', night_request: 'moon', low_rating: 'star', referral: 'gift', announcement: 'megaphone'
  };

  HX.notifs = {
    unread: 0,
    open: function () {
      var sh = HX.sheet({ title: 'Notifications', body: HX.skeleton(4) });
      HX.get('notif.list').then(function (res) {
        if (!res.items.length) {
          sh.$body.html(HX.empty({ icon: 'bell', title: 'All quiet', text: 'Updates about your cleans, schedule and payments will show up here.' }));
          return;
        }
        var html = (res.unread ? '<div style="display:flex;justify-content:flex-end;margin-bottom:4px"><button type="button" class="btn btn--sm btn--soft" data-readall>' + HX.icon('check', 'ic--s') + 'Mark all as read</button></div>' : '') + '<div>';
        res.items.forEach(function (n) {
          html += '<button type="button" class="notif' + (n.read_at ? '' : ' is-unread') + '" data-id="' + n.id + '" data-link="' + HX.esc(n.link || '') + '">' +
            '<span class="notif__icon">' + HX.icon(NOTIF_ICONS[n.type] || 'bell') + '</span><span><span class="notif__title">' + HX.esc(n.title).replace(/\b[A-Z]{2,4}-\d{1,4}\b/g, '<span style="white-space:nowrap">$&</span>') + '</span>' +
            (n.body ? '<span class="notif__body" style="display:block">' + HX.esc(n.body) + '</span>' : '') +
            '<span class="notif__time" style="display:block">' + HX.esc(HX.fmt.ago(n.created_at)) + '</span></span></button>';
        });
        sh.$body.html(html + '</div>');
      }, function (err) { sh.$body.html(HX.errorCard(err)); });
      sh.$el.on('click', '[data-readall]', function () {
        HX.post('notif.read', { all: 1 }).then(function () {
          sh.$el.find('.notif').removeClass('is-unread');
          $(this).remove();
          HX.notifs.setBadge(0);
        }.bind(this));
      }).on('click', '.notif', function () {
        var id = $(this).data('id');
        var link = $(this).data('link');
        if ($(this).hasClass('is-unread')) {
          HX.post('notif.read', { id: id }, { quiet: true }).then(function (r) { HX.notifs.setBadge(r.unread); });
        }
        sh.close();
        if (link) { setTimeout(function () { HX.router.go(link); }, 120); }
      });
    },
    setBadge: function (n) {
      HX.notifs.unread = n;
      $('[data-bell]').each(function () {
        var $b = $(this);
        $b.find('.badge').remove();
        $b.attr('aria-label', n ? 'Notifications, ' + n + ' unread' : 'Notifications');
        if (n) { $b.append('<span class="badge">' + (n > 9 ? '9+' : n) + '</span>'); }
      });
    },
    poll: function (onNew) {
      var last = null;
      var tick = function () {
        if (d.hidden) { return; }
        HX.get('notif.count', null, { quiet: true }).then(function (r) {
          if (last !== null && r.latest && r.latest.id !== last) {
            HX.toast(r.latest.title, { text: r.latest.body, icon: NOTIF_ICONS[r.latest.type] || 'bell', onClick: function () { if (r.latest.link) { HX.router.go(r.latest.link); } } });
            if (onNew) { onNew(r.latest); }
          }
          last = r.latest ? r.latest.id : 0;
          HX.notifs.setBadge(r.unread);
        }, function () { /* try again next tick */ });
      };
      tick();
      setInterval(tick, 30000);
      d.addEventListener('visibilitychange', function () { if (!d.hidden) { tick(); } });
    }
  };

  $(d).on('click', '[data-bell]', function () { HX.notifs.open(); });

  /* ---------- Push notifications ---------- */
  function b64ToBytes(s) {
    var pad = '='.repeat((4 - (s.length % 4)) % 4);
    var raw = w.atob((s + pad).replace(/-/g, '+').replace(/_/g, '/'));
    var out = new Uint8Array(raw.length);
    for (var i = 0; i < raw.length; i++) { out[i] = raw.charCodeAt(i); }
    return out;
  }

  HX.push = {
    supported: function () { return 'serviceWorker' in navigator && 'PushManager' in w && 'Notification' in w && w.isSecureContext; },
    status: function () {
      if (!HX.push.supported()) { return Promise.resolve('unsupported'); }
      if (Notification.permission === 'denied') { return Promise.resolve('denied'); }
      return navigator.serviceWorker.ready.then(function (reg) {
        return reg.pushManager.getSubscription().then(function (sub) { return sub ? 'on' : 'off'; });
      });
    },
    endpoint: function () {
      if (!HX.push.supported() || !navigator.serviceWorker.controller) { return Promise.resolve(null); }
      return navigator.serviceWorker.ready.then(function (reg) { return reg.pushManager.getSubscription(); }).then(function (s) { return s ? s.endpoint : null; });
    },
    enable: function () {
      if (!HX.push.supported()) { return Promise.reject(new Error('This browser can’t show notifications. On iPhone, add HEXAGON to your Home Screen first.')); }
      return Notification.requestPermission().then(function (perm) {
        if (perm !== 'granted') { throw new Error('Notifications are blocked. Allow them for this site in your browser settings.'); }
        return HX.get('push.key');
      }).then(function (k) {
        if (!k.key) { throw new Error('Phone notifications are not set up on the server yet.'); }
        return navigator.serviceWorker.ready.then(function (reg) {
          return reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: b64ToBytes(k.key) });
        });
      }).then(function (sub) {
        return HX.post('push.subscribe', { subscription: sub.toJSON() });
      });
    },
    disable: function () {
      return navigator.serviceWorker.ready.then(function (reg) { return reg.pushManager.getSubscription(); }).then(function (sub) {
        if (!sub) { return null; }
        var ep = sub.endpoint;
        return sub.unsubscribe().then(function () { return HX.post('push.unsubscribe', { endpoint: ep }); });
      });
    }
  };

  /* ---------- Links, files, print ---------- */
  HX.wa = function (text, phone) {
    return 'https://wa.me/' + (phone || HX.state.business.whatsapp || '923399111297') + (text ? '?text=' + encodeURIComponent(text) : '');
  };

  HX.tel = function (phone) { return 'tel:+' + String(phone || HX.state.business.whatsapp || '923399111297').replace(/\D/g, ''); };

  HX.download = function (filename, text, type) {
    var blob = new Blob([text], { type: type || 'text/csv;charset=utf-8' });
    var a = d.createElement('a');
    a.href = URL.createObjectURL(blob);
    a.download = filename;
    d.body.appendChild(a);
    a.click();
    setTimeout(function () { URL.revokeObjectURL(a.href); a.remove(); }, 400);
  };

  HX.print = function (html) {
    var $root = $('.print-root');
    if (!$root.length) { $root = $('<div class="print-root"></div>').appendTo(d.body); }
    $root.html(html);
    setTimeout(function () { w.print(); }, 60);
  };

  /**
   * A month's pay, line by line: what was earned, each deduction with when and why, advances and the final amount.
   * With admin set (and the month still open) each deduction gets Waive or Restore, and extra lines get Remove.
   */
  HX.payLinesHtml = function (b, opts) {
    var e = HX.esc;
    var F = HX.fmt;
    opts = opts || {};
    var edit = opts.admin && opts.editable;
    var amt = function (n) { return (n > 0 ? '+' : n < 0 ? '−' : '') + F.money(Math.abs(n)); };
    var row = function (l) {
      var waived = l.waived;
      var acts = '';
      if (edit && l.type === 'deduct' && !l.adjustment) {
        acts = waived ? '<button type="button" class="btn btn--sm btn--ghost" data-pay-act="restore" data-ref="' + e(l.key) + '">Restore</button>' : '<button type="button" class="btn btn--sm btn--soft" data-pay-act="waive" data-ref="' + e(l.key) + '" data-label="' + e(l.label) + '">Waive</button>';
      }
      if (edit && l.adjustment) { acts = '<button type="button" class="btn btn--sm btn--ghost" data-pay-act="remove" data-id="' + l.adjustment + '">Remove</button>'; }
      var list = l.items && l.items.length ? '<details class="payline__more"><summary>' + (l.key === 'cars' ? 'See the cars' : 'See the reviews') + '</summary><p>' + l.items.map(e).join(l.key === 'cars' ? ', ' : '<br>') + '</p></details>' : '';
      return '<li class="payline' + (waived ? ' is-waived' : '') + '"><div class="payline__main"><p class="payline__label">' + e(l.label) + '</p>' +
        (l.detail ? '<p class="payline__detail">' + e(l.detail) + '</p>' : '') + list +
        (waived ? '<p class="payline__waived">Waived by ' + e(waived.by) + ', ' + e(F.dateShort(waived.at)) + ': ' + e(waived.reason) + '</p>' : '') +
        (acts ? '<div class="payline__acts">' + acts + '</div>' : '') + '</div>' +
        '<span class="payline__amt' + (l.amount < 0 && !waived ? ' is-minus' : '') + '">' + (waived ? '<s>' + amt(l.amount) + '</s>' : amt(l.amount)) + '</span></li>';
    };
    var group = function (title, type, total) {
      var ls = b.lines.filter(function (l) { return l.type === type; });
      if (!ls.length && type !== 'earn') { return ''; }
      return '<section class="paylines__group"><h3 class="paylines__head"><span>' + title + '</span><span>' + (type === 'earn' ? amt(total) : total ? amt(-total) : F.money(0)) + '</span></h3><ul class="paylines__list">' + ls.map(row).join('') + '</ul></section>';
    };
    var o = b.override;
    return '<div class="paylines">' + group('Earned', 'earn', b.earn) +
      (b.lines.some(function (l) { return l.type === 'deduct'; }) ? group('Deductions', 'deduct', b.deductions) : '<section class="paylines__group"><h3 class="paylines__head"><span>Deductions</span><span>' + F.money(0) + '</span></h3><p class="payline__detail" style="padding:8px 0">No deductions this month.</p></section>') +
      group('Salary advances', 'advance', b.advances) +
      '<div class="paylines__total"><span>' + (o ? 'Worked out' : 'Pay') + '</span><span>' + F.money(Math.max(0, b.computed)) + '</span></div>' +
      (b.computed < 0 && !o ? '<p class="payline__detail">Deductions are more than the pay, so it can’t go below ' + F.money(0) + '.</p>' : '') +
      (o ? '<div class="paylines__override"><div><p class="payline__label">Final salary set by ' + e(o.by) + ', ' + e(F.dateShort(o.at)) + '</p><p class="payline__detail">' + e(o.reason) + '</p></div><span>' + F.money(o.amount) + '</span></div>' : '') +
      '</div>';
  };

  /** Printable invoice or receipt, shared by the customer and admin screens and the public invoice link. */
  HX.invoiceDoc = function (inv, biz, methods) {
    var e = HX.esc;
    var F = HX.fmt;
    var paid = inv.status === 'paid';
    var method = paid && inv.method ? (methods && methods[inv.method]) || inv.method : '';
    var status = paid ? ['paid', 'Paid'] : inv.overdue ? ['overdue', 'Overdue'] : ['due', 'Due ' + F.date(inv.due_date)];
    // "Late Payment Penalty: A fine…" prints its title in bold.
    var term = function (t) {
      var m = /^([^:]{3,40}):\s*(.+)$/.exec(t);
      return '<li>' + (m ? '<strong>' + e(m[1]) + ':</strong> ' + e(m[2]) : e(t)) + '</li>';
    };
    var rows = inv.items.map(function (it, i) {
      return '<tr><td class="doc__n">' + (i < 9 ? '0' : '') + (i + 1) + '</td><td>' + e(it.label) + '</td><td class="r">' + F.money(it.amount) + '</td></tr>';
    }).join('');
    var meta = [['Issued', F.dateYear(inv.issue_date)], paid ? ['Paid', F.dateYear(inv.paid_at)] : ['Due', F.dateYear(inv.due_date)]];
    if (inv.period_start) { meta.push(['Service period', F.dateShort(inv.period_start) + ' to ' + F.dateYear(inv.period_end)], ['Schedule', 'Monday to Saturday']); }
    if (paid && method) { meta.push(['Paid by', method]); }
    var pay = '';
    if (!paid) {
      var ways = [];
      if (biz.pay_bank) { ways.push(['Bank transfer', e(biz.pay_bank).replace(/\n/g, '<br>')]); }
      if (biz.pay_jazzcash) { ways.push(['JazzCash', e(biz.pay_jazzcash)]); }
      if (biz.pay_easypaisa) { ways.push(['Easypaisa', e(biz.pay_easypaisa)]); }
      ways.push(['Cash', 'Welcome too']);
      pay = '<section class="doc__section"><p class="doc__label">Payment details</p><div class="doc__pay">' + ways.map(function (w) {
        return '<div class="doc__pay-item"><b>' + w[0] + '</b>' + w[1] + '</div>';
      }).join('') + '</div><p class="doc__pay-note">Once paid, share a screenshot of the payment on WhatsApp at ' + e(biz.phone) + '.</p></section>';
    }
    var received = paid ? '<section class="doc__received"><svg class="doc__seal" viewBox="0 0 52 52" aria-hidden="true"><polygon points="26,3 46,14.5 46,37.5 26,49 6,37.5 6,14.5"/><path d="M17 26.5l6 6 12-13"/></svg>' +
      '<div><p class="doc__received-title">Payment received with thanks</p><p>' + e(F.money(inv.total)) + (method ? ' by ' + e(method) : '') + ' on ' + e(F.dateYear(inv.paid_at)) + (inv.pay_ref ? ', reference ' + e(inv.pay_ref) : '') + '.</p></div></section>' : '';
    // Footer contacts are links: tap to call, email or open the website.
    var contact = [];
    var tel = String(biz.whatsapp || '').replace(/\D/g, '');
    if (biz.phone) { contact.push(tel ? '<a href="tel:+' + tel + '">' + e(biz.phone) + '</a>' : e(biz.phone)); }
    if (biz.email) { contact.push('<a href="mailto:' + e(biz.email) + '">' + e(biz.email) + '</a>'); }
    if (biz.website) { contact.push('<a href="' + e(biz.website) + '" target="_blank" rel="noopener">' + e(biz.website.replace(/^https?:\/\//, '').replace(/\/$/, '')) + '</a>'); }
    return '<article class="doc doc--' + status[0] + '">' +
      '<header class="doc__band"><svg class="doc__hex" viewBox="0 0 100 100" aria-hidden="true"><polygon points="50,3 93,27 93,73 50,97 7,73 7,27"/><polygon points="50,18 80,35 80,65 50,82 20,65 20,35"/></svg>' +
        '<div class="doc__from"><div class="doc__brand"><span class="logo-mark"></span><span class="logo-word" role="img" aria-label="' + e(biz.name || 'HEXAGON') + '"></span></div>' +
        '<p class="doc__contact">' + e(biz.address) + (biz.phone ? '<br>' + e(biz.phone) : '') + '</p></div>' +
        '<div class="doc__kind"><span class="doc__kind-label">' + (paid ? 'Receipt' : 'Invoice') + '</span><span class="doc__no">' + e(inv.number) + '</span></div></header>' +
      '<div class="doc__body">' +
        '<section class="doc__hero"><div><p class="doc__label">' + (paid ? 'Amount paid' : 'Amount due') + '</p><p class="doc__amount">' + F.money(inv.total) + '</p></div><span class="doc__status doc__status--' + status[0] + '">' + e(status[1]) + '</span></section>' +
        '<dl class="doc__meta">' + meta.map(function (m) { return '<div><dt class="doc__label">' + e(m[0]) + '</dt><dd>' + e(m[1]) + '</dd></div>'; }).join('') + '</dl>' +
        '<div class="doc__parties"><div><p class="doc__label">Billed to</p><p><strong>' + e(inv.customer.name) + '</strong><br>' + e(inv.customer.phone) + (inv.customer.email ? '<br>' + e(inv.customer.email) : '') + (inv.customer.address ? '<br>' + e(inv.customer.address) : '') + '</p></div>' +
          '<div><p class="doc__label">From</p><p><strong>' + e(biz.name || 'HEXAGON') + '</strong><br>' + e(biz.address) + (biz.email ? '<br>' + e(biz.email) : '') + '</p></div></div>' +
        '<table class="doc__items"><thead><tr><th class="doc__n"><span class="sr-only">Line</span></th><th>Description</th><th class="r">Amount</th></tr></thead><tbody>' + rows + '</tbody></table>' +
        '<div class="doc__totals">' + (inv.discount > 0 ? '<div><span>Subtotal</span><span class="r">' + F.money(inv.subtotal || inv.total + inv.discount) + '</span></div><div class="doc__discount"><span>' + e(inv.discount_note || 'Discount') + '</span><span class="r">&minus;' + F.money(inv.discount) + '</span></div>' : '') +
          '<div class="doc__grand"><span>' + (paid ? 'Total paid' : 'Total due') + '</span><span class="r">' + F.money(inv.total) + '</span></div></div>' +
        received + pay +
        (biz.terms && biz.terms.length ? '<section class="doc__section doc__terms"><p class="doc__label">Terms and conditions</p><ol>' + biz.terms.map(term).join('') + '</ol></section>' : '') +
        '<footer class="doc__foot"><span>' + e(biz.name || 'HEXAGON') + '</span>' + contact.map(function (c) { return '<span>' + c + '</span>'; }).join('') + '</footer>' +
      '</div></article>';
  };
})(window, document, jQuery);
