<?php

namespace Database\Factories;

use App\Enums\LateFeeType;
use App\Models\Tenant;
use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Factories\Factory;

class LateFeeRuleFactory extends Factory
{
    public function definition(): array
    {
        return [
            'tenant_id' => fn () => app(TenantContext::class)->id() ?? Tenant::factory(),
            'type' => LateFeeType::Percent->value,
            'value' => 500,
            'grace_days' => 3,
            'active' => true,
        ];
    }
}
