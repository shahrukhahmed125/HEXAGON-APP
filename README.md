# HEXAGON app

Customer, employee and admin app for HEXAGON daily car care, Karachi.
Plain HTML, CSS, JavaScript and jQuery in the browser; a small PHP API with an SQLite database.
No build step, no Node, no Composer. Upload the folder to cPanel and open `install.php`.

## Pages

| Page | Who | What |
|------|-----|------|
| `index.html` | everyone | Sign in, or first-time setup with a 6-digit code |
| `customer.html` | customers | Today, Calendar, Perks, Billing, More |
| `employee.html` | staff | Car list, Clock, Day off, Profile |
| `admin.html` | admins | Overview, Live board, Attendance, Requests, Customers, Employees, Locations and teams, Invoices, Payroll, Perks and perfumes, Settings |
| `install.php` | owner, once | Creates the database and the first admin, then locks itself |

## Folders

- `api/index.php`: the API (`api/?a=<action>`). Actions live in `api/routes/` by role, shared logic in `api/lib/`.
- `api/cron.php`: scheduled tasks (missed visits, next-month invoices, 2-day reminders, morning briefings). Run it every 10 minutes from cPanel Cron Jobs. The API also runs it on normal traffic as a fallback.
- `api/config.php`: written by the installer. Holds the data folder path and the cron key. Never upload one from another install.
- `data/`: the SQLite database, uploaded photos, sessions and the test email outbox. Blocked from the web by `.htaccess`. Back it up.
- `css/app.css`: design tokens and shared components. `customer.css`, `employee.css`, `admin.css`, `pages.css` per area.
- `js/core.js`: API calls, sheets, toasts, photos (resize and timestamp), router, notifications, push.
- `js/icons.js`: the icon set (Phosphor light paths from the HEXAGON website plus hand-drawn icons on the same grid).
- `sw.js` and `manifest.webmanifest`: installable app, offline page and phone notifications.

## Editing

- Wording on screens: in the matching `js/*.js` file. Business details, prices, schedule, bonus rules and invoice terms: in the app, Admin > Settings.
- After changing CSS or JS, raise the `?v=` number in the HTML files and `VERSION` in `sw.js`, so phones fetch the new files.
- Requirements: PHP 7.4 or newer (tested on 8.3) with `pdo_sqlite`. `openssl` for phone notifications, PHP `mail()` for email.
