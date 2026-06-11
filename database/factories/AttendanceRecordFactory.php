<?php

namespace Database\Factories;

use App\Enums\AttendanceStatus;
use App\Models\Tenant;
use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Factories\Factory;

class AttendanceRecordFactory extends Factory
{
    public function definition(): array
    {
        return [
            'tenant_id' => fn () => app(TenantContext::class)->id() ?? Tenant::factory(),
            'student_id' => StudentFactory::new(),
            'date' => now()->toDateString(),
            'status' => AttendanceStatus::Presente->value,
        ];
    }
}
