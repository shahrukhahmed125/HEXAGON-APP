<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

class PushApiController extends Controller
{
    public function key(Request $request)
    {
        return response()->json([
            'ok' => true,
            'data' => ['key' => config('services.vapid.public')]
        ]);
    }

    public function subscribe(Request $request)
    {
        $subscription = $request->input('subscription');
        if (!is_array($subscription)) {
            $subscription = [
                'endpoint' => (string) $request->input('endpoint', ''),
                'keys' => [
                    'p256dh' => (string) $request->input('p256dh', ''),
                    'auth' => (string) $request->input('auth', ''),
                ],
            ];
        }
        $endpoint = (string) ($subscription['endpoint'] ?? '');

        if (!preg_match('#^https://#', $endpoint) || strlen($endpoint) > 800
            || empty($subscription['keys']['p256dh']) || empty($subscription['keys']['auth'])) {
            return response()->json([
                'ok' => false,
                'error' => 'This browser gave an invalid push address.',
                'field' => 'endpoint',
            ], 422);
        }

        if (Schema::hasTable('push_subs')) {
            DB::table('push_subs')->updateOrInsert(
                ['endpoint_hash' => hash('sha256', $endpoint)],
                [
                    'user_id' => Auth::id(),
                    'endpoint' => $endpoint,
                    'subscription' => json_encode($subscription),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]
            );
        }

        return response()->json([
            'ok' => true,
            'data' => ['subscribed' => true]
        ]);
    }

    public function unsubscribe(Request $request)
    {
        $endpoint = (string) $request->input('endpoint', '');

        if (Schema::hasTable('push_subs') && $endpoint !== '') {
            DB::table('push_subs')
                ->where('endpoint_hash', hash('sha256', $endpoint))
                ->where('user_id', Auth::id())
                ->delete();
        }

        return response()->json([
            'ok' => true,
            'data' => ['subscribed' => false]
        ]);
    }
}
