<?php

use App\Enums\ChargeStatus;
use App\Enums\StudentLevel;
use App\Models\Charge;
use App\Models\ChargeConcept;
use App\Models\Family;
use App\Models\Student;

it('lists charges ordered by due date with student and concept, excluding other tenants', function () {
    actingAsTenantUser();
    $other = otherTenantUser();

    $late = Charge::factory()->create(['due_date' => '2026-10-10', 'description' => 'Colegiatura Octubre 2026']);
    $early = Charge::factory()->create(['due_date' => '2026-09-10']);

    $otherStudent = Student::factory()->create([
        'tenant_id' => $other->tenant_id,
        'family_id' => Family::factory()->create(['tenant_id' => $other->tenant_id])->id,
    ]);
    Charge::factory()->create([
        'tenant_id' => $other->tenant_id,
        'student_id' => $otherStudent->id,
        'charge_concept_id' => ChargeConcept::factory()->create(['tenant_id' => $other->tenant_id])->id,
    ]);

    $response = $this->getJson('/api/charges')->assertOk();

    expect($response->json('data'))->toHaveCount(2)
        ->and($response->json('data.0.id'))->toBe($early->id)
        ->and($response->json('data.1.id'))->toBe($late->id)
        ->and($response->json('data.0.student.id'))->toBe($early->student_id)
        ->and($response->json('data.0.concept.id'))->toBe($early->charge_concept_id)
        ->and($response->json('meta.total'))->toBe(2);
});

it('filters charges by status, period, student and level', function () {
    actingAsTenantUser();

    $primaria = Student::factory()->create(['level' => StudentLevel::Primaria->value]);
    $secundaria = Student::factory()->create(['level' => StudentLevel::Secundaria->value, 'grade' => '2']);

    $paid = Charge::factory()->create([
        'student_id' => $primaria->id,
        'status' => ChargeStatus::Paid->value,
        'paid_cents' => 500000,
        'period' => '2026-08',
    ]);
    $pending = Charge::factory()->create(['student_id' => $secundaria->id, 'period' => '2026-09']);

    $byStatus = $this->getJson('/api/charges?status='.ChargeStatus::Paid->value)->assertOk();
    expect($byStatus->json('data'))->toHaveCount(1)->and($byStatus->json('data.0.id'))->toBe($paid->id);

    $byPeriod = $this->getJson('/api/charges?period=2026-09')->assertOk();
    expect($byPeriod->json('data'))->toHaveCount(1)->and($byPeriod->json('data.0.id'))->toBe($pending->id);

    $byStudent = $this->getJson("/api/charges?student_id={$primaria->id}")->assertOk();
    expect($byStudent->json('data'))->toHaveCount(1)->and($byStudent->json('data.0.id'))->toBe($paid->id);

    $byLevel = $this->getJson('/api/charges?level='.StudentLevel::Secundaria->value)->assertOk();
    expect($byLevel->json('data'))->toHaveCount(1)->and($byLevel->json('data.0.id'))->toBe($pending->id);
});

it('searches charges by description and by student name', function () {
    actingAsTenantUser();

    $student = Student::factory()->create(['first_name' => 'Ximena', 'last_name' => 'Garibaldi Roca']);
    $match = Charge::factory()->create(['student_id' => $student->id, 'description' => 'Inscripción anual']);
    Charge::factory()->create(['description' => 'Colegiatura Septiembre 2026']);

    $byDescription = $this->getJson('/api/charges?q=inscripci')->assertOk();
    expect($byDescription->json('data'))->toHaveCount(1)->and($byDescription->json('data.0.id'))->toBe($match->id);

    $byName = $this->getJson('/api/charges?q=ximena garibaldi')->assertOk();
    expect($byName->json('data'))->toHaveCount(1)->and($byName->json('data.0.id'))->toBe($match->id);
});

it('rejects an invalid status filter', function () {
    actingAsTenantUser();

    $this->getJson('/api/charges?status=overdue')->assertJsonValidationErrors(['status']);
});

it('creates an incidental charge', function () {
    actingAsTenantUser();
    $student = Student::factory()->create();
    $concept = ChargeConcept::factory()->create();

    $this->postJson('/api/charges', [
        'student_id' => $student->id,
        'charge_concept_id' => $concept->id,
        'description' => 'Reposición de credencial',
        'amount_cents' => 15000,
        'due_date' => '2026-09-15',
    ])->assertCreated()
        ->assertJsonPath('data.description', 'Reposición de credencial')
        ->assertJsonPath('data.amount_cents', 15000)
        ->assertJsonPath('data.outstanding_cents', 15000)
        ->assertJsonPath('data.status', ChargeStatus::Pending->value)
        ->assertJsonPath('data.period', null);

    $this->assertDatabaseHas('charges', ['student_id' => $student->id, 'amount_cents' => 15000, 'due_date' => '2026-09-15']);
});

