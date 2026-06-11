<?php

use App\Enums\ChargeStatus;
use App\Enums\LateFeeType;
use App\Models\Charge;
use App\Models\ChargeConcept;
use App\Models\LateFeeRule;
use App\Models\Tenant;
use App\Services\BillingService;
use App\Support\TenantContext;

// --- late fee rule endpoints ---

it('lists only the current tenant late fee rules', function () {
    actingAsTenantUser();
    $other = otherTenantUser();

    LateFeeRule::factory()->create();
    LateFeeRule::factory()->create(['tenant_id' => $other->tenant_id]);

    $response = $this->getJson('/api/billing/late-fee-rules')->assertOk();

    expect($response->json('data'))->toHaveCount(1);
});

it('creates a tenant-wide late fee rule', function () {
    actingAsTenantUser();

    $this->postJson('/api/billing/late-fee-rules', [
        'type' => LateFeeType::Percent->value,
        'value' => 1000,
        'grace_days' => 5,
    ])->assertCreated()
        ->assertJsonPath('data.charge_concept_id', null)
        ->assertJsonPath('data.value', 1000)
        ->assertJsonPath('data.grace_days', 5);
});

it('rejects an invalid late fee type and an over-cap percent', function () {
    actingAsTenantUser();

    $this->postJson('/api/billing/late-fee-rules', ['type' => 'daily', 'value' => 100])
        ->assertJsonValidationErrors(['type']);

    $this->postJson('/api/billing/late-fee-rules', ['type' => LateFeeType::Percent->value, 'value' => 10001])
        ->assertUnprocessable()
        ->assertJsonPath('message_code', 'late_fee_value_exceeds_max');
});

it('rejects a rule for another tenant concept', function () {
    actingAsTenantUser();
    $other = otherTenantUser();
    $otherConcept = ChargeConcept::factory()->create(['tenant_id' => $other->tenant_id]);

    $this->postJson('/api/billing/late-fee-rules', [
        'charge_concept_id' => $otherConcept->id,
        'type' => LateFeeType::Fixed->value,
        'value' => 5000,
    ])->assertNotFound()->assertJsonPath('message_code', 'charge_concept_not_found');
});

it('updates and deletes a late fee rule', function () {
    actingAsTenantUser();
    $rule = LateFeeRule::factory()->create(['grace_days' => 3]);

    $this->putJson("/api/billing/late-fee-rules/{$rule->id}", ['grace_days' => 0, 'active' => false])
        ->assertOk()
        ->assertJsonPath('data.grace_days', 0)
        ->assertJsonPath('data.active', false);

    $this->deleteJson("/api/billing/late-fee-rules/{$rule->id}")->assertNoContent();
    $this->assertDatabaseMissing('late_fee_rules', ['id' => $rule->id]);
});

it('cannot update or delete another tenant late fee rule', function () {
    actingAsTenantUser();
    $other = otherTenantUser();
    $rule = LateFeeRule::factory()->create(['tenant_id' => $other->tenant_id]);

    $this->putJson("/api/billing/late-fee-rules/{$rule->id}", ['value' => 1])->assertNotFound();
    $this->deleteJson("/api/billing/late-fee-rules/{$rule->id}")->assertNotFound();
});

// --- late fee application ---

function setUpLateFeeTenant(): Tenant
{
    $tenant = Tenant::factory()->create();
    app(TenantContext::class)->set($tenant);

    return $tenant;
}

it('applies a percent late fee on the outstanding balance', function () {
    setUpLateFeeTenant();

    LateFeeRule::factory()->create(['type' => LateFeeType::Percent->value, 'value' => 1000, 'grace_days' => 3]);
    $charge = Charge::factory()->create([
        'amount_cents' => 100000,
        'paid_cents' => 40000,
        'status' => ChargeStatus::Partial->value,
        'due_date' => now()->subDays(10)->toDateString(),
    ]);

    $applied = app(BillingService::class)->applyLateFees();

    $charge->refresh();
    expect($applied)->toBe(1)
        ->and($charge->late_fee_cents)->toBe(6000) // 10% of 60000 outstanding
        ->and($charge->late_fee_applied_at)->not->toBeNull()
        ->and($charge->status)->toBe(ChargeStatus::Partial->value);
});

