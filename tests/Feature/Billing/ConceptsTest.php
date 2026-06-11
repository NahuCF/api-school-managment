<?php

use App\Enums\ConceptKind;
use App\Models\Charge;
use App\Models\ChargeConcept;

it('lists only the current tenant concepts', function () {
    actingAsTenantUser();
    $other = otherTenantUser();

    ChargeConcept::factory()->create(['name' => 'Colegiatura']);
    ChargeConcept::factory()->create(['name' => 'Inscripción', 'kind' => ConceptKind::Inscripcion->value]);
    ChargeConcept::factory()->create(['tenant_id' => $other->tenant_id, 'name' => 'Ajeno']);

    $response = $this->getJson('/api/billing/concepts')->assertOk();

    expect($response->json('data'))->toHaveCount(2);
    expect(collect($response->json('data'))->pluck('name'))->not->toContain('Ajeno');
});

it('creates a concept', function () {
    actingAsTenantUser();

    $this->postJson('/api/billing/concepts', [
        'name' => 'Uniforme',
        'code' => 'UNI',
        'kind' => ConceptKind::Extra->value,
        'taxable' => true,
    ])->assertCreated()
        ->assertJsonPath('data.name', 'Uniforme')
        ->assertJsonPath('data.kind', ConceptKind::Extra->value)
        ->assertJsonPath('data.taxable', true)
        ->assertJsonPath('data.active', true);

    $this->assertDatabaseHas('charge_concepts', ['name' => 'Uniforme', 'code' => 'UNI']);
});

it('rejects an invalid concept kind', function () {
    actingAsTenantUser();

    $this->postJson('/api/billing/concepts', [
        'name' => 'Uniforme',
        'kind' => 'mensualidad',
    ])->assertJsonValidationErrors(['kind']);
});

it('updates a concept', function () {
    actingAsTenantUser();
    $concept = ChargeConcept::factory()->create(['name' => 'Colegiatura']);

    $this->putJson("/api/billing/concepts/{$concept->id}", ['name' => 'Colegiatura 2026', 'active' => false])
        ->assertOk()
        ->assertJsonPath('data.name', 'Colegiatura 2026')
        ->assertJsonPath('data.active', false);
});

it('cannot update another tenant concept', function () {
    actingAsTenantUser();
    $other = otherTenantUser();
    $concept = ChargeConcept::factory()->create(['tenant_id' => $other->tenant_id]);

    $this->putJson("/api/billing/concepts/{$concept->id}", ['name' => 'Hacked'])->assertNotFound();
});

it('deletes a concept without charges', function () {
    actingAsTenantUser();
    $concept = ChargeConcept::factory()->create();

    $this->deleteJson("/api/billing/concepts/{$concept->id}")->assertNoContent();

    $this->assertDatabaseMissing('charge_concepts', ['id' => $concept->id]);
});

it('deactivates instead of deleting a concept that has charges', function () {
    actingAsTenantUser();
    $concept = ChargeConcept::factory()->create();
    Charge::factory()->create(['charge_concept_id' => $concept->id]);

    $this->deleteJson("/api/billing/concepts/{$concept->id}")->assertNoContent();

    $this->assertDatabaseHas('charge_concepts', ['id' => $concept->id, 'active' => false]);
});

it('cannot delete another tenant concept', function () {
    actingAsTenantUser();
    $other = otherTenantUser();
    $concept = ChargeConcept::factory()->create(['tenant_id' => $other->tenant_id]);

    $this->deleteJson("/api/billing/concepts/{$concept->id}")->assertNotFound();

    $this->assertDatabaseHas('charge_concepts', ['id' => $concept->id]);
});
