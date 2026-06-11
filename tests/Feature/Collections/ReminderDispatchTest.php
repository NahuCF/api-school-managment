<?php

use App\Drivers\WhatsApp\FakeWhatsApp;
use App\Enums\ChargeStatus;
use App\Enums\WaStatus;
use App\Models\Charge;
use App\Models\ChargeConcept;
use App\Models\Family;
use App\Models\Guardian;
use App\Models\ReminderRule;
use App\Models\Student;
use App\Models\WaMessage;
use App\Models\WaTemplate;
use Carbon\CarbonImmutable;

beforeEach(function () {
    FakeWhatsApp::reset();
    $this->travelTo(CarbonImmutable::parse('2026-09-15'));
});

function dispatchStudent(array $guardianAttributes = []): Student
{
    $family = Family::factory()->create();
    Guardian::factory()->create(array_merge([
        'family_id' => $family->id,
        'name' => 'Juan Perez',
        'phone' => '5215512345678',
        'is_primary' => true,
    ], $guardianAttributes));

    return Student::factory()->create(['family_id' => $family->id]);
}

it('sends reminders before the due date for negative offsets', function () {
    actingAsTenantUser();
    WaTemplate::factory()->create();
    ReminderRule::factory()->create(['offset_days' => -3]);

    $student = dispatchStudent();
    Charge::factory()->create(['student_id' => $student->id, 'due_date' => '2026-09-18', 'amount_cents' => 120000]);
    // not due on the target date
    Charge::factory()->create(['student_id' => $student->id, 'due_date' => '2026-09-20', 'amount_cents' => 999900]);

    $this->artisan('reminders:dispatch')->assertSuccessful();

    expect(FakeWhatsApp::$sends)->toHaveCount(1)
        ->and(FakeWhatsApp::$sends[0]['body'])
        ->toBe('Hola Juan Perez, le recordamos su adeudo de $1,200.00 con vencimiento 2026-09-18.');

    $message = WaMessage::query()->sole();
    expect($message->student_id)->toBe($student->id)
        ->and($message->status)->toBe(WaStatus::Sent->value);
});

it('sends reminders after the due date for positive offsets using the outstanding amount', function () {
    actingAsTenantUser();
    WaTemplate::factory()->create();
    ReminderRule::factory()->create(['offset_days' => 5]);

    $student = dispatchStudent();
    Charge::factory()->create([
        'student_id' => $student->id,
        'due_date' => '2026-09-10',
        'amount_cents' => 120000,
        'paid_cents' => 20000,
        'status' => ChargeStatus::Partial->value,
    ]);

    $this->artisan('reminders:dispatch')->assertSuccessful();

    expect(FakeWhatsApp::$sends)->toHaveCount(1)
        ->and(FakeWhatsApp::$sends[0]['body'])
        ->toBe('Hola Juan Perez, le recordamos su adeudo de $1,000.00 con vencimiento 2026-09-10.');
});

it('does not send twice the same day for the same student and template', function () {
    actingAsTenantUser();
    WaTemplate::factory()->create();
    ReminderRule::factory()->create(['offset_days' => -3]);

    $student = dispatchStudent();
    Charge::factory()->create(['student_id' => $student->id, 'due_date' => '2026-09-18']);

    $this->artisan('reminders:dispatch')->assertSuccessful();
    $this->artisan('reminders:dispatch')->assertSuccessful();

    expect(FakeWhatsApp::$sends)->toHaveCount(1)
        ->and(WaMessage::query()->count())->toBe(1);
});

it('sends again on a later day', function () {
    actingAsTenantUser();
    WaTemplate::factory()->create();
    ReminderRule::factory()->create(['offset_days' => -3]);
    ReminderRule::factory()->create(['name' => 'Dos dias antes', 'offset_days' => -2]);

    $student = dispatchStudent();
    Charge::factory()->create(['student_id' => $student->id, 'due_date' => '2026-09-18']);

    $this->artisan('reminders:dispatch')->assertSuccessful();

    $this->travelTo(CarbonImmutable::parse('2026-09-16'));
    $this->artisan('reminders:dispatch')->assertSuccessful();

    expect(WaMessage::query()->count())->toBe(2);
});

it('skips paid charges, inactive rules and guardians without phone', function () {
    actingAsTenantUser();
    WaTemplate::factory()->create();
    ReminderRule::factory()->create(['offset_days' => -3]);
    ReminderRule::factory()->create(['name' => 'Inactiva', 'offset_days' => 0, 'active' => false]);

    // paid charge on the target date
    $paidStudent = dispatchStudent();
    Charge::factory()->create([
        'student_id' => $paidStudent->id,
        'due_date' => '2026-09-18',
        'amount_cents' => 100000,
        'paid_cents' => 100000,
        'status' => ChargeStatus::Paid->value,
    ]);

    // guardian without phone
    $phonelessStudent = dispatchStudent(['phone' => null]);
    Charge::factory()->create(['student_id' => $phonelessStudent->id, 'due_date' => '2026-09-18']);

    // charge matching only the inactive rule (due today)
    $inactiveStudent = dispatchStudent();
    Charge::factory()->create(['student_id' => $inactiveStudent->id, 'due_date' => '2026-09-15']);

    $this->artisan('reminders:dispatch')->assertSuccessful();

    expect(FakeWhatsApp::$sends)->toBeEmpty();
});

it('processes every tenant under its own context', function () {
    $user = actingAsTenantUser();
    WaTemplate::factory()->create();
    ReminderRule::factory()->create(['offset_days' => -3]);
    $student = dispatchStudent();
    Charge::factory()->create(['student_id' => $student->id, 'due_date' => '2026-09-18']);

    $other = otherTenantUser();
    WaTemplate::factory()->create(['tenant_id' => $other->tenant_id]);
    ReminderRule::factory()->create(['tenant_id' => $other->tenant_id, 'offset_days' => -3]);

    $otherFamily = Family::factory()->create(['tenant_id' => $other->tenant_id]);
    Guardian::factory()->create([
        'tenant_id' => $other->tenant_id,
        'family_id' => $otherFamily->id,
        'phone' => '5215599999999',
        'is_primary' => true,
    ]);
    $otherStudent = Student::factory()->create(['tenant_id' => $other->tenant_id, 'family_id' => $otherFamily->id]);
    $otherConcept = ChargeConcept::factory()->create(['tenant_id' => $other->tenant_id]);
    Charge::factory()->create([
        'tenant_id' => $other->tenant_id,
        'student_id' => $otherStudent->id,
        'charge_concept_id' => $otherConcept->id,
        'due_date' => '2026-09-18',
    ]);

    $this->artisan('reminders:dispatch')->assertSuccessful();

    expect(FakeWhatsApp::$sends)->toHaveCount(2);

    $this->assertDatabaseHas('wa_messages', ['tenant_id' => $user->tenant_id, 'student_id' => $student->id]);
    $this->assertDatabaseHas('wa_messages', ['tenant_id' => $other->tenant_id, 'student_id' => $otherStudent->id]);
});
