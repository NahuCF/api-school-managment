<?php

namespace Database\Factories;

use App\Enums\WaDirection;
use App\Enums\WaStatus;
use App\Models\Tenant;
use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Factories\Factory;

class WaMessageFactory extends Factory
{
    public function definition(): array
    {
        return [
            'tenant_id' => fn () => app(TenantContext::class)->id() ?? Tenant::factory(),
            'phone' => fake()->numerify('52##########'),
            'body' => fake()->sentence(),
            'direction' => WaDirection::Out->value,
            'status' => WaStatus::Queued->value,
        ];
    }
}
