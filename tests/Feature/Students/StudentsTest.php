<?php

use App\Models\AuthorizedPickup;
use App\Models\Family;
use App\Models\Guardian;
use App\Models\Student;

it('lists students with filters', function () {
    actingAsTenantUser();
    Student::factory()->create(['first_name' => 'Valeria', 'level' => 'primaria']);
    Student::factory()->create(['first_name' => 'Diego', 'level' => 'secundaria']);

    $this->getJson('/api/students?level=primaria')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.first_name', 'Valeria');

    $this->getJson('/api/students?q=dieg')
        ->assertOk()
        ->assertJsonCount(1, 'data');
});

it('does not list students of other tenants', function () {
    actingAsTenantUser();
    Student::factory()->create();

    $other = otherTenantUser();
    Student::withoutGlobalScopes()->create([
        'tenant_id' => $other->tenant_id,
        'family_id' => Family::withoutGlobalScopes()->create([
            'tenant_id' => $other->tenant_id,
            'name' => 'Familia Ajena',
        ])->id,
        'first_name' => 'Otro',
        'last_name' => 'Colegio',
        'level' => 'primaria',
        'status' => 'active',
    ]);

    $this->getJson('/api/students')->assertOk()->assertJsonCount(1, 'data');
});

it('creates a student with a new family', function () {
    actingAsTenantUser();

    $this->postJson('/api/students', [
        'family_name' => 'Familia Nueva',
        'first_name' => 'Ana',
        'last_name' => 'Nueva García',
        'curp' => 'aaaa010101hdfrrn01',
        'level' => 'primaria',
        'grade' => '3',
    ])->assertCreated()
        ->assertJsonPath('data.curp', 'AAAA010101HDFRRN01')
        ->assertJsonPath('data.family.name', 'Familia Nueva');

    expect(Family::query()->where('name', 'Familia Nueva')->exists())->toBeTrue();
});

it('rejects creating a student into another tenants family', function () {
    actingAsTenantUser();
    $other = otherTenantUser();
    $foreignFamily = Family::withoutGlobalScopes()->create([
        'tenant_id' => $other->tenant_id,
        'name' => 'Familia Ajena',
    ]);

    $this->postJson('/api/students', [
        'family_id' => $foreignFamily->id,
        'first_name' => 'Ana',
        'last_name' => 'Intrusa',
        'level' => 'primaria',
    ])->assertNotFound();
});

it('shows a student with guardians, pickups and incidents', function () {
    $user = actingAsTenantUser();
    $student = Student::factory()->create();
    $guardian = Guardian::factory()->create(['family_id' => $student->family_id]);
    $guardian->students()->attach($student->id, ['kinship' => 'padre', 'pickup_authorized' => true]);

    $this->postJson("/api/students/{$student->id}/pickups", ['name' => 'Abuela Rosa', 'relationship' => 'abuela'])
        ->assertCreated();

    $this->postJson("/api/students/{$student->id}/incidents", [
        'type' => 'incident',
        'severity' => 'minor',
        'title' => 'Caída en el patio',
        'parent_visible' => true,
    ])->assertCreated();

    $this->getJson("/api/students/{$student->id}")
        ->assertOk()
        ->assertJsonPath('data.guardians.0.kinship', 'padre')
        ->assertJsonPath('data.authorized_pickups.0.name', 'Abuela Rosa')
        ->assertJsonPath('data.incidents.0.title', 'Caída en el patio');
});

it('blocks access to another tenants student detail', function () {
    actingAsTenantUser();
    $other = otherTenantUser();
    $foreign = Student::withoutGlobalScopes()->create([
        'tenant_id' => $other->tenant_id,
        'family_id' => Family::withoutGlobalScopes()->create([
            'tenant_id' => $other->tenant_id,
            'name' => 'Familia Ajena',
        ])->id,
        'first_name' => 'Otro',
        'last_name' => 'Colegio',
        'level' => 'primaria',
        'status' => 'active',
    ]);

    $this->getJson("/api/students/{$foreign->id}")->assertNotFound();
    $this->putJson("/api/students/{$foreign->id}", ['first_name' => 'Hack'])->assertNotFound();
    $this->postJson("/api/students/{$foreign->id}/incidents", [
        'type' => 'incident', 'severity' => 'minor', 'title' => 'x',
    ])->assertNotFound();
});

it('updates a student and deactivates a pickup', function () {
    actingAsTenantUser();
    $student = Student::factory()->create();

    $this->putJson("/api/students/{$student->id}", ['status' => 'inactive'])
        ->assertOk()
        ->assertJsonPath('data.status', 'inactive');

    $pickup = $this->postJson("/api/students/{$student->id}/pickups", ['name' => 'Tío Juan'])
        ->json('data.id');

    $this->deleteJson("/api/pickups/{$pickup}")->assertNoContent();

    expect(AuthorizedPickup::query()->find($pickup)->active)->toBeFalse();
});

it('creates and updates guardians and attaches students', function () {
    actingAsTenantUser();
    $student = Student::factory()->create();

    $guardianId = $this->postJson('/api/guardians', [
        'family_id' => $student->family_id,
        'name' => 'Laura Madre',
        'phone' => '5215512345678',
        'rfc' => 'lamx800101abc',
        'student_ids' => [$student->id],
        'kinship' => 'madre',
    ])->assertCreated()
        ->assertJsonPath('data.rfc', 'LAMX800101ABC')
        ->json('data.id');

    $this->putJson("/api/guardians/{$guardianId}", ['email' => 'laura@example.com'])
        ->assertOk()
        ->assertJsonPath('data.email', 'laura@example.com');

    $sibling = Student::factory()->create(['family_id' => $student->family_id]);

    $this->postJson("/api/guardians/{$guardianId}/students", [
        'student_id' => $sibling->id,
        'kinship' => 'madre',
    ])->assertOk();

    expect(Guardian::query()->find($guardianId)->students()->count())->toBe(2);
});

it('lists families with student counts', function () {
    actingAsTenantUser();
    $student = Student::factory()->create();
    Guardian::factory()->create(['family_id' => $student->family_id]);

    $this->getJson('/api/families')
        ->assertOk()
        ->assertJsonPath('data.total', 1)
        ->assertJsonPath('data.items.0.students_count', 1);
});
