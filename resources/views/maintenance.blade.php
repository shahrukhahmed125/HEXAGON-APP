<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="theme-color" content="#07080a">
<title>Maintenance | {{ $business['name'] ?? 'HEXAGON' }}</title>
<style>
  * { margin: 0; box-sizing: border-box; }
  body { min-height: 100vh; min-height: 100dvh; display: flex; align-items: center; justify-content: center; background: #07080a; color: #e8e9ec; font-family: system-ui, -apple-system, 'Segoe UI', sans-serif; padding: 24px; }
  .card { max-width: 420px; text-align: center; }
  .mark { width: 88px; height: 88px; margin: 0 auto 28px; border-radius: 24px; background: linear-gradient(145deg, #1a1d24, #0d0f14); display: flex; align-items: center; justify-content: center; border: 1px solid #23262e; }
  .mark svg { width: 52px; height: 52px; }
  h1 { font-size: 1.5rem; font-weight: 650; letter-spacing: -0.01em; margin-bottom: 10px; }
  p { color: #9aa0ab; font-size: .95rem; line-height: 1.6; }
  .pulse { width: 10px; height: 10px; border-radius: 50%; background: #f5b544; display: inline-block; margin-right: 8px; animation: p 1.6s ease-in-out infinite; }
  @keyframes p { 0%,100% { opacity: .35; } 50% { opacity: 1; } }
</style>
</head>
<body>
  <div class="card">
    <div class="mark">
      <svg viewBox="0 0 64 64" fill="none" aria-hidden="true"><path d="M32 6 54 17v15c0 13-9.4 22.4-22 26C19.4 54.4 10 45 10 32V17L32 6Z" stroke="#e8e9ec" stroke-width="3.4" stroke-linejoin="round"/><path d="M22 33.5 29 40l14-15" stroke="#f5b544" stroke-width="3.6" stroke-linecap="round" stroke-linejoin="round"/></svg>
    </div>
    <h1><span class="pulse"></span>Under maintenance</h1>
    <p>{{ $business['name'] ?? 'HEXAGON' }} is temporarily offline for scheduled maintenance. Please check back shortly — your bookings and data are safe.</p>
    <form method="POST" action="{{ route('logout') }}" style="margin-top:28px">
      @csrf
      <button type="submit" style="background:#1a1d24;border:1px solid #2a2e38;color:#e8e9ec;font:inherit;font-size:.9rem;font-weight:600;padding:12px 26px;border-radius:12px;cursor:pointer">Sign out</button>
    </form>
  </div>
</body>
</html>
