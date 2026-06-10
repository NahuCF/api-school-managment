<?php

namespace Database\Factories;

use App\Enums\CajaSessionStatus;
use App\Models\Tenant;
use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Factories\Factory;

class CajaSessionFactory extends Factory
{
    public function definition(): array
    {
        return [
            'tenant_id' => fn () => app(TenantContext::class)->id() ?? Tenant::factory(),
            'opened_by' => UserFactory::new(),
            'opened_at' => now(),
            'opening_cents' => 50000,
            'status' => CajaSessionStatus::Open->value,
        ];
    }
}
