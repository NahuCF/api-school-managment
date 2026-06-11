<?php

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

it('returns the tenant fiscal settings without the csd passphrase', function () {
    $user = actingAsTenantUser();
    $user->tenant->update([
        'rfc' => 'ESC850101AB1',
        'legal_name' => 'Colegio Prueba SC',
        'csd_passphrase' => encrypt('super-secret'),
    ]);

    $this->getJson('/api/settings/fiscal')
        ->assertOk()
        ->assertJsonPath('data.rfc', 'ESC850101AB1')
        ->assertJsonPath('data.legal_name', 'Colegio Prueba SC')
        ->assertJsonPath('data.pac_driver', 'fake')
        ->assertJsonMissingPath('data.csd_passphrase');
});

it('updates fiscal settings as admin', function () {
    $user = actingAsTenantUser();

    $this->putJson('/api/settings/fiscal', [
        'rfc' => 'NUE990101XY9',
        'legal_name' => 'Nueva Escuela SC',
        'tax_regime' => '601',
        'tax_zip_code' => '44100',
        'rvoe_by_level' => ['primaria' => 'RVOE-111', 'secundaria' => 'RVOE-222'],
        'pac_driver' => 'facturama',
    ])
        ->assertOk()
        ->assertJsonPath('data.rfc', 'NUE990101XY9')
        ->assertJsonPath('data.rvoe_by_level.secundaria', 'RVOE-222')
        ->assertJsonPath('data.pac_driver', 'facturama');

    expect($user->tenant->fresh()->pac_driver)->toBe('facturama');
});

it('rejects an invalid pac driver', function () {
    actingAsTenantUser();

    $this->putJson('/api/settings/fiscal', ['pac_driver' => 'sat-directo'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['pac_driver']);
});

it('forbids non-admins from updating fiscal settings', function () {
    actingAsTenantUser('teacher');

    $this->putJson('/api/settings/fiscal', ['rfc' => 'NUE990101XY9'])->assertForbidden();
    $this->postJson('/api/settings/fiscal/csd')->assertForbidden();
});

it('uploads csd files and stores the passphrase encrypted', function () {
    Storage::fake('local');
    $user = actingAsTenantUser();

    $response = $this->post('/api/settings/fiscal/csd', [
        'certificate' => UploadedFile::fake()->create('certificado.cer', 4),
        'key' => UploadedFile::fake()->create('llave.key', 4),
        'passphrase' => 'csd-passphrase-123',
    ], ['Accept' => 'application/json'])->assertOk();

    $response->assertJsonMissingPath('data.csd_passphrase');
    expect($response->json('data.csd_uploaded_at'))->not->toBeNull();

    $tenant = $user->tenant->fresh();

    expect($tenant->csd_certificate_path)->toBe("csd/{$tenant->id}/csd.cer")
        ->and($tenant->csd_key_path)->toBe("csd/{$tenant->id}/csd.key")
        ->and($tenant->csd_uploaded_at)->not->toBeNull()
        ->and(decrypt($tenant->csd_passphrase))->toBe('csd-passphrase-123');

    Storage::disk('local')->assertExists($tenant->csd_certificate_path);
    Storage::disk('local')->assertExists($tenant->csd_key_path);
});

it('rejects csd files with wrong extensions', function () {
    Storage::fake('local');
    actingAsTenantUser();

    $this->post('/api/settings/fiscal/csd', [
        'certificate' => UploadedFile::fake()->create('certificado.pdf', 4),
        'key' => UploadedFile::fake()->create('llave.txt', 4),
        'passphrase' => 'x',
    ], ['Accept' => 'application/json'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['certificate', 'key']);
});

it('cannot read another tenants fiscal settings', function () {
    $user = actingAsTenantUser();
    $user->tenant->update(['rfc' => 'ESC850101AB1']);

    $other = otherTenantUser();

    // header pointing at the first tenant while authenticated as the other → mismatch
    $this->actingAs($other)
        ->withHeader('X-Tenant', $user->tenant_id)
        ->getJson('/api/settings/fiscal')
        ->assertForbidden();
});
