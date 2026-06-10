<?php

namespace Database\Factories;

use App\Enums\ConceptKind;
use App\Models\Tenant;
use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Factories\Factory;

class ChargeConceptFactory extends Factory
{
    public function definition(): array
    {
        return [
            'tenant_id' => fn () => app(TenantContext::class)->id() ?? Tenant::factory(),
            'name' => 'Colegiatura',
            'code' => 'COL',
            'kind' => ConceptKind::Colegiatura->value,
            'iedu_eligible' => true,
            'taxable' => false,
            'active' => true,
        ];
    }
}
