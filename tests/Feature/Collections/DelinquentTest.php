<?php

use App\Enums\ChargeStatus;
use App\Enums\StudentLevel;
use App\Models\Charge;
use App\Models\Family;
use App\Models\Guardian;
use App\Models\Student;
use Carbon\CarbonImmutable;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-09-15'));
});

function delinquentFamily(string $name, array $chargeAttributes, array $guardianAttributes = [], array $studentAttributes = []): Family
{
    $family = Family::factory()->create(['name' => $name]);
    Guardian::factory()->create(array_merge(['family_id' => $family->id, 'is_primary' => true], $guardianAttributes));
    $student = Student::factory()->create(array_merge(['family_id' => $family->id], $studentAttributes));

    foreach ($chargeAttributes as $attributes) {
        Charge::factory()->create(array_merge(['student_id' => $student->id], $attributes));
    }

    return $family;
}

it('lists families with overdue charges including totals and primary guardian', function () {
    actingAsTenantUser();

    delinquentFamily('Familia Perez', [
        ['due_date' => '2026-09-01', 'amount_cents' => 150000],
        ['due_date' => '2026-08-01', 'amount_cents' => 100000, 'paid_cents' => 50000, 'status' => ChargeStatus::Partial->value],
    ], ['name' => 'Juan Perez', 'phone' => '5215512345678']);

    // family with only future charges is excluded
    delinquentFamily('Familia AlCorriente', [
        ['due_date' => '2026-10-01', 'amount_cents' => 100000],
    ]);

    // family with only paid charges is excluded
    delinquentFamily('Familia Pagada', [
        ['due_date' => '2026-08-01', 'amount_cents' => 100000, 'paid_cents' => 100000, 'status' => ChargeStatus::Paid->value],
    ]);

    $response = $this->getJson('/api/collections/delinquent')->assertOk();

    $response->assertJsonCount(1, 'data.data')
        ->assertJsonPath('data.data.0.name', 'Familia Perez')
        ->assertJsonPath('data.data.0.primary_guardian.name', 'Juan Perez')
        ->assertJsonPath('data.data.0.primary_guardian.phone', '5215512345678')
        ->assertJsonPath('data.data.0.overdue_cents', 200000)
        ->assertJsonPath('data.data.0.oldest_due_date', '2026-08-01');

    expect($response->json('data.data.0.students'))->toHaveCount(1);
});

it('filters by min_days overdue', function () {
    actingAsTenantUser();

    delinquentFamily('Familia Reciente', [['due_date' => '2026-09-10', 'amount_cents' => 100000]]);
    delinquentFamily('Familia Antigua', [['due_date' => '2026-08-01', 'amount_cents' => 100000]]);

    $this->getJson('/api/collections/delinquent?min_days=30')
        ->assertOk()
        ->assertJsonCount(1, 'data.data')
        ->assertJsonPath('data.data.0.name', 'Familia Antigua');
});

it('filters by student level', function () {
    actingAsTenantUser();

    delinquentFamily('Familia Primaria', [['due_date' => '2026-09-01']], [], ['level' => StudentLevel::Primaria->value]);
    delinquentFamily('Familia Secundaria', [['due_date' => '2026-09-01']], [], ['level' => StudentLevel::Secundaria->value]);

    $this->getJson('/api/collections/delinquent?level='.StudentLevel::Secundaria->value)
        ->assertOk()
        ->assertJsonCount(1, 'data.data')
        ->assertJsonPath('data.data.0.name', 'Familia Secundaria');
});

it('searches families by name', function () {
    actingAsTenantUser();

    delinquentFamily('Familia Gomez', [['due_date' => '2026-09-01']]);
    delinquentFamily('Familia Lopez', [['due_date' => '2026-09-01']]);

    $this->getJson('/api/collections/delinquent?q=gomez')
        ->assertOk()
        ->assertJsonCount(1, 'data.data')
        ->assertJsonPath('data.data.0.name', 'Familia Gomez');
});

it('does not list families from another tenant', function () {
    actingAsTenantUser();
    delinquentFamily('Familia Perez', [['due_date' => '2026-09-01']]);

    $other = otherTenantUser();

    $this->actingAs($other)
        ->withHeader('X-Tenant', $other->tenant_id)
        ->getJson('/api/collections/delinquent')
        ->assertOk()
        ->assertJsonCount(0, 'data.data');
});
