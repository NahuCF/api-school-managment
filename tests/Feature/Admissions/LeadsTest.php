<?php

use App\Enums\LeadStatus;
use App\Enums\StudentLevel;
use App\Models\Lead;

it('lists leads paginated with filters and excludes other tenants', function () {
    actingAsTenantUser();
    $other = otherTenantUser();

    Lead::factory()->create(['contact_name' => 'Mariana López', 'student_name' => 'Diego']);
    Lead::factory()->create([
        'contact_name' => 'Pedro Gómez',
        'student_name' => 'Sofía',
        'status' => LeadStatus::Contactado->value,
        'level' => StudentLevel::Secundaria->value,
    ]);
    Lead::factory()->create(['tenant_id' => $other->tenant_id, 'contact_name' => 'Mariana Ajena']);

    $all = $this->getJson('/api/admissions/leads')->assertOk();
    expect($all->json('data'))->toHaveCount(2);

    $byStatus = $this->getJson('/api/admissions/leads?status=contactado')->assertOk();
    expect($byStatus->json('data'))->toHaveCount(1)
        ->and($byStatus->json('data.0.contact_name'))->toBe('Pedro Gómez');

    $byLevel = $this->getJson('/api/admissions/leads?level=secundaria')->assertOk();
    expect($byLevel->json('data'))->toHaveCount(1);

    $byContact = $this->getJson('/api/admissions/leads?q=mariana')->assertOk();
    expect($byContact->json('data'))->toHaveCount(1)
        ->and($byContact->json('data.0.contact_name'))->toBe('Mariana López');

    $byStudent = $this->getJson('/api/admissions/leads?q=sof')->assertOk();
    expect($byStudent->json('data'))->toHaveCount(1)
        ->and($byStudent->json('data.0.student_name'))->toBe('Sofía');
});

it('returns the kanban board grouped by status', function () {
    actingAsTenantUser();
    $other = otherTenantUser();

    Lead::factory()->count(2)->create(['status' => LeadStatus::Nuevo->value]);
    Lead::factory()->create(['status' => LeadStatus::Entrevista->value]);
    Lead::factory()->create(['tenant_id' => $other->tenant_id, 'status' => LeadStatus::Nuevo->value]);

    $response = $this->getJson('/api/admissions/leads?board=1')->assertOk();

    foreach (LeadStatus::cases() as $status) {
        expect($response->json('data'))->toHaveKey($status->value);
    }

    expect($response->json('data.nuevo'))->toHaveCount(2)
        ->and($response->json('data.entrevista'))->toHaveCount(1)
        ->and($response->json('data.contactado'))->toHaveCount(0);
});

it('creates a lead', function () {
    actingAsTenantUser();

    $this->postJson('/api/admissions/leads', [
        'contact_name' => 'Laura Treviño',
        'phone' => '528112345678',
        'student_name' => 'Emilia',
        'level' => StudentLevel::Preescolar->value,
        'source' => 'facebook',
    ])->assertCreated()
        ->assertJsonPath('data.contact_name', 'Laura Treviño')
        ->assertJsonPath('data.status', LeadStatus::Nuevo->value)
        ->assertJsonPath('data.level', StudentLevel::Preescolar->value);

    expect(Lead::query()->count())->toBe(1);
});

it('validates required fields when creating a lead', function () {
    actingAsTenantUser();

    $this->postJson('/api/admissions/leads', [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['contact_name']);
});

it('updates a lead', function () {
    actingAsTenantUser();
    $lead = Lead::factory()->create();

    $this->putJson("/api/admissions/leads/{$lead->id}", [
        'contact_name' => 'Nuevo Nombre',
        'notes' => 'Llamar el viernes',
    ])->assertOk()
        ->assertJsonPath('data.contact_name', 'Nuevo Nombre')
        ->assertJsonPath('data.notes', 'Llamar el viernes');
});

it('deletes a lead', function () {
    actingAsTenantUser();
    $lead = Lead::factory()->create();

    $this->deleteJson("/api/admissions/leads/{$lead->id}")->assertNoContent();

    expect(Lead::query()->count())->toBe(0);
});

it('changes the lead status through the status endpoint', function () {
    actingAsTenantUser();
    $lead = Lead::factory()->create();

    $this->postJson("/api/admissions/leads/{$lead->id}/status", [
        'status' => LeadStatus::Contactado->value,
    ])->assertOk()->assertJsonPath('data.status', LeadStatus::Contactado->value);

    expect($lead->fresh()->status)->toBe(LeadStatus::Contactado->value);
});

it('rejects an invalid lead status', function () {
    actingAsTenantUser();
    $lead = Lead::factory()->create();

    $this->postJson("/api/admissions/leads/{$lead->id}/status", [
        'status' => 'ganado',
    ])->assertUnprocessable()->assertJsonValidationErrors(['status']);
});

it('returns 404 when touching a lead from another tenant', function () {
    actingAsTenantUser();
    $other = otherTenantUser();
    $foreign = Lead::factory()->create(['tenant_id' => $other->tenant_id]);

    $this->putJson("/api/admissions/leads/{$foreign->id}", ['contact_name' => 'X'])->assertNotFound();
    $this->postJson("/api/admissions/leads/{$foreign->id}/status", ['status' => LeadStatus::Perdido->value])->assertNotFound();
    $this->deleteJson("/api/admissions/leads/{$foreign->id}")->assertNotFound();

    expect($foreign->fresh())->not->toBeNull();
});
