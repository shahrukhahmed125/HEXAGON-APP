<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\EmployeeController;
use App\Http\Controllers\SupervisorController;
use App\Http\Controllers\Api\ApiController;
use App\Http\Controllers\Api\AuthApiController;
use App\Http\Controllers\Api\CustomerApiController;
use App\Http\Controllers\Api\EmployeeApiController;
use App\Http\Controllers\Api\AdminApiController;
use App\Http\Controllers\Api\NotificationApiController;
use App\Http\Controllers\Api\PushApiController;
use App\Http\Controllers\Api\FileApiController;

// Authentication routes
Route::get('/', [AuthController::class, 'login'])->name('login');
Route::post('/login', [AuthController::class, 'authenticate'])->name('authenticate');
Route::get('/logout', [AuthController::class, 'logout'])->name('logout')->middleware('auth');

// API routes for JavaScript - Auth
Route::prefix('api/auth')->name('api.auth.')->middleware('web')->group(function () {
    Route::get('/me', [AuthApiController::class, 'me'])->name('me');
    Route::post('/login', [AuthApiController::class, 'login'])->name('login');
    Route::post('/logout', [AuthApiController::class, 'logout'])->name('logout')->middleware('auth');
    Route::post('/setup', [AuthApiController::class, 'setup'])->name('setup');
    Route::post('/profile', [AuthApiController::class, 'profile'])->name('profile')->middleware('auth');
    Route::post('/password', [AuthApiController::class, 'password'])->name('password')->middleware('auth');
});

