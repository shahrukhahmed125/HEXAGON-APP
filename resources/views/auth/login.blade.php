<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <title>Sign in | HEXAGON app</title>
  <meta name="description" content="Sign in to the HEXAGON app to see today’s clean, before and after photos, your schedule and invoices. For HEXAGON customers and staff in Karachi.">
  <meta name="theme-color" content="#07080a">
  <meta name="color-scheme" content="light dark">
  <link rel="canonical" href="https://app.hexagoncarcare.pk/">
  <meta property="og:type" content="website">
  <meta property="og:site_name" content="HEXAGON">
  <meta property="og:title" content="HEXAGON app: your daily car care, live">
  <meta property="og:description" content="See when your car was cleaned, with before and after photos, change your time, rate each wash and pay your invoices.">
  <meta property="og:url" content="https://app.hexagoncarcare.pk/">
  <meta property="og:image" content="https://app.hexagoncarcare.pk/images/og-image.jpg">
  <meta property="og:image:width" content="1200">
  <meta property="og:image:height" content="630">
  <meta property="og:image:alt" content="HEXAGON app on a phone, showing a gloss black car marked as cleaned">
  <meta name="twitter:card" content="summary_large_image">
  <meta name="twitter:title" content="HEXAGON app: your daily car care, live">
  <meta name="twitter:description" content="See when your car was cleaned, with before and after photos, change your time, rate each wash and pay your invoices.">
  <meta name="twitter:image" content="https://app.hexagoncarcare.pk/images/og-image.jpg">
  <link rel="icon" href="favicon.ico" sizes="32x32">
  <link rel="icon" href="{{ asset('images/favicon.svg') }}" type="image/svg+xml">
  <link rel="apple-touch-icon" href="{{ asset('images/apple-touch-icon.png') }}">
  <link rel="manifest" href="manifest.webmanifest">
  <meta name="apple-mobile-web-app-capable" content="yes">
  <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
  <meta name="apple-mobile-web-app-title" content="HEXAGON">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Instrument+Sans:wdth,wght@75..100,400..700&display=swap">
  <link rel="stylesheet" href="{{ asset('css/app.css?v=1.9.4') }}">
  @verbatim
  <script type="application/ld+json">
  {
    "@context": "https://schema.org",
    "@type": "WebApplication",
    "name": "HEXAGON app",
    "url": "https://app.hexagoncarcare.pk/",
    "applicationCategory": "LifestyleApplication",
    "operatingSystem": "Any (web app for Android, iPhone and desktop)",
    "description": "Customer and staff app for HEXAGON, a daily car care subscription in Karachi: today’s clean with before and after photos, schedule changes, ratings, perfume choice, night service requests and invoices.",
    "provider": {
      "@type": "AutoWash",
      "name": "HEXAGON",
      "url": "https://www.hexagoncarcare.pk/",
      "telephone": "+92-339-9111297",
      "slogan": "Showroom shine. Six days a week.",
      "areaServed": { "@type": "City", "name": "Karachi" }
    },
    "offers": { "@type": "Offer", "price": "0", "priceCurrency": "PKR", "description": "Included with every HEXAGON subscription" }
  }
  </script>
  @endverbatim
