<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class TenantFactory extends Factory
{
    public function definition(): array
    {
        return [
            'nombre' => 'Restaurante '.fake()->unique()->company(),
            'slug' => Str::slug(fake()->unique()->company().'-'.fake()->randomNumber(5)),
            'moneda' => 'CLP',
            'zona_horaria' => 'America/Santiago',
            'config' => ['iva' => 0.19],
            'estado' => 'activo',
        ];
    }

    public function argentino(): static
    {
        return $this->state(fn () => [
            'pais' => 'AR',
            'moneda' => 'ARS',
            'zona_horaria' => 'America/Argentina/Buenos_Aires',
            'config' => ['iva' => 0.21],
        ]);
    }
}
