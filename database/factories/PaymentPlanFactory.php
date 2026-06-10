<?php

namespace Database\Factories;

use App\Enums\PaymentPlanStatus;
use App\Models\Tenant;
use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Factories\Factory;

class PaymentPlanFactory extends Factory
{
    public function definition(): array
    {
        return [
            'tenant_id' => fn () => app(TenantContext::class)->id() ?? Tenant::factory(),
            'student_id' => StudentFactory::new(),
            'name' => 'Convenio de pagos',
            'total_cents' => 1000000,
            'status' => PaymentPlanStatus::Active->value,
        ];
    }
}
