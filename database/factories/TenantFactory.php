<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

class TenantFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => 'Colegio '.fake()->lastName(),
            'legal_name' => fake()->company().' SC',
            'rfc' => strtoupper(fake()->bothify('???######???')),
            'tax_regime' => '601',
            'tax_zip_code' => fake()->numerify('#####'),
            'rvoe_by_level' => ['primaria' => fake()->numerify('RVOE-####')],
            'school_cycle' => '2026-2027',
            'pac_driver' => 'fake',
            'payment_processor' => 'fake',
            'whatsapp_driver' => 'fake',
        ];
    }
}
