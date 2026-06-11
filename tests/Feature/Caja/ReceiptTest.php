<?php

use App\Enums\PaymentMethod;
use App\Models\CajaSession;
use App\Models\Charge;
use App\Models\Payment;
use App\Models\Student;

it('returns a printable receipt payload for a payment', function () {
    $user = actingAsTenantUser();
    CajaSession::factory()->create(['opened_by' => $user->id]);
    $student = Student::factory()->create();
    $charge = Charge::factory()->create([
        'student_id' => $student->id,
        'amount_cents' => 150000,
        'description' => 'Colegiatura Junio 2026',
    ]);

    $paymentId = $this->postJson('/api/payments', [
        'student_id' => $student->id,
        'family_id' => $student->family_id,
        'method' => PaymentMethod::Cash->value,
        'amount_cents' => 150000,
        'reference' => 'REC-001',
        'allocations' => [['charge_id' => $charge->id, 'amount_cents' => 150000]],
    ])->assertCreated()->json('data.id');

    $response = $this->getJson("/api/payments/{$paymentId}/receipt");

    $response->assertOk()
        ->assertJsonPath('data.school', $user->tenant->name)
        ->assertJsonPath('data.folio', $paymentId)
        ->assertJsonPath('data.method', PaymentMethod::Cash->value)
        ->assertJsonPath('data.amount_cents', 150000)
        ->assertJsonPath('data.reference', 'REC-001')
        ->assertJsonPath('data.received_by', $user->name)
        ->assertJsonPath('data.student', trim($student->first_name.' '.$student->last_name))
        ->assertJsonPath('data.family', $student->family->name)
        ->assertJsonCount(1, 'data.lines')
        ->assertJsonPath('data.lines.0.description', 'Colegiatura Junio 2026')
        ->assertJsonPath('data.lines.0.amount_cents', 150000);

    expect($response->json('data.paid_at'))->not->toBeNull();
});

it('returns a receipt with null family and student when none attached', function () {
    actingAsTenantUser();
    $payment = Payment::factory()->create(['family_id' => null, 'student_id' => null]);

    $this->getJson("/api/payments/{$payment->id}/receipt")
        ->assertOk()
        ->assertJsonPath('data.family', null)
        ->assertJsonPath('data.student', null)
        ->assertJsonPath('data.lines', []);
});

it('rejects the receipt of another tenants payment', function () {
    actingAsTenantUser();
    $payment = Payment::factory()->create();

    $other = otherTenantUser();
    $this->actingAs($other)->withHeader('X-Tenant', $other->tenant_id)
        ->getJson("/api/payments/{$payment->id}/receipt")
        ->assertNotFound();
});
