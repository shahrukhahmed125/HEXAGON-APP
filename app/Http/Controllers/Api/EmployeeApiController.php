<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;

class EmployeeApiController extends Controller
{
    public function home(Request $request)
    {
        $user = Auth::user();
        
        // Demonstration data
        return response()->json([
            'ok' => true,
            'data' => [
                'employee' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'phone' => $user->phone,
                    'role' => $user->getRoleNames()->first(),
                ],
                'today_visits' => [
                    [
                        'id' => 1,
                        'customer' => 'John Doe',
                        'vehicle' => 'Toyota Corolla',
                        'time' => '10:00 AM',
                        'status' => 'pending',
                        'location' => 'Main Street',
                    ],
                    [
                        'id' => 2,
                        'customer' => 'Jane Smith',
                        'vehicle' => 'Honda Civic',
                        'time' => '2:00 PM',
                        'status' => 'in_progress',
                        'location' => 'Main Street',
                    ],
                ],
                'shift_status' => [
                    'status' => 'not_started',
                    'clock_in' => null,
                    'clock_out' => null,
                    'break_start' => null,
                    'break_end' => null,
                ],
                'attendance' => [
                    'present_days' => 20,
                    'absent_days' => 2,
                    'leave_days' => 1,
                ],
            ]
        ]);
    }

    public function clock(Request $request)
    {
        $action = $request->get('action', 'in');
        
        if ($action === 'in') {
            return response()->json([
                'ok' => true,
                'data' => [
                    'message' => 'Clocked in successfully',
                    'clock_in' => now()->format('H:i:s'),
                ]
            ]);
        } else {
            return response()->json([
                'ok' => true,
                'data' => [
                    'message' => 'Clocked out successfully',
                    'clock_out' => now()->format('H:i:s'),
                ]
            ]);
        }
    }

    public function attendance(Request $request)
    {
        // Demonstration data - generate last 30 days attendance
        $attendance = [];
        for ($i = 29; $i >= 0; $i--) {
            $date = now()->subDays($i)->format('Y-m-d');
            $status = rand(0, 10) > 2 ? 'present' : 'absent';
            
            $attendance[] = [
                'date' => $date,
                'status' => $status,
                'clock_in' => $status === 'present' ? '09:00' : null,
                'clock_out' => $status === 'present' ? '17:00' : null,
            ];
        }

        return response()->json([
            'ok' => true,
            'data' => [
                'attendance' => $attendance,
                'summary' => [
                    'present' => count(array_filter($attendance, fn($a) => $a['status'] === 'present')),
                    'absent' => count(array_filter($attendance, fn($a) => $a['status'] === 'absent')),
                ],
            ]
        ]);
    }

    public function leaveIndex(Request $request)
    {
        return response()->json([
            'ok' => true,
            'data' => [
                'leaves' => [
                    [
                        'id' => 1,
                        'type' => 'sick',
                        'start_date' => now()->subDays(10)->format('Y-m-d'),
                        'end_date' => now()->subDays(8)->format('Y-m-d'),
                        'status' => 'approved',
                        'reason' => 'Fever and cold',
                    ],
                    [
                        'id' => 2,
                        'type' => 'casual',
                        'start_date' => now()->addDays(5)->format('Y-m-d'),
                        'end_date' => now()->addDays(7)->format('Y-m-d'),
                        'status' => 'pending',
                        'reason' => 'Family function',
                    ],
                ],
            ]
        ]);
    }

    public function storeLeave(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'type' => 'required|string|in:sick,casual,annual,other',
            'start_date' => 'required|date',
            'end_date' => 'required|date|after_or_equal:start_date',
            'reason' => 'required|string|max:500',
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
                'message' => 'Leave request submitted successfully',
                'leave' => [
                    'id' => rand(1000, 9999),
                    'type' => $request->type,
                    'start_date' => $request->start_date,
                    'end_date' => $request->end_date,
                    'status' => 'pending',
                    'reason' => $request->reason,
                ],
            ]
        ]);
    }

    public function cancelLeave(Request $request, $id)
    {
        return response()->json([
            'ok' => true,
            'data' => ['message' => 'Leave request cancelled']
        ]);
    }

    public function profile(Request $request)
    {
        $user = Auth::user();
        
        return response()->json([
            'ok' => true,
            'data' => [
                'profile' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'phone' => $user->phone,
                    'role' => $user->getRoleNames()->first(),
                    'department' => 'Operations',
                    'joining_date' => now()->subMonths(6)->format('Y-m-d'),
                    'emergency_contact' => '0300-9999999',
                ],
            ]
        ]);
    }

    public function startVisit(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'visit_id' => 'required|integer',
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
                'message' => 'Visit started',
                'status' => 'in_progress',
                'start_time' => now()->format('H:i:s'),
            ]
        ]);
    }

    public function finishVisit(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'visit_id' => 'required|integer',
            'photos' => 'nullable|array',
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
                'message' => 'Visit completed',
                'status' => 'completed',
                'end_time' => now()->format('H:i:s'),
            ]
        ]);
    }

    public function markAbsent(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'visit_id' => 'required|integer',
            'reason' => 'required|string|max:500',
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
                'message' => 'Visit marked as absent',
                'status' => 'absent',
            ]
        ]);
    }

    public function pressure(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'visit_id' => 'required|integer',
            'recommendation' => 'required|string|in:yes,no,maybe',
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
                'message' => 'Pressure wash recommendation submitted',
            ]
        ]);
    }
}
