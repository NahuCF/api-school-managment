<?php

namespace Database\Factories;

use App\Enums\StudentLevel;
use App\Models\Tenant;
use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Factories\Factory;

class AssignmentFactory extends Factory
{
    public function definition(): array
    {
        return [
            'tenant_id' => fn () => app(TenantContext::class)->id() ?? Tenant::factory(),
            'title' => 'Tarea de '.fake()->word(),
            'level' => StudentLevel::Primaria->value,
            'due_date' => now()->addDays(3)->toDateString(),
        ];
    }
}
