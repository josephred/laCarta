<?php

namespace Database\Factories;

use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class MesaFactory extends Factory
{
    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'nombre' => 'Mesa '.fake()->unique()->numberBetween(1, 999),
            'token_qr' => (string) Str::uuid(),
            'capacidad' => 4,
            'estado' => 'libre',
        ];
    }

    public function inactiva(): static
    {
        return $this->state(fn () => ['estado' => 'inactiva']);
    }
}
