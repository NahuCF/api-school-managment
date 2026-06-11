<?php

use App\Enums\OfferStatus;
use App\Models\EnrollmentCampaign;
use App\Models\EnrollmentOffer;

it('returns funnel counts per status and the offers list with students', function () {
    actingAsTenantUser();
    $campaign = EnrollmentCampaign::factory()->create();

    EnrollmentOffer::factory()->count(2)->create(['enrollment_campaign_id' => $campaign->id]);
    EnrollmentOffer::factory()->create([
        'enrollment_campaign_id' => $campaign->id,
        'status' => OfferStatus::FormSubmitted->value,
    ]);
    EnrollmentOffer::factory()->create([
        'enrollment_campaign_id' => $campaign->id,
        'status' => OfferStatus::ContractAccepted->value,
    ]);
    EnrollmentOffer::factory()->create(); // other campaign, same tenant

    $response = $this->getJson("/api/enrollment/campaigns/{$campaign->id}/funnel")->assertOk();

    expect($response->json('data.counts'))->toBe([
        OfferStatus::Invited->value => 2,
        OfferStatus::FormSubmitted->value => 1,
        OfferStatus::DocsPending->value => 0,
        OfferStatus::ContractAccepted->value => 1,
        OfferStatus::Paid->value => 0,
        OfferStatus::Completed->value => 0,
        OfferStatus::Declined->value => 0,
    ])->and($response->json('data.offers'))->toHaveCount(4)
        ->and($response->json('data.offers.0.student.first_name'))->not->toBeNull()
        ->and($response->json('data.meta.total'))->toBe(4);
});

it('filters the funnel offers by status', function () {
    actingAsTenantUser();
    $campaign = EnrollmentCampaign::factory()->create();

    EnrollmentOffer::factory()->create(['enrollment_campaign_id' => $campaign->id]);
    $submitted = EnrollmentOffer::factory()->create([
        'enrollment_campaign_id' => $campaign->id,
        'status' => OfferStatus::FormSubmitted->value,
    ]);

    $response = $this->getJson("/api/enrollment/campaigns/{$campaign->id}/funnel?status=form_submitted")
        ->assertOk();

    expect($response->json('data.offers'))->toHaveCount(1)
        ->and($response->json('data.offers.0.id'))->toBe($submitted->id)
        ->and($response->json('data.counts.invited'))->toBe(1);
});

it('returns 404 for another tenant campaign funnel', function () {
    actingAsTenantUser();
    $other = otherTenantUser();
    $foreign = EnrollmentCampaign::factory()->create(['tenant_id' => $other->tenant_id]);

    $this->getJson("/api/enrollment/campaigns/{$foreign->id}/funnel")->assertNotFound();
});
