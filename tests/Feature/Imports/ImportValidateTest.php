<?php

use App\Enums\ImportStatus;
use App\Enums\ImportType;
use App\Models\Import;
use App\Models\Student;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
});

/**
 * jsonb does not preserve key order, so compare error entries field by field.
 */
function expectImportRowError(Import $import, int $row, string $field, string $code): void
{
    $found = collect($import->errors)->contains(
        fn ($error) => data_get($error, 'row') === $row
            && data_get($error, 'field') === $field
            && data_get($error, 'code') === $code,
    );

    expect($found)->toBeTrue("Missing import error {row: {$row}, field: {$field}, code: {$code}}");
}

function createStudentsImport(string $csv, array $mapping = []): Import
{
    $response = test()->postJson('/api/imports', [
        'type' => ImportType::Students->value,
        'file' => UploadedFile::fake()->createWithContent('alumnos.csv', $csv),
    ])->assertCreated();

    $import = Import::query()->findOrFail($response->json('data.id'));

    $mapping = $mapping ?: [
        'family_name' => 'Familia',
        'student_first_name' => 'Nombre',
        'student_last_name' => 'Apellidos',
        'curp' => 'CURP',
        'level' => 'Nivel',
        'grade' => 'Grado',
        'group' => 'Grupo',
        'guardian_name' => 'Tutor',
        'guardian_phone' => 'Telefono',
        'guardian_email' => 'Email',
    ];

    test()->putJson("/api/imports/{$import->id}/mapping", ['mapping' => $mapping])->assertOk();

    return $import->refresh();
}

it('requires a mapping before validating', function () {
    actingAsTenantUser();
    $import = Import::factory()->create();

    $this->postJson("/api/imports/{$import->id}/validate")
        ->assertUnprocessable()
        ->assertJsonPath('message_code', 'mapping_required');
});

it('flags bad curp, bad level and duplicate curp rows with row numbers', function () {
    actingAsTenantUser();

    $csv = implode("\n", [
        'Familia,Nombre,Apellidos,CURP,Nivel,Grado,Grupo,Tutor,Telefono,Email',
        'Familia Perez,Juan,Perez Lopez,PELJ100515HDFRPN09,Primaria,3,A,Maria Lopez,555,m@x.com', // row 2 ok
        'Familia Gomez,Ana,Gomez Ruiz,NOT-A-CURP,Primaria,1,A,Luis Gomez,555,l@x.com',           // row 3 bad curp
        'Familia Diaz,Leo,Diaz Soto,DISL120101HDFZTA01,Universidad,1,A,Eva Soto,555,e@x.com',     // row 4 bad level
        'Familia Ruiz,Mia,Ruiz Vega,PELJ100515HDFRPN09,Secundaria,2,B,Rey Vega,555,r@x.com',      // row 5 duplicate curp (row 2)
    ]);

    $import = createStudentsImport($csv);

    $this->postJson("/api/imports/{$import->id}/validate")->assertOk();

    $import->refresh();
    expect($import->status)->toBe(ImportStatus::Ready->value)
        ->and($import->total_rows)->toBe(4)
        ->and($import->error_rows)->toBe(3);

    expectImportRowError($import, 3, 'curp', 'invalid_curp');
    expectImportRowError($import, 4, 'level', 'invalid_level');
    expectImportRowError($import, 5, 'curp', 'duplicate_curp');
});

it('flags a curp that already exists in the tenant', function () {
    actingAsTenantUser();
    Student::factory()->create(['curp' => 'PELJ100515HDFRPN09']);

    $csv = implode("\n", [
        'Familia,Nombre,Apellidos,CURP,Nivel,Grado,Grupo,Tutor,Telefono,Email',
        'Familia Perez,Juan,Perez Lopez,pelj100515hdfrpn09,Primaria,3,A,Maria Lopez,555,m@x.com',
        'Familia Gomez,Ana,Gomez Ruiz,GORA110620MDFMZN08,Primaria,1,A,Luis Gomez,555,l@x.com',
    ]);

    $import = createStudentsImport($csv);

    $this->postJson("/api/imports/{$import->id}/validate")->assertOk();

    $import->refresh();
    expect($import->status)->toBe(ImportStatus::Ready->value);
    expectImportRowError($import, 2, 'curp', 'duplicate_curp');
});

it('does not flag a curp existing only in another tenant', function () {
    $other = otherTenantUser();
    Student::factory()->create(['tenant_id' => $other->tenant_id, 'curp' => 'PELJ100515HDFRPN09']);

    actingAsTenantUser();

    $csv = implode("\n", [
        'Familia,Nombre,Apellidos,CURP,Nivel,Grado,Grupo,Tutor,Telefono,Email',
        'Familia Perez,Juan,Perez Lopez,PELJ100515HDFRPN09,Primaria,3,A,Maria Lopez,555,m@x.com',
    ]);

    $import = createStudentsImport($csv);

    $this->postJson("/api/imports/{$import->id}/validate")->assertOk();

    $import->refresh();
    expect($import->status)->toBe(ImportStatus::Ready->value)
        ->and($import->error_rows)->toBe(0);
});

it('marks the import failed when every row has errors', function () {
    actingAsTenantUser();

    $csv = implode("\n", [
        'Familia,Nombre,Apellidos,CURP,Nivel,Grado,Grupo,Tutor,Telefono,Email',
        ',Juan,Perez Lopez,,Primaria,3,A,Maria Lopez,555,m@x.com',
        'Familia Gomez,Ana,Gomez Ruiz,,Doctorado,1,A,Luis Gomez,555,l@x.com',
    ]);

    $import = createStudentsImport($csv);

    $this->postJson("/api/imports/{$import->id}/validate")->assertOk();

    $import->refresh();
    expect($import->status)->toBe(ImportStatus::Failed->value)
        ->and($import->error_rows)->toBe(2);

    expectImportRowError($import, 2, 'family_name', 'required');
});

it('validates balances rows: missing identity, bad amount and bad date', function () {
    actingAsTenantUser();

    $csv = implode("\n", [
        'CURP,Nombre,Apellidos,Concepto,Monto,Vence',
        'PELJ100515HDFRPN09,,,Colegiatura Enero,1500.00,2026-01-10',
        ',,,Colegiatura Enero,1500.00,2026-01-10',
        'GORA110620MDFMZN08,,,Colegiatura Enero,abc,2026-01-10',
        'DISL120101HDFZTA01,,,Colegiatura Enero,1500.00,32/13/2026',
        ',Ana,Gomez Ruiz,Inscripcion,950.50,15/01/2026',
    ]);

    $response = test()->postJson('/api/imports', [
        'type' => ImportType::Balances->value,
        'file' => UploadedFile::fake()->createWithContent('saldos.csv', $csv),
    ])->assertCreated();

    $import = Import::query()->findOrFail($response->json('data.id'));

    $this->putJson("/api/imports/{$import->id}/mapping", ['mapping' => [
        'curp' => 'CURP',
        'student_first_name' => 'Nombre',
        'student_last_name' => 'Apellidos',
        'concept_name' => 'Concepto',
        'amount' => 'Monto',
        'due_date' => 'Vence',
    ]])->assertOk();

    $this->postJson("/api/imports/{$import->id}/validate")->assertOk();

    $import->refresh();
    expect($import->status)->toBe(ImportStatus::Ready->value)
        ->and($import->error_rows)->toBe(3);

    expectImportRowError($import, 3, 'curp', 'required');
    expectImportRowError($import, 4, 'amount', 'invalid_amount');
    expectImportRowError($import, 5, 'due_date', 'invalid_date');
});
