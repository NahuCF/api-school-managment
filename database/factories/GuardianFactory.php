<?php

namespace Database\Factories;

use App\Models\Tenant;
use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Factories\Factory;

class GuardianFactory extends Factory
{
    public function definition(): array
    {
        return [
            'tenant_id' => fn () => app(TenantContext::class)->id() ?? Tenant::factory(),
            'family_id' => FamilyFactory::new(),
            'name' => fake()->name(),
            'phone' => fake()->numerify('52##########'),
            'email' => fake()->safeEmail(),
            'is_primary' => true,
        ];
    }
}
