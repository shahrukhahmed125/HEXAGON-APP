<?php

namespace Tests\Feature;

use App\Models\Car;
use App\Models\Customer;
use App\Models\Partner;
use App\Models\PerkUse;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PerksAndPerfumesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['admin', 'customer', 'employee', 'supervisor'] as $role) {
            \Spatie\Permission\Models\Role::firstOrCreate(['name' => $role]);
        }
    }

    private function makeUser(string $role, string $phone, string $status = 'active'): User
    {
        $user = User::create([
            'name' => ucfirst($role) . ' Tester',
            'phone' => $phone,
            'email' => null,
            'password' => Hash::make('secret-pass-1'),
            'status' => $status,
        ]);
        $user->assignRole($role);
        return $user;
    }

    public function test_admin_partner_crud_and_use_counts(): void
    {
        $admin = $this->makeUser('admin', '0311-0000001');

        // Create
        $res = $this->actingAs($admin)->postJson('/admin/data/partners', [
            'kind' => 'pressure', 'name' => 'Test Wash', 'offer' => '10% off',
            'area' => 'DHA', 'phone' => '0300-1234567', 'map_url' => 'https://maps.google.com/x',
            'code' => 'hx10', 'sort' => 2,
        ]);
        $res->assertOk()->assertJsonPath('ok', true);
        $id = $res->json('data.id');
        $this->assertDatabaseHas('partners', ['id' => $id, 'code' => 'HX10', 'phone' => '923001234567']);

        // Bad map url rejected
        $this->actingAs($admin)->postJson('/admin/data/partners', [
            'kind' => 'other', 'name' => 'Bad', 'offer' => 'x', 'map_url' => 'http://insecure',
        ])->assertStatus(422)->assertJsonPath('field', 'map_url');

        // Index shows it with zero uses
        $index = $this->actingAs($admin)->getJson('/admin/data/partners')->assertOk();
        $item = collect($index->json('data.items'))->firstWhere('id', $id);
        $this->assertSame('Test Wash', $item['name']);
        $this->assertSame(0, $item['uses']);
        $this->assertSame(0, $item['uses_month']);
        $this->assertArrayHasKey('qr_enabled', $index->json('data'));
        $this->assertArrayHasKey('app_url', $index->json('data'));

        // Update: switch off
        $this->actingAs($admin)->postJson('/admin/data/partners', [
            'id' => $id, 'kind' => 'pressure', 'name' => 'Test Wash', 'offer' => '10% off', 'active' => false,
        ])->assertOk();
        $this->assertFalse((bool) Partner::find($id)->active);

        // Record uses directly and check counts
        PerkUse::create(['partner_id' => $id, 'customer_id' => $admin->id, 'created_at' => now()]);
        PerkUse::create(['partner_id' => $id, 'customer_id' => $admin->id, 'created_at' => now()->subDays(40)]);
        $index = $this->actingAs($admin)->getJson('/admin/data/partners')->assertOk();
        $item = collect($index->json('data.items'))->firstWhere('id', $id);
        $this->assertSame(2, $item['uses']);
        $this->assertSame(1, $item['uses_month']);

        // Delete (soft)
        $this->actingAs($admin)->postJson("/admin/data/partners/{$id}/delete")->assertOk()->assertJsonPath('data.deleted', true);
        $this->assertSoftDeleted('partners', ['id' => $id]);
        $this->assertDatabaseHas('perk_uses', ['partner_id' => $id]); // history kept
    }

    public function test_customer_partners_pass_and_perfumes(): void
    {
        // QR discounts on
        Cache::put('hx_qr_discounts', 1);

        $customerUser = $this->makeUser('customer', '0322-0000002');
        $customer = Customer::create(['address' => 'Test address', 'area' => 'Test area', 
            'user_id' => $customerUser->id,
            'sub_start' => now()->subMonth()->toDateString(),
            'sub_end' => now()->addDays(20)->toDateString(),
        ]);
        $car = Car::create([
            'customer_id' => $customer->id,
            'plate' => 'TST-001',
            'body_type' => 'sedan',
            'make' => 'Toyota', 'model' => 'Corolla', 'color' => 'White', 'year' => 2020,
            'active' => true,
        ]);

        $partner = Partner::create([
            'kind' => 'mechanic', 'name' => 'QuickFix', 'offer' => '15% labour',
            'area' => 'Gulshan', 'active' => true, 'sort' => 0,
        ]);
        Partner::create(['kind' => 'other', 'name' => 'Hidden', 'offer' => 'x', 'active' => false]);

        // Partners list: only active, contract fields
        $res = $this->actingAs($customerUser)->getJson('/customer/data/partners')->assertOk();
        $this->assertTrue($res->json('data.enabled'));
        $names = collect($res->json('data.items'))->pluck('name');
        $this->assertContains('QuickFix', $names);
        $this->assertNotContains('Hidden', $names);

        // Pass: counts a use for valid member
        $pass = $this->actingAs($customerUser)->getJson("/customer/data/pass/{$partner->id}")->assertOk();
        $this->assertTrue($pass->json('data.member.valid'));
        $this->assertSame('TST-001', $pass->json('data.member.plates.0'));
        $this->assertSame(1, $pass->json('data.uses'));
        $this->assertDatabaseHas('perk_uses', ['partner_id' => $partner->id, 'customer_id' => $customerUser->id]);

        // Second open within 30 min does not double count
        $pass2 = $this->actingAs($customerUser)->getJson("/customer/data/pass/{$partner->id}")->assertOk();
        $this->assertSame(1, $pass2->json('data.uses'));
        $this->assertSame(1, PerkUse::where('partner_id', $partner->id)->count());

        // Expired member: invalid, no use recorded
        $expiredUser = $this->makeUser('customer', '0322-0000003');
        Customer::create(['address' => 'Test address', 'area' => 'Test area', 'user_id' => $expiredUser->id, 'sub_end' => now()->subDay()->toDateString()]);
        $pass3 = $this->actingAs($expiredUser)->getJson("/customer/data/pass/{$partner->id}")->assertOk();
        $this->assertFalse($pass3->json('data.member.valid'));
        $this->assertSame(0, $pass3->json('data.uses'));
        $this->assertSame(1, PerkUse::where('partner_id', $partner->id)->count());

        // QR off -> 409 coming soon
        Cache::put('hx_qr_discounts', 0);
        $this->actingAs($customerUser)->getJson("/customer/data/pass/{$partner->id}")->assertStatus(409);
        Cache::put('hx_qr_discounts', 1);

        // Deleted partner -> 404
        $partner->delete();
        $this->actingAs($customerUser)->getJson("/customer/data/pass/{$partner->id}")->assertStatus(404);
    }

    public function test_perfumes_real_db_and_car_update(): void
    {
        DB::table('perfumes')->insert([
            'name' => 'Test Scent', 'note' => 'Musky', 'hue' => 280, 'active' => true, 'sort' => 5,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('perfumes')->insert([
            'name' => 'Hidden Scent', 'note' => 'x', 'hue' => 10, 'active' => false, 'sort' => 6,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $customerUser = $this->makeUser('customer', '0322-0000004');
        $customer = Customer::create(['address' => 'Test address', 'area' => 'Test area', 'user_id' => $customerUser->id, 'sub_end' => now()->addDays(10)->toDateString()]);
        $perfumeId = DB::table('perfumes')->where('name', 'Test Scent')->value('id');
        $hiddenId = DB::table('perfumes')->where('name', 'Hidden Scent')->value('id');
        Car::create(['customer_id' => $customer->id, 'plate' => 'PRF-777', 'body_type' => 'suv', 'make' => 'Honda', 'model' => 'CR-V', 'color' => 'Black', 'year' => 2021, 'active' => true]);

        // Customer perfume list: active only
        $res = $this->actingAs($customerUser)->getJson('/customer/data/perfumes')->assertOk();
        $names = collect($res->json('data.items'))->pluck('name');
        $this->assertContains('Test Scent', $names);
        $this->assertNotContains('Hidden Scent', $names);

        // Admin perfume list shows cars count and hidden flag
        $admin = $this->makeUser('admin', '0311-0000002');
        $idx = $this->actingAs($admin)->getJson('/admin/data/perfumes')->assertOk();
        $item = collect($idx->json('data.items'))->firstWhere('name', 'Test Scent');
        $this->assertFalse($item['active'] ? false : true); // active true
        $this->assertSame(0, $item['cars']);

        // Admin creates a perfume
        $created = $this->actingAs($admin)->postJson('/admin/data/perfumes', [
            'name' => 'New Admin Scent', 'note' => 'Citrus', 'hue' => 45, 'sort' => 7,
        ])->assertOk();
        $this->assertDatabaseHas('perfumes', ['name' => 'New Admin Scent', 'hue' => 45]);

        // Customer car update persists perfume on the real car (matched by plate via demo car)
        // Demo car id 1 belongs to demo customer 101 whose phone is 0300-0000101; use that login.
        $demoUser = $this->makeUser('customer', '0300-0000101');
        $realCust = Customer::create(['address' => 'Test address', 'area' => 'Test area', 'user_id' => $demoUser->id, 'sub_end' => now()->addDays(5)->toDateString()]);
        Car::create(['customer_id' => $realCust->id, 'plate' => 'BRT-482', 'body_type' => 'sedan', 'make' => 'Toyota', 'model' => 'Corolla', 'color' => 'White', 'year' => 2020, 'active' => true]);

        $res = $this->actingAs($demoUser)->postJson('/customer/data/car/update', [
            'car_id' => 1, 'perfume_id' => $perfumeId, 'instructions' => 'Leave packages at door',
        ])->assertOk();
        $this->assertSame($perfumeId, $res->json('data.car.perfume_id'));
        $this->assertSame('Test Scent', $res->json('data.car.perfume.name'));
        $this->assertDatabaseHas('cars', ['customer_id' => $realCust->id, 'plate' => 'BRT-482', 'perfume_id' => $perfumeId, 'instructions' => 'Leave packages at door']);

        // Hidden perfume rejected
        $this->actingAs($demoUser)->postJson('/customer/data/car/update', [
            'car_id' => 1, 'perfume_id' => $hiddenId,
        ])->assertStatus(422)->assertJsonPath('field', 'perfume_id');

        // Soft delete: perfume disappears from admin + customer lists, cars keep history
        $this->actingAs($admin)->postJson("/admin/data/perfumes/{$perfumeId}/delete")
            ->assertOk()->assertJsonPath('data.deleted', true);
        $this->assertSoftDeleted('perfumes', ['id' => $perfumeId]);
        $this->actingAs($admin)->postJson("/admin/data/perfumes/{$perfumeId}/delete")->assertStatus(404);

        $idx = $this->actingAs($admin)->getJson('/admin/data/perfumes')->assertOk();
        $this->assertNull(collect($idx->json('data.items'))->firstWhere('id', $perfumeId));

        $res = $this->actingAs($customerUser)->getJson('/customer/data/perfumes')->assertOk();
        $this->assertNotContains('Test Scent', collect($res->json('data.items'))->pluck('name'));

        // Car update with deleted perfume rejected
        $this->actingAs($demoUser)->postJson('/customer/data/car/update', [
            'car_id' => 1, 'perfume_id' => $perfumeId,
        ])->assertStatus(422);

        // Restore brings it back
        DB::table('perfumes')->where('id', $perfumeId)->update(['deleted_at' => null]);
        $res = $this->actingAs($customerUser)->getJson('/customer/data/perfumes')->assertOk();
        $this->assertContains('Test Scent', collect($res->json('data.items'))->pluck('name'));
    }
}
