<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;

/** Sends Web Push pings to a user's devices. Payload is empty on purpose: the service worker re-fetches notifications/count for fresh content. */
class Push
{
    private static ?WebPush $client = null;

    public static function configured(): bool
    {
        return (string) config('services.vapid.public') !== '' && (string) config('services.vapid.private') !== '';
    }

    private static function client(): WebPush
    {
        if (self::$client === null) {
            self::$client = new WebPush([
                'VAPID' => [
                    'subject' => config('services.vapid.subject'),
                    'publicKey' => config('services.vapid.public'),
                    'privateKey' => config('services.vapid.private'),
                ],
            ]);
        }
        return self::$client;
    }

    /** Ping every device subscribed by this user. Never throws — push must not break the request that triggered it. */
    public static function sendToUser(int $userId): void
    {
        try {
            if ($userId <= 0 || !self::configured() || !\Illuminate\Support\Facades\Schema::hasTable('push_subs')) {
                return;
            }
            $subs = DB::table('push_subs')->where('user_id', $userId)->get();
            if ($subs->isEmpty()) {
                return;
            }
            $webPush = self::client();
            foreach ($subs as $row) {
                try {
                    $webPush->queueNotification(Subscription::create(json_decode($row->subscription, true) ?: ['endpoint' => $row->endpoint]), '{}');
                } catch (\Throwable $e) {
                    Log::warning('Push subscription unreadable, removing', ['id' => $row->id, 'error' => $e->getMessage()]);
                    DB::table('push_subs')->where('id', $row->id)->delete();
                }
            }
            foreach ($webPush->flush() as $report) {
                if ($report->isSubscriptionExpired()) {
                    DB::table('push_subs')->where('endpoint_hash', hash('sha256', $report->getEndpoint()))->delete();
                } elseif (!$report->isSuccess()) {
                    Log::info('Push delivery failed', ['endpoint' => $report->getEndpoint(), 'reason' => $report->getReason()]);
                }
            }
        } catch (\Throwable $e) {
            Log::warning('Push send failed', ['user_id' => $userId, 'error' => $e->getMessage()]);
        }
    }
}
