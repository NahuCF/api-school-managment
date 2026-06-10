<?php

namespace Database\Factories;

use App\Enums\CfdiStatus;
use App\Enums\CfdiType;
use App\Models\Tenant;
use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Factories\Factory;

class CfdiDocumentFactory extends Factory
{
    public function definition(): array
    {
        return [
            'tenant_id' => fn () => app(TenantContext::class)->id() ?? Tenant::factory(),
            'type' => CfdiType::Ingreso->value,
            'status' => CfdiStatus::Draft->value,
            'receptor_rfc' => 'XAXX010101000',
            'receptor_name' => fake()->name(),
            'total_cents' => 500000,
        ];
    }
}
