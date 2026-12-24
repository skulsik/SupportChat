<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        User::updateOrCreate(
            ['email' => 'customer@supportchat.local'],
            [
                'name' => 'Test Customer',
                'password' => 'Customer123!',
                'role' => User::ROLE_CUSTOMER,
            ]
        );

        User::updateOrCreate(
            ['email' => 'support@supportchat.local'],
            [
                'name' => 'Support Agent',
                'password' => 'Support123!',
                'role' => User::ROLE_SUPPORT,
            ]
        );
    }
}
