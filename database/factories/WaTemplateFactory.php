<?php

namespace Database\Factories;

use App\Models\Tenant;
use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Factories\Factory;

class WaTemplateFactory extends Factory
{
    public function definition(): array
    {
        return [
            'tenant_id' => fn () => app(TenantContext::class)->id() ?? Tenant::factory(),
            'key' => 'overdue_reminder',
            'name' => 'Recordatorio de adeudo',
            'body' => 'Hola {{nombre}}, le recordamos su adeudo de {{monto}} con vencimiento {{vencimiento}}.',
            'language' => 'es',
            'status' => 'active',
        ];
    }
}
