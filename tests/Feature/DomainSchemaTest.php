<?php

use App\Models\Charge;
use App\Models\EnrollmentOffer;
use App\Models\Guardian;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Models\Student;

it('creates the full object graph under the active tenant', function () {
    $user = actingAsTenantUser();

    $student = Student::factory()->create();
    $guardian = Guardian::factory()->create(['family_id' => $student->family_id]);
    $guardian->students()->attach($student->id, ['kinship' => 'madre', 'pickup_authorized' => true]);

    $charge = Charge::factory()->create(['student_id' => $student->id]);
    $payment = Payment::factory()->create(['family_id' => $student->family_id]);
    PaymentAllocation::factory()->create(['payment_id' => $payment->id, 'charge_id' => $charge->id]);
    $offer = EnrollmentOffer::factory()->create(['student_id' => $student->id]);

    expect($student->tenant_id)->toBe($user->tenant_id)
        ->and($charge->tenant_id)->toBe($user->tenant_id)
        ->and($payment->tenant_id)->toBe($user->tenant_id)
        ->and($offer->tenant_id)->toBe($user->tenant_id)
        ->and($charge->student->family->id)->toBe($student->family_id)
        ->and($payment->allocations()->count())->toBe(1)
        ->and($guardian->students()->first()->pivot->pickup_authorized)->toBeTrue();
});

it('hides records from other tenants through the global scope', function () {
    actingAsTenantUser();
    $mine = Student::factory()->create();

    $other = otherTenantUser();
    Student::withoutGlobalScopes()->create([
        'tenant_id' => $other->tenant_id,
        'family_id' => $mine->family_id,
        'first_name' => 'Ajeno',
        'last_name' => 'Otro Colegio',
        'level' => 'primaria',
        'status' => 'active',
    ]);

    expect(Student::query()->count())->toBe(1)
        ->and(Student::query()->first()->id)->toBe($mine->id);
});
