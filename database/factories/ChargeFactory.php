<?php

namespace Database\Factories;

use App\Enums\ChargeStatus;
use App\Models\Tenant;
use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Factories\Factory;

class ChargeFactory extends Factory
{
    public function definition(): array
    {
        return [
            'tenant_id' => fn () => app(TenantContext::class)->id() ?? Tenant::factory(),
            'student_id' => StudentFactory::new(),
            'charge_concept_id' => ChargeConceptFactory::new(),
            'description' => 'Colegiatura Septiembre 2026',
            'period' => '2026-09',
            'amount_cents' => 500000,
            'status' => ChargeStatus::Pending->value,
            'due_date' => now()->addDays(10)->toDateString(),
        ];
    }
}
