<?php

namespace Database\Factories;

use App\Models\Tenant;
use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Factories\Factory;

class PaymentAllocationFactory extends Factory
{
    public function definition(): array
    {
        return [
            'tenant_id' => fn () => app(TenantContext::class)->id() ?? Tenant::factory(),
            'payment_id' => PaymentFactory::new(),
            'charge_id' => ChargeFactory::new(),
            'amount_cents' => 500000,
        ];
    }
}
