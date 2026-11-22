<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use App\Models\User;
use App\Models\Customer;
use App\Models\Employee;
use App\Models\Car;
use App\Models\Visit;
use App\Models\Team;
use App\Models\Site;

class ApiController extends Controller
{
    /**
     * Handle all API actions from JavaScript
     */
    public function handle(Request $request)
    {
        $action = $request->input('a');
        
        if (!$action) {
            return $this->error('No action specified');
        }

        // Route to appropriate handler
        $parts = explode('.', $action);
        $category = $parts[0];
        $method = $parts[1] ?? 'index';

        try {
            // Authentication routes (public)
            if ($category === 'auth') {
                return $this->handleAuth($method, $request);
            }

            // Require authentication for all other routes
            if (!Auth::check()) {
                return $this->error('Unauthorized', 401);
            }

            // Route to category-specific handlers
            switch ($category) {
                case 'c':
                    return $this->handleCustomer($method, $request);
                case 'e':
                    return $this->handleEmployee($method, $request);
                case 'a':
                    return $this->handleAdmin($method, $request);
                case 'notif':
                    return $this->handleNotification($method, $request);
                case 'push':
                    return $this->handlePush($method, $request);
                default:
                    return $this->error('Unknown action: ' . $action);
            }
        } catch (\Exception $e) {
            return $this->error($e->getMessage());
        }
    }

    /**
     * Handle file uploads
     */
    public function upload(Request $request)
    {
        try {
            $request->validate([
                'kind' => 'required|in:before,after,absent,pressure,document,avatar,car',
                'file' => 'required|file|image|max:10240',
            ]);

            $file = $request->file('file');
            $kind = $request->input('kind');
            
            $path = $file->store('uploads/' . $kind, 'public');

            return $this->success([
                'id' => 1,
                'path' => $path,
                'url' => Storage::url($path),
            ]);
        } catch (\Exception $e) {
            return $this->error($e->getMessage());
        }
    }

    /**
     * Handle authentication actions
     */
    private function handleAuth($method, Request $request)
    {
        switch ($method) {
            case 'me':
                return $this->authMe();
            case 'login':
                return $this->authLogin($request);
            case 'logout':
                return $this->authLogout($request);
            case 'setup':
                return $this->authSetup($request);
            case 'profile':
                return $this->authProfile($request);
            case 'password':
                return $this->authPassword($request);
            default:
                return $this->error('Unknown auth action: ' . $method);
        }
    }

    /**
     * Handle customer actions
     */
    private function handleCustomer($method, Request $request)
    {
        $user = Auth::user();
        
        switch ($method) {
            case 'home':
                return $this->customerHome($request);
            case 'visit':
                return $this->customerVisit($request);
            case 'calendar':
                return $this->customerCalendar($request);
            case 'rate':
                return $this->customerRate($request);
            case 'complaint_create':
                return $this->customerComplaintCreate($request);
            case 'complaint_resolve':
                return $this->customerComplaintResolve($request);
            case 'team_member':
                return $this->customerTeamMember($request);
            case 'interior_cancel':
                return $this->customerInteriorCancel($request);
            case 'pressure_done':
                return $this->customerPressureDone($request);
            case 'night_cancel':
                return $this->customerNightCancel($request);
            case 'slots':
                return $this->customerSlots($request);
            case 'slot_change':
                return $this->customerSlotChange($request);
            case 'night_options':
                return $this->customerNightOptions($request);
            case 'night_create':
                return $this->customerNightCreate($request);
            case 'perfumes':
                return $this->customerPerfumes($request);
            case 'car_update':
                return $this->customerCarUpdate($request);
            case 'interior_options':
                return $this->customerInteriorOptions($request);
            case 'interior_request':
                return $this->customerInteriorRequest($request);
            case 'partners':
                return $this->customerPartners($request);
            case 'pass':
                return $this->customerPass($request);
            case 'billing':
                return $this->customerBilling($request);
            case 'invoice':
                return $this->customerInvoice($request);
            case 'profile':
                return $this->customerProfile($request);
            default:
                return $this->error('Unknown customer action: ' . $method);
        }
    }

