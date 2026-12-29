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
        // Cuenta de prueba con contraseña conocida: nunca fuera del equipo de desarrollo.
        if (! app()->environment('local', 'testing')) {
            return;
        }

        User::factory()->superadmin()->create([
            'name' => 'Test User',
            'email' => 'test@example.com',
        ]);
    }
}
