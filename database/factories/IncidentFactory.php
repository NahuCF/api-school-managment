<?php

namespace Database\Factories;

use App\Enums\IncidentSeverity;
use App\Enums\IncidentType;
use App\Models\Tenant;
use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Factories\Factory;

class IncidentFactory extends Factory
{
    public function definition(): array
    {
        return [
            'tenant_id' => fn () => app(TenantContext::class)->id() ?? Tenant::factory(),
            'student_id' => StudentFactory::new(),
            'type' => IncidentType::Observation->value,
            'severity' => IncidentSeverity::Info->value,
            'title' => fake()->sentence(3),
            'description' => fake()->sentence(),
            'occurred_at' => now(),
            'parent_visible' => false,
        ];
    }
}
