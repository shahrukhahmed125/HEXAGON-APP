<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;

class AdminApiController extends Controller
{
    public function dashboard(Request $request)
    {
        // Demonstration data
        return response()->json([
            'ok' => true,
            'data' => [
                'stats' => [
                    'total_customers' => 150,
                    'total_employees' => 25,
                    'today_visits' => 45,
                    'pending_invoices' => 12,
                    'revenue_today' => 75000,
                    'revenue_month' => 1200000,
                ],
                'recent_activity' => [
                    ['type' => 'visit', 'message' => 'New visit scheduled for John Doe', 'time' => '2 hours ago'],
                    ['type' => 'payment', 'message' => 'Invoice #1234 paid', 'time' => '4 hours ago'],
                    ['type' => 'complaint', 'message' => 'New complaint from Jane Smith', 'time' => '6 hours ago'],
                ],
                'upcoming_visits' => [
                    ['customer' => 'John Doe', 'time' => '10:00 AM', 'vehicle' => 'Toyota Corolla'],
                    ['customer' => 'Jane Smith', 'time' => '2:00 PM', 'vehicle' => 'Honda Civic'],
                ],
            ]
        ]);
    }

    public function areas(Request $request)
    {
        return response()->json([
            'ok' => true,
            'data' => [
                'areas' => [
                    ['id' => 1, 'name' => 'Main Street', 'visits' => 15, 'teams' => 2],
                    ['id' => 2, 'name' => 'Park Avenue', 'visits' => 12, 'teams' => 1],
                    ['id' => 3, 'name' => 'City Center', 'visits' => 18, 'teams' => 3],
                ],
            ]
        ]);
    }

    public function customersIndex(Request $request)
    {
        // Demonstration data
        $customers = [];
        for ($i = 1; $i <= 20; $i++) {
            $customers[] = [
                'id' => $i,
                'name' => 'Customer ' . $i,
                'phone' => '0300-' . str_pad($i, 7, '0', STR_PAD_LEFT),
                'email' => 'customer' . $i . '@example.com',
                'status' => rand(0, 1) ? 'active' : 'inactive',
                'subscription' => rand(0, 2) ? 'Premium' : 'Basic',
                'visits_count' => rand(5, 50),
                'last_visit' => now()->subDays(rand(1, 30))->format('Y-m-d'),
            ];
        }

        return response()->json([
            'ok' => true,
            'data' => [
                'customers' => $customers,
                'total' => count($customers),
            ]
        ]);
    }

    public function customersShow(Request $request, $id)
    {
        return response()->json([
            'ok' => true,
            'data' => [
                'customer' => [
                    'id' => $id,
                    'name' => 'Customer ' . $id,
                    'phone' => '0300-' . str_pad($id, 7, '0', STR_PAD_LEFT),
                    'email' => 'customer' . $id . '@example.com',
                    'status' => 'active',
                    'subscription' => 'Premium',
                    'address' => '123 Main Street, Karachi',
                    'member_since' => now()->subMonths(rand(6, 24))->format('Y-m-d'),
                ],
                'vehicles' => [
                    ['id' => 1, 'make' => 'Toyota', 'model' => 'Corolla', 'year' => 2020, 'plate' => 'ABC-123'],
                    ['id' => 2, 'make' => 'Honda', 'model' => 'Civic', 'year' => 2019, 'plate' => 'XYZ-789'],
                ],
                'recent_visits' => [
                    ['id' => 1, 'date' => now()->subDays(5)->format('Y-m-d'), 'status' => 'completed', 'vehicle' => 'Toyota Corolla'],
                    ['id' => 2, 'date' => now()->subDays(15)->format('Y-m-d'), 'status' => 'completed', 'vehicle' => 'Honda Civic'],
                ],
                'invoices' => [
                    ['id' => 1, 'amount' => 5000, 'status' => 'paid', 'date' => now()->subDays(10)->format('Y-m-d')],
                    ['id' => 2, 'amount' => 3000, 'status' => 'pending', 'date' => now()->subDays(5)->format('Y-m-d')],
                ],
            ]
        ]);
    }

    public function customersStore(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255',
            'phone' => 'required|string|unique:users,phone',
            'email' => 'required|email|unique:users,email',
            'password' => 'required|string|min:8',
            'subscription' => 'required|string|in:basic,premium',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'ok' => false,
                'error' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        return response()->json([
            'ok' => true,
            'data' => ['message' => 'Customer created successfully']
        ]);
    }

    public function customersRenew(Request $request, $id)
    {
        return response()->json([
            'ok' => true,
            'data' => ['message' => 'Customer subscription renewed']
        ]);
    }

