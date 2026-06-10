<?php

namespace Database\Factories;

use App\Enums\CampaignStatus;
use App\Models\Tenant;
use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Factories\Factory;

class EnrollmentCampaignFactory extends Factory
{
    public function definition(): array
    {
        return [
            'tenant_id' => fn () => app(TenantContext::class)->id() ?? Tenant::factory(),
            'name' => 'Reinscripciones 2027-2028',
            'cycle' => '2027-2028',
            'fee_cents' => 800000,
            'deadline' => now()->addMonths(2)->toDateString(),
            'contract_text' => 'Contrato de prestacion de servicios educativos...',
            'required_documents' => ['CURP', 'Comprobante de domicilio'],
            'status' => CampaignStatus::Active->value,
        ];
    }
}
