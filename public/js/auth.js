/* Sign-in page: the live hexagon field, sign in, and first-time setup with a code. */
(function (w, d, $) {
  'use strict';

  HX.injectIcons();
  HX.theme.apply();
  HX.offline();
  HX.ripples();
  HX.registerSW();

  $('[data-icon]').each(function () { $(this).html(HX.icon($(this).data('icon'))); });
  $('[data-reveal-pass]').html(HX.icon('eye'));
  $('#auth-car').html(HX.carArt('clean', 'is-arriving'));

  /* Where to go after signing in: only our own app pages. */
  var next = (function () {
    var m = w.location.search.match(/[?&]next=([^&]+)/);
    var v = m ? decodeURIComponent(m[1]) : '';
    return /^\/(admin|customer|employee|supervisor)(\/|$|#|\?)/.test(v) ? v : '';
  })();

  function goHome(user, home) {
    var dash = '/' + user.role + '/dashboard';
    var target = next && next.indexOf('/' + user.role + '/') === 0 ? next : (home || dash);
    w.location.replace(target);
  }

  HX.get('auth.me', null, { quiet: true }).then(function (me) {
    HX.state.csrf = me.csrf;
    if (me.user) { goHome(me.user); }
  }, function () { /* stay on the sign-in form */ });

  /* Tabs: sign in or set up */
  var $seg = $('#auth-seg');
  HX.seg($seg);
  function show(which) { $seg.find('.seg__btn[data-value="' + which + '"]').trigger('click'); }
  $seg.on('seg:change', function (e, v) {
    $('#login-form').prop('hidden', v !== 'login');
    $('#setup-form').prop('hidden', v !== 'setup');
    $(v === 'login' ? '#login' : '#s-phone').trigger('focus');
  });
  if (w.location.hash === '#setup') { show('setup'); }

  $(d).on('click', '[data-reveal-pass]', function () {
    var $i = $(this).siblings('input');
    var showing = $i.attr('type') === 'text';
    $i.attr('type', showing ? 'password' : 'text');
    $(this).attr({ 'aria-pressed': showing ? 'false' : 'true', 'aria-label': showing ? 'Show password' : 'Hide password' }).html(HX.icon(showing ? 'eye' : 'eye-slash'));
  });

  $('#s-code').on('input', function () { this.value = this.value.replace(/\D/g, '').slice(0, 6); });

  /* Auto-dash Pakistani mobile numbers as they are typed: 03001234567 -> 0300-1234567.
     Skipped for emails; the server accepts any format either way. */
  function maskPhone(el) {
    var raw = el.value;
    if (raw.indexOf('@') !== -1) { return; }
    var plus = /^\s*\+/.test(raw) ? '+' : '';
    var digits = raw.replace(/\D/g, '');
    var groups = null;
    if (digits.charAt(0) === '0') { groups = [4, 7]; }        // 0300-1234567 (11 digits)
    else if (digits.charAt(0) === '3') { groups = [3, 7]; }   // 300-1234567  (10 digits, no trunk 0)
    else if (digits.indexOf('92') === 0) { groups = [2, 3, 7]; } // 92-300-1234567 (12 digits)
    if (!groups) { return; }
    var max = groups.reduce(function (a, b) { return a + b; }, 0);
    digits = digits.slice(0, max);
    var segs = [], i = 0;
    groups.forEach(function (n) { var s = digits.slice(i, i + n); if (s) { segs.push(s); } i += n; });
    var out = plus + segs.join('-');
    if (out === raw) { return; }
    var caretDigits = ((raw.slice(0, el.selectionStart || raw.length).match(/\d/g)) || []).length;
    el.value = out;
    var seen = 0, pos = plus ? 1 : 0;
    for (; pos < out.length; pos++) {
      if (/\d/.test(out.charAt(pos))) { seen++; if (seen === caretDigits) { pos++; break; } }
    }
    try { el.setSelectionRange(pos, pos); } catch (e) { /* not selectable */ }
  }
  $('#login, #s-phone').on('input', function () { maskPhone(this); });

  $('#login-form').on('submit', function (e) {
    e.preventDefault();
    var $f = $(this);
    if (!$f.find('#login').val().trim()) { HX.showError($f, { field: 'login', message: 'Enter your mobile number or email.' }); return; }
    if (!$f.find('#password').val()) { HX.showError($f, { field: 'password', message: 'Enter your password.' }); return; }
    HX.submit($f, 'auth.login').then(function (r) {
      HX.state.csrf = r.csrf;
      HX.toast('Signed in. Welcome back, ' + r.user.first + '.', { type: 'go' });
      setTimeout(function () { goHome(r.user, r.home); }, 350);
    }, function () { /* shown on the form */ });
  });

  $('#setup-form').on('submit', function (e) {
    e.preventDefault();
    var $f = $(this);
    HX.submit($f, 'auth.setup').then(function (r) {
      HX.state.csrf = r.csrf;
      HX.toast('You’re all set, ' + r.user.first + '.', { type: 'go' });
      setTimeout(function () { goHome(r.user, r.home); }, 450);
    }, function () { /* shown on the form */ });
  });

  /* ---------- Live hexagon field: cells light up near the pointer, a few pulse like telltales ---------- */
  var canvas = d.querySelector('.auth__hex');
  if (!canvas || !canvas.getContext) { return; }
  var ctx = canvas.getContext('2d');
  var cells = [];
  var pointer = { x: -999, y: -999 };
  var R = 26;
  var dpr = 1;
  var running = false;

  function layout() {
    var r = canvas.getBoundingClientRect();
    dpr = Math.min(2, w.devicePixelRatio || 1);
    canvas.width = Math.round(r.width * dpr);
    canvas.height = Math.round(r.height * dpr);
    cells = [];
    var hw = Math.sqrt(3) * R;
    for (var row = -1, y = 0; y < r.height + R * 2; row++, y = row * R * 1.5) {
      for (var col = -1; col * hw < r.width + hw; col++) {
        cells.push({ x: col * hw + (row % 2 ? hw / 2 : 0), y: y, glow: 0, pulse: Math.random() < 0.035 ? Math.random() * Math.PI * 2 : null, red: Math.random() < 0.18 });
      }
    }
  }

  function hex(x, y, rad) {
    ctx.beginPath();
    for (var i = 0; i < 6; i++) {
      var a = Math.PI / 180 * (60 * i - 30);
      var px = x + rad * Math.cos(a);
      var py = y + rad * Math.sin(a);
      if (i === 0) { ctx.moveTo(px, py); } else { ctx.lineTo(px, py); }
    }
    ctx.closePath();
  }

  function draw(t) {
    var W = canvas.width / dpr;
    var H = canvas.height / dpr;
    ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
    ctx.clearRect(0, 0, W, H);
    for (var i = 0; i < cells.length; i++) {
      var c = cells[i];
      var dist = Math.hypot(c.x - pointer.x, c.y - pointer.y);
      var target = Math.max(0, 1 - dist / 170);
      c.glow += (target - c.glow) * 0.08;
      var fade = Math.max(0, 1 - c.y / (H * 0.95));
      hex(c.x, c.y, R - 3);
      ctx.strokeStyle = 'rgba(244,245,247,' + (0.035 + c.glow * 0.28) * (0.35 + fade * 0.65) + ')';
      ctx.lineWidth = 1;
      ctx.stroke();
      if (c.glow > 0.02) {
        ctx.fillStyle = 'rgba(25,211,110,' + c.glow * 0.08 + ')';
        ctx.fill();
      }
      if (c.pulse !== null) {
        var p = (Math.sin(t / 900 + c.pulse) + 1) / 2;
        ctx.beginPath();
        ctx.arc(c.x, c.y, 2.2, 0, Math.PI * 2);
        ctx.fillStyle = (c.red ? 'rgba(255,59,48,' : 'rgba(25,211,110,') + (0.25 + p * 0.75) * fade + ')';
        ctx.shadowColor = c.red ? 'rgba(255,59,48,0.9)' : 'rgba(25,211,110,0.9)';
        ctx.shadowBlur = 10 * p;
        ctx.fill();
        ctx.shadowBlur = 0;
      }
    }
  }

  function loop(t) {
    if (!running) { return; }
    draw(t);
    requestAnimationFrame(loop);
  }

  function start() {
    layout();
    if (HX.reduced()) { draw(0); return; }
    if (!running) { running = true; requestAnimationFrame(loop); }
  }

  var stage = d.querySelector('.auth__stage');
  stage.addEventListener('pointermove', function (e) {
    var r = canvas.getBoundingClientRect();
    pointer.x = e.clientX - r.left;
    pointer.y = e.clientY - r.top;
  });
  stage.addEventListener('pointerleave', function () { pointer.x = -999; pointer.y = -999; });
  d.addEventListener('visibilitychange', function () {
    if (d.hidden) { running = false; } else { start(); }
  });
  var resizeTimer;
  w.addEventListener('resize', function () { clearTimeout(resizeTimer); resizeTimer = setTimeout(layout, 150); });
  start();
})(window, document, jQuery);
