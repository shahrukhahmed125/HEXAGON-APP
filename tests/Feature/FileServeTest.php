<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class FileServeTest extends TestCase
{
    use RefreshDatabase;

    public function test_file_show_streams_authorized_image(): void
    {
        foreach (['admin', 'customer', 'employee', 'supervisor'] as $role) {
            \Spatie\Permission\Models\Role::firstOrCreate(['name' => $role]);
        }
        $admin = User::create(['name' => 'Admin', 'phone' => '0300-0000001', 'password' => Hash::make('x'), 'status' => 'active']);
        $admin->assignRole('admin');

        $path = 'uploads/2026/12/test-serve.jpg';
        Storage::disk('local')->put($path, "\xFF\xD8\xFFfake-jpeg-bytes");
        $id = DB::table('files')->insertGetId([
            'user_id' => $admin->id, 'car_id' => null, 'kind' => 'avatar',
            'path' => $path, 'mime' => 'image/jpeg', 'size' => 20,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $res = $this->actingAs($admin)->get('/file/' . $id);
        $res->assertOk();
        $this->assertSame('image/jpeg', $res->headers->get('Content-Type'));

        Storage::disk('local')->delete($path);
    }

    public function test_file_show_blocks_other_users_and_missing(): void
    {
        foreach (['admin', 'customer'] as $role) {
            \Spatie\Permission\Models\Role::firstOrCreate(['name' => $role]);
        }
        $admin = User::create(['name' => 'A', 'phone' => '0300-0000002', 'password' => Hash::make('x'), 'status' => 'active']);
        $admin->assignRole('admin');
        $other = User::create(['name' => 'B', 'phone' => '0300-0000003', 'password' => Hash::make('x'), 'status' => 'active']);
        $other->assignRole('customer');

        $path = 'uploads/2026/12/test-block.jpg';
        Storage::disk('local')->put($path, "\xFF\xD8\xFFfake");
        $id = DB::table('files')->insertGetId([
            'user_id' => $admin->id, 'car_id' => null, 'kind' => 'document',
            'path' => $path, 'mime' => 'image/jpeg', 'size' => 10,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        // document is not avatar → stranger gets 403; missing id → 404.
        $this->actingAs($other)->get('/file/' . $id)->assertForbidden();
        $this->actingAs($admin)->get('/file/9999')->assertNotFound();

        Storage::disk('local')->delete($path);
    }
}
