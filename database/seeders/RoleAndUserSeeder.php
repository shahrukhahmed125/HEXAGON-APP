<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;
use Spatie\Permission\Models\Permission;

class RoleAndUserSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // Reset cached roles and permissions
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();

        // Create roles
        $adminRole = Role::firstOrCreate(['name' => 'admin']);
        $customerRole = Role::firstOrCreate(['name' => 'customer']);
        $employeeRole = Role::firstOrCreate(['name' => 'employee']);
        $supervisorRole = Role::firstOrCreate(['name' => 'supervisor']);

        // Create Admin user
        $admin = User::firstOrCreate(
            ['phone' => '0300-0000100'],
            [
                'name' => 'Admin',
                'phone' => '0300-0000100',
                'email' => 'admin@hexagon.pk',
                'password' => Hash::make('hexagon-demo'),
                'status' => 'active',
            ]
        );
        $admin->email = 'admin@hexagon.pk';
        $admin->password = Hash::make('hexagon-demo');
        $admin->save();
        $admin->assignRole($adminRole);

        // Create Customer: Rayyan Chaudhry
        // $rayyan = User::firstOrCreate(
        //     ['phone' => '0300-0000101'],
        //     [
        //         'name' => 'Rayyan Chaudhry',
        //         'phone' => '0300-0000101',
        //         'email' => 'rayyan@example.com',
        //         'password' => Hash::make('hexagon-demo'),
        //         'status' => 'active',
        //         ]
        //     );
        //     $rayyan->assignRole($customerRole);

        // Create Customer: Hamza Ahmed
        // $hamza = User::firstOrCreate(
        //     ['phone' => '0300-0000102'],
        //     [
        //         'name' => 'Hamza Ahmed',
        //         'phone' => '0300-0000102',
        //         'email' => 'hamza@example.com',
        //         'password' => Hash::make('hexagon-demo'),
        //         'status' => 'active',
        //     ]
        // );
        // $hamza->assignRole($customerRole);

        // Create Employee: Usman Ali
        // $usman = User::firstOrCreate(
        //     ['phone' => '0300-0000201'],
        //     [
        //         'name' => 'Usman Ali',
        //         'phone' => '0300-0000201',
        //         'email' => 'usman@example.com',
        //         'password' => Hash::make('hexagon-demo'),
        //         'status' => 'active',
        //     ]
        // );
        // $usman->assignRole($employeeRole);

        // Create Supervisor: Haris Siddiqui
        // $haris = User::firstOrCreate(
        //     ['phone' => '0300-0000209'],
        //     [
        //         'name' => 'Haris Siddiqui',
        //         'phone' => '0300-0000209',
        //         'email' => 'haris@example.com',
        //         'password' => Hash::make('hexagon-demo'),
        //         'status' => 'active',
        //     ]
        // );
        // $haris->assignRole($supervisorRole);

        // Create Supervisor: Asad Mirza
        // $asad = User::firstOrCreate(
        //     ['phone' => '0300-0000210'],
        //     [
        //         'name' => 'Asad Mirza',
        //         'phone' => '0300-0000210',
        //         'email' => 'asad@example.com',
        //         'password' => Hash::make('hexagon-demo'),
        //         'status' => 'active',
        //     ]
        // );
        // $asad->assignRole($supervisorRole);
    }
}
