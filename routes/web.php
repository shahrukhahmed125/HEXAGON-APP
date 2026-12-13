<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\EmployeeController;
use App\Http\Controllers\SupervisorController;
use App\Http\Controllers\Api\AuthApiController;
use App\Http\Controllers\Api\CustomerApiController;
use App\Http\Controllers\Api\EmployeeApiController;
use App\Http\Controllers\Api\AdminApiController;
use App\Http\Controllers\Api\NotificationApiController;
use App\Http\Controllers\Api\PushApiController;
use App\Http\Controllers\Api\FileApiController;

// Public read-only invoice/receipt (linked from WhatsApp messages)
Route::get('/invoice/{number}', [\App\Http\Controllers\PublicInvoiceController::class, 'show'])->name('invoice.public');

// Authentication routes
Route::get('/', [AuthController::class, 'login'])->name('login');
Route::post('/login', [AuthController::class, 'authenticate'])->name('authenticate');
Route::post('/logout', [AuthController::class, 'logout'])->name('logout')->middleware('auth');

// Auth data endpoints (JSON for JavaScript)
Route::prefix('auth')->name('auth.')->group(function () {
    Route::get('/me', [AuthApiController::class, 'me'])->name('me');
    Route::post('/login', [AuthApiController::class, 'login'])->name('login');
    Route::post('/logout', [AuthApiController::class, 'logout'])->name('logout')->middleware('auth');
    Route::post('/setup', [AuthApiController::class, 'setup'])->name('setup');
    Route::post('/profile', [AuthApiController::class, 'profile'])->name('profile')->middleware('auth');
    Route::post('/password', [AuthApiController::class, 'password'])->name('password')->middleware('auth');
});

// Customer data endpoints (JSON for JavaScript)
Route::prefix('customer/data')->name('customer.data.')->middleware(['auth', 'role:customer', 'maintenance'])->group(function () {
    Route::get('/home', [CustomerApiController::class, 'home'])->name('home');
    Route::get('/visit/{id}', [CustomerApiController::class, 'visit'])->name('visit');
    Route::get('/calendar', [CustomerApiController::class, 'calendar'])->name('calendar');
    Route::post('/rate', [CustomerApiController::class, 'rate'])->name('rate');
    Route::post('/complaints', [CustomerApiController::class, 'storeComplaint'])->name('complaints.store');
    Route::post('/complaints/{id}/resolve', [CustomerApiController::class, 'resolveComplaint'])->name('complaints.resolve');
    Route::get('/team/{id}', [CustomerApiController::class, 'teamMember'])->name('team.member');
    Route::post('/interior/cancel', [CustomerApiController::class, 'cancelInterior'])->name('interior.cancel');
    Route::post('/pressure/done', [CustomerApiController::class, 'pressureDone'])->name('pressure.done');
    Route::post('/night/cancel', [CustomerApiController::class, 'cancelNight'])->name('night.cancel');
    Route::get('/slots', [CustomerApiController::class, 'slots'])->name('slots');
    Route::post('/slot/change', [CustomerApiController::class, 'changeSlot'])->name('slot.change');
    Route::get('/night/options', [CustomerApiController::class, 'nightOptions'])->name('night.options');
    Route::post('/night/create', [CustomerApiController::class, 'createNight'])->name('night.create');
    Route::get('/perfumes', [CustomerApiController::class, 'perfumes'])->name('perfumes');
    Route::post('/car/update', [CustomerApiController::class, 'updateCar'])->name('car.update');
    Route::get('/interior/options', [CustomerApiController::class, 'interiorOptions'])->name('interior.options');
    Route::post('/interior/request', [CustomerApiController::class, 'requestInterior'])->name('interior.request');
    Route::get('/partners', [CustomerApiController::class, 'partners'])->name('partners');
    Route::get('/pass/{id}', [CustomerApiController::class, 'pass'])->name('pass');
    Route::get('/billing', [CustomerApiController::class, 'billing'])->name('billing');
    Route::get('/invoice/{id}', [CustomerApiController::class, 'invoice'])->name('invoice');
    Route::get('/profile', [CustomerApiController::class, 'profile'])->name('profile');
});