it('respects grace days', function () {
    setUpLateFeeTenant();

    LateFeeRule::factory()->create(['type' => LateFeeType::Fixed->value, 'value' => 5000, 'grace_days' => 3]);
    $withinGrace = Charge::factory()->create(['due_date' => now()->subDays(3)->toDateString()]);
    $pastGrace = Charge::factory()->create(['due_date' => now()->subDays(4)->toDateString()]);

    $applied = app(BillingService::class)->applyLateFees();

    expect($applied)->toBe(1)
        ->and($withinGrace->refresh()->late_fee_cents)->toBe(0)
        ->and($pastGrace->refresh()->late_fee_cents)->toBe(5000);
});

it('prefers a concept-specific rule over the tenant-wide rule', function () {
    setUpLateFeeTenant();

    $concept = ChargeConcept::factory()->create();
    LateFeeRule::factory()->create(['type' => LateFeeType::Fixed->value, 'value' => 5000, 'grace_days' => 0]);
    LateFeeRule::factory()->create([
        'charge_concept_id' => $concept->id,
        'type' => LateFeeType::Fixed->value,
        'value' => 9000,
        'grace_days' => 0,
    ]);

    $conceptCharge = Charge::factory()->create(['charge_concept_id' => $concept->id, 'due_date' => now()->subDays(5)->toDateString()]);
    $otherCharge = Charge::factory()->create(['due_date' => now()->subDays(5)->toDateString()]);

    app(BillingService::class)->applyLateFees();

    expect($conceptCharge->refresh()->late_fee_cents)->toBe(9000)
        ->and($otherCharge->refresh()->late_fee_cents)->toBe(5000);
});

it('skips charges without a matching rule and ignores inactive rules', function () {
    setUpLateFeeTenant();

    $concept = ChargeConcept::factory()->create();
    LateFeeRule::factory()->create(['charge_concept_id' => $concept->id, 'grace_days' => 0]);
    LateFeeRule::factory()->create(['grace_days' => 0, 'active' => false]); // inactive tenant-wide rule

    $unruled = Charge::factory()->create(['due_date' => now()->subDays(5)->toDateString()]);

    expect(app(BillingService::class)->applyLateFees())->toBe(0)
        ->and($unruled->refresh()->late_fee_cents)->toBe(0);
});

it('skips paid and cancelled charges', function () {
    setUpLateFeeTenant();

    LateFeeRule::factory()->create(['grace_days' => 0]);
    Charge::factory()->create([
        'status' => ChargeStatus::Paid->value,
        'paid_cents' => 500000,
        'due_date' => now()->subDays(10)->toDateString(),
    ]);
    Charge::factory()->create([
        'status' => ChargeStatus::Cancelled->value,
        'due_date' => now()->subDays(10)->toDateString(),
    ]);

    expect(app(BillingService::class)->applyLateFees())->toBe(0);
});

it('is idempotent and does not stack late fees', function () {
    setUpLateFeeTenant();

    LateFeeRule::factory()->create(['type' => LateFeeType::Percent->value, 'value' => 1000, 'grace_days' => 0]);
    $charge = Charge::factory()->create(['amount_cents' => 100000, 'due_date' => now()->subDays(5)->toDateString()]);

    $service = app(BillingService::class);

    expect($service->applyLateFees())->toBe(1)
        ->and($service->applyLateFees())->toBe(0)
        ->and($charge->refresh()->late_fee_cents)->toBe(10000);
});

it('applies late fees for every tenant through the console command', function () {
    $context = app(TenantContext::class);

    $tenantA = Tenant::factory()->create();
    $tenantB = Tenant::factory()->create();

    $context->set($tenantA);
    LateFeeRule::factory()->create(['type' => LateFeeType::Fixed->value, 'value' => 5000, 'grace_days' => 0]);
    $chargeA = Charge::factory()->create(['due_date' => now()->subDays(5)->toDateString()]);

    $context->set($tenantB);
    LateFeeRule::factory()->create(['type' => LateFeeType::Fixed->value, 'value' => 7000, 'grace_days' => 0]);
    $chargeB = Charge::factory()->create(['due_date' => now()->subDays(5)->toDateString()]);

    $context->clear();

    $this->artisan('charges:apply-late-fees')->assertExitCode(0);

    // context cleared: queries below are unscoped on purpose
    expect(Charge::query()->withoutGlobalScopes()->find($chargeA->id)->late_fee_cents)->toBe(5000)
        ->and(Charge::query()->withoutGlobalScopes()->find($chargeB->id)->late_fee_cents)->toBe(7000);
});
