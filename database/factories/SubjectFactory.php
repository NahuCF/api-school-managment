<?php

namespace Database\Factories;

use App\Enums\StudentLevel;
use App\Models\Tenant;
use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Factories\Factory;

class SubjectFactory extends Factory
{
    public function definition(): array
    {
        return [
            'tenant_id' => fn () => app(TenantContext::class)->id() ?? Tenant::factory(),
            'name' => fake()->randomElement(['Matemáticas', 'Español', 'Ciencias', 'Historia', 'Inglés']),
            'level' => StudentLevel::Primaria->value,
            'active' => true,
        ];
    }
}
