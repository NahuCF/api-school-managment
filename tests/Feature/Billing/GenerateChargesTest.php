<?php

use App\Enums\ChargeStatus;
use App\Enums\ScholarshipType;
use App\Enums\StudentLevel;
use App\Enums\StudentStatus;
use App\Models\Charge;
use App\Models\ChargeConcept;
use App\Models\FeeSchedule;
use App\Models\Scholarship;
use App\Models\Student;
use App\Models\Tenant;
use App\Services\BillingService;
use App\Support\TenantContext;

function setUpBillingTenant(): Tenant
{
    $tenant = Tenant::factory()->create();
    app(TenantContext::class)->set($tenant);

    return $tenant;
}

it('generates colegiatura charges only for matching active students', function () {
    setUpBillingTenant();

    $fee = FeeSchedule::factory()->create(['level' => StudentLevel::Primaria->value, 'amount_cents' => 500000, 'due_day' => 10]);
    $primaria = Student::factory()->create(['level' => StudentLevel::Primaria->value]);
    Student::factory()->create(['level' => StudentLevel::Secundaria->value]);
    Student::factory()->create(['level' => StudentLevel::Primaria->value, 'status' => StudentStatus::Inactive->value]);

    $created = app(BillingService::class)->generateCharges('2026-09');

    expect($created)->toBe(1);

    $charge = Charge::query()->sole();
    expect($charge->student_id)->toBe($primaria->id)
        ->and($charge->description)->toBe('Colegiatura Septiembre 2026')
        ->and($charge->period)->toBe('2026-09')
        ->and($charge->amount_cents)->toBe(500000)
        ->and($charge->discount_cents)->toBe(0)
        ->and($charge->status)->toBe(ChargeStatus::Pending->value)
        ->and($charge->fee_schedule_id)->toBe($fee->id)
        ->and($charge->due_date->toDateString())->toBe('2026-09-10');
});

it('clamps the due day to the last day of short months', function () {
    setUpBillingTenant();

    FeeSchedule::factory()->create(['due_day' => 31]);
    Student::factory()->create();

    app(BillingService::class)->generateCharges('2026-02');

    expect(Charge::query()->sole()->due_date->toDateString())->toBe('2026-02-28');
});

it('honors grade-specific fee schedules and skips inactive ones', function () {
    setUpBillingTenant();

    FeeSchedule::factory()->create(['grade' => '3', 'amount_cents' => 700000]);
    FeeSchedule::factory()->create([
        'charge_concept_id' => ChargeConcept::factory()->create(['name' => 'Colegiatura inactiva'])->id,
        'active' => false,
    ]);

    $third = Student::factory()->create(['grade' => '3']);
    Student::factory()->create(['grade' => '1']);

    $created = app(BillingService::class)->generateCharges('2026-09');

    expect($created)->toBe(1);
    expect(Charge::query()->sole()->student_id)->toBe($third->id);
});

it('applies a percent scholarship as basis points on the amount', function () {
    setUpBillingTenant();

    $fee = FeeSchedule::factory()->create(['amount_cents' => 500000]);
    $student = Student::factory()->create();
    Scholarship::factory()->create([
        'student_id' => $student->id,
        'charge_concept_id' => $fee->charge_concept_id,
        'type' => ScholarshipType::Percent->value,
        'value' => 2000, // 20%
    ]);

    app(BillingService::class)->generateCharges('2026-09');

    expect(Charge::query()->sole()->discount_cents)->toBe(100000);
});

it('sums multiple scholarships capped at the charge amount', function () {
    setUpBillingTenant();

    FeeSchedule::factory()->create(['amount_cents' => 500000]);
    $student = Student::factory()->create();

    // null-concept scholarships apply to every concept
    Scholarship::factory()->create([
        'student_id' => $student->id,
        'type' => ScholarshipType::Fixed->value,
        'value' => 450000,
    ]);
    Scholarship::factory()->create([
        'student_id' => $student->id,
        'type' => ScholarshipType::Percent->value,
        'value' => 2000,
    ]);

    app(BillingService::class)->generateCharges('2026-09');

    expect(Charge::query()->sole()->discount_cents)->toBe(500000); // 450000 + 100000 capped
});

it('ignores inactive, expired and other-concept scholarships', function () {
    setUpBillingTenant();

    FeeSchedule::factory()->create(['amount_cents' => 500000]);
    $student = Student::factory()->create();

    Scholarship::factory()->create(['student_id' => $student->id, 'active' => false, 'value' => 5000]);
    Scholarship::factory()->create(['student_id' => $student->id, 'value' => 5000, 'ends_on' => '2026-08-31']);
    Scholarship::factory()->create([
        'student_id' => $student->id,
        'charge_concept_id' => ChargeConcept::factory()->create(['name' => 'Inscripción'])->id,
        'value' => 5000,
    ]);

    app(BillingService::class)->generateCharges('2026-09');

    expect(Charge::query()->sole()->discount_cents)->toBe(0);
});

it('is idempotent per student, concept and period', function () {
    setUpBillingTenant();

    FeeSchedule::factory()->create();
    Student::factory()->create();

    $service = app(BillingService::class);

    expect($service->generateCharges('2026-09'))->toBe(1)
        ->and($service->generateCharges('2026-09'))->toBe(0)
        ->and($service->generateCharges('2026-10'))->toBe(1)
        ->and(Charge::query()->count())->toBe(2);
});

it('rejects a malformed period', function () {
    setUpBillingTenant();

    app(BillingService::class)->generateCharges('septiembre');
})->throws(InvalidArgumentException::class);

it('generates charges for every tenant through the console command', function () {
    $context = app(TenantContext::class);

    $tenantA = Tenant::factory()->create();
    $tenantB = Tenant::factory()->create();

    $context->set($tenantA);
    FeeSchedule::factory()->create(['amount_cents' => 500000]);
    Student::factory()->create();

    $context->set($tenantB);
    FeeSchedule::factory()->create(['amount_cents' => 600000]);
    Student::factory()->create();

    $context->clear();

    $this->artisan('charges:generate', ['period' => '2026-09'])->assertExitCode(0);

    // context cleared: queries below are unscoped on purpose
    expect(Charge::query()->where('tenant_id', $tenantA->id)->count())->toBe(1)
        ->and(Charge::query()->where('tenant_id', $tenantB->id)->count())->toBe(1)
        ->and(Charge::query()->where('tenant_id', $tenantB->id)->sole()->amount_cents)->toBe(600000);
});

it('fails the command on a malformed period', function () {
    $this->artisan('charges:generate', ['period' => '2026/09'])->assertExitCode(1);
});
