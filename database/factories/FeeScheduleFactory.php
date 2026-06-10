<?php

namespace Database\Factories;

use App\Enums\StudentLevel;
use App\Models\Tenant;
use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Factories\Factory;

class FeeScheduleFactory extends Factory
{
    public function definition(): array
    {
        return [
            'tenant_id' => fn () => app(TenantContext::class)->id() ?? Tenant::factory(),
            'charge_concept_id' => ChargeConceptFactory::new(),
            'cycle' => '2026-2027',
            'level' => StudentLevel::Primaria->value,
            'amount_cents' => 500000,
            'due_day' => 10,
            'active' => true,
        ];
    }
}