it('rejects an incidental charge with a non-positive amount', function () {
    actingAsTenantUser();
    $student = Student::factory()->create();
    $concept = ChargeConcept::factory()->create();

    $this->postJson('/api/charges', [
        'student_id' => $student->id,
        'charge_concept_id' => $concept->id,
        'description' => 'Nada',
        'amount_cents' => 0,
        'due_date' => '2026-09-15',
    ])->assertJsonValidationErrors(['amount_cents']);
});

it('rejects an incidental charge for another tenant student or concept', function () {
    actingAsTenantUser();
    $other = otherTenantUser();

    $otherStudent = Student::factory()->create([
        'tenant_id' => $other->tenant_id,
        'family_id' => Family::factory()->create(['tenant_id' => $other->tenant_id])->id,
    ]);
    $otherConcept = ChargeConcept::factory()->create(['tenant_id' => $other->tenant_id]);
    $ownStudent = Student::factory()->create();

    $payload = ['description' => 'Cargo', 'amount_cents' => 1000, 'due_date' => '2026-09-15'];

    $this->postJson('/api/charges', [
        ...$payload, 'student_id' => $otherStudent->id, 'charge_concept_id' => ChargeConcept::factory()->create()->id,
    ])->assertNotFound()->assertJsonPath('message_code', 'student_not_found');

    $this->postJson('/api/charges', [
        ...$payload, 'student_id' => $ownStudent->id, 'charge_concept_id' => $otherConcept->id,
    ])->assertNotFound()->assertJsonPath('message_code', 'charge_concept_not_found');
});

it('cancels an unpaid charge', function () {
    actingAsTenantUser();
    $charge = Charge::factory()->create();

    $this->postJson("/api/charges/{$charge->id}/cancel")
        ->assertOk()
        ->assertJsonPath('data.status', ChargeStatus::Cancelled->value);

    $this->assertDatabaseHas('charges', ['id' => $charge->id, 'status' => ChargeStatus::Cancelled->value]);
});

it('refuses to cancel a charge with payments', function () {
    actingAsTenantUser();
    $charge = Charge::factory()->create(['paid_cents' => 10000, 'status' => ChargeStatus::Partial->value]);

    $this->postJson("/api/charges/{$charge->id}/cancel")
        ->assertUnprocessable()
        ->assertJsonPath('message_code', 'charge_has_payments');

    $this->assertDatabaseHas('charges', ['id' => $charge->id, 'status' => ChargeStatus::Partial->value]);
});

it('cannot cancel another tenant charge', function () {
    actingAsTenantUser();
    $other = otherTenantUser();
    $otherStudent = Student::factory()->create([
        'tenant_id' => $other->tenant_id,
        'family_id' => Family::factory()->create(['tenant_id' => $other->tenant_id])->id,
    ]);
    $charge = Charge::factory()->create([
        'tenant_id' => $other->tenant_id,
        'student_id' => $otherStudent->id,
        'charge_concept_id' => ChargeConcept::factory()->create(['tenant_id' => $other->tenant_id])->id,
    ]);

    $this->postJson("/api/charges/{$charge->id}/cancel")->assertNotFound();
});

it('returns the student statement with correct totals', function () {
    actingAsTenantUser();
    $student = Student::factory()->create();

    $partial = Charge::factory()->create([
        'student_id' => $student->id,
        'amount_cents' => 500000,
        'discount_cents' => 50000,
        'late_fee_cents' => 10000,
        'paid_cents' => 200000,
        'status' => ChargeStatus::Partial->value,
        'due_date' => '2026-08-10',
    ]);
    Charge::factory()->create([
        'student_id' => $student->id,
        'amount_cents' => 300000,
        'due_date' => '2026-09-10',
    ]);
    Charge::factory()->create([
        'student_id' => $student->id,
        'amount_cents' => 999999,
        'status' => ChargeStatus::Cancelled->value,
    ]);
    Charge::factory()->create(['amount_cents' => 123456]); // another student, excluded

    $response = $this->getJson("/api/students/{$student->id}/statement")->assertOk();

    expect($response->json('data.student.id'))->toBe($student->id)
        ->and($response->json('data.charges'))->toHaveCount(2)
        ->and($response->json('data.charges.0.id'))->toBe($partial->id)
        ->and($response->json('data.charges.0.outstanding_cents'))->toBe(260000)
        ->and($response->json('data.totals'))->toBe([
            'billed_cents' => 800000,
            'discount_cents' => 50000,
            'late_fee_cents' => 10000,
            'paid_cents' => 200000,
            'outstanding_cents' => 560000,
        ]);
});

it('cannot view another tenant student statement', function () {
    actingAsTenantUser();
    $other = otherTenantUser();
    $otherStudent = Student::factory()->create([
        'tenant_id' => $other->tenant_id,
        'family_id' => Family::factory()->create(['tenant_id' => $other->tenant_id])->id,
    ]);

    $this->getJson("/api/students/{$otherStudent->id}/statement")->assertNotFound();
});