// Employee data endpoints (JSON for JavaScript)
Route::prefix('employee/data')->name('employee.data.')->middleware(['auth', 'role:employee|supervisor', 'maintenance'])->group(function () {
    Route::get('/home', [EmployeeApiController::class, 'home'])->name('home');
    Route::post('/clock', [EmployeeApiController::class, 'clock'])->name('clock');
    Route::get('/attendance', [EmployeeApiController::class, 'attendance'])->name('attendance');
    Route::get('/leave', [EmployeeApiController::class, 'leaveIndex'])->name('leave.index');
    Route::post('/leave', [EmployeeApiController::class, 'storeLeave'])->name('leave.store');
    Route::post('/leave/{id}/cancel', [EmployeeApiController::class, 'cancelLeave'])->name('leave.cancel');
    Route::get('/profile', [EmployeeApiController::class, 'profile'])->name('profile');
    Route::post('/visit/start', [EmployeeApiController::class, 'startVisit'])->name('visit.start');
    Route::post('/visit/finish', [EmployeeApiController::class, 'finishVisit'])->name('visit.finish');
    Route::post('/visit/absent', [EmployeeApiController::class, 'markAbsent'])->name('visit.absent');
    Route::post('/pressure', [EmployeeApiController::class, 'pressure'])->name('pressure');
});

