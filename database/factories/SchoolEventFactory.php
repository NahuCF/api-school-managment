<?php

namespace Database\Factories;

use App\Enums\SchoolEventType;
use App\Models\Tenant;
use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Factories\Factory;

class SchoolEventFactory extends Factory
{
    public function definition(): array
    {
        return [
            'tenant_id' => fn () => app(TenantContext::class)->id() ?? Tenant::factory(),
            'title' => fake()->sentence(3),
            'type' => SchoolEventType::Aviso->value,
            'starts_on' => now()->addDays(7)->toDateString(),
        ];
    }
}
