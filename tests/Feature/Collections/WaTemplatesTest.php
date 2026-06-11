<?php

use App\Models\WaTemplate;

it('lists only the tenant templates', function () {
    $other = otherTenantUser();
    WaTemplate::factory()->create(['tenant_id' => $other->tenant_id, 'key' => 'other_tenant']);

    actingAsTenantUser();
    WaTemplate::factory()->create(['key' => 'mine']);

    $this->getJson('/api/wa/templates')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.key', 'mine');
});

it('creates a template', function () {
    actingAsTenantUser();

    $this->postJson('/api/wa/templates', [
        'key' => 'payment_received',
        'name' => 'Pago recibido',
        'body' => 'Hola {{nombre}}, recibimos su pago de {{monto}}.',
    ])->assertCreated()->assertJsonPath('data.key', 'payment_received');

    $this->assertDatabaseHas('wa_templates', ['key' => 'payment_received', 'language' => 'es', 'status' => 'active']);
});

it('rejects a duplicate key within the tenant', function () {
    actingAsTenantUser();
    WaTemplate::factory()->create(['key' => 'overdue_reminder']);

    $this->postJson('/api/wa/templates', [
        'key' => 'overdue_reminder',
        'name' => 'Duplicado',
        'body' => 'x',
    ])->assertJsonValidationErrors(['key']);
});

it('allows the same key on different tenants', function () {
    $other = otherTenantUser();
    WaTemplate::factory()->create(['tenant_id' => $other->tenant_id, 'key' => 'overdue_reminder']);

    actingAsTenantUser();

    $this->postJson('/api/wa/templates', [
        'key' => 'overdue_reminder',
        'name' => 'Recordatorio',
        'body' => 'Hola {{nombre}}',
    ])->assertCreated();
});

it('validates required fields', function () {
    actingAsTenantUser();

    $this->postJson('/api/wa/templates', [])
        ->assertJsonValidationErrors(['key', 'name', 'body']);
});

it('updates a template', function () {
    actingAsTenantUser();
    $template = WaTemplate::factory()->create();

    $this->putJson("/api/wa/templates/{$template->id}", [
        'name' => 'Nuevo nombre',
        'body' => 'Nuevo cuerpo {{nombre}}',
    ])->assertOk()->assertJsonPath('data.name', 'Nuevo nombre');

    $this->assertDatabaseHas('wa_templates', ['id' => $template->id, 'body' => 'Nuevo cuerpo {{nombre}}']);
});

it('deletes a template', function () {
    actingAsTenantUser();
    $template = WaTemplate::factory()->create();

    $this->deleteJson("/api/wa/templates/{$template->id}")->assertNoContent();

    $this->assertDatabaseMissing('wa_templates', ['id' => $template->id]);
});

it('cannot update or delete a template of another tenant', function () {
    actingAsTenantUser();
    $template = WaTemplate::factory()->create();

    $other = otherTenantUser();

    $this->actingAs($other)
        ->withHeader('X-Tenant', $other->tenant_id)
        ->putJson("/api/wa/templates/{$template->id}", ['name' => 'Hack'])
        ->assertNotFound();

    $this->deleteJson("/api/wa/templates/{$template->id}")->assertNotFound();

    $this->assertDatabaseHas('wa_templates', ['id' => $template->id]);
});
