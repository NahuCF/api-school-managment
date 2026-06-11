<?php

use App\Models\ReminderRule;

it('lists only the tenant reminder rules', function () {
    $other = otherTenantUser();
    ReminderRule::factory()->create(['tenant_id' => $other->tenant_id, 'name' => 'Ajena']);

    actingAsTenantUser();
    ReminderRule::factory()->create(['name' => 'Propia']);

    $this->getJson('/api/collections/reminder-rules')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.name', 'Propia');
});

it('creates a reminder rule', function () {
    actingAsTenantUser();

    $this->postJson('/api/collections/reminder-rules', [
        'name' => '5 dias despues',
        'offset_days' => 5,
        'template_key' => 'overdue_reminder',
    ])->assertCreated()
        ->assertJsonPath('data.offset_days', 5)
        ->assertJsonPath('data.active', true);

    $this->assertDatabaseHas('reminder_rules', ['name' => '5 dias despues', 'offset_days' => 5]);
});

it('accepts boundary offsets and rejects out-of-range offsets', function () {
    actingAsTenantUser();

    $this->postJson('/api/collections/reminder-rules', [
        'name' => 'Limite inferior', 'offset_days' => -30, 'template_key' => 'k',
    ])->assertCreated();

    $this->postJson('/api/collections/reminder-rules', [
        'name' => 'Limite superior', 'offset_days' => 60, 'template_key' => 'k',
    ])->assertCreated();

    $this->postJson('/api/collections/reminder-rules', [
        'name' => 'Muy temprano', 'offset_days' => -31, 'template_key' => 'k',
    ])->assertJsonValidationErrors(['offset_days']);

    $this->postJson('/api/collections/reminder-rules', [
        'name' => 'Muy tarde', 'offset_days' => 61, 'template_key' => 'k',
    ])->assertJsonValidationErrors(['offset_days']);
});

it('updates a reminder rule', function () {
    actingAsTenantUser();
    $rule = ReminderRule::factory()->create(['offset_days' => -3]);

    $this->putJson("/api/collections/reminder-rules/{$rule->id}", [
        'offset_days' => 10,
        'active' => false,
    ])->assertOk()
        ->assertJsonPath('data.offset_days', 10)
        ->assertJsonPath('data.active', false);
});

it('deletes a reminder rule', function () {
    actingAsTenantUser();
    $rule = ReminderRule::factory()->create();

    $this->deleteJson("/api/collections/reminder-rules/{$rule->id}")->assertNoContent();

    $this->assertDatabaseMissing('reminder_rules', ['id' => $rule->id]);
});

it('cannot update or delete a rule of another tenant', function () {
    actingAsTenantUser();
    $rule = ReminderRule::factory()->create();

    $other = otherTenantUser();

    $this->actingAs($other)
        ->withHeader('X-Tenant', $other->tenant_id)
        ->putJson("/api/collections/reminder-rules/{$rule->id}", ['offset_days' => 1])
        ->assertNotFound();

    $this->deleteJson("/api/collections/reminder-rules/{$rule->id}")->assertNotFound();

    $this->assertDatabaseHas('reminder_rules', ['id' => $rule->id]);
});
