<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class CustomerApiController extends Controller
{
    public function home(Request $request)
    {
        $user = Auth::user();
        
        // Demonstration data - will be replaced with real database queries
        return response()->json([
            'ok' => true,
            'data' => [
                'customer' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'phone' => $user->phone,
                ],
                'vehicles' => [
                    [
                        'id' => 1,
                        'make' => 'Toyota',
                        'model' => 'Corolla',
                        'year' => 2020,
                        'plate' => 'ABC-123',
                        'color' => 'White',
                    ],
                    [
                        'id' => 2,
                        'make' => 'Honda',
                        'model' => 'Civic',
                        'year' => 2019,
                        'plate' => 'XYZ-789',
                        'color' => 'Black',
                    ],
                ],
                'today_visit' => [
                    'id' => 1,
                    'vehicle_id' => 1,
                    'status' => 'scheduled',
                    'time' => '10:00 AM',
                    'date' => now()->format('Y-m-d'),
                    'location' => 'Main Street',
                    'team' => 'Team A',
                ],
                'upcoming_visits' => [
                    [
                        'id' => 2,
                        'vehicle_id' => 2,
                        'status' => 'scheduled',
                        'time' => '2:00 PM',
                        'date' => now()->addDays(2)->format('Y-m-d'),
                        'location' => 'Main Street',
                        'team' => 'Team B',
                    ],
                ],
                'subscription' => [
                    'plan' => 'Premium',
                    'status' => 'active',
                    'next_billing' => now()->addDays(30)->format('Y-m-d'),
                    'visits_remaining' => 8,
                ],
                'recent_invoices' => [
                    [
                        'id' => 1,
                        'amount' => 5000,
                        'status' => 'paid',
                        'date' => now()->subDays(15)->format('Y-m-d'),
                    ],
                ],
            ]
        ]);
    }

    public function visit(Request $request, $id)
    {
        // Demonstration data
        return response()->json([
            'ok' => true,
            'data' => [
                'visit' => [
                    'id' => $id,
                    'vehicle' => [
                        'make' => 'Toyota',
                        'model' => 'Corolla',
                        'plate' => 'ABC-123',
                    ],
                    'status' => 'scheduled',
                    'time' => '10:00 AM',
                    'date' => now()->format('Y-m-d'),
                    'location' => 'Main Street',
                    'team' => [
                        'name' => 'Team A',
                        'members' => [
                            ['name' => 'John Doe', 'role' => 'Lead'],
                            ['name' => 'Jane Smith', 'role' => 'Assistant'],
                        ],
                    ],
                    'services' => [
                        'Exterior Wash',
                        'Interior Clean',
                        'Tire Shine',
                    ],
                    'photos' => [
                        'before' => null,
                        'after' => null,
                    ],
                    'rating' => null,
                ],
            ]
        ]);
    }

    public function calendar(Request $request)
    {
        // Demonstration data - generate calendar for current month
        $month = $request->get('month', now()->format('Y-m'));
        $visits = [];
        
        // Add some sample visits
        for ($i = 1; $i <= 5; $i++) {
            $visits[] = [
                'id' => $i,
                'date' => now()->startOfMonth()->addDays($i)->format('Y-m-d'),
                'time' => ($i * 2) . ':00 PM',
                'status' => 'scheduled',
                'vehicle' => 'Toyota Corolla',
            ];
        }

        return response()->json([
            'ok' => true,
            'data' => [
                'month' => $month,
                'visits' => $visits,
            ]
        ]);
    }

    public function rate(Request $request)
    {
        $validator = \Illuminate\Support\Facades\Validator::make($request->all(), [
            'visit_id' => 'required|integer',
            'rating' => 'required|integer|min:1|max:5',
            'comment' => 'nullable|string|max:500',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'ok' => false,
                'error' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        // Demonstration response
        return response()->json([
            'ok' => true,
            'data' => ['message' => 'Rating submitted successfully']
        ]);
    }

    public function storeComplaint(Request $request)
    {
        $validator = \Illuminate\Support\Facades\Validator::make($request->all(), [
            'visit_id' => 'required|integer',
            'type' => 'required|string|in:damage,quality,service,other',
            'description' => 'required|string|max:1000',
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
            'data' => ['message' => 'Complaint submitted successfully']
        ]);
    }

    public function resolveComplaint(Request $request, $id)
    {
        return response()->json([
            'ok' => true,
            'data' => ['message' => 'Complaint resolved']
        ]);
    }

    public function teamMember(Request $request, $id)
    {
        return response()->json([
            'ok' => true,
            'data' => [
                'member' => [
                    'id' => $id,
                    'name' => 'John Doe',
                    'role' => 'Lead',
                    'phone' => '0300-1234567',
                    'photo' => null,
                ],
            ]
        ]);
    }

    public function cancelInterior(Request $request)
    {
        return response()->json([
            'ok' => true,
            'data' => ['message' => 'Interior booking cancelled']
        ]);
    }

    public function pressureDone(Request $request)
    {
        return response()->json([
            'ok' => true,
            'data' => ['message' => 'Pressure wash marked as done']
        ]);
    }

    public function cancelNight(Request $request)
    {
        return response()->json([
            'ok' => true,
            'data' => ['message' => 'Night service cancelled']
        ]);
    }

    public function slots(Request $request)
    {
        // Demonstration data - generate available time slots
        $slots = [];
        for ($hour = 8; $hour <= 18; $hour++) {
            $slots[] = [
                'time' => sprintf('%02d:00', $hour),
                'available' => rand(0, 1) === 1,
            ];
        }

        return response()->json([
            'ok' => true,
            'data' => ['slots' => $slots]
        ]);
    }

    public function changeSlot(Request $request)
    {
        $validator = \Illuminate\Support\Facades\Validator::make($request->all(), [
            'visit_id' => 'required|integer',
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
            'data' => ['message' => 'Slot changed successfully']
        ]);
    }

    public function nightOptions(Request $request)
    {
        return response()->json([
            'ok' => true,
            'data' => [
                'options' => [
                    ['id' => 1, 'name' => 'Basic Night Wash', 'price' => 1500],
                    ['id' => 2, 'name' => 'Premium Night Wash', 'price' => 2500],
                    ['id' => 3, 'name' => 'Complete Night Care', 'price' => 4000],
                ],
            ]
        ]);
    }

    public function createNight(Request $request)
    {
        $validator = \Illuminate\Support\Facades\Validator::make($request->all(), [
            'vehicle_id' => 'required|integer',
            'option_id' => 'required|integer',
            'date' => 'required|date',
            'time' => 'required|string',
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
            'data' => ['message' => 'Night service booked successfully']
        ]);
    }

    public function perfumes(Request $request)
    {
        return response()->json([
            'ok' => true,
            'data' => [
                'perfumes' => [
                    ['id' => 1, 'name' => 'Ocean Breeze', 'price' => 500],
                    ['id' => 2, 'name' => 'Mountain Pine', 'price' => 500],
                    ['id' => 3, 'name' => 'Citrus Fresh', 'price' => 500],
                    ['id' => 4, 'name' => 'Vanilla Dream', 'price' => 600],
                ],
            ]
        ]);
    }

    public function updateCar(Request $request)
    {
        $validator = \Illuminate\Support\Facades\Validator::make($request->all(), [
            'vehicle_id' => 'required|integer',
            'make' => 'required|string|max:100',
            'model' => 'required|string|max:100',
            'year' => 'required|integer|min:1900|max:' . (date('Y') + 1),
            'plate' => 'required|string|max:20',
            'color' => 'nullable|string|max:50',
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
            'data' => ['message' => 'Vehicle updated successfully']
        ]);
    }

    public function interiorOptions(Request $request)
    {
        return response()->json([
            'ok' => true,
            'data' => [
                'options' => [
                    ['id' => 1, 'name' => 'Basic Interior Clean', 'price' => 2000],
                    ['id' => 2, 'name' => 'Deep Interior Clean', 'price' => 3500],
                    ['id' => 3, 'name' => 'Premium Interior Detail', 'price' => 5000],
                ],
            ]
        ]);
    }

    public function requestInterior(Request $request)
    {
        $validator = \Illuminate\Support\Facades\Validator::make($request->all(), [
            'vehicle_id' => 'required|integer',
            'option_id' => 'required|integer',
            'date' => 'required|date',
            'time' => 'required|string',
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
            'data' => ['message' => 'Interior cleaning booked successfully']
        ]);
    }

    public function partners(Request $request)
    {
        return response()->json([
            'ok' => true,
            'data' => [
                'partners' => [
                    ['id' => 1, 'name' => 'AutoParts Store', 'discount' => '10%', 'phone' => '0300-1111111'],
                    ['id' => 2, 'name' => 'Car Wash Center', 'discount' => '15%', 'phone' => '0300-2222222'],
                    ['id' => 3, 'name' => 'Detail Shop', 'discount' => '20%', 'phone' => '0300-3333333'],
                ],
            ]
        ]);
    }

    public function pass(Request $request, $id)
    {
        return response()->json([
            'ok' => true,
            'data' => [
                'pass' => [
                    'id' => $id,
                    'type' => 'service',
                    'vehicle' => 'Toyota Corolla',
                    'valid_until' => now()->addDays(30)->format('Y-m-d'),
                    'qr_code' => 'QR_CODE_DATA',
                ],
            ]
        ]);
    }

    public function billing(Request $request)
    {
        return response()->json([
            'ok' => true,
            'data' => [
                'invoices' => [
                    [
                        'id' => 1,
                        'amount' => 5000,
                        'status' => 'paid',
                        'date' => now()->subDays(15)->format('Y-m-d'),
                        'description' => 'Monthly subscription',
                    ],
                    [
                        'id' => 2,
                        'amount' => 3000,
                        'status' => 'pending',
                        'date' => now()->subDays(5)->format('Y-m-d'),
                        'description' => 'Interior cleaning',
                    ],
                ],
                'subscription' => [
                    'plan' => 'Premium',
                    'status' => 'active',
                    'next_billing' => now()->addDays(30)->format('Y-m-d'),
                    'visits_remaining' => 8,
                ],
            ]
        ]);
    }

    public function invoice(Request $request, $id)
    {
        return response()->json([
            'ok' => true,
            'data' => [
                'invoice' => [
                    'id' => $id,
                    'amount' => 5000,
                    'status' => 'paid',
                    'date' => now()->subDays(15)->format('Y-m-d'),
                    'description' => 'Monthly subscription',
                    'items' => [
                        ['name' => 'Exterior Wash', 'amount' => 2000],
                        ['name' => 'Interior Clean', 'amount' => 2000],
                        ['name' => 'Tire Shine', 'amount' => 1000],
                    ],
                    'payment_method' => 'Cash',
                    'paid_at' => now()->subDays(15)->format('Y-m-d H:i:s'),
                ],
            ]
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
                    'address' => '123 Main Street, Karachi',
                    'member_since' => $user->created_at->format('Y-m-d'),
                ],
            ]
        ]);
    }
}
