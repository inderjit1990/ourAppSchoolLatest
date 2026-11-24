<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class SuperAdminSeeder extends Seeder
{
    public function run(): void
    {
        User::firstOrCreate(
            [
                'email' => 'admin@schoolsaas.test',
                'tenant_id' => null,
            ],
            [
                'name' => 'Platform Super Admin',
                'password' => Hash::make('Password123!'),
                'role' => 'super_admin',
                'email_verified_at' => now(),
                'is_active' => true,
            ]
        );
    }
}