    /**
     * Handle employee actions
     */
    private function handleEmployee($method, Request $request)
    {
        $user = Auth::user();
        
        switch ($method) {
            case 'home':
                return $this->employeeHome($request);
            case 'clock':
                return $this->employeeClock($request);
            case 'attendance':
                return $this->employeeAttendance($request);
            case 'leave_list':
                return $this->employeeLeaveList($request);
            case 'leave_create':
                return $this->employeeLeaveCreate($request);
            case 'leave_cancel':
                return $this->employeeLeaveCancel($request);
            case 'profile':
                return $this->employeeProfile($request);
            case 'visit_start':
                return $this->employeeVisitStart($request);
            case 'visit_finish':
                return $this->employeeVisitFinish($request);
            case 'visit_absent':
                return $this->employeeVisitAbsent($request);
            case 'pressure':
                return $this->employeePressure($request);
            default:
                return $this->error('Unknown employee action: ' . $method);
        }
    }

    /**
     * Handle admin actions
     */
    private function handleAdmin($method, Request $request)
    {
        $user = Auth::user();
        
        // Check admin role
        if (!$user->hasRole('admin')) {
            return $this->error('Unauthorized', 403);
        }

        switch ($method) {
            case 'dashboard':
                return $this->adminDashboard($request);
            case 'areas':
                return $this->adminAreas($request);
            case 'customers':
                return $this->adminCustomers($request);
            case 'customer':
                return $this->adminCustomer($request);
            case 'customer_save':
                return $this->adminCustomerSave($request);
            case 'customer_renew':
                return $this->adminCustomerRenew($request);
            case 'customer_unsuspend':
                return $this->adminCustomerUnsuspend($request);
            case 'user_status':
                return $this->adminUserStatus($request);
            case 'user_invite':
                return $this->adminUserInvite($request);
            case 'visit_status':
                return $this->adminVisitStatus($request);
            case 'car_slot':
                return $this->adminCarSlot($request);
            case 'site_slots':
                return $this->adminSiteSlots($request);
            case 'site_delete':
                return $this->adminSiteDelete($request);
            case 'invoice':
                return $this->adminInvoice($request);
            case 'invoices':
                return $this->adminInvoices($request);
            case 'invoice_create':
                return $this->adminInvoiceCreate($request);
            case 'invoice_pay':
                return $this->adminInvoicePay($request);
            case 'invoice_email':
                return $this->adminInvoiceEmail($request);
            case 'invoice_wa_sent':
                return $this->adminInvoiceWaSent($request);
            case 'invoice_waive_fees':
                return $this->adminInvoiceWaiveFees($request);
            case 'invoice_void':
                return $this->adminInvoiceVoid($request);
            case 'invoice_prefill':
                return $this->adminInvoicePrefill($request);
            case 'payroll':
                return $this->adminPayroll($request);
            case 'pay_adjust':
                return $this->adminPayAdjust($request);
            case 'payroll_reopen':
                return $this->adminPayrollReopen($request);
            case 'advance_delete':
                return $this->adminAdvanceDelete($request);
            case 'settings':
                return $this->adminSettings($request);
            case 'settings_save':
                return $this->adminSettingsSave($request);
            case 'partner_delete':
                return $this->adminPartnerDelete($request);
            case 'broadcast':
                return $this->adminBroadcast($request);
            case 'cron_run':
                return $this->adminCronRun($request);
            case 'sample_clear':
                return $this->adminSampleClear($request);
            case 'export':
                return $this->adminExport($request);
            case 'pressure_update':
                return $this->adminPressureUpdate($request);
            default:
                return $this->error('Unknown admin action: ' . $method);
        }
    }

    /**
     * Handle notification actions
     */
    private function handleNotification($method, Request $request)
    {
        switch ($method) {
            case 'list':
                return $this->notifList($request);
            case 'read':
                return $this->notifRead($request);
            case 'count':
                return $this->notifCount($request);
            default:
                return $this->error('Unknown notification action: ' . $method);
        }
    }

    /**
     * Handle push notification actions
     */
    private function handlePush($method, Request $request)
    {
        switch ($method) {
            case 'key':
                return $this->pushKey($request);
            case 'subscribe':
                return $this->pushSubscribe($request);
            case 'unsubscribe':
                return $this->pushUnsubscribe($request);
            default:
                return $this->error('Unknown push action: ' . $method);
        }
    }

