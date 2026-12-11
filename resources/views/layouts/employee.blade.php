<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>@yield('title', 'Today') | HEXAGON staff</title>
    <meta name="description" content="HEXAGON staff app: clock in at your location, today’s car list, photos, day-off requests.">
    <meta name="robots" content="noindex">
    <meta name="theme-color" content="#f2f3f5">
    <meta name="color-scheme" content="light dark">
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="32x32">
    <link rel="icon" href="{{ asset('images/favicon.svg') }}" type="image/svg+xml">
    <link rel="apple-touch-icon" href="{{ asset('images/apple-touch-icon.png') }}">
    <link rel="manifest" href="manifest.webmanifest">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="default">
    <meta name="apple-mobile-web-app-title" content="HEXAGON">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Instrument+Sans:wdth,wght@75..100,400..700&display=swap">
    <link rel="stylesheet" href="{{ asset('css/app.css?v=1.9.11') }}">
    <link rel="stylesheet" href="{{ asset('css/employee.css?v=1.9.11') }}">
</head>
<body>
    <a class="skip" href="#view">Skip to content</a>

    <div class="app">
        <header class="topbar">
            <a class="topbar__brand" href="{{ route('employee.dashboard') }}" aria-label="HEXAGON staff, today"><span class="logo-mark" aria-hidden="true"></span></a>
            <div class="topbar__title">
                <div class="topbar__hello" id="hello">Welcome</div>
                <div class="topbar__name truncate" id="who">{{ auth()->user()->name }}</div>
            </div>
            <div class="topbar__actions">
                <button type="button" class="icon-btn" data-bell aria-label="Notifications"><svg class="ic" aria-hidden="true"><use href="#i-bell"></use></svg></button>
            </div>
        </header>

        <main id="view" class="view" tabindex="-1">
            @yield('content')
        </main>
    </div>

    <nav class="tabbar" aria-label="Main">
        <span class="tabbar__thumb" aria-hidden="true"></span>
        <a class="tab" href="#today" data-tab="today"><svg class="ic" aria-hidden="true"><use href="#i-list-checks"></use></svg>Cars</a>
        <a class="tab" href="#clock" data-tab="clock"><svg class="ic" aria-hidden="true"><use href="#i-fingerprint"></use></svg>Clock</a>
        <a class="tab" href="#leave" data-tab="leave"><svg class="ic" aria-hidden="true"><use href="#i-calendar-x"></use></svg>Day off</a>
        <a class="tab" href="#profile" data-tab="profile"><svg class="ic" aria-hidden="true"><use href="#i-identification-badge"></use></svg>Profile</a>
    </nav>

    @include('partials.routes')
    <script src="https://code.jquery.com/jquery-3.7.1.min.js" integrity="sha256-/JqT3SQfawRcv/BIHPThkBvs0OEvtFFmqPF/lYI/Cxo=" crossorigin="anonymous"></script>
    <script src="{{ asset('js/icons.js?v=1.9.11') }}"></script>
    <script src="{{ asset('js/core.js?v=1.9.11') }}"></script>
    <script src="{{ asset('js/employee.js?v=1.9.11') }}"></script>
</body>
</html>
