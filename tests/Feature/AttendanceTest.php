<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\Site;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AttendanceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['admin', 'customer', 'employee', 'supervisor'] as $role) {
            \Spatie\Permission\Models\Role::firstOrCreate(['name' => $role]);
        }
        // Attendance logic only runs on service days (Mon-Sat by default); make every day one so tests don't depend on the weekday.
        Cache::put('hx_admin_settings', ['service_days' => '1,2,3,4,5,6,7']);
    }

    private function makeUser(string $role, string $phone): User
    {
        $user = User::create([
            'name' => ucfirst($role) . ' Tester',
            'phone' => $phone,
            'email' => null,
            'password' => Hash::make('secret-pass-1'),
            'status' => 'active',
        ]);
        $user->assignRole($role);
        return $user;
    }

    private function makeWorker(string $phone = '0300-0000201'): array
    {
        $user = $this->makeUser('employee', $phone);
        $site = Site::create(['name' => 'Test Site', 'address' => '1 Test St', 'lat' => 24.8138, 'lng' => 67.0300, 'radius' => 150, 'active' => true]);
        $emp = Employee::create([
            'user_id' => $user->id,
            'code' => 'HX-T' . $user->id,
            'kind' => 'worker',
            'job_title' => 'Detailer',
            'site_id' => $site->id,
            'police_status' => 'verified',
        ]);
        return [$user, $emp, $site];
    }

    public function test_admin_attendance_list_edit_and_month(): void
    {
        $admin = $this->makeUser('admin', '0311-0000099');
        [$user, $emp, $site] = $this->makeWorker();
        $today = now()->toDateString();

        // List: worker present, no times yet
        $res = $this->actingAs($admin)->getJson('/admin/data/attendance?date=' . $today)->assertOk();
        $item = collect($res->json('data.items'))->firstWhere('id', $emp->id);
        $this->assertNotNull($item);
        $this->assertSame('Test Site', $item['site']);
        $this->assertNull($item['in_at']);
        $this->assertFalse($item['late']);

        // Edit times -> persisted
        $this->actingAs($admin)->postJson('/admin/data/attendance/edit', [
            'employee_id' => $emp->id,
            'date' => $today,
            'in_time' => '08:25',
            'out_time' => '17:10',
            'note' => 'Forgot to clock out',
        ])->assertOk()->assertJsonPath('data.updated', true);

        $this->assertDatabaseHas('attendance', [
            'employee_id' => $user->id,
            'date' => $today,
            'note' => 'Forgot to clock out',
        ]);

        $res = $this->actingAs($admin)->getJson('/admin/data/attendance?date=' . $today)->assertOk();
        $item = collect($res->json('data.items'))->firstWhere('id', $emp->id);
        $this->assertSame('08:25', substr($item['in_at'], 11, 5));
        $this->assertSame('17:10', substr($item['out_at'], 11, 5));
        $this->assertSame(525, $item['minutes']);
        $this->assertTrue($item['late']);
        $this->assertSame('Forgot to clock out', $item['note']);

        // Edit again updates the same row (upsert, no duplicate)
        $this->actingAs($admin)->postJson('/admin/data/attendance/edit', [
            'employee_id' => $emp->id, 'date' => $today, 'in_time' => '08:00', 'out_time' => '16:00',
        ])->assertOk();
        $this->assertSame(1, DB::table('attendance')->where('employee_id', $user->id)->where('date', $today)->count());
        $this->assertFalse(collect($this->actingAs($admin)->getJson('/admin/data/attendance?date=' . $today)->json('data.items'))->firstWhere('id', $emp->id)['late']);

        // Month sheet returns the real row
        $month = $this->actingAs($admin)->getJson('/admin/data/attendance/month?employee_id=' . $emp->id . '&month=' . now()->format('Y-m'))->assertOk();
        $row = collect($month->json('data.items'))->firstWhere('date', $today);
        $this->assertSame('08:00', substr($row['in_at'], 11, 5));
        $this->assertSame('Test Site', $row['site']);
    }

    public function test_employee_clock_persists_and_drives_views(): void
    {
        [$user, $emp, $site] = $this->makeWorker();
        $today = now()->toDateString();

        // Clock in at the demo site coords (geo-fence passes)
        $this->actingAs($user)->postJson('/employee/data/clock', [
            'type' => 'in', 'lat' => 24.8138, 'lng' => 67.0300, 'acc' => 12,
        ])->assertOk();

        $row = DB::table('attendance')->where('employee_id', $user->id)->where('date', $today)->first();
        $this->assertNotNull($row);
        $this->assertNotNull($row->in_at);
        $this->assertNull($row->out_at);
        $this->assertEqualsWithDelta(24.8138, (float) $row->in_lat, 0.0001);

        // Home clock status now reads the real row
        $home = $this->actingAs($user)->getJson('/employee/data/home')->assertOk();
        $this->assertSame('in', $home->json('data.clock.status'));

        // Clock out
        $this->actingAs($user)->postJson('/employee/data/clock', [
            'type' => 'out', 'lat' => 24.8138, 'lng' => 67.0300, 'acc' => 10,
        ])->assertOk();
        $row = DB::table('attendance')->where('employee_id', $user->id)->where('date', $today)->first();
        $this->assertNotNull($row->out_at);

        $home = $this->actingAs($user)->getJson('/employee/data/home')->assertOk();
        $this->assertSame('done', $home->json('data.clock.status'));

        // Employee attendance month shows the real punch
        $att = $this->actingAs($user)->getJson('/employee/data/attendance?month=' . now()->format('Y-m'))->assertOk();
        $day = collect($att->json('data.items'))->firstWhere('date', $today);
        $this->assertNotNull($day);
        $this->assertNotNull($day['in_at']);
        $this->assertNotNull($day['out_at']);

        // Admin sees the same punch on the attendance page
        $admin = $this->makeUser('admin', '0311-0000098');
        $res = $this->actingAs($admin)->getJson('/admin/data/attendance?date=' . $today)->assertOk();
        $item = collect($res->json('data.items'))->firstWhere('id', $emp->id);
        $this->assertNotNull($item['in_at']);
        $this->assertNotNull($item['out_at']);
        $this->assertNotNull($item['in_lat']);
    }
}
