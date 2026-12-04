<?php

namespace Tests\Feature;

use App\Models\Car;
use App\Models\Customer;
use App\Models\Employee;
use App\Models\Site;
use App\Models\Team;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class SupervisorVisitsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['admin', 'customer', 'employee', 'supervisor'] as $role) {
            \Spatie\Permission\Models\Role::firstOrCreate(['name' => $role]);
        }
        Cache::put('hx_admin_settings', ['service_days' => '1,2,3,4,5,6,7', 'holidays' => '']);
    }

    private function makeUser(string $role, string $phone, string $name = 'Test User'): User
    {
        $user = User::create([
            'name' => $name,
            'phone' => $phone,
            'email' => null,
            'password' => Hash::make('secret-pass-1'),
            'status' => 'active',
        ]);
        $user->assignRole($role);
        return $user;
    }

    private function fixture(): array
    {
        $supUser = $this->makeUser('supervisor', '0300-0000901', 'Sup One');
        $supEmp = Employee::create([
            'user_id' => $supUser->id, 'code' => 'SUP-1', 'kind' => 'supervisor',
            'job_title' => 'Supervisor', 'salary' => 50000, 'police_status' => 'verified',
        ]);
        $site = Site::create(['name' => 'Area One', 'address' => '1 St', 'lat' => 24.8, 'lng' => 67.0, 'radius' => 150, 'supervisor_id' => $supUser->id, 'active' => true]);
        $team = Team::create(['name' => 'Team One', 'site_id' => $site->id, 'supervisor_id' => $supUser->id, 'active' => true]);
        $workerUser = $this->makeUser('employee', '0300-0000902', 'Worker One');
        $workerEmp = Employee::create([
            'user_id' => $workerUser->id, 'code' => 'WK-1', 'kind' => 'worker',
            'team_id' => $team->id, 'site_id' => $site->id, 'job_title' => 'Detailer',
            'police_status' => 'verified',
        ]);
        $custUser = $this->makeUser('customer', '0300-0000903', 'Cust One');
        $customer = Customer::create([
            'user_id' => $custUser->id, 'area' => 'DHA', 'address' => '1 Test St',
            'sub_start' => now()->subDays(5)->toDateString(),
            'sub_end' => now()->addDays(25)->toDateString(),
            'auto_renew' => true,
        ]);
        $car = Car::create([
            'customer_id' => $customer->id, 'plate' => 'TST-001', 'make' => 'Toyota',
            'model' => 'Corolla', 'body_type' => 'sedan', 'color' => 'White', 'year' => 2020,
            'site_id' => $site->id, 'team_id' => $team->id, 'slot' => '08:00',
            'parking' => 'P1', 'active' => true,
        ]);
        return [$supUser, $supEmp, $workerUser, $workerEmp, $site, $team, $custUser, $customer, $car];
    }

    public function test_visit_pipeline_and_supervisor_home(): void
    {
        [$supUser, $supEmp, $workerUser, $workerEmp, $site, $team, $custUser, $customer, $car] = $this->fixture();
        $today = now()->toDateString();

        // Worker home generates a scheduled visit for the car.
        $home = $this->actingAs($workerUser)->getJson('/employee/data/home?date=' . $today)->assertOk();
        $items = $home->json('data.items');
        $this->assertCount(1, $items);
        $this->assertSame('scheduled', $items[0]['visit']['status']);
        $this->assertSame('TST-001', $items[0]['car']['plate']);
        $vid = $items[0]['visit']['id'];

        // Start then finish the visit.
        $this->actingAs($workerUser)->postJson('/employee/data/visit/start', ['visit_id' => $vid])->assertOk()
            ->assertJsonPath('data.item.visit.status', 'in_progress');
        $this->actingAs($workerUser)->postJson('/employee/data/visit/finish', ['visit_id' => $vid, 'note' => 'All good'])->assertOk()
            ->assertJsonPath('data.item.visit.status', 'done');
        $this->assertDatabaseHas('visits', ['id' => $vid, 'status' => 'done', 'employee_id' => $workerUser->id]);

        // Customer sees the done visit and can rate + complain.
        $custHome = $this->actingAs($custUser)->getJson('/customer/data/home')->assertOk();
        $this->assertSame('done', $custHome->json('data.today.status'));
        $this->assertTrue((bool) $custHome->json('data.today.rateable'));
        $this->actingAs($custUser)->postJson('/customer/data/rate', ['visit_id' => $vid, 'rating' => 5, 'note' => 'Great'])->assertOk();
        $this->actingAs($custUser)->postJson('/customer/data/complaints', ['visit_id' => $vid, 'text' => 'Missed a spot'])->assertOk();
        $this->assertDatabaseHas('visits', ['id' => $vid, 'rating' => 5]);
        $this->assertDatabaseHas('complaints', ['visit_id' => $vid, 'status' => 'open', 'team_id' => $team->id]);

        // Supervisor home shows real team counts, member, car, review and complaint.
        $supHome = $this->actingAs($supUser)->getJson('/employee/data/home?date=' . $today)->assertOk();
        $this->assertSame('supervisor', $supHome->json('data.kind'));
        $teams = $supHome->json('data.sup.teams');
        $this->assertCount(1, $teams);
        $this->assertSame(1, $teams[0]['day']['done']);
        $this->assertSame(1, $teams[0]['open_complaints']);
        $this->assertEquals(5.0, $teams[0]['rating']);
        $this->assertContains('Worker One', $teams[0]['members']);
        $this->assertSame('Team One', $supHome->json('data.sup.teams.0.name'));
        $this->assertSame('Area One', $supHome->json('data.sup.teams.0.site'));

        $sup = $supHome->json('data.sup');
        $this->assertSame('done', $sup['items'][0]['visit']['status']);
        $this->assertSame('TST-001', $sup['cars'][0]['plate']);
        $this->assertSame('Cust One', $sup['cars'][0]['customer']);
        $this->assertCount(1, $sup['reviews']);
        $this->assertSame(5, $sup['reviews'][0]['rating']);
        $this->assertCount(1, $sup['complaints']);
        $this->assertSame('open', $sup['complaints'][0]['status']);
        $this->assertSame('Missed a spot', $sup['complaints'][0]['text']);
        $member = collect($sup['members'])->firstWhere('name', 'Worker One');
        $this->assertNotNull($member);
        $this->assertFalse((bool) $member['on_leave']);
    }

    public function test_interior_request_marks_visit_due_and_counts(): void
    {
        [$supUser, $supEmp, $workerUser, $workerEmp, $site, $team, $custUser, $customer, $car] = $this->fixture();

        // Book an interior clean for tomorrow (a service day in tests).
        $tomorrow = now()->addDay()->toDateString();
        $this->actingAs($custUser)->postJson('/customer/data/interior/request', [
            'car_id' => $car->id, 'date' => $tomorrow,
        ])->assertOk();
        $this->assertDatabaseHas('interior_requests', ['car_id' => $car->id, 'date' => $tomorrow]);

        // Tomorrow's visit carries interior_due for the worker.
        $home = $this->actingAs($workerUser)->getJson('/employee/data/home?date=' . $tomorrow)->assertOk();
        $items = $home->json('data.items');
        $this->assertCount(1, $items);
        $this->assertTrue((bool) $items[0]['visit']['interior_due']);

        // Second booking same month uses one quota slot; duplicate date rejected.
        $this->actingAs($custUser)->postJson('/customer/data/interior/request', [
            'car_id' => $car->id, 'date' => $tomorrow,
        ])->assertStatus(422);

        // Cancel frees the booking.
        $this->actingAs($custUser)->postJson('/customer/data/interior/cancel', [
            'car_id' => $car->id, 'date' => $tomorrow,
        ])->assertOk();
        $this->assertDatabaseMissing('interior_requests', ['car_id' => $car->id, 'date' => $tomorrow]);
        $home2 = $this->actingAs($workerUser)->getJson('/employee/data/home?date=' . $tomorrow)->assertOk();
        $this->assertFalse((bool) $home2->json('data.items.0.visit.interior_due'));
    }

    public function test_admin_requests_decisions_and_notifications(): void
    {
        [$supUser, $supEmp, $workerUser, $workerEmp, $site, $team, $custUser, $customer, $car] = $this->fixture();
        $admin = $this->makeUser('admin', '0300-0000999', 'Admin One');
        $today = now()->toDateString();

        // Seed: a complaint, a pending leave, a night request, a pressure rec.
        app(\App\Services\Visits::class)->ensure($today);
        $visit = Visit::whereDate('date', $today)->where('car_id', $car->id)->first();
        $visit->update(['status' => 'done', 'employee_id' => $workerUser->id]);
        \App\Models\Complaint::create([
            'customer_id' => $custUser->id, 'car_id' => $car->id, 'visit_id' => $visit->id,
            'employee_id' => $workerUser->id, 'team_id' => $team->id, 'text' => 'Dirty seats', 'status' => 'open',
        ]);
        DB::table('leaves')->insert([
            'employee_id' => $workerUser->id, 'date' => now()->addDays(3)->toDateString(),
            'reason' => 'Personal', 'status' => 'pending', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('pressure_recs')->insert([
            'car_id' => $car->id, 'visit_id' => $visit->id, 'employee_id' => $workerUser->id,
            'note' => 'Mud on wheels', 'status' => 'open', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $req = $this->actingAs($admin)->getJson('/admin/data/requests')->assertOk();
        $this->assertCount(1, $req->json('data.complaints'));
        $this->assertSame('Dirty seats', $req->json('data.complaints.0.text'));
        $this->assertCount(1, $req->json('data.leaves'));
        $this->assertCount(1, $req->json('data.pressure'));
        $this->assertSame('Team One', $req->json('data.leaves.0.team'));
        $this->assertSame('Worker One', $req->json('data.complaints.0.employee'));

        // Dashboard counts reflect the same rows.
        $dash = $this->actingAs($admin)->getJson('/admin/data/dashboard')->assertOk();
        $this->assertSame(1, $dash->json('data.requests.complaints'));
        $this->assertSame(1, $dash->json('data.requests.leave'));
        $this->assertSame(0, $dash->json('data.requests.night'));
        $this->assertSame(1, $dash->json('data.requests.pressure'));

        // Approve the leave → employee notified.
        $leaveId = $req->json('data.leaves.0.id');
        $this->actingAs($admin)->postJson('/admin/data/requests/leave', [
            'id' => $leaveId, 'status' => 'approved', 'note' => 'Enjoy',
        ])->assertOk();
        $this->assertDatabaseHas('leaves', ['id' => $leaveId, 'status' => 'approved']);
        $this->assertDatabaseHas('notifications', ['user_id' => $workerUser->id, 'type' => 'leave']);
        // Worker unread count goes up.
        $wHome = $this->actingAs($workerUser)->getJson('/employee/data/home')->assertOk();
        $this->assertGreaterThanOrEqual(1, $wHome->json('data.unread'));

        // Resolve the complaint → customer notified.
        $kid = $req->json('data.complaints.0.id');
        $this->actingAs($admin)->postJson('/admin/data/requests/complaints/resolve', [
            'id' => $kid, 'note' => 'Fixed',
        ])->assertOk();
        $this->assertDatabaseHas('complaints', ['id' => $kid, 'status' => 'resolved', 'resolved_role' => 'admin']);
        $this->assertDatabaseHas('notifications', ['user_id' => $custUser->id, 'type' => 'complaint']);

        // Turn pressure rec off → status flips.
        $pid = $req->json('data.pressure.0.id');
        $this->actingAs($admin)->postJson('/admin/data/pressure/' . $pid . '/update', [
            'id' => $pid, 'status' => 'off',
        ])->assertOk();
        $this->assertDatabaseHas('pressure_recs', ['id' => $pid, 'status' => 'off']);

        // Night service: enable setting, customer books, admin confirms → night visit created.
        Cache::put('hx_admin_settings', ['service_days' => '1,2,3,4,5,6,7', 'holidays' => '', 'night_service' => '1', 'night_windows' => '20:00-21:00,21:00-22:00']);
        $nightDate = now()->addDay()->toDateString();
        $this->actingAs($custUser)->postJson('/customer/data/night/create', [
            'car_id' => $car->id, 'date' => $nightDate, 'window' => '20:00-21:00', 'reason' => 'event',
        ])->assertOk();
        $this->assertDatabaseHas('night_requests', ['car_id' => $car->id, 'date' => $nightDate, 'status' => 'pending']);
        $this->assertDatabaseHas('notifications', ['type' => 'night_request']);

        $req2 = $this->actingAs($admin)->getJson('/admin/data/requests')->assertOk();
        $night = collect($req2->json('data.nights'))->firstWhere('plate', 'TST-001');
        $this->assertNotNull($night);
        $this->assertSame('pending', $night['status']);
        $this->assertSame('8:00 pm to 9:00 pm', $night['window_label']);

        $this->actingAs($admin)->postJson('/admin/data/requests/night', [
            'id' => $night['id'], 'status' => 'confirmed', 'team_id' => $team->id, 'price' => 1500,
        ])->assertOk();
        $this->assertDatabaseHas('night_requests', ['id' => $night['id'], 'status' => 'confirmed', 'price' => 1500]);
        $this->assertDatabaseHas('visits', ['car_id' => $car->id, 'kind' => 'night', 'status' => 'scheduled', 'team_id' => $team->id]);
        $this->assertDatabaseHas('notifications', ['user_id' => $custUser->id, 'type' => 'night']);
    }

    public function test_worker_cannot_touch_other_teams_visit_and_leaves_are_real(): void
    {
        [$supUser, $supEmp, $workerUser, $workerEmp, $site, $team, $custUser, $customer, $car] = $this->fixture();
        $today = now()->toDateString();

        // Another team + car.
        $team2 = Team::create(['name' => 'Team Two', 'site_id' => $site->id, 'active' => true]);
        $car2 = Car::create([
            'customer_id' => $customer->id, 'plate' => 'TST-002', 'make' => 'Honda',
            'model' => 'City', 'body_type' => 'sedan', 'color' => 'Black', 'year' => 2021,
            'team_id' => $team2->id, 'slot' => '09:00', 'active' => true,
        ]);
        app(\App\Services\Visits::class)->ensure($today);
        $otherVisit = Visit::where('car_id', $car2->id)->whereDate('date', $today)->first();
        $this->assertNotNull($otherVisit);

        $this->actingAs($workerUser)->postJson('/employee/data/visit/start', ['visit_id' => $otherVisit->id])
            ->assertStatus(404);

        // Leave request persists and blocks nothing else.
        $leaveDate = now()->addDays(4)->toDateString();
        $this->actingAs($workerUser)->postJson('/employee/data/leave', [
            'date' => $leaveDate, 'reason' => 'Family function',
        ])->assertOk();
        $this->assertDatabaseHas('leaves', ['employee_id' => $workerUser->id, 'date' => $leaveDate, 'status' => 'pending']);
        $idx = $this->actingAs($workerUser)->getJson('/employee/data/leave')->assertOk();
        $this->assertSame('pending', $idx->json('data.items.0.status'));
    }
}
