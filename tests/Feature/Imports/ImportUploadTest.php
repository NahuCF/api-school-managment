<?php

use App\Enums\ImportStatus;
use App\Enums\ImportType;
use App\Models\Import;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    Storage::fake('local');
});

function studentsCsv(string $delimiter = ','): string
{
    $rows = [
        ['Familia', 'Nombre', 'Apellidos', 'CURP', 'Nivel', 'Grado', 'Grupo', 'Tutor', 'Telefono', 'Email'],
        ['Familia Perez', 'Juan', 'Perez Lopez', 'PELJ100515HDFRPN09', 'Primaria', '3', 'A', 'Maria Lopez', '5215511111111', 'maria@example.com'],
        ['Familia Gomez', 'Ana', 'Gomez Ruiz', 'GORA110620MDFMZN08', 'Preescolar', '2', 'B', 'Luis Gomez', '5215522222222', 'luis@example.com'],
    ];

    return implode("\n", array_map(fn ($row) => implode($delimiter, $row), $rows))."\n";
}

function uploadStudentsImport(string $csv): TestResponse
{
    return test()->postJson('/api/imports', [
        'type' => ImportType::Students->value,
        'file' => UploadedFile::fake()->createWithContent('alumnos.csv', $csv),
    ]);
}

it('uploads a comma csv, stores the file and returns headers, preview and target fields', function () {
    $user = actingAsTenantUser();

    $response = uploadStudentsImport(studentsCsv());

    $response->assertCreated()
        ->assertJsonPath('data.type', 'students')
        ->assertJsonPath('data.status', ImportStatus::Pending->value)
        ->assertJsonPath('data.total_rows', 2)
        ->assertJsonPath('data.original_filename', 'alumnos.csv')
        ->assertJsonPath('headers', ['Familia', 'Nombre', 'Apellidos', 'CURP', 'Nivel', 'Grado', 'Grupo', 'Tutor', 'Telefono', 'Email'])
        ->assertJsonPath('preview.0.Nombre', 'Juan')
        ->assertJsonPath('preview.1.CURP', 'GORA110620MDFMZN08');

    expect(collect($response->json('target_fields'))->pluck('field'))->toContain('family_name', 'level', 'guardian_name');

    $import = Import::query()->findOrFail($response->json('data.id'));
    expect($import->path)->toStartWith('imports/'.$user->tenant_id.'/');
    Storage::disk('local')->assertExists($import->path);
});

it('detects semicolon-delimited csv files', function () {
    actingAsTenantUser();

    $response = uploadStudentsImport(studentsCsv(';'));

    $response->assertCreated()
        ->assertJsonPath('data.total_rows', 2)
        ->assertJsonPath('headers.0', 'Familia')
        ->assertJsonPath('preview.0.Apellidos', 'Perez Lopez');
});

it('returns the balances target fields for a balances import', function () {
    actingAsTenantUser();

    $csv = "CURP,Concepto,Monto,Vence\nPELJ100515HDFRPN09,Colegiatura Enero,1500.00,2026-01-10\n";

    $response = test()->postJson('/api/imports', [
        'type' => ImportType::Balances->value,
        'file' => UploadedFile::fake()->createWithContent('saldos.csv', $csv),
    ]);

    $response->assertCreated()->assertJsonPath('data.type', 'balances');

    expect(collect($response->json('target_fields'))->pluck('field'))
        ->toContain('concept_name', 'amount', 'due_date', 'curp');
});

it('rejects an invalid type and a file over 10MB', function () {
    actingAsTenantUser();

    $this->postJson('/api/imports', [
        'type' => 'enrollment',
        'file' => UploadedFile::fake()->createWithContent('a.csv', "a,b\n1,2\n"),
    ])->assertJsonValidationErrors(['type']);

    $this->postJson('/api/imports', [
        'type' => ImportType::Students->value,
        'file' => UploadedFile::fake()->create('big.csv', 10241),
    ])->assertJsonValidationErrors(['file']);
});

it('lists imports paginated and shows a single import', function () {
    actingAsTenantUser();
    Import::factory()->count(3)->create();

    $this->getJson('/api/imports')->assertOk()->assertJsonCount(3, 'data');

    $import = Import::query()->first();
    $this->getJson('/api/imports/'.$import->id)
        ->assertOk()
        ->assertJsonPath('data.id', $import->id)
        ->assertJsonPath('data.status', $import->status);
});

it('returns 404 for another tenant import', function () {
    $other = otherTenantUser();
    $foreign = Import::factory()->create(['tenant_id' => $other->tenant_id]);

    actingAsTenantUser();

    $this->getJson('/api/imports/'.$foreign->id)->assertNotFound();
    $this->putJson('/api/imports/'.$foreign->id.'/mapping', ['mapping' => ['family_name' => 'Familia']])->assertNotFound();
    $this->postJson('/api/imports/'.$foreign->id.'/validate')->assertNotFound();
    $this->postJson('/api/imports/'.$foreign->id.'/commit')->assertNotFound();
});
