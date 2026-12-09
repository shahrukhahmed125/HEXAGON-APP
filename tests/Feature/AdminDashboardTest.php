<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdminDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_dashboard_loads_and_logout_redirects(): void
    {
        foreach (['admin', 'customer'] as $role) {
            \Spatie\Permission\Models\Role::firstOrCreate(['name' => $role]);
        }
        $admin = User::create([
            'name' => 'Admin', 'phone' => '0300-0000001', 'password' => Hash::make('x'), 'status' => 'active',
        ]);
        $admin->assignRole('admin');

        $r = $this->actingAs($admin)->getJson('/admin/data/dashboard')->assertOk();
        $this->assertArrayHasKey('money', $r->json('data'));
        $this->assertArrayHasKey('requests', $r->json('data'));
        $this->assertArrayHasKey('counts', $r->json('data'));

        $b = $this->actingAs($admin)->getJson('/admin/data/board')->assertOk();
        $this->assertArrayHasKey('teams', $b->json('data'));
        $this->assertArrayHasKey('service_day', $b->json('data'));
        $this->assertArrayHasKey('planned', $b->json('data'));

        // Browser form POST → redirect to login, not JSON.
        $res = $this->actingAs($admin)->post('/logout');
        $res->assertRedirect(route('login'));
        $this->assertGuest();

        // XHR logout still returns JSON for the SPA sign-out flow.
        $admin2 = User::create([
            'name' => 'Admin2', 'phone' => '0300-0000002', 'password' => Hash::make('x'), 'status' => 'active',
        ]);
        $admin2->assignRole('admin');
        $this->actingAs($admin2)->postJson('/auth/logout')->assertOk()->assertJsonPath('data.signed_out', true);
    }
}
