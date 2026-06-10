<?php

namespace Database\Factories;

use App\Enums\PaymentChannel;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\Tenant;
use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Factories\Factory;

class PaymentFactory extends Factory
{
    public function definition(): array
    {
        return [
            'tenant_id' => fn () => app(TenantContext::class)->id() ?? Tenant::factory(),
            'family_id' => FamilyFactory::new(),
            'method' => PaymentMethod::Cash->value,
            'channel' => PaymentChannel::Caja->value,
            'amount_cents' => 500000,
            'status' => PaymentStatus::Completed->value,
            'paid_at' => now(),
        ];
    }
}
