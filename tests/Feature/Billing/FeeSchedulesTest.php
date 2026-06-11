<?php

use App\Enums\StudentLevel;
use App\Models\ChargeConcept;
use App\Models\FeeSchedule;

it('lists only the current tenant fee schedules', function () {
    actingAsTenantUser();
    $other = otherTenantUser();

    FeeSchedule::factory()->create();
    $otherConcept = ChargeConcept::factory()->create(['tenant_id' => $other->tenant_id]);
    FeeSchedule::factory()->create(['tenant_id' => $other->tenant_id, 'charge_concept_id' => $otherConcept->id]);

    $response = $this->getJson('/api/billing/fee-schedules')->assertOk();

    expect($response->json('data'))->toHaveCount(1);
    expect($response->json('data.0.concept.id'))->not->toBe($otherConcept->id);
});

it('creates a fee schedule', function () {
    actingAsTenantUser();
    $concept = ChargeConcept::factory()->create();

    $this->postJson('/api/billing/fee-schedules', [
        'charge_concept_id' => $concept->id,
        'cycle' => '2026-2027',
        'level' => StudentLevel::Secundaria->value,
        'amount_cents' => 650000,
        'due_day' => 5,
    ])->assertCreated()
        ->assertJsonPath('data.level', StudentLevel::Secundaria->value)
        ->assertJsonPath('data.amount_cents', 650000)
        ->assertJsonPath('data.due_day', 5)
        ->assertJsonPath('data.concept.id', $concept->id);
});

it('rejects an invalid level', function () {
    actingAsTenantUser();
    $concept = ChargeConcept::factory()->create();

    $this->postJson('/api/billing/fee-schedules', [
        'charge_concept_id' => $concept->id,
        'cycle' => '2026-2027',
        'level' => 'universidad',
        'amount_cents' => 650000,
    ])->assertJsonValidationErrors(['level']);
});

it('rejects a non-positive amount', function () {
    actingAsTenantUser();
    $concept = ChargeConcept::factory()->create();

    $this->postJson('/api/billing/fee-schedules', [
        'charge_concept_id' => $concept->id,
        'cycle' => '2026-2027',
        'level' => StudentLevel::Primaria->value,
        'amount_cents' => 0,
    ])->assertJsonValidationErrors(['amount_cents']);
});

it('rejects a concept belonging to another tenant', function () {
    actingAsTenantUser();
    $other = otherTenantUser();
    $otherConcept = ChargeConcept::factory()->create(['tenant_id' => $other->tenant_id]);

    $this->postJson('/api/billing/fee-schedules', [
        'charge_concept_id' => $otherConcept->id,
        'cycle' => '2026-2027',
        'level' => StudentLevel::Primaria->value,
        'amount_cents' => 650000,
    ])->assertNotFound()
        ->assertJsonPath('message_code', 'charge_concept_not_found');
});

it('updates a fee schedule', function () {
    actingAsTenantUser();
    $fee = FeeSchedule::factory()->create(['amount_cents' => 500000]);

    $this->putJson("/api/billing/fee-schedules/{$fee->id}", ['amount_cents' => 550000, 'grade' => '3'])
        ->assertOk()
        ->assertJsonPath('data.amount_cents', 550000)
        ->assertJsonPath('data.grade', '3');
});

it('cannot update another tenant fee schedule', function () {
    actingAsTenantUser();
    $other = otherTenantUser();
    $otherConcept = ChargeConcept::factory()->create(['tenant_id' => $other->tenant_id]);
    $fee = FeeSchedule::factory()->create(['tenant_id' => $other->tenant_id, 'charge_concept_id' => $otherConcept->id]);

    $this->putJson("/api/billing/fee-schedules/{$fee->id}", ['amount_cents' => 1])->assertNotFound();
});

it('deletes a fee schedule', function () {
    actingAsTenantUser();
    $fee = FeeSchedule::factory()->create();

    $this->deleteJson("/api/billing/fee-schedules/{$fee->id}")->assertNoContent();

    $this->assertDatabaseMissing('fee_schedules', ['id' => $fee->id]);
});

it('cannot delete another tenant fee schedule', function () {
    actingAsTenantUser();
    $other = otherTenantUser();
    $otherConcept = ChargeConcept::factory()->create(['tenant_id' => $other->tenant_id]);
    $fee = FeeSchedule::factory()->create(['tenant_id' => $other->tenant_id, 'charge_concept_id' => $otherConcept->id]);

    $this->deleteJson("/api/billing/fee-schedules/{$fee->id}")->assertNotFound();

    $this->assertDatabaseHas('fee_schedules', ['id' => $fee->id]);
});