// Admin data endpoints (JSON for JavaScript)
Route::prefix('admin/data')->name('admin.data.')->middleware(['auth', 'role:admin', 'audit.admin'])->group(function () {
    Route::get('/dashboard', [AdminApiController::class, 'dashboard'])->name('dashboard');
    Route::get('/board', [AdminApiController::class, 'board'])->name('board');
    Route::get('/areas', [AdminApiController::class, 'areas'])->name('areas');
    Route::get('/requests', [AdminApiController::class, 'requests'])->name('requests');
    Route::post('/requests/leave', [AdminApiController::class, 'leaveDecide'])->name('leave.decide');
    Route::post('/requests/night', [AdminApiController::class, 'nightDecide'])->name('night.decide');
    Route::post('/requests/complaints/resolve', [AdminApiController::class, 'complaintResolve'])->name('complaints.resolve');
    Route::get('/attendance', [AdminApiController::class, 'attendance'])->name('attendance');
    Route::get('/attendance/month', [AdminApiController::class, 'attendanceMonth'])->name('attendance.month');
    Route::post('/attendance/edit', [AdminApiController::class, 'attendanceEdit'])->name('attendance.edit');
    Route::get('/employees', [AdminApiController::class, 'employeesIndex'])->name('employees.index');
    Route::get('/employees/{id}', [AdminApiController::class, 'employeesShow'])->name('employees.show');
    Route::post('/employees', [AdminApiController::class, 'employeesStore'])->name('employees.store');
    Route::post('/employees/{id}/delete', [AdminApiController::class, 'employeesDelete'])->name('employees.delete');
    Route::get('/sites', [AdminApiController::class, 'sitesIndex'])->name('sites.index');
    Route::post('/sites', [AdminApiController::class, 'sitesStore'])->name('sites.store');
    Route::post('/teams', [AdminApiController::class, 'teamsStore'])->name('teams.store');
    Route::post('/teams/{id}/delete', [AdminApiController::class, 'teamsDelete'])->name('teams.delete');
    Route::get('/visits/{id}', [AdminApiController::class, 'visitsShow'])->name('visits.show');
    Route::post('/cars', [AdminApiController::class, 'carsStore'])->name('cars.store');
    Route::post('/cars/{id}/delete', [AdminApiController::class, 'carsDelete'])->name('cars.delete');
    Route::post('/customers/quick', [AdminApiController::class, 'customersQuick'])->name('customers.quick');
    Route::get('/partners', [AdminApiController::class, 'partnersIndex'])->name('partners.index');
    Route::post('/partners', [AdminApiController::class, 'partnersStore'])->name('partners.store');
    Route::get('/perfumes', [AdminApiController::class, 'perfumesIndex'])->name('perfumes.index');
    Route::post('/perfumes', [AdminApiController::class, 'perfumesStore'])->name('perfumes.store');
    Route::post('/perfumes/{id}/delete', [AdminApiController::class, 'perfumesDelete'])->name('perfumes.delete');
    Route::get('/admins', [AdminApiController::class, 'adminsIndex'])->name('admins.index');
    Route::post('/admins', [AdminApiController::class, 'adminsStore'])->name('admins.store');
    Route::get('/audit', [AdminApiController::class, 'audit'])->name('audit');
    Route::post('/advances', [AdminApiController::class, 'advancesStore'])->name('advances.store');
    Route::post('/payroll/pay', [AdminApiController::class, 'payrollPay'])->name('payroll.pay');
    Route::get('/customers', [AdminApiController::class, 'customersIndex'])->name('customers.index');
    Route::get('/customers/{id}', [AdminApiController::class, 'customersShow'])->name('customers.show');
    Route::post('/customers', [AdminApiController::class, 'customersStore'])->name('customers.store');
    Route::post('/customers/{id}/renew', [AdminApiController::class, 'customersRenew'])->name('customers.renew');
    Route::post('/customers/{id}/unsuspend', [AdminApiController::class, 'customersUnsuspend'])->name('customers.unsuspend');
    Route::post('/customers/{id}/delete', [AdminApiController::class, 'customersDelete'])->name('customers.delete');
    Route::post('/users/{id}/status', [AdminApiController::class, 'usersStatus'])->name('users.status');
    Route::post('/users/{id}/invite', [AdminApiController::class, 'usersInvite'])->name('users.invite');
    Route::post('/visits/{id}/status', [AdminApiController::class, 'visitsStatus'])->name('visits.status');
    Route::post('/cars/{id}/slot', [AdminApiController::class, 'carsSlot'])->name('cars.slot');
    Route::get('/sites/{id}/slots', [AdminApiController::class, 'sitesSlots'])->name('sites.slots');
    Route::post('/sites/{id}/delete', [AdminApiController::class, 'sitesDelete'])->name('sites.delete');
    Route::get('/invoices/prefill', [AdminApiController::class, 'invoicesPrefill'])->name('invoices.prefill');
    Route::get('/invoices/{id}', [AdminApiController::class, 'invoicesShow'])->name('invoices.show');
    Route::get('/invoices', [AdminApiController::class, 'invoicesIndex'])->name('invoices.index');
    Route::post('/invoices', [AdminApiController::class, 'invoicesStore'])->name('invoices.store');
    Route::post('/invoices/{id}/pay', [AdminApiController::class, 'invoicesPay'])->name('invoices.pay');
    Route::post('/invoices/{id}/email', [AdminApiController::class, 'invoicesEmail'])->name('invoices.email');
    Route::post('/invoices/{id}/wa-sent', [AdminApiController::class, 'invoicesWaSent'])->name('invoices.wa_sent');
    Route::post('/invoices/{id}/waive-fees', [AdminApiController::class, 'invoicesWaiveFees'])->name('invoices.waive_fees');
    Route::post('/invoices/{id}/void', [AdminApiController::class, 'invoicesVoid'])->name('invoices.void');
    Route::get('/payroll', [AdminApiController::class, 'payrollIndex'])->name('payroll');
    Route::post('/payroll/adjust', [AdminApiController::class, 'payrollAdjust'])->name('payroll.adjust');
    Route::post('/payroll/reopen', [AdminApiController::class, 'payrollReopen'])->name('payroll.reopen');
    Route::post('/advances/{id}/delete', [AdminApiController::class, 'advancesDelete'])->name('advances.delete');
    Route::get('/settings', [AdminApiController::class, 'settings'])->name('settings');
    Route::post('/settings', [AdminApiController::class, 'settingsSave'])->name('settings.save');
    Route::post('/partners/{id}/delete', [AdminApiController::class, 'partnersDelete'])->name('partners.delete');
    Route::post('/broadcast', [AdminApiController::class, 'broadcast'])->name('broadcast');
    Route::post('/cron/run', [AdminApiController::class, 'cronRun'])->name('cron.run');
    Route::post('/sample/clear', [AdminApiController::class, 'sampleClear'])->name('sample.clear');
    Route::get('/export', [AdminApiController::class, 'export'])->name('export');
    Route::post('/pressure/{id}/update', [AdminApiController::class, 'pressureUpdate'])->name('pressure.update');
    Route::post('/test-email', [AdminApiController::class, 'testEmail'])->name('test_email');
    Route::get('/backup', [AdminApiController::class, 'backup'])->name('backup');
});