// API routes for JavaScript - Customer
Route::prefix('api/customer')->name('api.customer.')->middleware(['web', 'auth', 'role:customer'])->group(function () {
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

// API routes for JavaScript - Employee
Route::prefix('api/employee')->name('api.employee.')->middleware(['web', 'auth', 'role:employee'])->group(function () {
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

// API routes for JavaScript - Admin
Route::prefix('api/admin')->name('api.admin.')->middleware(['web', 'auth', 'role:admin'])->group(function () {
    Route::get('/dashboard', [AdminApiController::class, 'dashboard'])->name('dashboard');
    Route::get('/areas', [AdminApiController::class, 'areas'])->name('areas');
    Route::get('/customers', [AdminApiController::class, 'customersIndex'])->name('customers.index');
    Route::get('/customers/{id}', [AdminApiController::class, 'customersShow'])->name('customers.show');
    Route::post('/customers', [AdminApiController::class, 'customersStore'])->name('customers.store');
    Route::post('/customers/{id}/renew', [AdminApiController::class, 'customersRenew'])->name('customers.renew');
    Route::post('/customers/{id}/unsuspend', [AdminApiController::class, 'customersUnsuspend'])->name('customers.unsuspend');
    Route::post('/users/{id}/status', [AdminApiController::class, 'usersStatus'])->name('users.status');
    Route::post('/users/{id}/invite', [AdminApiController::class, 'usersInvite'])->name('users.invite');
    Route::post('/visits/{id}/status', [AdminApiController::class, 'visitsStatus'])->name('visits.status');
    Route::post('/cars/{id}/slot', [AdminApiController::class, 'carsSlot'])->name('cars.slot');
    Route::get('/sites/{id}/slots', [AdminApiController::class, 'sitesSlots'])->name('sites.slots');
    Route::post('/sites/{id}/delete', [AdminApiController::class, 'sitesDelete'])->name('sites.delete');
    Route::get('/invoices/{id}', [AdminApiController::class, 'invoicesShow'])->name('invoices.show');
    Route::get('/invoices', [AdminApiController::class, 'invoicesIndex'])->name('invoices.index');
    Route::post('/invoices', [AdminApiController::class, 'invoicesStore'])->name('invoices.store');
    Route::post('/invoices/{id}/pay', [AdminApiController::class, 'invoicesPay'])->name('invoices.pay');
    Route::post('/invoices/{id}/email', [AdminApiController::class, 'invoicesEmail'])->name('invoices.email');
    Route::post('/invoices/{id}/wa-sent', [AdminApiController::class, 'invoicesWaSent'])->name('invoices.wa_sent');
    Route::post('/invoices/{id}/waive-fees', [AdminApiController::class, 'invoicesWaiveFees'])->name('invoices.waive_fees');
    Route::post('/invoices/{id}/void', [AdminApiController::class, 'invoicesVoid'])->name('invoices.void');
    Route::get('/invoices/prefill', [AdminApiController::class, 'invoicesPrefill'])->name('invoices.prefill');
    Route::get('/payroll', [AdminApiController::class, 'payroll'])->name('payroll');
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

// API routes for JavaScript - Notifications
Route::prefix('api/notifications')->name('api.notifications.')->middleware(['web', 'auth'])->group(function () {
    Route::get('/', [NotificationApiController::class, 'index'])->name('index');
    Route::post('/read', [NotificationApiController::class, 'read'])->name('read');
    Route::get('/count', [NotificationApiController::class, 'count'])->name('count');
});

// API routes for JavaScript - Push Notifications
Route::prefix('api/push')->name('api.push.')->middleware(['web', 'auth'])->group(function () {
    Route::get('/key', [PushApiController::class, 'key'])->name('key');
    Route::post('/subscribe', [PushApiController::class, 'subscribe'])->name('subscribe');
    Route::post('/unsubscribe', [PushApiController::class, 'unsubscribe'])->name('unsubscribe');
});

// API routes for JavaScript - File Upload
Route::prefix('api')->name('api.')->middleware(['web', 'auth'])->group(function () {
    Route::post('/upload', [FileApiController::class, 'upload'])->name('upload');
});

// Admin routes (page navigation)
Route::middleware(['auth', 'role:admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/dashboard', [AdminController::class, 'dashboard'])->name('dashboard');
    Route::get('/overview', [AdminController::class, 'overview'])->name('overview');
    Route::get('/customers', [AdminController::class, 'customers'])->name('customers');
    Route::get('/employees', [AdminController::class, 'employees'])->name('employees');
    Route::get('/teams', [AdminController::class, 'teams'])->name('teams');
    Route::get('/settings', [AdminController::class, 'settings'])->name('settings');
});

// Customer routes (page navigation)
Route::middleware(['auth', 'role:customer'])->prefix('customer')->name('customer.')->group(function () {
    Route::get('/dashboard', [CustomerController::class, 'dashboard'])->name('dashboard');
    Route::get('/today', [CustomerController::class, 'today'])->name('today');
    Route::get('/calendar', [CustomerController::class, 'calendar'])->name('calendar');
    Route::get('/perks', [CustomerController::class, 'perks'])->name('perks');
    Route::get('/billing', [CustomerController::class, 'billing'])->name('billing');
    Route::get('/profile', [CustomerController::class, 'profile'])->name('profile');
});

// Employee routes (page navigation)
Route::middleware(['auth', 'role:employee'])->prefix('employee')->name('employee.')->group(function () {
    Route::get('/dashboard', [EmployeeController::class, 'dashboard'])->name('dashboard');
    Route::get('/today', [EmployeeController::class, 'today'])->name('today');
    Route::get('/clock', [EmployeeController::class, 'clock'])->name('clock');
    Route::get('/leave', [EmployeeController::class, 'leave'])->name('leave');
    Route::get('/profile', [EmployeeController::class, 'profile'])->name('profile');
});

// Supervisor routes (page navigation)
Route::middleware(['auth', 'role:supervisor'])->prefix('supervisor')->name('supervisor.')->group(function () {
    Route::get('/dashboard', [SupervisorController::class, 'dashboard'])->name('dashboard');
    Route::get('/teams', [SupervisorController::class, 'teams'])->name('teams');
    Route::get('/employees', [SupervisorController::class, 'employees'])->name('employees');
    Route::get('/overview', [SupervisorController::class, 'overview'])->name('overview');
});