    public function customersUnsuspend(Request $request, $id)
    {
        return response()->json([
            'ok' => true,
            'data' => ['message' => 'Customer unsuspended']
        ]);
    }

    public function usersStatus(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'status' => 'required|string|in:active,inactive,suspended',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'ok' => false,
                'error' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        return response()->json([
            'ok' => true,
            'data' => ['message' => 'User status updated']
        ]);
    }

    public function usersInvite(Request $request, $id)
    {
        return response()->json([
            'ok' => true,
            'data' => ['message' => 'Invitation sent']
        ]);
    }

    public function visitsStatus(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'status' => 'required|string|in:scheduled,in_progress,completed,cancelled',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'ok' => false,
                'error' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        return response()->json([
            'ok' => true,
            'data' => ['message' => 'Visit status updated']
        ]);
    }

    public function carsSlot(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'slot' => 'required|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'ok' => false,
                'error' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        return response()->json([
            'ok' => true,
            'data' => ['message' => 'Car slot updated']
        ]);
    }

    public function sitesSlots(Request $request, $id)
    {
        return response()->json([
            'ok' => true,
            'data' => [
                'slots' => [
                    ['time' => '08:00', 'capacity' => 2, 'booked' => 1],
                    ['time' => '10:00', 'capacity' => 3, 'booked' => 2],
                    ['time' => '12:00', 'capacity' => 2, 'booked' => 0],
                    ['time' => '14:00', 'capacity' => 3, 'booked' => 1],
                    ['time' => '16:00', 'capacity' => 2, 'booked' => 2],
                    ['time' => '18:00', 'capacity' => 1, 'booked' => 0],
                ],
            ]
        ]);
    }

    public function sitesDelete(Request $request, $id)
    {
        return response()->json([
            'ok' => true,
            'data' => ['message' => 'Site deleted']
        ]);
    }

    public function invoicesShow(Request $request, $id)
    {
        return response()->json([
            'ok' => true,
            'data' => [
                'invoice' => [
                    'id' => $id,
                    'customer' => 'John Doe',
                    'amount' => 5000,
                    'status' => 'pending',
                    'date' => now()->format('Y-m-d'),
                    'due_date' => now()->addDays(7)->format('Y-m-d'),
                    'items' => [
                        ['name' => 'Exterior Wash', 'amount' => 2000],
                        ['name' => 'Interior Clean', 'amount' => 2000],
                        ['name' => 'Tire Shine', 'amount' => 1000],
                    ],
                ],
            ]
        ]);
    }

    public function invoicesIndex(Request $request)
    {
        $invoices = [];
        for ($i = 1; $i <= 15; $i++) {
            $invoices[] = [
                'id' => $i,
                'customer' => 'Customer ' . rand(1, 50),
                'amount' => rand(1000, 10000),
                'status' => ['paid', 'pending', 'overdue'][rand(0, 2)],
                'date' => now()->subDays(rand(1, 30))->format('Y-m-d'),
                'due_date' => now()->addDays(rand(-5, 10))->format('Y-m-d'),
            ];
        }

        return response()->json([
            'ok' => true,
            'data' => [
                'invoices' => $invoices,
                'total' => count($invoices),
            ]
        ]);
    }

    public function invoicesStore(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'customer_id' => 'required|integer',
            'items' => 'required|array',
            'due_date' => 'required|date',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'ok' => false,
                'error' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        return response()->json([
            'ok' => true,
            'data' => ['message' => 'Invoice created successfully']
        ]);
    }

    public function invoicesPay(Request $request, $id)
    {
        return response()->json([
            'ok' => true,
            'data' => ['message' => 'Invoice marked as paid']
        ]);
    }

    public function invoicesEmail(Request $request, $id)
    {
        return response()->json([
            'ok' => true,
            'data' => ['message' => 'Invoice emailed successfully']
        ]);
    }

    public function invoicesWaSent(Request $request, $id)
    {
        return response()->json([
            'ok' => true,
            'data' => ['message' => 'WhatsApp notification sent']
        ]);
    }

    public function invoicesWaiveFees(Request $request, $id)
    {
        return response()->json([
            'ok' => true,
            'data' => ['message' => 'Fees waived']
        ]);
    }

    public function invoicesVoid(Request $request, $id)
    {
        return response()->json([
            'ok' => true,
            'data' => ['message' => 'Invoice voided']
        ]);
    }

