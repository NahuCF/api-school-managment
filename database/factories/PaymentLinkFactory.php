<?php

namespace Database\Factories;

use App\Enums\PaymentLinkStatus;
use App\Models\Tenant;
use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Factories\Factory;

class PaymentLinkFactory extends Factory
{
    public function definition(): array
    {
        return [
            'tenant_id' => fn () => app(TenantContext::class)->id() ?? Tenant::factory(),
            'family_id' => FamilyFactory::new(),
            'charge_ids' => [],
            'processor' => 'fake',
            'amount_cents' => 500000,
            'status' => PaymentLinkStatus::Pending->value,
        ];
    }
}
