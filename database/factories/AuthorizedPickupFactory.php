<?php

namespace Database\Factories;

use App\Models\Tenant;
use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Factories\Factory;

class AuthorizedPickupFactory extends Factory
{
    public function definition(): array
    {
        return [
            'tenant_id' => fn () => app(TenantContext::class)->id() ?? Tenant::factory(),
            'student_id' => StudentFactory::new(),
            'name' => fake()->name(),
            'relationship' => 'abuelo',
            'phone' => fake()->numerify('52##########'),
            'active' => true,
        ];
    }
}
