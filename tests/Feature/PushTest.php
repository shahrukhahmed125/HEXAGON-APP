<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Notifier;
use App\Services\Push;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PushTest extends TestCase
{
    use RefreshDatabase;

    private function user(): User
    {
        return User::create([
            'name' => 'Test', 'phone' => '0300-0000099', 'password' => Hash::make('x'), 'status' => 'active',
        ]);
    }

    public function test_subscribe_stores_full_subscription_and_unsubscribe_removes_it(): void
    {
        $u = $this->user();
        $sub = [
            'endpoint' => 'https://push.example.com/sub/abc123',
            'keys' => ['p256dh' => 'BP_test_key', 'auth' => 'auth_secret'],
        ];

        $this->actingAs($u)->postJson('/push/subscribe', ['subscription' => $sub])
            ->assertOk()->assertJsonPath('data.subscribed', true);

        $row = DB::table('push_subs')->where('user_id', $u->id)->first();
        $this->assertNotNull($row);
        $this->assertSame(hash('sha256', $sub['endpoint']), $row->endpoint_hash);
        $this->assertSame($sub['endpoint'], $row->endpoint);
        $this->assertSame($sub['keys']['p256dh'], json_decode($row->subscription, true)['keys']['p256dh']);

        // Missing keys are rejected.
        $this->actingAs($u)->postJson('/push/subscribe', ['endpoint' => 'https://push.example.com/no-keys'])
            ->assertStatus(422);

        $this->actingAs($u)->postJson('/push/unsubscribe', ['endpoint' => $sub['endpoint']])
            ->assertOk()->assertJsonPath('data.subscribed', false);
        $this->assertSame(0, DB::table('push_subs')->count());
    }

    public function test_notifier_and_push_never_break_without_subs_or_keys(): void
    {
        config(['services.vapid.public' => '', 'services.vapid.private' => '']);
        $u = $this->user();

        // No subs + no VAPID keys → silent no-op.
        Push::sendToUser($u->id);
        Notifier::to($u->id, 'test', 'Hello', 'Body', 'today');
        $this->assertSame(1, DB::table('notifications')->where('user_id', $u->id)->count());

        // With VAPID configured but no subs → still a no-op.
        config(['services.vapid.public' => 'BPLQbOJjS99jaUO9X-mA_rX1kuqnPXBbpHXnrnWb1Y0GrbunJnij-JwvB_7p6G1gzdBigpY6jlK4Jp2iYKFO4Sw',
                'services.vapid.private' => 'KacdtfhYY-IYgCMSGOqryjUrkQi5GrY_-YMlXNapPzk']);
        Push::sendToUser($u->id);
        $this->assertTrue(true);
    }
}
