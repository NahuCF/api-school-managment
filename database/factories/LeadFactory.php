<?php

namespace Database\Factories;

use App\Enums\LeadStatus;
use App\Enums\StudentLevel;
use App\Models\Tenant;
use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Factories\Factory;

class LeadFactory extends Factory
{
    public function definition(): array
    {
        return [
            'tenant_id' => fn () => app(TenantContext::class)->id() ?? Tenant::factory(),
            'contact_name' => fake()->name(),
            'phone' => fake()->numerify('52##########'),
            'email' => fake()->safeEmail(),
            'student_name' => fake()->firstName(),
            'level' => StudentLevel::Primaria->value,
            'source' => 'referencia',
            'status' => LeadStatus::Nuevo->value,
        ];
    }
}
