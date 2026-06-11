<?php

use App\Enums\ChargeStatus;
use App\Enums\ConceptKind;
use App\Enums\ImportStatus;
use App\Enums\ImportType;
use App\Models\Charge;
use App\Models\ChargeConcept;
use App\Models\Family;
use App\Models\Guardian;
use App\Models\Import;
use App\Models\Student;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
});

function readyImport(ImportType $type, string $filename, string $csv, array $mapping): Import
{
    $response = test()->postJson('/api/imports', [
        'type' => $type->value,
        'file' => UploadedFile::fake()->createWithContent($filename, $csv),
    ])->assertCreated();

    $import = Import::query()->findOrFail($response->json('data.id'));

    test()->putJson("/api/imports/{$import->id}/mapping", ['mapping' => $mapping])->assertOk();
    test()->postJson("/api/imports/{$import->id}/validate")->assertOk();

    return $import->refresh();
}

function studentsMapping(): array
{
    return [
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
}

function balancesMapping(): array
{
    return [
        'curp' => 'CURP',
        'student_first_name' => 'Nombre',
        'student_last_name' => 'Apellidos',
        'concept_name' => 'Concepto',
        'description' => 'Descripcion',
        'amount' => 'Monto',
        'due_date' => 'Vence',
    ];
}

it('commits a students import creating families, guardians and students, grouping same family name', function () {
    actingAsTenantUser();

    $csv = implode("\n", [
        'Familia,Nombre,Apellidos,CURP,Nivel,Grado,Grupo,Tutor,Telefono,Email',
        'Familia Perez,Juan,Perez Lopez,PELJ100515HDFRPN09,primaria,3,A,Maria Lopez,5215511111111,maria@x.com',
        'Familia Perez,Sofia,Perez Lopez,PELS120303MDFRPF04,Preescolar,2,B,Maria Lopez,5215511111111,maria@x.com',
        'Familia Gomez,Ana,Gomez Ruiz,GORA110620MDFMZN08,Secundaria,1,A,Luis Gomez,5215522222222,luis@x.com',
    ]);

    $import = readyImport(ImportType::Students, 'alumnos.csv', $csv, studentsMapping());
    expect($import->status)->toBe(ImportStatus::Ready->value);

    $this->postJson("/api/imports/{$import->id}/commit")->assertOk();

    $import->refresh();
    expect($import->status)->toBe(ImportStatus::Done->value)
        ->and($import->processed_rows)->toBe(3)
        ->and($import->error_rows)->toBe(0);

    // Two students with the same family name share one family; one guardian per family.
    expect(Family::query()->count())->toBe(2)
        ->and(Student::query()->count())->toBe(3)
        ->and(Guardian::query()->count())->toBe(2);

    $perez = Family::query()->where('name', 'Familia Perez')->firstOrFail();
    expect($perez->students()->count())->toBe(2)
        ->and($perez->guardians()->count())->toBe(1);

    $guardian = $perez->guardians()->first();
    expect($guardian->name)->toBe('Maria Lopez')
        ->and($guardian->is_primary)->toBeTrue()
        ->and($guardian->phone)->toBe('5215511111111');

    $juan = Student::query()->where('curp', 'PELJ100515HDFRPN09')->firstOrFail();
    expect($juan->level)->toBe('primaria')
        ->and($juan->grade)->toBe('3')
        ->and($juan->group)->toBe('A')
        ->and($juan->status)->toBe('active')
        ->and($juan->family_id)->toBe($perez->id)
        ->and($juan->guardians()->count())->toBe(1);
});

it('skips error rows on commit when skip_errors is true', function () {
    actingAsTenantUser();

    $csv = implode("\n", [
        'Familia,Nombre,Apellidos,CURP,Nivel,Grado,Grupo,Tutor,Telefono,Email',
        'Familia Perez,Juan,Perez Lopez,PELJ100515HDFRPN09,Primaria,3,A,Maria Lopez,555,m@x.com',
        'Familia Gomez,Ana,Gomez Ruiz,BAD,Primaria,1,A,Luis Gomez,555,l@x.com',
    ]);

    $import = readyImport(ImportType::Students, 'alumnos.csv', $csv, studentsMapping());

    $this->postJson("/api/imports/{$import->id}/commit", ['skip_errors' => true])->assertOk();

    $import->refresh();
    expect($import->status)->toBe(ImportStatus::Done->value)
        ->and(Student::query()->count())->toBe(1)
        ->and($import->error_rows)->toBe(1);
});

it('commits a balances import matching by curp and by name, converting pesos to cents', function () {
    actingAsTenantUser();

    $family = Family::factory()->create();
    $byCurp = Student::factory()->create(['family_id' => $family->id, 'curp' => 'PELJ100515HDFRPN09']);
    $byName = Student::factory()->create([
        'family_id' => $family->id, 'curp' => null,
        'first_name' => 'Ana', 'last_name' => 'Gomez Ruiz',
    ]);

    $csv = implode("\n", [
        'CURP,Nombre,Apellidos,Concepto,Descripcion,Monto,Vence',
        'pelj100515hdfrpn09,,,Colegiatura Enero,Cole enero,"1,234.50",2026-01-10',
        ',Ana,Gomez Ruiz,Inscripcion 2026,,950,15/01/2026',
        'GORA110620MDFMZN08,,,Material Escolar,,500.00,2026-02-01',
    ]);

    $import = readyImport(ImportType::Balances, 'saldos.csv', $csv, balancesMapping());
    expect($import->status)->toBe(ImportStatus::Ready->value)->and($import->error_rows)->toBe(0);

    $this->postJson("/api/imports/{$import->id}/commit")->assertOk();

    $import->refresh();
    expect($import->status)->toBe(ImportStatus::Done->value)
        ->and($import->error_rows)->toBe(1)
        ->and(Charge::query()->count())->toBe(2);

    expectImportRowError($import, 4, 'curp', 'student_not_found');

    $cole = Charge::query()->where('student_id', $byCurp->id)->firstOrFail();
    expect($cole->amount_cents)->toBe(123450)
        ->and($cole->description)->toBe('Cole enero')
        ->and($cole->status)->toBe(ChargeStatus::Pending->value)
        ->and($cole->due_date->toDateString())->toBe('2026-01-10')
        ->and($cole->concept->name)->toBe('Colegiatura Enero')
        ->and($cole->concept->kind)->toBe(ConceptKind::Colegiatura->value);

    $insc = Charge::query()->where('student_id', $byName->id)->firstOrFail();
    expect($insc->amount_cents)->toBe(95000)
        ->and($insc->description)->toBe('Inscripcion 2026')
        ->and($insc->due_date->toDateString())->toBe('2026-01-15')
        ->and($insc->concept->kind)->toBe(ConceptKind::Inscripcion->value);
});

it('reuses an existing charge concept and classifies unknown concepts as extra', function () {
    actingAsTenantUser();

    $student = Student::factory()->create(['curp' => 'PELJ100515HDFRPN09']);
    $existing = ChargeConcept::factory()->create(['name' => 'Material Escolar', 'kind' => ConceptKind::Extra->value]);

    $csv = implode("\n", [
        'CURP,Concepto,Monto,Vence',
        'PELJ100515HDFRPN09,Material Escolar,100.00,2026-02-01',
    ]);

    $import = readyImport(ImportType::Balances, 'saldos.csv', $csv, [
        'curp' => 'CURP', 'concept_name' => 'Concepto', 'amount' => 'Monto', 'due_date' => 'Vence',
    ]);

    $this->postJson("/api/imports/{$import->id}/commit")->assertOk();

    expect(ChargeConcept::query()->where('name', 'Material Escolar')->count())->toBe(1)
        ->and(Charge::query()->where('student_id', $student->id)->firstOrFail()->charge_concept_id)->toBe($existing->id);
});

it('refuses to commit an import that is not ready and refuses a double commit', function () {
    actingAsTenantUser();

    $pending = Import::factory()->create();
    $this->postJson("/api/imports/{$pending->id}/commit")
        ->assertUnprocessable()
        ->assertJsonPath('message_code', 'import_not_ready');

    $csv = implode("\n", [
        'Familia,Nombre,Apellidos,CURP,Nivel,Grado,Grupo,Tutor,Telefono,Email',
        'Familia Perez,Juan,Perez Lopez,PELJ100515HDFRPN09,Primaria,3,A,Maria Lopez,555,m@x.com',
    ]);

    $import = readyImport(ImportType::Students, 'alumnos.csv', $csv, studentsMapping());

    $this->postJson("/api/imports/{$import->id}/commit")->assertOk();
    expect($import->refresh()->status)->toBe(ImportStatus::Done->value);

    $this->postJson("/api/imports/{$import->id}/commit")
        ->assertUnprocessable()
        ->assertJsonPath('message_code', 'import_not_ready');

    expect(Student::query()->count())->toBe(1);
});
