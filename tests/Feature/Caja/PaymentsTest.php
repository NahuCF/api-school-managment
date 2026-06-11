<?php

use App\Enums\ChargeStatus;
use App\Enums\PaymentChannel;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\CajaSession;
use App\Models\Charge;
use App\Models\Family;
use App\Models\Payment;
use App\Models\Student;
use App\Models\User;

function openCajaSession(User $user): CajaSession
{
    return CajaSession::factory()->create(['opened_by' => $user->id, 'opening_cents' => 50000]);
}

it('rejects a cash payment without an open caja session', function () {
    actingAsTenantUser();
    $charge = Charge::factory()->create();

    $this->postJson('/api/payments', [
        'method' => PaymentMethod::Cash->value,
        'amount_cents' => 10000,
        'allocations' => [['charge_id' => $charge->id, 'amount_cents' => 10000]],
    ])
        ->assertUnprocessable()
        ->assertJsonPath('message_code', 'caja_session_required');

    expect(Payment::query()->count())->toBe(0);
});

it('registers a cash payment attached to the open session and marks the charge partial', function () {
    $user = actingAsTenantUser();
    $session = openCajaSession($user);
    $charge = Charge::factory()->create(['amount_cents' => 500000]);

    $response = $this->postJson('/api/payments', [
        'student_id' => $charge->student_id,
        'method' => PaymentMethod::Cash->value,
        'amount_cents' => 200000,
        'allocations' => [['charge_id' => $charge->id, 'amount_cents' => 200000]],
    ]);

    $response->assertCreated()
        ->assertJsonPath('data.method', PaymentMethod::Cash->value)
        ->assertJsonPath('data.channel', PaymentChannel::Caja->value)
        ->assertJsonPath('data.status', PaymentStatus::Completed->value)
        ->assertJsonPath('data.caja_session_id', $session->id)
        ->assertJsonPath('data.received_by.id', $user->id)
        ->assertJsonPath('data.allocations.0.charge.id', $charge->id)
        ->assertJsonPath('data.allocations.0.amount_cents', 200000);

    $charge->refresh();
    expect($charge->paid_cents)->toBe(200000)
        ->and($charge->status)->toBe(ChargeStatus::Partial->value);
});

it('marks the charge paid once fully allocated', function () {
    $user = actingAsTenantUser();
    openCajaSession($user);
    $charge = Charge::factory()->create(['amount_cents' => 500000]);

    $this->postJson('/api/payments', [
        'method' => PaymentMethod::Cash->value,
        'amount_cents' => 200000,
        'allocations' => [['charge_id' => $charge->id, 'amount_cents' => 200000]],
    ])->assertCreated();

    $this->postJson('/api/payments', [
        'method' => PaymentMethod::Cash->value,
        'amount_cents' => 300000,
        'allocations' => [['charge_id' => $charge->id, 'amount_cents' => 300000]],
    ])->assertCreated();

    $charge->refresh();
    expect($charge->paid_cents)->toBe(500000)
        ->and($charge->status)->toBe(ChargeStatus::Paid->value);
});

it('registers a transfer payment without a session', function () {
    actingAsTenantUser();
    $charge = Charge::factory()->create(['amount_cents' => 100000]);

    $this->postJson('/api/payments', [
        'method' => PaymentMethod::Transfer->value,
        'amount_cents' => 100000,
        'reference' => 'SPEI-123',
        'allocations' => [['charge_id' => $charge->id, 'amount_cents' => 100000]],
    ])
        ->assertCreated()
        ->assertJsonPath('data.caja_session_id', null)
        ->assertJsonPath('data.reference', 'SPEI-123');
});

it('attaches the open session to non-cash payments too', function () {
    $user = actingAsTenantUser();
    $session = openCajaSession($user);
    $charge = Charge::factory()->create(['amount_cents' => 100000]);

    $this->postJson('/api/payments', [
        'method' => PaymentMethod::Card->value,
        'amount_cents' => 100000,
        'allocations' => [['charge_id' => $charge->id, 'amount_cents' => 100000]],
    ])
        ->assertCreated()
        ->assertJsonPath('data.caja_session_id', $session->id);
});

it('rejects allocations exceeding the payment amount', function () {
    $user = actingAsTenantUser();
    openCajaSession($user);
    $charge = Charge::factory()->create(['amount_cents' => 500000]);

    $this->postJson('/api/payments', [
        'method' => PaymentMethod::Cash->value,
        'amount_cents' => 10000,
        'allocations' => [['charge_id' => $charge->id, 'amount_cents' => 20000]],
    ])
        ->assertUnprocessable()
        ->assertJsonPath('message_code', 'allocations_exceed_amount');

    expect(Payment::query()->count())->toBe(0);
});

