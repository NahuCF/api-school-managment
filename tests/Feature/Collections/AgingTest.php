<?php

use App\Enums\ChargeStatus;
use App\Models\Charge;
use Carbon\CarbonImmutable;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-09-15'));
});

it('buckets outstanding pending and partial charges by days overdue', function () {
    actingAsTenantUser();

    // current: due today + due in the future
    Charge::factory()->create(['due_date' => '2026-09-15', 'amount_cents' => 100000]);
    Charge::factory()->create(['due_date' => '2026-10-01', 'amount_cents' => 50000]);

    // 1-30 days overdue (1 day and exactly 30 days)
    Charge::factory()->create(['due_date' => '2026-09-14', 'amount_cents' => 200000]);
    Charge::factory()->create([
        'due_date' => '2026-08-16',
        'amount_cents' => 100000,
        'paid_cents' => 40000,
        'status' => ChargeStatus::Partial->value,
    ]);

    // 31-60 days overdue (exactly 31 days)
    Charge::factory()->create(['due_date' => '2026-08-15', 'amount_cents' => 300000]);

    // 61-90 days overdue (exactly 90 days)
    Charge::factory()->create(['due_date' => '2026-06-17', 'amount_cents' => 400000]);

    // 90+ days overdue (91 days)
    Charge::factory()->create(['due_date' => '2026-06-16', 'amount_cents' => 500000]);

    // paid and cancelled charges are excluded
    Charge::factory()->create([
        'due_date' => '2026-08-01',
        'amount_cents' => 999900,
        'paid_cents' => 999900,
        'status' => ChargeStatus::Paid->value,
    ]);
    Charge::factory()->create([
        'due_date' => '2026-08-01',
        'amount_cents' => 999900,
        'status' => ChargeStatus::Cancelled->value,
    ]);

    $this->getJson('/api/collections/aging')
        ->assertOk()
        ->assertJsonPath('data.current', ['count' => 2, 'outstanding_cents' => 150000])
        ->assertJsonPath('data.1_30', ['count' => 2, 'outstanding_cents' => 260000])
        ->assertJsonPath('data.31_60', ['count' => 1, 'outstanding_cents' => 300000])
        ->assertJsonPath('data.61_90', ['count' => 1, 'outstanding_cents' => 400000])
        ->assertJsonPath('data.90_plus', ['count' => 1, 'outstanding_cents' => 500000]);
});

it('includes late fees and discounts in outstanding totals', function () {
    actingAsTenantUser();

    Charge::factory()->create([
        'due_date' => '2026-09-10',
        'amount_cents' => 100000,
        'discount_cents' => 10000,
        'late_fee_cents' => 5000,
        'paid_cents' => 20000,
        'status' => ChargeStatus::Partial->value,
    ]);

    $this->getJson('/api/collections/aging')
        ->assertOk()
        ->assertJsonPath('data.1_30', ['count' => 1, 'outstanding_cents' => 75000]);
});

it('does not include charges from another tenant', function () {
    actingAsTenantUser();
    Charge::factory()->create(['due_date' => '2026-09-01', 'amount_cents' => 100000]);

    $other = otherTenantUser();

    $this->actingAs($other)
        ->withHeader('X-Tenant', $other->tenant_id)
        ->getJson('/api/collections/aging')
        ->assertOk()
        ->assertJsonPath('data.1_30', ['count' => 0, 'outstanding_cents' => 0]);
});
