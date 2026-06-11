<?php

use App\Enums\ChargeStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\CajaSession;
use App\Models\Charge;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Models\User;

function payCharge(Charge $charge, int $amountCents, User $user): string
{
    return test()->postJson('/api/payments', [
        'method' => PaymentMethod::Cash->value,
        'amount_cents' => $amountCents,
        'allocations' => [['charge_id' => $charge->id, 'amount_cents' => $amountCents]],
    ])->assertCreated()->json('data.id');
}

it('refunds a payment and returns the charge to pending', function () {
    $user = actingAsTenantUser();
    CajaSession::factory()->create(['opened_by' => $user->id]);
    $charge = Charge::factory()->create(['amount_cents' => 100000]);

    $paymentId = payCharge($charge, 100000, $user);
    expect($charge->fresh()->status)->toBe(ChargeStatus::Paid->value);

    $this->postJson("/api/payments/{$paymentId}/refund")
        ->assertOk()
        ->assertJsonPath('data.status', PaymentStatus::Refunded->value)
        ->assertJsonCount(0, 'data.allocations');

    $charge->refresh();
    expect($charge->paid_cents)->toBe(0)
        ->and($charge->status)->toBe(ChargeStatus::Pending->value)
        ->and(PaymentAllocation::query()->where('payment_id', $paymentId)->count())->toBe(0);
});

it('returns the charge to partial when another payment still covers part of it', function () {
    $user = actingAsTenantUser();
    CajaSession::factory()->create(['opened_by' => $user->id]);
    $charge = Charge::factory()->create(['amount_cents' => 100000]);

    payCharge($charge, 30000, $user);
    $secondId = payCharge($charge, 70000, $user);
    expect($charge->fresh()->status)->toBe(ChargeStatus::Paid->value);

    $this->postJson("/api/payments/{$secondId}/refund")->assertOk();

    $charge->refresh();
    expect($charge->paid_cents)->toBe(30000)
        ->and($charge->status)->toBe(ChargeStatus::Partial->value);
});

it('rejects refunding a payment twice', function () {
    $user = actingAsTenantUser();
    CajaSession::factory()->create(['opened_by' => $user->id]);
    $charge = Charge::factory()->create(['amount_cents' => 100000]);

    $paymentId = payCharge($charge, 100000, $user);

    $this->postJson("/api/payments/{$paymentId}/refund")->assertOk();

    $this->postJson("/api/payments/{$paymentId}/refund")
        ->assertUnprocessable()
        ->assertJsonPath('message_code', 'payment_not_refundable');
});

it('rejects refunding a non-completed payment', function () {
    actingAsTenantUser();
    $payment = Payment::factory()->create(['status' => PaymentStatus::Pending->value]);

    $this->postJson("/api/payments/{$payment->id}/refund")
        ->assertUnprocessable()
        ->assertJsonPath('message_code', 'payment_not_refundable');
});

it('rejects refunding another tenants payment', function () {
    actingAsTenantUser();
    $payment = Payment::factory()->create();

    $other = otherTenantUser();
    $this->actingAs($other)->withHeader('X-Tenant', $other->tenant_id)
        ->postJson("/api/payments/{$payment->id}/refund")
        ->assertNotFound();
});
