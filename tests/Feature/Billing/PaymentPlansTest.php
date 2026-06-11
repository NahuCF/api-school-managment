<?php

use App\Enums\ChargeStatus;
use App\Enums\ConceptKind;
use App\Enums\PaymentPlanStatus;
use App\Models\Charge;
use App\Models\ChargeConcept;
use App\Models\Family;
use App\Models\PaymentPlan;
use App\Models\Student;

it('creates a payment plan absorbing source charges into installments', function () {
    actingAsTenantUser();
    $student = Student::factory()->create();
    $overdue = Charge::factory()->create(['student_id' => $student->id, 'amount_cents' => 300000]);

    $response = $this->postJson('/api/payment-plans', [
        'student_id' => $student->id,
        'name' => 'Convenio agosto',
        'source_charge_ids' => [$overdue->id],
        'installments' => [
            ['description' => 'Convenio 1/2', 'amount_cents' => 150000, 'due_date' => '2026-09-10'],
            ['description' => 'Convenio 2/2', 'amount_cents' => 150000, 'due_date' => '2026-10-10'],
        ],
    ])->assertCreated()
        ->assertJsonPath('data.name', 'Convenio agosto')
        ->assertJsonPath('data.total_cents', 300000)
        ->assertJsonPath('data.status', PaymentPlanStatus::Active->value)
        ->assertJsonCount(2, 'data.charges');

    $planId = $response->json('data.id');

    // installments are pending charges linked to the plan under a convenio concept
    $installments = Charge::query()->where('payment_plan_id', $planId)->with('concept')->get();
    expect($installments)->toHaveCount(2)
        ->and($installments->pluck('status')->unique()->all())->toBe([ChargeStatus::Pending->value])
        ->and($installments->first()->concept->code)->toBe('convenio')
        ->and($installments->first()->concept->kind)->toBe(ConceptKind::Extra->value);

    // source charge was cancelled
    $this->assertDatabaseHas('charges', ['id' => $overdue->id, 'status' => ChargeStatus::Cancelled->value]);
});

it('reuses the existing convenio concept by code', function () {
    actingAsTenantUser();
    $student = Student::factory()->create();
    ChargeConcept::factory()->create(['code' => 'convenio', 'name' => 'Convenio especial', 'kind' => ConceptKind::Extra->value]);

    $this->postJson('/api/payment-plans', [
        'student_id' => $student->id,
        'name' => 'Convenio',
        'installments' => [['description' => 'Convenio 1/1', 'amount_cents' => 50000, 'due_date' => '2026-09-10']],
    ])->assertCreated();

    expect(ChargeConcept::query()->where('code', 'convenio')->count())->toBe(1);
});

it('rejects source charges that do not belong to the student', function () {
    actingAsTenantUser();
    $student = Student::factory()->create();
    $foreignCharge = Charge::factory()->create(); // another student

    $this->postJson('/api/payment-plans', [
        'student_id' => $student->id,
        'name' => 'Convenio',
        'source_charge_ids' => [$foreignCharge->id],
        'installments' => [['description' => 'Convenio 1/1', 'amount_cents' => 50000, 'due_date' => '2026-09-10']],
    ])->assertUnprocessable()
        ->assertJsonPath('message_code', 'invalid_source_charges');

    expect(PaymentPlan::query()->count())->toBe(0);
    $this->assertDatabaseHas('charges', ['id' => $foreignCharge->id, 'status' => ChargeStatus::Pending->value]);
});

it('rejects an already cancelled source charge', function () {
    actingAsTenantUser();
    $student = Student::factory()->create();
    $cancelled = Charge::factory()->create(['student_id' => $student->id, 'status' => ChargeStatus::Cancelled->value]);

    $this->postJson('/api/payment-plans', [
        'student_id' => $student->id,
        'name' => 'Convenio',
        'source_charge_ids' => [$cancelled->id],
        'installments' => [['description' => 'Convenio 1/1', 'amount_cents' => 50000, 'due_date' => '2026-09-10']],
    ])->assertUnprocessable()->assertJsonPath('message_code', 'invalid_source_charges');
});

it('requires at least one valid installment', function () {
    actingAsTenantUser();
    $student = Student::factory()->create();

    $this->postJson('/api/payment-plans', [
        'student_id' => $student->id,
        'name' => 'Convenio',
        'installments' => [],
    ])->assertJsonValidationErrors(['installments']);

    $this->postJson('/api/payment-plans', [
        'student_id' => $student->id,
        'name' => 'Convenio',
        'installments' => [['description' => 'Convenio 1/1', 'amount_cents' => 0, 'due_date' => '2026-09-10']],
    ])->assertJsonValidationErrors(['installments.0.amount_cents']);
});

it('rejects a payment plan for another tenant student', function () {
    actingAsTenantUser();
    $other = otherTenantUser();
    $otherStudent = Student::factory()->create([
        'tenant_id' => $other->tenant_id,
        'family_id' => Family::factory()->create(['tenant_id' => $other->tenant_id])->id,
    ]);

    $this->postJson('/api/payment-plans', [
        'student_id' => $otherStudent->id,
        'name' => 'Convenio',
        'installments' => [['description' => 'Convenio 1/1', 'amount_cents' => 50000, 'due_date' => '2026-09-10']],
    ])->assertNotFound()->assertJsonPath('message_code', 'student_not_found');
});

it('rejects source charges belonging to another tenant', function () {
    actingAsTenantUser();
    $other = otherTenantUser();
    $student = Student::factory()->create();

    $otherStudent = Student::factory()->create([
        'tenant_id' => $other->tenant_id,
        'family_id' => Family::factory()->create(['tenant_id' => $other->tenant_id])->id,
    ]);
    $otherCharge = Charge::factory()->create([
        'tenant_id' => $other->tenant_id,
        'student_id' => $otherStudent->id,
        'charge_concept_id' => ChargeConcept::factory()->create(['tenant_id' => $other->tenant_id])->id,
    ]);

    $this->postJson('/api/payment-plans', [
        'student_id' => $student->id,
        'name' => 'Convenio',
        'source_charge_ids' => [$otherCharge->id],
        'installments' => [['description' => 'Convenio 1/1', 'amount_cents' => 50000, 'due_date' => '2026-09-10']],
    ])->assertUnprocessable()->assertJsonPath('message_code', 'invalid_source_charges');
});

it('lists payment plans filtered by student, excluding other tenants', function () {
    actingAsTenantUser();
    $other = otherTenantUser();

    $student = Student::factory()->create();
    $plan = PaymentPlan::factory()->create(['student_id' => $student->id]);
    PaymentPlan::factory()->create();

    $otherStudent = Student::factory()->create([
        'tenant_id' => $other->tenant_id,
        'family_id' => Family::factory()->create(['tenant_id' => $other->tenant_id])->id,
    ]);
    PaymentPlan::factory()->create(['tenant_id' => $other->tenant_id, 'student_id' => $otherStudent->id]);

    $all = $this->getJson('/api/payment-plans')->assertOk();
    expect($all->json('data'))->toHaveCount(2);

    $filtered = $this->getJson("/api/payment-plans?student_id={$student->id}")->assertOk();
    expect($filtered->json('data'))->toHaveCount(1)
        ->and($filtered->json('data.0.id'))->toBe($plan->id);
});