    public function invoicesPrefill(Request $request)
    {
        return response()->json([
            'ok' => true,
            'data' => [
                'items' => [
                    ['name' => 'Exterior Wash', 'price' => 2000],
                    ['name' => 'Interior Clean', 'price' => 2000],
                    ['name' => 'Tire Shine', 'price' => 1000],
                    ['name' => 'Engine Wash', 'price' => 1500],
                ],
            ]
        ]);
    }

    public function payroll(Request $request)
    {
        return response()->json([
            'ok' => true,
            'data' => [
                'employees' => [
                    ['id' => 1, 'name' => 'John Doe', 'salary' => 50000, 'status' => 'paid'],
                    ['id' => 2, 'name' => 'Jane Smith', 'salary' => 45000, 'status' => 'pending'],
                    ['id' => 3, 'name' => 'Bob Wilson', 'salary' => 40000, 'status' => 'pending'],
                ],
                'summary' => [
                    'total_employees' => 25,
                    'total_salary' => 1250000,
                    'paid' => 750000,
                    'pending' => 500000,
                ],
            ]
        ]);
    }

    public function payrollAdjust(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'employee_id' => 'required|integer',
            'amount' => 'required|numeric',
            'type' => 'required|string|in:bonus,deduction',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'ok' => false,
                'error' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        return response()->json([
            'ok' => true,
            'data' => ['message' => 'Payroll adjusted']
        ]);
    }

    public function payrollReopen(Request $request)
    {
        return response()->json([
            'ok' => true,
            'data' => ['message' => 'Payroll reopened']
        ]);
    }

    public function advancesDelete(Request $request, $id)
    {
        return response()->json([
            'ok' => true,
            'data' => ['message' => 'Advance deleted']
        ]);
    }

    public function settings(Request $request)
    {
        return response()->json([
            'ok' => true,
            'data' => [
                'settings' => [
                    'business_name' => 'HEXAGON Car Care',
                    'business_phone' => '0300-1234567',
                    'business_email' => 'info@hexagon.com',
                    'business_address' => '123 Main Street, Karachi',
                    'currency' => 'PKR',
                    'timezone' => 'Asia/Karachi',
                    'working_hours' => '08:00-18:00',
                    'notification_email' => 'admin@hexagon.com',
                ],
            ]
        ]);
    }

    public function settingsSave(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'business_name' => 'required|string|max:255',
            'business_phone' => 'required|string|max:20',
            'business_email' => 'required|email|max:255',
            'business_address' => 'required|string|max:500',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'ok' => false,
                'error' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        return response()->json([
            'ok' => true,
            'data' => ['message' => 'Settings saved successfully']
        ]);
    }

    public function partnersDelete(Request $request, $id)
    {
        return response()->json([
            'ok' => true,
            'data' => ['message' => 'Partner deleted']
        ]);
    }

    public function broadcast(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'message' => 'required|string|max:1000',
            'type' => 'required|string|in:all,customers,employees',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'ok' => false,
                'error' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        return response()->json([
            'ok' => true,
            'data' => [
                'message' => 'Broadcast sent',
                'sent' => 150,
            ]
        ]);
    }

    public function cronRun(Request $request)
    {
        return response()->json([
            'ok' => true,
            'data' => ['message' => 'Cron job executed']
        ]);
    }

    public function sampleClear(Request $request)
    {
        return response()->json([
            'ok' => true,
            'data' => ['message' => 'Sample data cleared']
        ]);
    }

    public function export(Request $request)
    {
        $type = $request->get('type', 'customers');
        
        // In a real implementation, this would generate and return a file
        return response()->json([
            'ok' => true,
            'data' => [
                'message' => 'Export generated',
                'download_url' => '/api/admin/export/download?type=' . $type,
            ]
        ]);
    }

    public function pressureUpdate(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'status' => 'required|string|in:pending,approved,rejected',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'ok' => false,
                'error' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        return response()->json([
            'ok' => true,
            'data' => ['message' => 'Pressure recommendation updated']
        ]);
    }

    public function testEmail(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'email' => 'required|email',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'ok' => false,
                'error' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        return response()->json([
            'ok' => true,
            'data' => ['message' => 'Test email sent']
        ]);
    }

    public function backup(Request $request)
    {
        // Demonstration data - in real implementation, generate database backup
        $backupData = [
            'timestamp' => now()->toISOString(),
            'version' => '1.0.0',
            'data' => [
                'users' => 'backup_data_here',
                'customers' => 'backup_data_here',
                'visits' => 'backup_data_here',
            ],
        ];

        $filename = 'hexagon_backup_' . now()->format('Y-m-d_H-i-s') . '.json';
        
        return response()->json($backupData)
            ->header('Content-Type', 'application/json')
            ->header('Content-Disposition', 'attachment; filename="' . $filename . '"');
    }
}
