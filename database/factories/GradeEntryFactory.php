<?php

namespace Database\Factories;

use App\Enums\Term;
use App\Models\Tenant;
use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Factories\Factory;

class GradeEntryFactory extends Factory
{
    public function definition(): array
    {
        return [
            'tenant_id' => fn () => app(TenantContext::class)->id() ?? Tenant::factory(),
            'student_id' => StudentFactory::new(),
            'subject_id' => SubjectFactory::new(),
            'term' => Term::T1->value,
            'score' => fake()->randomFloat(2, 60, 100),
        ];
    }
}
