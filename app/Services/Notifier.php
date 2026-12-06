<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Writes notification rows (the bell feed read by NotificationApiController). */
class Notifier
{
    public static function to(int $userId, string $type, string $title, string $body = '', string $link = ''): void
    {
        if ($userId <= 0) {
            return;
        }
        DB::table('notifications')->insert([
            'user_id' => $userId,
            'type' => $type,
            'title' => mb_substr($title, 0, 160),
            'body' => $body !== '' ? mb_substr($body, 0, 600) : null,
            'link' => $link !== '' ? $link : null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        Push::sendToUser($userId);
    }

    public static function role(string $role, string $type, string $title, string $body = '', string $link = ''): void
    {
        User::role($role)->where('status', '!=', 'disabled')->pluck('id')
            ->each(fn ($id) => self::to((int) $id, $type, $title, $body, $link));
    }

    /** All active admin users. */
    public static function admins(): \Illuminate\Support\Collection
    {
        return User::role('admin')->where('status', '!=', 'disabled')->pluck('id');
    }
}