// Notification endpoints (JSON for JavaScript)
Route::prefix('notifications')->name('notifications.')->middleware('auth')->group(function () {
    Route::get('/', [NotificationApiController::class, 'index'])->name('index');
    Route::post('/read', [NotificationApiController::class, 'read'])->name('read');
    Route::get('/count', [NotificationApiController::class, 'count'])->name('count');
});

// Push notification endpoints (JSON for JavaScript)
Route::prefix('push')->name('push.')->middleware('auth')->group(function () {
    Route::get('/key', [PushApiController::class, 'key'])->name('key');
    Route::post('/subscribe', [PushApiController::class, 'subscribe'])->name('subscribe');
    Route::post('/unsubscribe', [PushApiController::class, 'unsubscribe'])->name('unsubscribe');
});

// File upload endpoint (JSON for JavaScript)
Route::post('/upload', [FileApiController::class, 'upload'])->name('upload')->middleware('auth');
Route::get('/file/{id}', [FileApiController::class, 'show'])->name('file.show')->middleware('auth');

// Admin page routes
Route::middleware(['auth', 'role:admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/dashboard', [AdminController::class, 'dashboard'])->name('dashboard');
    Route::get('/overview', [AdminController::class, 'overview'])->name('overview');
    Route::get('/customers', [AdminController::class, 'customers'])->name('customers');
    Route::get('/employees', [AdminController::class, 'employees'])->name('employees');
    Route::get('/teams', [AdminController::class, 'teams'])->name('teams');
    Route::get('/settings', [AdminController::class, 'settings'])->name('settings');
});

// Customer page routes
Route::middleware(['auth', 'role:customer', 'maintenance'])->prefix('customer')->name('customer.')->group(function () {
    Route::get('/dashboard', [CustomerController::class, 'dashboard'])->name('dashboard');
    Route::get('/today', [CustomerController::class, 'today'])->name('today');
    Route::get('/calendar', [CustomerController::class, 'calendar'])->name('calendar');
    Route::get('/perks', [CustomerController::class, 'perks'])->name('perks');
    Route::get('/billing', [CustomerController::class, 'billing'])->name('billing');
    Route::get('/profile', [CustomerController::class, 'profile'])->name('profile');
});

// Employee page routes
Route::middleware(['auth', 'role:employee|supervisor', 'maintenance'])->prefix('employee')->name('employee.')->group(function () {
    Route::get('/dashboard', [EmployeeController::class, 'dashboard'])->name('dashboard');
    Route::get('/today', [EmployeeController::class, 'today'])->name('today');
    Route::get('/clock', [EmployeeController::class, 'clock'])->name('clock');
    Route::get('/leave', [EmployeeController::class, 'leave'])->name('leave');
    Route::get('/profile', [EmployeeController::class, 'profile'])->name('profile');
});

// Supervisor page routes
Route::middleware(['auth', 'role:supervisor', 'maintenance'])->prefix('supervisor')->name('supervisor.')->group(function () {
    Route::get('/dashboard', [SupervisorController::class, 'dashboard'])->name('dashboard');
    Route::get('/teams', [SupervisorController::class, 'teams'])->name('teams');
    Route::get('/employees', [SupervisorController::class, 'employees'])->name('employees');
    Route::get('/overview', [SupervisorController::class, 'overview'])->name('overview');
});


// Route::get('/run-migrations', function () {
//     Artisan::call('migrate', ['--force' => true]);

//     return nl2br(Artisan::output());
// });

// Route::get('/fresh-migrations', function () {
//     Artisan::call('migrate:fresh', ['--force' => true]);

//     return nl2br(Artisan::output());
// });


// Route::get('/run-seeders', function () {
//     Artisan::call('db:seed', ['--force' => true]);

//     return nl2br(Artisan::output());
// });

// Route::get('/storage-link', function () {
//     $target = storage_path('app/public');
//     $link = public_path('storage');

//     if (file_exists($link)) {
//         return 'Storage link or directory already exists.';
//     }

//     if (!File::exists($target)) {
//         return 'Storage target directory does not exist.';
//     }

//     File::link($target, $link);

//     return 'Storage link created successfully.';
// });

// Route::get('/optimize-app', function () {
//     Artisan::call('optimize');

//     return nl2br(Artisan::output());
// });

// Route::get('/clear-cache', function () {
//     Artisan::call('optimize:clear');

//     return nl2br(Artisan::output());
// });