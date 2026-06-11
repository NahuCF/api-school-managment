<?php

use App\Models\AttendanceRecord;
use App\Models\Family;
use App\Models\Student;

it('returns the roster with existing records for a date', function () {
    actingAsTenantUser();
    $a = Student::factory()->create(['level' => 'primaria', 'grade' => '3', 'group' => 'A', 'last_name' => 'Alfa']);
    $b = Student::factory()->create(['level' => 'primaria', 'grade' => '3', 'group' => 'A', 'last_name' => 'Beta']);
    Student::factory()->create(['level' => 'secundaria']);
    AttendanceRecord::factory()->create(['student_id' => $a->id, 'date' => '2026-06-10', 'status' => 'ausente']);

    $this->getJson('/api/academics/attendance?date=2026-06-10&level=primaria&grade=3&group=A')
        ->assertOk()
        ->assertJsonCount(2, 'data.students')
        ->assertJsonPath('data.students.0.record.status', 'ausente')
        ->assertJsonPath('data.students.1.record', null);
});

it('bulk upserts attendance idempotently', function () {
    actingAsTenantUser();
    $student = Student::factory()->create();

    $payload = fn (string $status) => [
        'date' => '2026-06-10',
        'records' => [['student_id' => $student->id, 'status' => $status]],
    ];

    $this->postJson('/api/academics/attendance', $payload('presente'))->assertOk()->assertJsonPath('data.saved', 1);
    $this->postJson('/api/academics/attendance', $payload('retardo'))->assertOk();

    expect(AttendanceRecord::query()->count())->toBe(1)
        ->and(AttendanceRecord::query()->first()->status)->toBe('retardo');
});

it('rejects an invalid status', function () {
    actingAsTenantUser();
    $student = Student::factory()->create();

    $this->postJson('/api/academics/attendance', [
        'date' => '2026-06-10',
        'records' => [['student_id' => $student->id, 'status' => 'volando']],
    ])->assertStatus(422);
});

it('forbids parents from capturing attendance and allows teachers', function () {
    actingAsTenantUser('parent');
    $student = Student::factory()->create();

    $this->postJson('/api/academics/attendance', [
        'date' => '2026-06-10',
        'records' => [['student_id' => $student->id, 'status' => 'presente']],
    ])->assertForbidden();

    actingAsTenantUser('teacher');
    $mine = Student::factory()->create();

    $this->postJson('/api/academics/attendance', [
        'date' => '2026-06-10',
        'records' => [['student_id' => $mine->id, 'status' => 'presente']],
    ])->assertOk();
});

it('skips students of other tenants in bulk capture', function () {
    actingAsTenantUser();
    $mine = Student::factory()->create();
    $other = otherTenantUser();
    $foreign = Student::withoutGlobalScopes()->create([
        'tenant_id' => $other->tenant_id,
        'family_id' => Family::withoutGlobalScopes()->create([
            'tenant_id' => $other->tenant_id, 'name' => 'Ajena',
        ])->id,
        'first_name' => 'X', 'last_name' => 'Y', 'level' => 'primaria', 'status' => 'active',
    ]);

    $this->postJson('/api/academics/attendance', [
        'date' => '2026-06-10',
        'records' => [
            ['student_id' => $mine->id, 'status' => 'presente'],
            ['student_id' => $foreign->id, 'status' => 'presente'],
        ],
    ])->assertOk()->assertJsonPath('data.saved', 1);

    expect(AttendanceRecord::withoutGlobalScopes()->where('student_id', $foreign->id)->exists())->toBeFalse();
});

it('returns student history with summary', function () {
    actingAsTenantUser();
    $student = Student::factory()->create();
    AttendanceRecord::factory()->create(['student_id' => $student->id, 'date' => '2026-06-08', 'status' => 'presente']);
    AttendanceRecord::factory()->create(['student_id' => $student->id, 'date' => '2026-06-09', 'status' => 'presente']);
    AttendanceRecord::factory()->create(['student_id' => $student->id, 'date' => '2026-06-10', 'status' => 'ausente']);

    $this->getJson("/api/academics/students/{$student->id}/attendance?from=2026-06-01&to=2026-06-30")
        ->assertOk()
        ->assertJsonPath('data.summary.presente', 2)
        ->assertJsonPath('data.summary.ausente', 1)
        ->assertJsonCount(3, 'data.records');
});

it('blocks history of another tenants student', function () {
    actingAsTenantUser();
    $other = otherTenantUser();
    $foreign = Student::withoutGlobalScopes()->create([
        'tenant_id' => $other->tenant_id,
        'family_id' => Family::withoutGlobalScopes()->create([
            'tenant_id' => $other->tenant_id, 'name' => 'Ajena',
        ])->id,
        'first_name' => 'X', 'last_name' => 'Y', 'level' => 'primaria', 'status' => 'active',
    ]);

    $this->getJson("/api/academics/students/{$foreign->id}/attendance")->assertNotFound();
});
