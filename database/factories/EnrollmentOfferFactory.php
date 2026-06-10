<?php

namespace Database\Factories;

use App\Enums\OfferStatus;
use App\Models\Tenant;
use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class EnrollmentOfferFactory extends Factory
{
    public function definition(): array
    {
        return [
            'tenant_id' => fn () => app(TenantContext::class)->id() ?? Tenant::factory(),
            'enrollment_campaign_id' => EnrollmentCampaignFactory::new(),
            'student_id' => StudentFactory::new(),
            'token' => Str::random(40),
            'status' => OfferStatus::Invited->value,
        ];
    }
}
