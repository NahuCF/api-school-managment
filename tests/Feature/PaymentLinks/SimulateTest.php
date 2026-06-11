<?php

use App\Enums\ChargeStatus;
use App\Enums\PaymentChannel;
use App\Enums\PaymentLinkStatus;
use App\Models\Charge;
use App\Models\Payment;
use App\Models\PaymentLink;

it('completes an end-to-end payment for the fake processor', function () {
    actingAsTenantUser();

    $chargeA = Charge::factory()->create(['amount_cents' => 500000]);
    $chargeB = Charge::factory()->create(['amount_cents' => 300000]);

    $linkId = $this->postJson('/api/payment-links', [
        'charge_ids' => [$chargeA->id, $chargeB->id],
    ])->assertCreated()->json('data.id');

    $response = $this->postJson("/api/payment-links/{$linkId}/simulate-payment")->assertOk();

    expect($response->json('data.status'))->toBe(PaymentLinkStatus::Paid->value)
        ->and($response->json('data.payment_id'))->not->toBeNull();

    $payment = Payment::query()->sole();
    expect($payment->channel)->toBe(PaymentChannel::Processor->value)
        ->and($payment->amount_cents)->toBe(800000)
        ->and($payment->processor)->toBe('fake')
        ->and($payment->allocations()->count())->toBe(2);

    expect($chargeA->refresh()->status)->toBe(ChargeStatus::Paid->value)
        ->and($chargeB->refresh()->status)->toBe(ChargeStatus::Paid->value);

    expect(PaymentLink::query()->findOrFail($linkId)->payment_id)->toBe($payment->id);
});

it('rejects simulation when the tenant does not use the fake processor', function () {
    $user = actingAsTenantUser();
    $user->tenant->update(['payment_processor' => 'mercadopago']);

    $link = PaymentLink::factory()->create([
        'tenant_id' => $user->tenant_id,
        'processor' => 'mercadopago',
        'external_id' => 'mp_123',
    ]);

    $this->postJson("/api/payment-links/{$link->id}/simulate-payment")
        ->assertUnprocessable()
        ->assertJson(['message_code' => 'simulation_only_for_fake']);

    expect(Payment::withoutGlobalScopes()->count())->toBe(0);
});

it('returns 404 when simulating a link of another tenant', function () {
    actingAsTenantUser();

    $other = otherTenantUser();
    $foreignLink = PaymentLink::factory()->create([
        'tenant_id' => $other->tenant_id,
        'family_id' => null,
        'external_id' => 'fake_foreign',
    ]);

    $this->postJson("/api/payment-links/{$foreignLink->id}/simulate-payment")
        ->assertNotFound();
});
