<?php

use App\Models\CfdiDocument;
use Illuminate\Support\Facades\Storage;

function cancelableCfdi(): CfdiDocument
{
    $cfdi = CfdiDocument::factory()->create([
        'series' => 'A',
        'folio' => '1',
        'payment_method' => 'PUE',
        'payment_form' => '01',
        'items' => [[
            'charge_id' => null,
            'description' => 'Colegiatura',
            'sat_product_key' => '86121500',
            'amount_cents' => 500000,
            'objeto_imp' => '01',
        ]],
    ]);

    test()->postJson("/api/cfdi/{$cfdi->id}/stamp")->assertOk();

    return $cfdi->refresh();
}

it('cancels a stamped cfdi', function () {
    Storage::fake('local');
    actingAsTenantUser();

    $cfdi = cancelableCfdi();

    $this->postJson("/api/cfdi/{$cfdi->id}/cancel", ['reason' => '01'])
        ->assertOk()
        ->assertJsonPath('data.status', 'cancelled');

    $cfdi->refresh();

    expect($cfdi->cancelled_at)->not->toBeNull();
});

it('cancels with the default reason when none is given', function () {
    Storage::fake('local');
    actingAsTenantUser();

    $cfdi = cancelableCfdi();

    $this->postJson("/api/cfdi/{$cfdi->id}/cancel")
        ->assertOk()
        ->assertJsonPath('data.status', 'cancelled');
});

it('refuses to cancel a draft cfdi', function () {
    Storage::fake('local');
    actingAsTenantUser();

    $cfdi = CfdiDocument::factory()->create();

    $this->postJson("/api/cfdi/{$cfdi->id}/cancel")
        ->assertUnprocessable()
        ->assertJsonPath('message_code', 'cfdi_not_stamped');
});

it('cannot cancel another tenants cfdi', function () {
    Storage::fake('local');
    actingAsTenantUser();

    $cfdi = cancelableCfdi();

    $other = otherTenantUser();
    $this->actingAs($other)->withHeader('X-Tenant', $other->tenant_id);

    $this->postJson("/api/cfdi/{$cfdi->id}/cancel")->assertNotFound();
});
