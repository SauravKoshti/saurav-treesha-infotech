<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        User::firstOrCreate(
            ['email' => 'saurav@example.com'],
            ['name' => 'Saurav Koshti', 'password' => Hash::make('secret123')]
        );
    }
}
