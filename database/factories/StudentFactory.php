<?php

namespace Database\Factories;

use App\Enums\StudentLevel;
use App\Enums\StudentStatus;
use App\Models\Tenant;
use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Factories\Factory;

class StudentFactory extends Factory
{
    public function definition(): array
    {
        return [
            'tenant_id' => fn () => app(TenantContext::class)->id() ?? Tenant::factory(),
            'family_id' => FamilyFactory::new(),
            'first_name' => fake()->firstName(),
            'last_name' => fake()->lastName().' '.fake()->lastName(),
            'curp' => strtoupper(fake()->bothify('????######??????##')),
            'level' => StudentLevel::Primaria->value,
            'grade' => (string) fake()->numberBetween(1, 6),
            'group' => fake()->randomElement(['A', 'B']),
            'status' => StudentStatus::Active->value,
            'enrolled_at' => now()->subYear(),
        ];
    }
}
