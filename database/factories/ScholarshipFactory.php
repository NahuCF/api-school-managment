<?php

namespace Database\Factories;

use App\Enums\ScholarshipKind;
use App\Enums\ScholarshipType;
use App\Models\Tenant;
use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Factories\Factory;

class ScholarshipFactory extends Factory
{
    public function definition(): array
    {
        return [
            'tenant_id' => fn () => app(TenantContext::class)->id() ?? Tenant::factory(),
            'student_id' => StudentFactory::new(),
            'kind' => ScholarshipKind::Beca->value,
            'type' => ScholarshipType::Percent->value,
            'value' => 2000,
            'active' => true,
        ];
    }
}
