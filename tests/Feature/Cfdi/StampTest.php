<?php

use App\Models\CfdiDocument;
use Illuminate\Support\Facades\Storage;

function cfdiDraft(array $attrs = []): CfdiDocument
{
    return CfdiDocument::factory()->create(array_merge([
        'series' => 'A',
        'folio' => '1',
        'cfdi_use' => 'D10',
        'payment_method' => 'PUE',
        'payment_form' => '01',
        'total_cents' => 460000,
        'items' => [[
            'charge_id' => null,
            'description' => 'Colegiatura Septiembre 2026',
            'sat_product_key' => '86121500',
            'amount_cents' => 460000,
            'objeto_imp' => '01',
        ]],
        'iedu' => [[
            'charge_id' => null,
            'student_name' => 'Ana Gomez Lopez',
            'curp' => 'GOAM840101HDFLRN09',
            'level' => 'primaria',
            'rvoe' => 'RVOE-PRIM-001',
            'amount_cents' => 460000,
        ]],
    ], $attrs));
}

it('stamps a draft cfdi with the fake pac and stores the xml', function () {
    Storage::fake('local');
    $user = actingAsTenantUser();

    $cfdi = cfdiDraft();

    $response = $this->postJson("/api/cfdi/{$cfdi->id}/stamp")->assertOk();

    $response
        ->assertJsonPath('data.status', 'stamped')
        ->assertJsonPath('data.id', $cfdi->id);

    $cfdi->refresh();

    expect($cfdi->uuid)->not->toBeNull()
        ->and($cfdi->stamped_at)->not->toBeNull()
        ->and($cfdi->xml_path)->toBe("cfdi/{$user->tenant_id}/{$cfdi->id}.xml");

    Storage::disk('local')->assertExists($cfdi->xml_path);

    $xml = Storage::disk('local')->get($cfdi->xml_path);

    expect($xml)->toContain('<cfdi:Comprobante')
        ->toContain('Version="4.0"')
        ->toContain('Rfc="XAXX010101000"')
        ->toContain('ClaveProdServ="86121500"')
        ->toContain('ObjetoImp="01"')
        ->toContain('CURP="GOAM840101HDFLRN09"')
        ->toContain('autRVOE="RVOE-PRIM-001"')
        ->toContain('MetodoPago="PUE"');
});

it('downloads the stamped xml', function () {
    Storage::fake('local');
    actingAsTenantUser();

    $cfdi = cfdiDraft();
    $this->postJson("/api/cfdi/{$cfdi->id}/stamp")->assertOk();

    $cfdi->refresh();

    $this->get("/api/cfdi/{$cfdi->id}/xml")
        ->assertOk()
        ->assertDownload("{$cfdi->uuid}.xml");
});

it('returns 404 for the xml of an unstamped cfdi', function () {
    Storage::fake('local');
    actingAsTenantUser();

    $cfdi = cfdiDraft();

    $this->getJson("/api/cfdi/{$cfdi->id}/xml")
        ->assertNotFound()
        ->assertJsonPath('message_code', 'cfdi_xml_not_found');
});

it('refuses to stamp a non-draft cfdi', function () {
    Storage::fake('local');
    actingAsTenantUser();

    $cfdi = cfdiDraft();
    $this->postJson("/api/cfdi/{$cfdi->id}/stamp")->assertOk();

    $this->postJson("/api/cfdi/{$cfdi->id}/stamp")
        ->assertUnprocessable()
        ->assertJsonPath('message_code', 'cfdi_not_draft');
});

it('cannot stamp or download another tenants cfdi', function () {
    Storage::fake('local');
    actingAsTenantUser();

    $cfdi = cfdiDraft();
    $this->postJson("/api/cfdi/{$cfdi->id}/stamp")->assertOk();

    $other = otherTenantUser();
    $this->actingAs($other)->withHeader('X-Tenant', $other->tenant_id);

    $this->postJson("/api/cfdi/{$cfdi->id}/stamp")->assertNotFound();
    $this->getJson("/api/cfdi/{$cfdi->id}/xml")->assertNotFound();
});
