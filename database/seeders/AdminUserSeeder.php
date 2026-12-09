<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        User::updateOrCreate(
            ['email' => 'admin@spotpos.com'],
            [
                'name' => 'Shop Administrator',
                'password' => Hash::make('SpotPos#Admin2026!'),
                'password_changed_at' => now(),
                'role' => 'admin',
                'is_admin' => true,
                'is_active' => true,
                'phone' => '+919876543210',
                'email_verified_at' => now(),
            ]
        );
    }
}
