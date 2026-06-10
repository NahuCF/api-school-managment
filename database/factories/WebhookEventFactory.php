<?php

namespace Database\Factories;

use App\Enums\WebhookStatus;
use App\Models\Tenant;
use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Factories\Factory;

class WebhookEventFactory extends Factory
{
    public function definition(): array
    {
        return [
            'tenant_id' => fn () => app(TenantContext::class)->id() ?? Tenant::factory(),
            'processor' => 'fake',
            'external_id' => fake()->uuid(),
            'type' => 'payment.paid',
            'payload' => [],
            'status' => WebhookStatus::Received->value,
        ];
    }
}
