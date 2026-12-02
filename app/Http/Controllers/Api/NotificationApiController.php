<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class NotificationApiController extends Controller
{
    public function index(Request $request)
    {
        $user = Auth::user();

        $items = DB::table('notifications')
            ->where('user_id', $user->id)
            ->orderByDesc('id')
            ->limit(60)
            ->get(['id', 'type', 'title', 'body', 'link', 'read_at', 'created_at'])
            ->map(fn ($n) => [
                'id' => (int) $n->id,
                'type' => $n->type,
                'title' => $n->title,
                'body' => $n->body,
                'link' => $n->link,
                'read_at' => $n->read_at,
                'created_at' => $n->created_at,
            ])
            ->all();

        $unread = DB::table('notifications')
            ->where('user_id', $user->id)
            ->whereNull('read_at')
            ->count();

        return response()->json([
            'ok' => true,
            'data' => ['items' => $items, 'unread' => $unread]
        ]);
    }

    public function read(Request $request)
    {
        $user = Auth::user();

        if ($request->boolean('all')) {
            DB::table('notifications')
                ->where('user_id', $user->id)
                ->whereNull('read_at')
                ->update(['read_at' => now()]);
        } else {
            $id = (int) $request->input('id', 0);
            if ($id > 0) {
                DB::table('notifications')
                    ->where('user_id', $user->id)
                    ->where('id', $id)
                    ->whereNull('read_at')
                    ->update(['read_at' => now()]);
            }
        }

        $unread = DB::table('notifications')
            ->where('user_id', $user->id)
            ->whereNull('read_at')
            ->count();

        return response()->json([
            'ok' => true,
            'data' => ['unread' => $unread]
        ]);
    }

    public function count(Request $request)
    {
        $user = Auth::user();

        $latest = DB::table('notifications')
            ->where('user_id', $user->id)
            ->orderByDesc('id')
            ->first(['id', 'type', 'title', 'body', 'link', 'created_at']);

        $unread = DB::table('notifications')
            ->where('user_id', $user->id)
            ->whereNull('read_at')
            ->count();

        return response()->json([
            'ok' => true,
            'data' => [
                'unread' => $unread,
                'latest' => $latest ? [
                    'id' => (int) $latest->id,
                    'type' => $latest->type,
                    'title' => $latest->title,
                    'body' => $latest->body,
                    'link' => $latest->link,
                    'created_at' => $latest->created_at,
                ] : null,
                'home' => '/' . ($user->getRoleNames()->first() ?: 'admin') . '/dashboard',
            ]
        ]);
    }
}
