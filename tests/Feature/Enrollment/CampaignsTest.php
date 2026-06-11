<?php

use App\Enums\CampaignStatus;
use App\Enums\ConceptKind;
use App\Models\ChargeConcept;
use App\Models\EnrollmentCampaign;

it('creates a campaign and auto-creates the inscripcion concept', function () {
    actingAsTenantUser();

    expect(ChargeConcept::query()->where('kind', ConceptKind::Inscripcion->value)->count())->toBe(0);

    $response = $this->postJson('/api/enrollment/campaigns', [
        'name' => 'Reinscripciones 2026-2027',
        'cycle' => '2026-2027',
        'fee_cents' => 950000,
        'deadline' => now()->addMonths(2)->toDateString(),
        'contract_text' => 'Contrato de servicios educativos.',
        'required_documents' => ['CURP', 'Acta de nacimiento'],
    ])->assertCreated()
        ->assertJsonPath('data.name', 'Reinscripciones 2026-2027')
        ->assertJsonPath('data.fee_cents', 950000)
        ->assertJsonPath('data.status', CampaignStatus::Draft->value)
        ->assertJsonPath('data.required_documents', ['CURP', 'Acta de nacimiento'])
        ->assertJsonPath('data.concept.kind', ConceptKind::Inscripcion->value)
        ->assertJsonPath('data.concept.name', 'Inscripción');

    $concept = ChargeConcept::query()->where('kind', ConceptKind::Inscripcion->value)->sole();
    expect($response->json('data.charge_concept_id'))->toBe($concept->id);
});

it('reuses an existing inscripcion concept', function () {
    actingAsTenantUser();
    $existing = ChargeConcept::factory()->create([
        'kind' => ConceptKind::Inscripcion->value,
        'name' => 'Inscripción anual',
        'code' => 'INS',
    ]);

    $this->postJson('/api/enrollment/campaigns', [
        'name' => 'Reinscripciones',
        'cycle' => '2026-2027',
        'fee_cents' => 500000,
    ])->assertCreated()->assertJsonPath('data.charge_concept_id', $existing->id);

    expect(ChargeConcept::query()->where('kind', ConceptKind::Inscripcion->value)->count())->toBe(1);
});

it('updates a campaign', function () {
    actingAsTenantUser();
    $campaign = EnrollmentCampaign::factory()->create();

    $this->putJson("/api/enrollment/campaigns/{$campaign->id}", [
        'fee_cents' => 1200000,
        'contract_text' => 'Contrato actualizado',
    ])->assertOk()
        ->assertJsonPath('data.fee_cents', 1200000)
        ->assertJsonPath('data.contract_text', 'Contrato actualizado');
});

it('activates and closes a campaign', function () {
    actingAsTenantUser();
    $campaign = EnrollmentCampaign::factory()->create(['status' => CampaignStatus::Draft->value]);

    $this->postJson("/api/enrollment/campaigns/{$campaign->id}/activate")
        ->assertOk()
        ->assertJsonPath('data.status', CampaignStatus::Active->value);

    $this->postJson("/api/enrollment/campaigns/{$campaign->id}/close")
        ->assertOk()
        ->assertJsonPath('data.status', CampaignStatus::Closed->value);

    expect($campaign->fresh()->status)->toBe(CampaignStatus::Closed->value);
});

it('lists campaigns excluding other tenants', function () {
    actingAsTenantUser();
    $other = otherTenantUser();

    EnrollmentCampaign::factory()->create();
    EnrollmentCampaign::factory()->create(['tenant_id' => $other->tenant_id]);

    $response = $this->getJson('/api/enrollment/campaigns')->assertOk();
    expect($response->json('data'))->toHaveCount(1);
});

it('returns 404 for cross-tenant campaign operations', function () {
    actingAsTenantUser();
    $other = otherTenantUser();
    $foreign = EnrollmentCampaign::factory()->create(['tenant_id' => $other->tenant_id]);

    $this->putJson("/api/enrollment/campaigns/{$foreign->id}", ['name' => 'X'])->assertNotFound();
    $this->postJson("/api/enrollment/campaigns/{$foreign->id}/activate")->assertNotFound();
    $this->postJson("/api/enrollment/campaigns/{$foreign->id}/close")->assertNotFound();
});
