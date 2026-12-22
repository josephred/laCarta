<?php

namespace Database\Factories;

use App\Models\Categoria;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

class MenuItemFactory extends Factory
{
    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'categoria_id' => Categoria::factory(),
            'nombre' => fake()->words(3, true),
            'descripcion' => fake()->sentence(),
            'precio' => fake()->numberBetween(1000, 20000),
            'disponible' => true,
            'stock' => null,
            'orden' => 1,
            'activo' => true,
        ];
    }

    public function noDisponible(): static
    {
        return $this->state(fn () => ['disponible' => false]);
    }
}
