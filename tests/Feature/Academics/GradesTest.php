<?php

use App\Models\AttendanceRecord;
use App\Models\Family;
use App\Models\GradeEntry;
use App\Models\Student;
use App\Models\Subject;

it('upserts grades and returns the roster', function () {
    actingAsTenantUser();
    $subject = Subject::factory()->create(['level' => 'primaria']);
    $student = Student::factory()->create(['level' => 'primaria']);

    $this->postJson('/api/academics/grades', [
        'subject_id' => $subject->id,
        'term' => 'T1',
        'entries' => [['student_id' => $student->id, 'score' => 85.5, 'comments' => 'Buen avance']],
    ])->assertOk()->assertJsonPath('data.saved', 1);

    $this->postJson('/api/academics/grades', [
        'subject_id' => $subject->id,
        'term' => 'T1',
        'entries' => [['student_id' => $student->id, 'score' => 90]],
    ])->assertOk();

    expect(GradeEntry::query()->count())->toBe(1)
        ->and((float) GradeEntry::query()->first()->score)->toBe(90.0);

    $this->getJson("/api/academics/grades?subject_id={$subject->id}&term=T1")
        ->assertOk()
        ->assertJsonPath('data.students.0.entry.score', '90.00');
});

it('rejects scores out of bounds', function () {
    actingAsTenantUser();
    $subject = Subject::factory()->create();
    $student = Student::factory()->create();

    $this->postJson('/api/academics/grades', [
        'subject_id' => $subject->id,
        'term' => 'T1',
        'entries' => [['student_id' => $student->id, 'score' => 101]],
    ])->assertStatus(422);
});

it('builds a boleta grouped by term with averages and attendance', function () {
    actingAsTenantUser();
    $student = Student::factory()->create();
    $math = Subject::factory()->create(['name' => 'Matemáticas']);
    $spanish = Subject::factory()->create(['name' => 'Español']);

    GradeEntry::factory()->create(['student_id' => $student->id, 'subject_id' => $math->id, 'term' => 'T1', 'score' => 80]);
    GradeEntry::factory()->create(['student_id' => $student->id, 'subject_id' => $spanish->id, 'term' => 'T1', 'score' => 90]);
    GradeEntry::factory()->create(['student_id' => $student->id, 'subject_id' => $math->id, 'term' => 'T2', 'score' => 70]);
    AttendanceRecord::factory()->create(['student_id' => $student->id, 'date' => '2026-06-10', 'status' => 'ausente']);

    $response = $this->getJson("/api/academics/students/{$student->id}/boleta")
        ->assertOk()
        ->assertJsonPath('data.terms.0.term', 'T1')
        ->assertJsonPath('data.terms.0.average', 85)
        ->assertJsonPath('data.terms.1.average', 70)
        ->assertJsonPath('data.attendance.ausente', 1);

    expect($response->json('data.terms.0.subjects'))->toHaveCount(2);
});

it('forbids parents from posting grades', function () {
    actingAsTenantUser('parent');
    $subject = Subject::factory()->create();
    $student = Student::factory()->create();

    $this->postJson('/api/academics/grades', [
        'subject_id' => $subject->id,
        'term' => 'T1',
        'entries' => [['student_id' => $student->id, 'score' => 80]],
    ])->assertForbidden();
});

it('blocks cross-tenant subjects and boletas', function () {
    actingAsTenantUser();
    $other = otherTenantUser();
    $foreignSubject = Subject::withoutGlobalScopes()->create([
        'tenant_id' => $other->tenant_id, 'name' => 'Ajena', 'level' => 'primaria', 'active' => true,
    ]);

    $this->getJson("/api/academics/grades?subject_id={$foreignSubject->id}&term=T1")->assertNotFound();

    $foreignStudent = Student::withoutGlobalScopes()->create([
        'tenant_id' => $other->tenant_id,
        'family_id' => Family::withoutGlobalScopes()->create([
            'tenant_id' => $other->tenant_id, 'name' => 'Ajena',
        ])->id,
        'first_name' => 'X', 'last_name' => 'Y', 'level' => 'primaria', 'status' => 'active',
    ]);

    $this->getJson("/api/academics/students/{$foreignStudent->id}/boleta")->assertNotFound();
});
