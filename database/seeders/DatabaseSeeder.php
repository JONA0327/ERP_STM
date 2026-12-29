<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        // forceFill: 'rol' no es asignable en masa a propósito.
        User::factory()->create([
            'name' => 'Test User',
            'email' => 'test@example.com',
        ])->forceFill(['rol' => 'admin'])->save();
    }
}
