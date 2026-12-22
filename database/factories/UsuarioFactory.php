<?php

namespace Database\Factories;

use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;

class UsuarioFactory extends Factory
{
    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'rol' => 'admin_restaurante',
            'nombre' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'password_hash' => Hash::make('secret123'),
            'estado' => 'activo',
        ];
    }

    public function staff(): static
    {
        return $this->state(fn () => ['rol' => 'staff']);
    }

    public function superadmin(): static
    {
        return $this->state(fn () => ['tenant_id' => null, 'rol' => 'superadmin']);
    }
}
