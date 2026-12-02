<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>@yield('title', 'Overview') | HEXAGON admin</title>
    <meta name="description" content="HEXAGON admin console: live operations, attendance, payroll, invoicing and user management.">
    <meta name="robots" content="noindex">
    <meta name="theme-color" content="#f2f3f5">
    <meta name="color-scheme" content="light dark">
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="32x32">
    <link rel="icon" href="{{ asset('images/favicon.svg') }}" type="image/svg+xml">
    <link rel="apple-touch-icon" href="{{ asset('images/apple-touch-icon.png') }}">
    <link rel="manifest" href="manifest.webmanifest">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Instrument+Sans:wdth,wght@75..100,400..700&display=swap">
    <link rel="stylesheet" href="{{ asset('css/app.css?v=1.9.0') }}">
    <link rel="stylesheet" href="{{ asset('css/admin.css?v=1.9.0') }}">
</head>
<body>
    <a class="skip" href="#view">Skip to content</a>

    <div class="admin">
        <aside class="side" id="side" aria-label="Admin navigation">
            <a class="side__brand" href="{{ route('admin.dashboard') }}" aria-label="HEXAGON admin, overview"><span class="logo-mark" aria-hidden="true"></span><span class="logo-word" aria-hidden="true"></span></a>
            <nav>
                <a class="side__link" href="#overview" data-tab="overview"><svg class="ic" aria-hidden="true"><use href="#i-squares-four"></use></svg>Overview</a>
                <a class="side__link" href="#board" data-tab="board"><svg class="ic" aria-hidden="true"><use href="#i-car"></use></svg>Live board</a>
                <a class="side__link" href="#attendance" data-tab="attendance"><svg class="ic" aria-hidden="true"><use href="#i-fingerprint"></use></svg>Attendance</a>
                <a class="side__link" href="#requests" data-tab="requests"><svg class="ic" aria-hidden="true"><use href="#i-list-checks"></use></svg>Requests<span class="side__count" data-req-count hidden></span></a>
                <p class="side__group">People</p>
                <a class="side__link" href="#customers" data-tab="customers"><svg class="ic" aria-hidden="true"><use href="#i-users-three"></use></svg>Customers</a>
                <a class="side__link" href="#employees" data-tab="employees"><svg class="ic" aria-hidden="true"><use href="#i-identification-badge"></use></svg>Employees</a>
                <a class="side__link" href="#locations" data-tab="locations"><svg class="ic" aria-hidden="true"><use href="#i-map-pin"></use></svg>Areas and teams</a>
                <p class="side__group">Money</p>
                <a class="side__link" href="#invoices" data-tab="invoices"><svg class="ic" aria-hidden="true"><use href="#i-receipt"></use></svg>Invoices</a>
                <a class="side__link" href="#payroll" data-tab="payroll"><svg class="ic" aria-hidden="true"><use href="#i-hand-coins"></use></svg>Payroll</a>
                <p class="side__group">Setup</p>
                <a class="side__link" href="#catalog" data-tab="catalog"><svg class="ic" aria-hidden="true"><use href="#i-tag"></use></svg>Perks and perfumes</a>
                <a class="side__link" href="#settings" data-tab="settings"><svg class="ic" aria-hidden="true"><use href="#i-sliders"></use></svg>Settings</a>
            </nav>
            <div class="side__foot">
                <div class="side__me"><span class="avatar avatar--sm" id="me-avatar"></span><div style="flex:1;min-width:0"><div class="side__me-name truncate" id="me-name">{{ auth()->user()->name }}</div><div class="side__me-role">Admin</div></div>
                    <form action="{{ route('logout') }}" method="POST" style="display: inline;">
                        @csrf
                        <button type="submit" class="icon-btn" aria-label="Sign out"><svg class="ic" aria-hidden="true"><use href="#i-sign-out"></use></svg></button>
                    </form>
                </div>
                <p class="credit" style="color:var(--on-stage-3);padding-bottom:0">Designed &amp; Developed with <svg viewBox="0 0 256 256" aria-hidden="true" focusable="false"><path d="M178 40c-20.6 0-38.5 9.5-50 25.3C116.5 49.5 98.6 40 78 40a62 62 0 0 0-62 62c0 70 103.6 126.9 108 129.3a8 8 0 0 0 8 0C136.4 228.9 240 172 240 102a62 62 0 0 0-62-62Z"/></svg><span class="sr-only">love</span> by Fast Webs</p>
            </div>
        </aside>
        <div class="scrim scrim--side" id="side-scrim"></div>

        <div class="main">
            <header class="adminbar">
                <button type="button" class="icon-btn adminbar__menu" id="menu-btn" aria-label="Open menu" aria-controls="side" aria-expanded="false"><svg class="ic" aria-hidden="true"><use href="#i-rows"></use></svg></button>
                <h1 class="adminbar__title" id="bar-title">@yield('title', 'Overview')</h1>
                <label class="areapick"><span class="sr-only">Area</span><svg class="ic ic--s" aria-hidden="true"><use href="#i-map-pin"></use></svg><select id="area-select" aria-label="Show one area or all areas"><option value="">All areas</option></select></label>
                <span class="adminbar__date" id="bar-date"></span>
                <button type="button" class="icon-btn" data-bell aria-label="Notifications"><svg class="ic" aria-hidden="true"><use href="#i-bell"></use></svg></button>
            </header>
            <main id="view" class="page" tabindex="-1">
                @yield('content')
            </main>
        </div>
    </div>

    @include('partials.routes')
    <script src="https://code.jquery.com/jquery-3.7.1.min.js" integrity="sha256-/JqT3SQfawRcv/BIHPThkBvs0OEvtFFmqPF/lYI/Cxo=" crossorigin="anonymous"></script>
    <script src="{{ asset('js/icons.js?v=1.9.0') }}"></script>
    <script src="{{ asset('js/core.js?v=1.9.0') }}"></script>
    <script src="{{ asset('js/admin.js?v=1.9.0') }}"></script>
    <script src="{{ asset('js/admin-people.js?v=1.9.0') }}"></script>
    <script src="{{ asset('js/admin-areas.js?v=1.9.0') }}"></script>
    <script src="{{ asset('js/admin-money.js?v=1.9.0') }}"></script>
    <script src="{{ asset('js/qr.js?v=1.9.0') }}"></script>
    <script src="{{ asset('js/admin-setup.js?v=1.9.0') }}"></script>
</body>
</html>
