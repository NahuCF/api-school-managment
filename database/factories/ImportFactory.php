<?php

namespace Database\Factories;

use App\Enums\ImportStatus;
use App\Enums\ImportType;
use App\Models\Tenant;
use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Factories\Factory;

class ImportFactory extends Factory
{
    public function definition(): array
    {
        return [
            'tenant_id' => fn () => app(TenantContext::class)->id() ?? Tenant::factory(),
            'type' => ImportType::Students->value,
            'original_filename' => 'alumnos.csv',
            'path' => 'imports/alumnos.csv',
            'status' => ImportStatus::Pending->value,
        ];
    }
}
