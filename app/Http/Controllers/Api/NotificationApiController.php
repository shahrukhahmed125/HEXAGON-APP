<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class NotificationApiController extends Controller
{
    public function index(Request $request)
    {
        // Demonstration data
        $notifications = [
            [
                'id' => 1,
                'type' => 'visit',
                'title' => 'New visit scheduled',
                'message' => 'John Doe has scheduled a visit for tomorrow at 10:00 AM',
                'read' => false,
                'created_at' => now()->subHours(2)->format('Y-m-d H:i:s'),
            ],
            [
                'id' => 2,
                'type' => 'payment',
                'title' => 'Payment received',
                'message' => 'Invoice #1234 has been paid',
                'read' => true,
                'created_at' => now()->subHours(4)->format('Y-m-d H:i:s'),
            ],
            [
                'id' => 3,
                'type' => 'complaint',
                'title' => 'New complaint',
                'message' => 'Jane Smith reported an issue with her last visit',
                'read' => false,
                'created_at' => now()->subHours(6)->format('Y-m-d H:i:s'),
            ],
        ];

        return response()->json([
            'ok' => true,
            'data' => [
                'notifications' => $notifications,
                'unread_count' => count(array_filter($notifications, fn($n) => !$n['read'])),
            ]
        ]);
    }

    public function read(Request $request)
    {
        $validator = \Illuminate\Support\Facades\Validator::make($request->all(), [
            'id' => 'required|integer',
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
            'data' => ['message' => 'Notification marked as read']
        ]);
    }

    public function count(Request $request)
    {
        // Demonstration data - in real implementation, count unread notifications
        $count = rand(0, 5);

        return response()->json([
            'ok' => true,
            'data' => ['count' => $count]
        ]);
    }
}
