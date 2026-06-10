<?php

namespace Database\Factories;

use App\Models\Tenant;
use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Factories\Factory;

class ReminderRuleFactory extends Factory
{
    public function definition(): array
    {
        return [
            'tenant_id' => fn () => app(TenantContext::class)->id() ?? Tenant::factory(),
            'name' => 'Recordatorio 3 dias antes',
            'offset_days' => -3,
            'template_key' => 'overdue_reminder',
            'active' => true,
        ];
    }
}
