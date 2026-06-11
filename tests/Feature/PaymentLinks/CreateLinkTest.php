<?php

use App\Enums\ChargeStatus;
use App\Models\Charge;

it('creates a payment link whose amount is the sum of outstanding balances', function () {
    actingAsTenantUser();

    $chargeA = Charge::factory()->create(['amount_cents' => 500000]);
    $chargeB = Charge::factory()->create([
        'amount_cents' => 300000,
        'paid_cents' => 100000,
        'status' => ChargeStatus::Partial->value,
    ]);

    $response = $this->postJson('/api/payment-links', [
        'family_id' => $chargeA->student->family_id,
        'charge_ids' => [$chargeA->id, $chargeB->id],
    ])->assertCreated();

    expect($response->json('data.amount_cents'))->toBe(700000)
        ->and($response->json('data.status'))->toBe('pending')
        ->and($response->json('data.processor'))->toBe('fake')
        ->and($response->json('data.charge_ids'))->toBe([$chargeA->id, $chargeB->id]);
});

it('returns the fake driver url and external id', function () {
    actingAsTenantUser();

    $charge = Charge::factory()->create();

    $response = $this->postJson('/api/payment-links', [
        'charge_ids' => [$charge->id],
    ])->assertCreated();

    expect($response->json('data.external_id'))->toStartWith('fake_')
        ->and($response->json('data.url'))->toStartWith('https://pay.fake/fake_');
});

it('rejects cancelled charges', function () {
    actingAsTenantUser();

    $charge = Charge::factory()->create(['status' => ChargeStatus::Cancelled->value]);

    $this->postJson('/api/payment-links', ['charge_ids' => [$charge->id]])
        ->assertUnprocessable()
        ->assertJson(['message_code' => 'charge_not_payable']);
});

it('rejects already paid charges', function () {
    actingAsTenantUser();

    $charge = Charge::factory()->create([
        'paid_cents' => 500000,
        'status' => ChargeStatus::Paid->value,
    ]);

    $this->postJson('/api/payment-links', ['charge_ids' => [$charge->id]])
        ->assertUnprocessable()
        ->assertJson(['message_code' => 'charge_not_payable']);
});

it('requires a non-empty charge_ids array', function () {
    actingAsTenantUser();

    $this->postJson('/api/payment-links', ['charge_ids' => []])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['charge_ids']);
});

it('cannot link charges belonging to another tenant', function () {
    actingAsTenantUser();

    $other = otherTenantUser();
    $foreignCharge = Charge::factory()->create(['tenant_id' => $other->tenant_id]);

    $this->postJson('/api/payment-links', ['charge_ids' => [$foreignCharge->id]])
        ->assertNotFound()
        ->assertJson(['message_code' => 'charges_not_found']);
});

it('lists payment links filtered by status', function () {
    actingAsTenantUser();

    $charge = Charge::factory()->create();

    $this->postJson('/api/payment-links', ['charge_ids' => [$charge->id]])->assertCreated();

    $this->getJson('/api/payment-links?status=pending')
        ->assertOk()
        ->assertJsonCount(1, 'data');

    $this->getJson('/api/payment-links?status=paid')
        ->assertOk()
        ->assertJsonCount(0, 'data');
});