</head>
<body>
  <a class="skip" href="#main">Skip to sign-in</a>

  <div class="auth">
    <section class="auth__stage" aria-label="HEXAGON">
      <canvas class="auth__hex" aria-hidden="true"></canvas>
      <div class="auth__brand"><span class="logo-mark" aria-hidden="true"></span><span class="logo-word" role="img" aria-label="HEXAGON"></span></div>
      <a class="icon-btn icon-btn--wa auth__wa" href="https://wa.me/923399111297?text=Hi%20HEXAGON!%20I%20need%20help%20with%20the%20app." target="_blank" rel="noopener" aria-label="Chat with HEXAGON on WhatsApp" data-icon="whatsapp-logo"></a>
      <div>
        <h1 class="auth__headline">Showroom shine. Six days a week.</h1>
        <p class="auth__sub">Today’s clean, before and after photos, your schedule and invoices, all in one place.</p>
      </div>
      <div class="auth__car" id="auth-car"></div>
    </section>

    <main class="auth__panel" id="main">
      <div class="auth__form">
        <div class="seg" id="auth-seg" role="group" aria-label="Choose how to sign in" style="margin-bottom:24px">
          <button type="button" class="seg__btn" data-value="login" aria-pressed="true">Sign in</button>
          <button type="button" class="seg__btn" data-value="setup" aria-pressed="false">First time here?</button>
        </div>

        <form id="login-form" novalidate>
          @csrf
          <h2 class="auth__title">Welcome back</h2>
          <p class="auth__intro">Sign in with your mobile number and password.</p>
          <div id="login-errors" class="field__error" style="margin-bottom: 16px; display: none;"></div>
          <div class="field">
            <label class="label" for="login">Mobile number or email</label>
            <input class="input" id="login" name="login" type="text" inputmode="email" autocomplete="username" spellcheck="false" placeholder="e.g. 0300-1234567" required>
          </div>
          <div class="field">
            <label class="label" for="password">Password</label>
            <div class="input-wrap">
              <input class="input" id="password" name="password" type="password" autocomplete="current-password" required>
              <button type="button" class="icon-btn icon-btn--bare input-wrap__btn" data-reveal-pass aria-label="Show password" aria-pressed="false"></button>
            </div>
          </div>
          <button class="btn btn--lg btn--block" type="submit" style="margin-top:24px">Sign in<span class="btn__end" data-icon="arrow-right"></span></button>
        </form>

        <form id="setup-form" novalidate hidden>
          <h2 class="auth__title">Set up your account</h2>
          <p class="auth__intro">Enter your mobile number and the 6-digit code HEXAGON sent you on WhatsApp, then choose a password.</p>
          <div class="field">
            <label class="label" for="s-phone">Mobile number</label>
            <input class="input" id="s-phone" name="phone" type="tel" inputmode="tel" autocomplete="tel" placeholder="e.g. 0300-1234567" required>
          </div>
          <div class="field">
            <label class="label" for="s-code">Setup code</label>
            <input class="input num" id="s-code" name="code" type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="6" pattern="[0-9]{6}" placeholder="6 digits" required style="letter-spacing:0.3em">
          </div>
          <div class="field">
            <label class="label" for="s-pass">New password</label>
            <div class="input-wrap">
              <input class="input" id="s-pass" name="password" type="password" autocomplete="new-password" minlength="8" required aria-describedby="s-pass-hint">
              <button type="button" class="icon-btn icon-btn--bare input-wrap__btn" data-reveal-pass aria-label="Show password" aria-pressed="false"></button>
            </div>
            <p class="field__hint" id="s-pass-hint">At least 8 characters.</p>
          </div>
          <button class="btn btn--lg btn--block" type="submit" style="margin-top:24px">Set password and sign in<span class="btn__end" data-icon="arrow-right"></span></button>
        </form>

        <p class="auth__alt">Forgot your password or code? <a href="https://wa.me/923399111297?text=Hi%20HEXAGON!%20I%20need%20a%20new%20setup%20code%20for%20the%20app." target="_blank" rel="noopener">Message us on WhatsApp</a> for a new one.</p>
        <p class="auth__alt t-xs" style="margin-top:28px"><a href="/privacy.html">Privacy</a> &nbsp;&middot;&nbsp; <a href="/terms.html">Terms</a></p>
        <p class="credit">Designed &amp; Developed with <svg viewBox="0 0 256 256" aria-hidden="true" focusable="false"><path d="M178 40c-20.6 0-38.5 9.5-50 25.3C116.5 49.5 98.6 40 78 40a62 62 0 0 0-62 62c0 70 103.6 126.9 108 129.3a8 8 0 0 0 8 0C136.4 228.9 240 172 240 102a62 62 0 0 0-62-62Z"/></svg><span class="sr-only">love</span> by Fast Webs</p>
      </div>
    </main>
  </div>

  @include('partials.routes')
  <script src="https://code.jquery.com/jquery-3.7.1.min.js" integrity="sha256-/JqT3SQfawRcv/BIHPThkBvs0OEvtFFmqPF/lYI/Cxo=" crossorigin="anonymous"></script>
  <script src="{{ asset('js/icons.js?v=1.9.4') }}"></script>
  <script src="{{ asset('js/core.js?v=1.9.4') }}"></script>
  <script src="{{ asset('js/auth.js?v=1.9.4') }}"></script>
</body>
</html>
