<?php

use App\Enums\InterviewStatus;
use App\Models\Interview;
use App\Models\Lead;

it('schedules an interview for a lead', function () {
    actingAsTenantUser();
    $lead = Lead::factory()->create();

    $this->postJson("/api/admissions/leads/{$lead->id}/interviews", [
        'scheduled_at' => now()->addDays(5)->toDateTimeString(),
        'location' => 'Dirección',
    ])->assertCreated()
        ->assertJsonPath('data.lead_id', $lead->id)
        ->assertJsonPath('data.location', 'Dirección')
        ->assertJsonPath('data.status', InterviewStatus::Scheduled->value)
        ->assertJsonPath('data.lead.id', $lead->id);

    expect(Interview::query()->count())->toBe(1);
});

it('validates scheduled_at when scheduling', function () {
    actingAsTenantUser();
    $lead = Lead::factory()->create();

    $this->postJson("/api/admissions/leads/{$lead->id}/interviews", [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['scheduled_at']);
});

it('lists interviews filtered by lead and upcoming', function () {
    actingAsTenantUser();
    $other = otherTenantUser();

    $lead = Lead::factory()->create();
    $upcoming = Interview::factory()->create(['lead_id' => $lead->id, 'scheduled_at' => now()->addDay()]);
    Interview::factory()->create([
        'lead_id' => $lead->id,
        'scheduled_at' => now()->subDay(),
        'status' => InterviewStatus::Done->value,
    ]);
    Interview::factory()->create(); // another lead, same tenant

    Interview::factory()->create([
        'tenant_id' => $other->tenant_id,
        'lead_id' => Lead::factory()->create(['tenant_id' => $other->tenant_id])->id,
    ]);

    $all = $this->getJson('/api/admissions/interviews')->assertOk();
    expect($all->json('data'))->toHaveCount(3);

    $byLead = $this->getJson("/api/admissions/interviews?lead_id={$lead->id}")->assertOk();
    expect($byLead->json('data'))->toHaveCount(2);

    $upcomingOnly = $this->getJson("/api/admissions/interviews?lead_id={$lead->id}&upcoming=1")->assertOk();
    expect($upcomingOnly->json('data'))->toHaveCount(1)
        ->and($upcomingOnly->json('data.0.id'))->toBe($upcoming->id);
});

it('updates an interview status, notes and reschedules it', function () {
    actingAsTenantUser();
    $interview = Interview::factory()->create();
    $newDate = now()->addWeek();

    $this->putJson("/api/admissions/interviews/{$interview->id}", [
        'status' => InterviewStatus::Done->value,
        'notes' => 'Buena entrevista',
        'scheduled_at' => $newDate->toDateTimeString(),
    ])->assertOk()
        ->assertJsonPath('data.status', InterviewStatus::Done->value)
        ->assertJsonPath('data.notes', 'Buena entrevista');

    expect($interview->fresh()->scheduled_at->toDateString())->toBe($newDate->toDateString());
});

it('rejects an invalid interview status', function () {
    actingAsTenantUser();
    $interview = Interview::factory()->create();

    $this->putJson("/api/admissions/interviews/{$interview->id}", [
        'status' => 'pending',
    ])->assertUnprocessable()->assertJsonValidationErrors(['status']);
});

it('returns 404 for cross-tenant interview operations', function () {
    actingAsTenantUser();
    $other = otherTenantUser();

    $foreignLead = Lead::factory()->create(['tenant_id' => $other->tenant_id]);
    $foreignInterview = Interview::factory()->create([
        'tenant_id' => $other->tenant_id,
        'lead_id' => $foreignLead->id,
    ]);

    $this->postJson("/api/admissions/leads/{$foreignLead->id}/interviews", [
        'scheduled_at' => now()->addDay()->toDateTimeString(),
    ])->assertNotFound();

    $this->putJson("/api/admissions/interviews/{$foreignInterview->id}", [
        'notes' => 'hack',
    ])->assertNotFound();
});