it('rejects an allocation exceeding the charge outstanding balance', function () {
    $user = actingAsTenantUser();
    openCajaSession($user);
    $charge = Charge::factory()->create(['amount_cents' => 10000]);

    $this->postJson('/api/payments', [
        'method' => PaymentMethod::Cash->value,
        'amount_cents' => 20000,
        'allocations' => [['charge_id' => $charge->id, 'amount_cents' => 20000]],
    ])
        ->assertUnprocessable()
        ->assertJsonPath('message_code', 'invalid_allocation');

    expect(Payment::query()->count())->toBe(0)
        ->and($charge->fresh()->paid_cents)->toBe(0);
});

it('requires non-empty allocations', function () {
    actingAsTenantUser();

    $this->postJson('/api/payments', [
        'method' => PaymentMethod::Transfer->value,
        'amount_cents' => 10000,
        'allocations' => [],
    ])->assertJsonValidationErrors(['allocations']);
});

it('rejects the link method for manual payments', function () {
    actingAsTenantUser();
    $charge = Charge::factory()->create();

    $this->postJson('/api/payments', [
        'method' => PaymentMethod::Link->value,
        'amount_cents' => 10000,
        'allocations' => [['charge_id' => $charge->id, 'amount_cents' => 10000]],
    ])->assertJsonValidationErrors(['method']);
});

it('lists payments with filters ordered by paid_at desc', function () {
    actingAsTenantUser();
    $student = Student::factory()->create();
    $family = Family::factory()->create();

    $old = Payment::factory()->create([
        'method' => PaymentMethod::Cash->value,
        'paid_at' => now()->subDays(10),
        'student_id' => $student->id,
        'reference' => 'FOLIO-AAA',
    ]);
    $recent = Payment::factory()->create([
        'method' => PaymentMethod::Transfer->value,
        'paid_at' => now()->subDay(),
        'family_id' => $family->id,
        'reference' => 'FOLIO-BBB',
    ]);
    $refunded = Payment::factory()->create([
        'method' => PaymentMethod::Card->value,
        'status' => PaymentStatus::Refunded->value,
        'paid_at' => now(),
    ]);

    // No filters: all three, newest first.
    $this->getJson('/api/payments')
        ->assertOk()
        ->assertJsonCount(3, 'data')
        ->assertJsonPath('data.0.id', $refunded->id)
        ->assertJsonPath('data.2.id', $old->id);

    // method
    $this->getJson('/api/payments?method=cash')
        ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $old->id);

    // status
    $this->getJson('/api/payments?status=refunded')
        ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $refunded->id);

    // date range on paid_at
    $this->getJson('/api/payments?date_from='.now()->subDays(2)->toDateString().'&date_to='.now()->toDateString())
        ->assertOk()->assertJsonCount(2, 'data');

    // student_id / family_id
    $this->getJson('/api/payments?student_id='.$student->id)
        ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $old->id);
    $this->getJson('/api/payments?family_id='.$family->id)
        ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $recent->id);

    // q on reference
    $this->getJson('/api/payments?q=bbb')
        ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $recent->id);
});

it('shows a payment with its allocations', function () {
    $user = actingAsTenantUser();
    openCajaSession($user);
    $charge = Charge::factory()->create(['amount_cents' => 100000]);

    $paymentId = $this->postJson('/api/payments', [
        'method' => PaymentMethod::Cash->value,
        'amount_cents' => 100000,
        'allocations' => [['charge_id' => $charge->id, 'amount_cents' => 100000]],
    ])->json('data.id');

    $this->getJson("/api/payments/{$paymentId}")
        ->assertOk()
        ->assertJsonPath('data.id', $paymentId)
        ->assertJsonCount(1, 'data.allocations')
        ->assertJsonPath('data.allocations.0.charge.description', $charge->description);
});

it('rejects allocating to another tenants charge', function () {
    $user = actingAsTenantUser();
    openCajaSession($user);

    $other = otherTenantUser();
    $foreignCharge = Charge::factory()->create(['tenant_id' => $other->tenant_id]);

    $this->postJson('/api/payments', [
        'method' => PaymentMethod::Cash->value,
        'amount_cents' => 10000,
        'allocations' => [['charge_id' => $foreignCharge->id, 'amount_cents' => 10000]],
    ])->assertJsonValidationErrors(['allocations.0.charge_id']);
});

it('hides other tenants payments from list and detail', function () {
    actingAsTenantUser();
    $payment = Payment::factory()->create();

    $other = otherTenantUser();
    $this->actingAs($other)->withHeader('X-Tenant', $other->tenant_id);

    $this->getJson('/api/payments')->assertOk()->assertJsonCount(0, 'data');
    $this->getJson("/api/payments/{$payment->id}")->assertNotFound();
});
