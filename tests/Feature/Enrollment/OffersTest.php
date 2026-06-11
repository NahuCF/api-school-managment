<?php

use App\Enums\OfferStatus;
use App\Enums\StudentLevel;
use App\Enums\StudentStatus;
use App\Models\EnrollmentCampaign;
use App\Models\EnrollmentOffer;
use App\Models\Family;
use App\Models\Student;

it('creates offers only for matching active students', function () {
    actingAsTenantUser();
    $other = otherTenantUser();

    $campaign = EnrollmentCampaign::factory()->create();

    $primaria = Student::factory()->count(2)->create(['level' => StudentLevel::Primaria->value]);
    Student::factory()->create([
        'level' => StudentLevel::Primaria->value,
        'status' => StudentStatus::Inactive->value,
    ]);
    Student::factory()->create(['level' => StudentLevel::Secundaria->value]);
    Student::factory()->create([
        'tenant_id' => $other->tenant_id,
        'family_id' => Family::factory()->create(['tenant_id' => $other->tenant_id])->id,
        'level' => StudentLevel::Primaria->value,
    ]);

    $this->postJson("/api/enrollment/campaigns/{$campaign->id}/offers", [
        'level' => StudentLevel::Primaria->value,
    ])->assertOk()->assertJsonPath('data.created', 2);

    $offers = EnrollmentOffer::query()->where('enrollment_campaign_id', $campaign->id)->get();
    expect($offers)->toHaveCount(2)
        ->and($offers->pluck('student_id')->sort()->values()->all())
        ->toBe($primaria->pluck('id')->sort()->values()->all())
        ->and($offers->every(fn ($offer) => $offer->status === OfferStatus::Invited->value && strlen($offer->token) === 40))
        ->toBeTrue();
});

it('does not duplicate offers on re-run', function () {
    actingAsTenantUser();
    $campaign = EnrollmentCampaign::factory()->create();
    Student::factory()->count(2)->create(['level' => StudentLevel::Primaria->value]);

    $this->postJson("/api/enrollment/campaigns/{$campaign->id}/offers", [
        'level' => StudentLevel::Primaria->value,
    ])->assertOk()->assertJsonPath('data.created', 2);

    $this->postJson("/api/enrollment/campaigns/{$campaign->id}/offers", [
        'level' => StudentLevel::Primaria->value,
    ])->assertOk()->assertJsonPath('data.created', 0);

    expect(EnrollmentOffer::query()->count())->toBe(2);
});

it('creates offers for explicit student ids only', function () {
    actingAsTenantUser();
    $campaign = EnrollmentCampaign::factory()->create();
    $students = Student::factory()->count(3)->create();

    $this->postJson("/api/enrollment/campaigns/{$campaign->id}/offers", [
        'student_ids' => [$students[0]->id, $students[2]->id],
    ])->assertOk()->assertJsonPath('data.created', 2);

    expect(EnrollmentOffer::query()->where('student_id', $students[1]->id)->exists())->toBeFalse();
});

it('ignores student ids from another tenant', function () {
    actingAsTenantUser();
    $other = otherTenantUser();
    $campaign = EnrollmentCampaign::factory()->create();
    $foreignStudent = Student::factory()->create([
        'tenant_id' => $other->tenant_id,
        'family_id' => Family::factory()->create(['tenant_id' => $other->tenant_id])->id,
    ]);

    $this->postJson("/api/enrollment/campaigns/{$campaign->id}/offers", [
        'student_ids' => [$foreignStudent->id],
    ])->assertOk()->assertJsonPath('data.created', 0);
});

it('returns the public enrollment url on remind', function () {
    actingAsTenantUser();
    $offer = EnrollmentOffer::factory()->create();

    $this->postJson("/api/enrollment/offers/{$offer->id}/remind")
        ->assertOk()
        ->assertJsonPath('data.url', '/enroll/'.$offer->token);
});

it('returns 404 for cross-tenant offer operations', function () {
    actingAsTenantUser();
    $other = otherTenantUser();

    $foreignCampaign = EnrollmentCampaign::factory()->create(['tenant_id' => $other->tenant_id]);
    $foreignStudent = Student::factory()->create([
        'tenant_id' => $other->tenant_id,
        'family_id' => Family::factory()->create(['tenant_id' => $other->tenant_id])->id,
    ]);
    $foreignOffer = EnrollmentOffer::factory()->create([
        'tenant_id' => $other->tenant_id,
        'enrollment_campaign_id' => $foreignCampaign->id,
        'student_id' => $foreignStudent->id,
    ]);

    $this->postJson("/api/enrollment/campaigns/{$foreignCampaign->id}/offers", [])->assertNotFound();
    $this->postJson("/api/enrollment/offers/{$foreignOffer->id}/remind")->assertNotFound();
});
