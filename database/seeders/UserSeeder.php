<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        User::create([
            'name'     => 'Admin Utama',
            'email'    => 'admin@bkd.go.id',
            'password' => Hash::make('password'),
            'role'     => 'admin',
        ]);

        foreach (range(1, 5) as $i) {
            User::create([
                'name'     => fake()->name(),
                'email'    => fake()->unique()->safeEmail(),
                'password' => Hash::make('password'),
                'role'     => 'operator',
            ]);
        }

        foreach (range(1, 20) as $i) {
            User::create([
                'name'     => fake()->name(),
                'email'    => fake()->unique()->safeEmail(),
                'password' => Hash::make('password'),
                'role'     => 'user',
            ]);
        }
    }
}
