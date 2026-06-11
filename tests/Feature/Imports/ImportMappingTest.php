<?php

use App\Enums\ImportStatus;
use App\Enums\ImportType;
use App\Models\Import;

it('stores a valid students mapping and stays pending', function () {
    actingAsTenantUser();
    $import = Import::factory()->create();

    $mapping = [
        'family_name' => 'Familia',
        'student_first_name' => 'Nombre',
        'student_last_name' => 'Apellidos',
        'curp' => 'CURP',
        'level' => 'Nivel',
        'guardian_name' => 'Tutor',
    ];

    $this->putJson("/api/imports/{$import->id}/mapping", ['mapping' => $mapping])
        ->assertOk()
        ->assertJsonPath('data.status', ImportStatus::Pending->value)
        ->assertJsonPath('data.mapping.family_name', 'Familia');

    // jsonb does not preserve key order.
    expect($import->refresh()->mapping)->toEqualCanonicalizing($mapping);
});

it('rejects a students mapping missing required targets', function () {
    actingAsTenantUser();
    $import = Import::factory()->create();

    $this->putJson("/api/imports/{$import->id}/mapping", [
        'mapping' => ['family_name' => 'Familia', 'level' => 'Nivel'],
    ])->assertUnprocessable()->assertJsonPath('message_code', 'missing_required_mapping');

    expect($import->refresh()->mapping)->toBeNull();
});

it('accepts a balances mapping identified by curp only', function () {
    actingAsTenantUser();
    $import = Import::factory()->create(['type' => ImportType::Balances->value]);

    $this->putJson("/api/imports/{$import->id}/mapping", [
        'mapping' => ['curp' => 'CURP', 'concept_name' => 'Concepto', 'amount' => 'Monto', 'due_date' => 'Vence'],
    ])->assertOk();
});

it('accepts a balances mapping identified by first and last name', function () {
    actingAsTenantUser();
    $import = Import::factory()->create(['type' => ImportType::Balances->value]);

    $this->putJson("/api/imports/{$import->id}/mapping", [
        'mapping' => [
            'student_first_name' => 'Nombre',
            'student_last_name' => 'Apellidos',
            'concept_name' => 'Concepto',
            'amount' => 'Monto',
            'due_date' => 'Vence',
        ],
    ])->assertOk();
});

it('rejects a balances mapping without curp and without a full name pair', function () {
    actingAsTenantUser();
    $import = Import::factory()->create(['type' => ImportType::Balances->value]);

    $this->putJson("/api/imports/{$import->id}/mapping", [
        'mapping' => [
            'student_first_name' => 'Nombre',
            'concept_name' => 'Concepto',
            'amount' => 'Monto',
            'due_date' => 'Vence',
        ],
    ])->assertUnprocessable()->assertJsonPath('message_code', 'missing_required_mapping');
});

it('refuses to change the mapping of a processed import', function () {
    actingAsTenantUser();
    $import = Import::factory()->create(['status' => ImportStatus::Done->value]);

    $this->putJson("/api/imports/{$import->id}/mapping", [
        'mapping' => [
            'family_name' => 'Familia',
            'student_first_name' => 'Nombre',
            'student_last_name' => 'Apellidos',
            'level' => 'Nivel',
            'guardian_name' => 'Tutor',
        ],
    ])->assertUnprocessable()->assertJsonPath('message_code', 'import_not_editable');
});
