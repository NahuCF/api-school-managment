<?php

namespace Database\Factories;

use App\Enums\InterviewStatus;
use App\Models\Tenant;
use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Factories\Factory;

class InterviewFactory extends Factory
{
    public function definition(): array
    {
        return [
            'tenant_id' => fn () => app(TenantContext::class)->id() ?? Tenant::factory(),
            'lead_id' => LeadFactory::new(),
            'scheduled_at' => now()->addDays(3),
            'status' => InterviewStatus::Scheduled->value,
        ];
    }
}
