<?php

use App\Models\Assignment;
use App\Models\GradeEntry;
use App\Models\SchoolEvent;
use App\Models\Student;
use App\Models\Subject;

it('manages subjects and soft-deactivates ones with grades', function () {
    actingAsTenantUser();

    $id = $this->postJson('/api/academics/subjects', ['name' => 'Matemáticas', 'level' => 'primaria'])
        ->assertCreated()
        ->json('data.id');

    $this->putJson("/api/academics/subjects/{$id}", ['grade' => '3'])->assertOk();

    GradeEntry::factory()->create([
        'subject_id' => $id,
        'student_id' => Student::factory()->create()->id,
    ]);

    $this->deleteJson("/api/academics/subjects/{$id}")->assertNoContent();

    expect(Subject::query()->find($id)->active)->toBeFalse();
});

it('forbids teachers from managing subjects', function () {
    actingAsTenantUser('teacher');

    $this->postJson('/api/academics/subjects', ['name' => 'Física', 'level' => 'secundaria'])
        ->assertForbidden();
});

it('manages assignments with filters', function () {
    actingAsTenantUser();

    $this->postJson('/api/academics/assignments', [
        'title' => 'Maqueta del sistema solar',
        'level' => 'primaria',
        'grade' => '3',
        'due_date' => now()->addDays(5)->toDateString(),
    ])->assertCreated();

    Assignment::factory()->create(['level' => 'secundaria', 'due_date' => now()->subDays(10)->toDateString()]);

    $this->getJson('/api/academics/assignments?level=primaria')->assertOk()->assertJsonCount(1, 'data');
    $this->getJson('/api/academics/assignments?upcoming=1')->assertOk()->assertJsonCount(1, 'data');
});

it('manages school events within a date range', function () {
    actingAsTenantUser();

    $this->postJson('/api/academics/events', [
        'title' => 'Junta de padres',
        'type' => 'evento',
        'starts_on' => '2026-06-20',
    ])->assertCreated();

    $this->postJson('/api/academics/events', [
        'title' => 'Suspensión de labores',
        'type' => 'suspension',
        'starts_on' => '2026-09-16',
    ])->assertCreated();

    $this->getJson('/api/academics/events?from=2026-06-01&to=2026-06-30')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.title', 'Junta de padres');

    $this->postJson('/api/academics/events', [
        'title' => 'x', 'type' => 'evento', 'starts_on' => '2026-06-20', 'ends_on' => '2026-06-10',
    ])->assertStatus(422);
});

it('blocks cross-tenant access to subjects, assignments and events', function () {
    actingAsTenantUser();
    $other = otherTenantUser();

    $subject = Subject::withoutGlobalScopes()->create([
        'tenant_id' => $other->tenant_id, 'name' => 'Ajena', 'level' => 'primaria', 'active' => true,
    ]);
    $assignment = Assignment::withoutGlobalScopes()->create([
        'tenant_id' => $other->tenant_id, 'title' => 'Ajena', 'level' => 'primaria',
        'due_date' => now()->toDateString(),
    ]);
    $event = SchoolEvent::withoutGlobalScopes()->create([
        'tenant_id' => $other->tenant_id, 'title' => 'Ajena', 'type' => 'aviso',
        'starts_on' => now()->toDateString(), 'audience' => 'all',
    ]);

    $this->putJson("/api/academics/subjects/{$subject->id}", ['name' => 'Hack'])->assertNotFound();
    $this->putJson("/api/academics/assignments/{$assignment->id}", ['title' => 'Hack'])->assertNotFound();
    $this->deleteJson("/api/academics/events/{$event->id}")->assertNotFound();
    $this->getJson('/api/academics/subjects')->assertOk()->assertJsonCount(0, 'data');
    $this->getJson('/api/academics/events')->assertOk()->assertJsonCount(0, 'data');
});