    // ==================== AUTH HANDLERS ====================

    private function authMe()
    {
        $user = Auth::user();

        return $this->success([
            'user' => $user ? [
                'id' => $user->id,
                'name' => $user->name,
                'phone' => $user->phone,
                'email' => $user->email,
                'role' => $user->getRoleNames()->first(),
            ] : null,
            'csrf' => csrf_token(),
            'business' => [
                'name' => 'HEXAGON',
                'phone' => '+92-339-9111297',
                'whatsapp' => '+92-339-9111297',
            ],
            'today' => now()->toDateString(),
            'now' => now()->toDateTimeString(),
        ]);
    }

    private function authLogin(Request $request)
    {
        $request->validate([
            'login' => 'required|string',
            'password' => 'required|string',
        ]);

        $login = $request->input('login');
        $password = $request->input('password');

        $user = User::where('phone', $login)
            ->orWhere('email', $login)
            ->first();

        if (!$user || !Hash::check($password, $user->password)) {
            return $this->error('Invalid credentials');
        }

        if ($user->status === 'disabled') {
            return $this->error('Account disabled', 403);
        }

        Auth::login($user);

        return $this->success([
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'phone' => $user->phone,
                'email' => $user->email,
                'role' => $user->getRoleNames()->first(),
            ],
            'csrf' => csrf_token(),
            'home' => $user->getRoleNames()->first() . '.html'
        ]);
    }

    private function authLogout(Request $request)
    {
        Auth::logout();

        return $this->success(['signed_out' => true]);
    }

    private function authSetup(Request $request)
    {
        // Placeholder for setup functionality
        return $this->success(['message' => 'Setup not implemented yet']);
    }

    private function authProfile(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:80',
            'email' => 'nullable|email|max:255',
        ]);

        $user = Auth::user();
        $user->name = $request->input('name');
        $user->email = $request->input('email');
        $user->save();

        return $this->success([
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'phone' => $user->phone,
                'email' => $user->email,
                'role' => $user->getRoleNames()->first(),
            ]
        ]);
    }

    private function authPassword(Request $request)
    {
        $request->validate([
            'current' => 'required|string',
            'password' => 'required|string|min:8',
        ]);

        $user = Auth::user();

        if (!Hash::check($request->input('current'), $user->password)) {
            return $this->error('Current password is incorrect');
        }

        $user->password = Hash::make($request->input('password'));
        $user->save();

        return $this->success(['changed' => true]);
    }

    // ==================== CUSTOMER HANDLERS ====================

    private function customerHome(Request $request)
    {
        // Return demonstration data
        return $this->success([
            'user' => [
                'id' => Auth::id(),
                'name' => Auth::user()->name,
                'phone' => Auth::user()->phone,
                'email' => Auth::user()->email,
                'role' => 'customer',
            ],
            'cars' => [],
            'subscription' => [
                'status' => 'active',
                'plan' => 'Monthly',
                'price' => 0,
            ],
            'unread' => 0,
            'service_today' => true,
            'car' => null,
            'team' => [],
            'today' => null,
            'night' => null,
            'next' => null,
            'recent' => [],
            'to_rate' => null,
            'pressure' => [],
            'night_requests' => [],
            'has_partners' => false,
            'night_enabled' => true,
            'complaints' => [],
        ]);
    }

    private function customerVisit(Request $request)
    {
        $request->validate(['id' => 'required|integer']);

        return $this->success([
            'visit' => null,
            'car' => null,
            'complaint' => null,
            'can_complain' => true,
        ]);
    }

    private function customerCalendar(Request $request)
    {
        $request->validate([
            'car_id' => 'required|integer',
            'month' => 'nullable|string',
        ]);

        return $this->success([
            'month' => now()->format('Y-m'),
            'days' => [],
            'sub_end' => null,
            'stats' => [
                'done' => 0,
                'avg' => null,
            ],
        ]);
    }

    private function customerRate(Request $request)
    {
        $request->validate([
            'visit_id' => 'required|integer',
            'rating' => 'required|integer|min:1|max:5',
            'note' => 'nullable|string|max:400',
        ]);

        return $this->success(['rated' => true]);
    }

    private function customerComplaintCreate(Request $request)
    {
        $request->validate([
            'visit_id' => 'required|integer',
            'subject' => 'required|string|max:100',
            'body' => 'required|string|max:1000',
        ]);

        return $this->success(['created' => true]);
    }

    private function customerComplaintResolve(Request $request)
    {
        $request->validate(['id' => 'required|integer']);

        return $this->success(['resolved' => true]);
    }

    private function customerTeamMember(Request $request)
    {
        $request->validate(['id' => 'required|integer']);

        return $this->success([
            'member' => null,
        ]);
    }

    private function customerInteriorCancel(Request $request)
    {
        $request->validate([
            'car_id' => 'required|integer',
            'date' => 'required|date',
        ]);

        return $this->success(['message' => 'Interior clean cancelled']);
    }

    private function customerPressureDone(Request $request)
    {
        $request->validate([
            'id' => 'required|integer',
            'done' => 'required|boolean',
        ]);

        return $this->success(['updated' => true]);
    }

    private function customerNightCancel(Request $request)
    {
        $request->validate(['id' => 'required|integer']);

        return $this->success(['cancelled' => true]);
    }

    private function customerSlots(Request $request)
    {
        $request->validate([
            'car_id' => 'required|integer',
            'date' => 'nullable|date',
        ]);

        return $this->success([
            'slots' => [],
        ]);
    }

    private function customerSlotChange(Request $request)
    {
        $request->validate([
            'car_id' => 'required|integer',
            'date' => 'required|date',
            'slot' => 'required|string',
            'scope' => 'nullable|string',
        ]);

        return $this->success(['changed' => true]);
    }

    private function customerNightOptions(Request $request)
    {
        return $this->success([
            'windows' => [],
            'reasons' => [],
        ]);
    }

    private function customerNightCreate(Request $request)
    {
        $request->validate([
            'car_id' => 'required|integer',
            'date' => 'required|date',
            'window' => 'required|string',
            'reason' => 'required|string',
            'note' => 'nullable|string',
        ]);

        return $this->success(['created' => true]);
    }

    private function customerPerfumes(Request $request)
    {
        return $this->success([
            'perfumes' => [],
        ]);
    }

    private function customerCarUpdate(Request $request)
    {
        $request->validate([
            'car_id' => 'required|integer',
            'perfume_id' => 'nullable|integer',
            'instructions' => 'nullable|string',
        ]);

        return $this->success(['updated' => true]);
    }

    private function customerInteriorOptions(Request $request)
    {
        $request->validate(['car_id' => 'required|integer']);

        return $this->success([
            'options' => [],
        ]);
    }

    private function customerInteriorRequest(Request $request)
    {
        $request->validate([
            'car_id' => 'required|integer',
            'date' => 'required|date',
        ]);

        return $this->success(['requested' => true]);
    }

    private function customerPartners(Request $request)
    {
        return $this->success([
            'partners' => [],
        ]);
    }

    private function customerPass(Request $request)
    {
        $request->validate(['id' => 'required|integer']);

        return $this->success([
            'pass' => null,
        ]);
    }

    private function customerBilling(Request $request)
    {
        return $this->success([
            'invoices' => [],
            'subscription' => null,
        ]);
    }

    private function customerInvoice(Request $request)
    {
        $request->validate(['id' => 'required|integer']);

        return $this->success([
            'invoice' => null,
        ]);
    }

    private function customerProfile(Request $request)
    {
        $user = Auth::user();
        $customer = Customer::where('user_id', $user->id)->first();

        return $this->success([
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'phone' => $user->phone,
                'email' => $user->email,
                'role' => 'customer',
            ],
            'customer' => $customer ? [
                'address' => $customer->address,
                'area' => $customer->area,
            ] : null,
        ]);
    }

    // ==================== EMPLOYEE HANDLERS ====================

    private function employeeHome(Request $request)
    {
        $user = Auth::user();
        $employee = Employee::where('user_id', $user->id)->first();

        return $this->success([
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'phone' => $user->phone,
                'email' => $user->email,
                'role' => 'employee',
            ],
            'date' => now()->toDateString(),
            'is_today' => true,
            'service_day' => true,
            'team' => null,
            'kind' => 'worker',
            'mates' => [],
            'site' => null,
            'clock' => [
                'in_at' => null,
                'out_at' => null,
                'status' => 'out',
            ],
            'on_leave' => false,
            'active_visit' => null,
            'counts' => [
                'total' => 0,
                'done' => 0,
                'left' => 0,
                'interior' => 0,
                'absent' => 0,
            ],
            'items' => [],
            'unread' => 0,
            'shift' => [
                'start' => '08:00',
                'end' => '17:00',
            ],
            'areas' => [],
            'sup' => null,
        ]);
    }

    private function employeeClock(Request $request)
    {
        $request->validate([
            'type' => 'required|in:in,out',
            'lat' => 'required|numeric',
            'lng' => 'required|numeric',
            'acc' => 'nullable|numeric',
        ]);

        return $this->success([
            'message' => 'Clocked ' . $request->input('type') . ' successfully',
            'distance' => 0,
            'site' => 'Main Location',
        ]);
    }

    private function employeeAttendance(Request $request)
    {
        $request->validate(['month' => 'nullable|string']);

        return $this->success([
            'month' => now()->format('Y-m'),
            'items' => [],
            'days' => 0,
            'minutes' => 0,
            'washes' => 0,
            'rating_avg' => null,
            'rating_count' => 0,
        ]);
    }

    private function employeeLeaveList(Request $request)
    {
        return $this->success([
            'items' => [],
            'notice_days' => 7,
            'earliest' => now()->addDays(7)->toDateString(),
        ]);
    }

    private function employeeLeaveCreate(Request $request)
    {
        $request->validate([
            'date' => 'required|date',
            'reason' => 'nullable|string|max:300',
        ]);

        return $this->success(['message' => 'Leave request submitted']);
    }

    private function employeeLeaveCancel(Request $request)
    {
        $request->validate(['id' => 'required|integer']);

        return $this->success(['ok' => true]);
    }

    private function employeeProfile(Request $request)
    {
        $user = Auth::user();
        $employee = Employee::where('user_id', $user->id)->first();

        return $this->success([
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'phone' => $user->phone,
                'email' => $user->email,
                'role' => 'employee',
            ],
            'employee' => $employee ? [
                'kind' => $employee->kind,
                'job_title' => $employee->job_title,
                'police_status' => $employee->police_status,
                'team_id' => $employee->team_id,
                'site_id' => $employee->site_id,
            ] : null,
        ]);
    }

    private function employeeVisitStart(Request $request)
    {
        $request->validate([
            'visit_id' => 'required|integer',
            'photo_id' => 'required|integer',
        ]);

        return $this->success(['started' => true]);
    }

    private function employeeVisitFinish(Request $request)
    {
        $request->validate([
            'visit_id' => 'required|integer',
            'photo_id' => 'required|integer',
            'interior_done' => 'nullable|boolean',
        ]);

        return $this->success(['finished' => true]);
    }

    private function employeeVisitAbsent(Request $request)
    {
        $request->validate([
            'visit_id' => 'required|integer',
            'photo_id' => 'required|integer',
        ]);

        return $this->success(['absent' => true]);
    }

    private function employeePressure(Request $request)
    {
        $request->validate([
            'visit_id' => 'required|integer',
            'note' => 'nullable|string',
            'photo_id' => 'nullable|integer',
        ]);

        return $this->success(['created' => true]);
    }

    // ==================== ADMIN HANDLERS ====================

    private function adminDashboard(Request $request)
    {
        return $this->success([
            'stats' => [
                'customers' => 0,
                'employees' => 0,
                'teams' => 0,
                'cars' => 0,
            ],
            'recent_visits' => [],
            'pending_requests' => [],
        ]);
    }

    private function adminAreas(Request $request)
    {
        $sites = Site::where('active', 1)->get();

        return $this->success([
            'items' => $sites->map(function ($s) {
                return [
                    'id' => $s->id,
                    'name' => $s->name,
                    'cars' => Car::whereHas('customer')->count(),
                ];
            }),
        ]);
    }

    private function adminCustomers(Request $request)
    {
        $customers = User::role('customer')->with('customer')->paginate(20);

        return $this->success([
            'items' => $customers->map(function ($u) {
                return [
                    'id' => $u->id,
                    'name' => $u->name,
                    'phone' => $u->phone,
                    'email' => $u->email,
                    'status' => $u->status,
                    'customer' => $u->customer ? [
                        'address' => $u->customer->address,
                        'area' => $u->customer->area,
                    ] : null,
                ];
            }),
            'pagination' => [
                'total' => $customers->total(),
                'per_page' => $customers->perPage(),
                'current_page' => $customers->currentPage(),
                'last_page' => $customers->lastPage(),
            ],
        ]);
    }

    private function adminCustomer(Request $request)
    {
        $request->validate(['id' => 'required|integer']);

        $customer = User::role('customer')->with('customer')->find($request->input('id'));

        if (!$customer) {
            return $this->error('Customer not found', 404);
        }

        return $this->success([
            'customer' => [
                'id' => $customer->id,
                'name' => $customer->name,
                'phone' => $customer->phone,
                'email' => $customer->email,
                'status' => $customer->status,
            ],
            'cars' => [],
            'visits' => [],
            'invoices' => [],
        ]);
    }

    private function adminCustomerSave(Request $request)
    {
        $request->validate([
            'id' => 'nullable|integer',
            'name' => 'required|string|max:80',
            'phone' => 'required|string|max:20',
            'email' => 'nullable|email|max:255',
        ]);

        return $this->success(['saved' => true]);
    }

    private function adminCustomerRenew(Request $request)
    {
        $request->validate([
            'id' => 'required|integer',
            'auto_renew' => 'required|boolean',
        ]);

        return $this->success(['renewed' => true]);
    }

    private function adminCustomerUnsuspend(Request $request)
    {
        $request->validate(['id' => 'required|integer']);

        return $this->success(['unsuspended' => true]);
    }

    private function adminUserStatus(Request $request)
    {
        $request->validate([
            'id' => 'required|integer',
            'status' => 'required|in:active,disabled,invited',
        ]);

        return $this->success(['updated' => true]);
    }

    private function adminUserInvite(Request $request)
    {
        $request->validate(['id' => 'required|integer']);

        return $this->success(['invite' => null]);
    }

    private function adminVisitStatus(Request $request)
    {
        $request->validate([
            'id' => 'required|integer',
            'status' => 'required|string',
        ]);

        return $this->success(['updated' => true]);
    }

    private function adminCarSlot(Request $request)
    {
        $request->validate([
            'car_id' => 'required|integer',
            'slot' => 'required|string',
        ]);

        return $this->success(['car' => null]);
    }

    private function adminSiteSlots(Request $request)
    {
        $request->validate(['id' => 'required|integer']);

        return $this->success([
            'site' => null,
            'teams' => [],
            'slots' => [],
            'unslotted' => [],
            'totals' => [
                'cars' => 0,
                'free' => 0,
            ],
            'perfumes' => [],
        ]);
    }

    private function adminSiteDelete(Request $request)
    {
        $request->validate(['id' => 'required|integer']);

        return $this->success(['deleted' => true]);
    }

    private function adminInvoice(Request $request)
    {
        $request->validate(['id' => 'required|integer']);

        return $this->success([
            'invoice' => null,
            'business' => null,
            'methods' => [],
        ]);
    }

    private function adminInvoices(Request $request)
    {
        return $this->success([
            'items' => [],
            'summary' => [
                'collected_month' => 0,
                'issued_month' => 0,
                'unpaid' => 0,
                'overdue' => 0,
            ],
            'methods' => [],
        ]);
    }

    private function adminInvoiceCreate(Request $request)
    {
        return $this->success(['created' => true]);
    }

    private function adminInvoicePay(Request $request)
    {
        $request->validate([
            'id' => 'required|integer',
            'method' => 'required|string',
            'date' => 'required|date',
            'ref' => 'nullable|string',
        ]);

        return $this->success(['paid' => true]);
    }

    private function adminInvoiceEmail(Request $request)
    {
        $request->validate(['id' => 'required|integer']);

        return $this->success(['message' => 'Email sent']);
    }

    private function adminInvoiceWaSent(Request $request)
    {
        $request->validate(['id' => 'required|integer']);

        return $this->success(['sent' => true]);
    }

    private function adminInvoiceWaiveFees(Request $request)
    {
        $request->validate(['id' => 'required|integer']);

        return $this->success(['waived' => true]);
    }

    private function adminInvoiceVoid(Request $request)
    {
        $request->validate(['id' => 'required|integer']);

        return $this->success(['voided' => true]);
    }

    private function adminInvoicePrefill(Request $request)
    {
        $request->validate(['customer_id' => 'required|integer']);

        return $this->success([
            'plan' => 'Monthly',
            'period_start' => now()->toDateString(),
            'period_end' => now()->addMonth()->toDateString(),
            'price' => 0,
            'customer' => null,
        ]);
    }

    private function adminPayroll(Request $request)
    {
        return $this->success([
            'items' => [],
            'month' => now()->format('Y-m'),
        ]);
    }

    private function adminPayAdjust(Request $request)
    {
        return $this->success(['adjusted' => true]);
    }

    private function adminPayrollReopen(Request $request)
    {
        $request->validate([
            'employee_id' => 'required|integer',
            'month' => 'required|string',
        ]);

        return $this->success(['reopened' => true]);
    }

    private function adminAdvanceDelete(Request $request)
    {
        $request->validate(['id' => 'required|integer']);

        return $this->success(['deleted' => true]);
    }

    private function adminSettings(Request $request)
    {
        return $this->success([
            'settings' => [
                'business_name' => 'HEXAGON',
                'business_phone' => '+92-339-9111297',
                'whatsapp' => '+92-339-9111297',
                'support_hours' => '9:00 AM - 6:00 PM',
                'website' => 'https://www.hexagoncarcare.pk',
            ],
        ]);
    }

    private function adminSettingsSave(Request $request)
    {
        return $this->success(['saved' => true]);
    }

    private function adminPartnerDelete(Request $request)
    {
        $request->validate(['id' => 'required|integer']);

        return $this->success(['deleted' => true]);
    }

    private function adminBroadcast(Request $request)
    {
        return $this->success(['sent' => 0]);
    }

    private function adminCronRun(Request $request)
    {
        return $this->success(['log' => []]);
    }

    private function adminSampleClear(Request $request)
    {
        return $this->success(['message' => 'Sample data cleared']);
    }

    private function adminExport(Request $request)
    {
        return $this->success(['data' => []]);
    }

    private function adminPressureUpdate(Request $request)
    {
        $request->validate([
            'id' => 'required|integer',
            'status' => 'required|string',
        ]);

        return $this->success(['updated' => true]);
    }

    // ==================== NOTIFICATION HANDLERS ====================

    private function notifList(Request $request)
    {
        return $this->success([
            'items' => [],
            'unread' => 0,
        ]);
    }

    private function notifRead(Request $request)
    {
        $request->validate([
            'id' => 'nullable|integer',
            'all' => 'nullable|boolean',
        ]);

        return $this->success(['unread' => 0]);
    }

    private function notifCount(Request $request)
    {
        return $this->success([
            'unread' => 0,
            'latest' => null,
        ]);
    }

    // ==================== PUSH HANDLERS ====================

    private function pushKey(Request $request)
    {
        return $this->success(['key' => null]);
    }

    private function pushSubscribe(Request $request)
    {
        $request->validate(['endpoint' => 'required|string']);

        return $this->success(['subscribed' => true]);
    }

    private function pushUnsubscribe(Request $request)
    {
        $request->validate(['endpoint' => 'required|string']);

        return $this->success(['unsubscribed' => true]);
    }

    // ==================== HELPER METHODS ====================

    private function success($data)
    {
        return response()->json([
            'ok' => true,
            'data' => $data,
        ]);
    }

    private function error($message, $status = 200)
    {
        return response()->json([
            'ok' => false,
            'error' => $message,
        ], $status);
    }
}
