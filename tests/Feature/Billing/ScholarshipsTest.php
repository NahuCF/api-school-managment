<?php

use App\Enums\ScholarshipKind;
use App\Enums\ScholarshipType;
use App\Models\Family;
use App\Models\Scholarship;
use App\Models\Student;

it('lists scholarships and filters by student', function () {
    actingAsTenantUser();
    $other = otherTenantUser();

    $student = Student::factory()->create();
    Scholarship::factory()->create(['student_id' => $student->id]);
    Scholarship::factory()->create();

    $otherStudent = Student::factory()->create([
        'tenant_id' => $other->tenant_id,
        'family_id' => Family::factory()->create(['tenant_id' => $other->tenant_id])->id,
    ]);
    Scholarship::factory()->create(['tenant_id' => $other->tenant_id, 'student_id' => $otherStudent->id]);

    $all = $this->getJson('/api/billing/scholarships')->assertOk();
    expect($all->json('data'))->toHaveCount(2);

    $filtered = $this->getJson("/api/billing/scholarships?student_id={$student->id}")->assertOk();
    expect($filtered->json('data'))->toHaveCount(1)
        ->and($filtered->json('data.0.student_id'))->toBe($student->id);
});

it('creates a percent scholarship in basis points', function () {
    actingAsTenantUser();
    $student = Student::factory()->create();

    $this->postJson('/api/billing/scholarships', [
        'student_id' => $student->id,
        'kind' => ScholarshipKind::Beca->value,
        'type' => ScholarshipType::Percent->value,
        'value' => 2500,
        'reason' => 'Beca académica',
    ])->assertCreated()
        ->assertJsonPath('data.type', ScholarshipType::Percent->value)
        ->assertJsonPath('data.value', 2500)
        ->assertJsonPath('data.charge_concept_id', null);
});

it('rejects a percent scholarship above 10000 basis points', function () {
    actingAsTenantUser();
    $student = Student::factory()->create();

    $this->postJson('/api/billing/scholarships', [
        'student_id' => $student->id,
        'kind' => ScholarshipKind::Beca->value,
        'type' => ScholarshipType::Percent->value,
        'value' => 10001,
    ])->assertUnprocessable()
        ->assertJsonPath('message_code', 'scholarship_value_exceeds_max');
});

it('allows a fixed scholarship above 10000 because it is cents', function () {
    actingAsTenantUser();
    $student = Student::factory()->create();

    $this->postJson('/api/billing/scholarships', [
        'student_id' => $student->id,
        'kind' => ScholarshipKind::Hermanos->value,
        'type' => ScholarshipType::Fixed->value,
        'value' => 150000,
    ])->assertCreated()->assertJsonPath('data.value', 150000);
});

it('rejects a student from another tenant', function () {
    actingAsTenantUser();
    $other = otherTenantUser();
    $otherStudent = Student::factory()->create([
        'tenant_id' => $other->tenant_id,
        'family_id' => Family::factory()->create(['tenant_id' => $other->tenant_id])->id,
    ]);

    $this->postJson('/api/billing/scholarships', [
        'student_id' => $otherStudent->id,
        'kind' => ScholarshipKind::Beca->value,
        'type' => ScholarshipType::Percent->value,
        'value' => 2500,
    ])->assertNotFound()->assertJsonPath('message_code', 'student_not_found');
});

it('updates a scholarship', function () {
    actingAsTenantUser();
    $scholarship = Scholarship::factory()->create(['value' => 2000]);

    $this->putJson("/api/billing/scholarships/{$scholarship->id}", ['value' => 3000, 'active' => false])
        ->assertOk()
        ->assertJsonPath('data.value', 3000)
        ->assertJsonPath('data.active', false);
});

it('rejects an update pushing a percent scholarship above the cap', function () {
    actingAsTenantUser();
    $scholarship = Scholarship::factory()->create(['type' => ScholarshipType::Percent->value, 'value' => 2000]);

    $this->putJson("/api/billing/scholarships/{$scholarship->id}", ['value' => 12000])
        ->assertUnprocessable()
        ->assertJsonPath('message_code', 'scholarship_value_exceeds_max');
});

it('cannot update another tenant scholarship', function () {
    actingAsTenantUser();
    $other = otherTenantUser();
    $otherStudent = Student::factory()->create([
        'tenant_id' => $other->tenant_id,
        'family_id' => Family::factory()->create(['tenant_id' => $other->tenant_id])->id,
    ]);
    $scholarship = Scholarship::factory()->create(['tenant_id' => $other->tenant_id, 'student_id' => $otherStudent->id]);

    $this->putJson("/api/billing/scholarships/{$scholarship->id}", ['value' => 1])->assertNotFound();
});

it('deletes a scholarship', function () {
    actingAsTenantUser();
    $scholarship = Scholarship::factory()->create();

    $this->deleteJson("/api/billing/scholarships/{$scholarship->id}")->assertNoContent();

    $this->assertDatabaseMissing('scholarships', ['id' => $scholarship->id]);
});

it('cannot delete another tenant scholarship', function () {
    actingAsTenantUser();
    $other = otherTenantUser();
    $otherStudent = Student::factory()->create([
        'tenant_id' => $other->tenant_id,
        'family_id' => Family::factory()->create(['tenant_id' => $other->tenant_id])->id,
    ]);
    $scholarship = Scholarship::factory()->create(['tenant_id' => $other->tenant_id, 'student_id' => $otherStudent->id]);

    $this->deleteJson("/api/billing/scholarships/{$scholarship->id}")->assertNotFound();

    $this->assertDatabaseHas('scholarships', ['id' => $scholarship->id]);
});
