<?php

use App\Enums\CampaignStatus;
use App\Enums\ChargeStatus;
use App\Enums\ConceptKind;
use App\Enums\OfferStatus;
use App\Models\Charge;
use App\Models\ChargeConcept;
use App\Models\ContractAcceptance;
use App\Models\EnrollmentCampaign;
use App\Models\EnrollmentDocument;
use App\Models\EnrollmentOffer;
use App\Models\Tenant;
use App\Support\TenantContext;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

function makePublicOffer(array $campaignAttributes = [], array $offerAttributes = []): EnrollmentOffer
{
    $tenant = Tenant::factory()->create();
    app(TenantContext::class)->set($tenant);

    $concept = ChargeConcept::factory()->create([
        'kind' => ConceptKind::Inscripcion->value,
        'name' => 'Inscripción',
    ]);

    $campaign = EnrollmentCampaign::factory()->create(array_merge([
        'charge_concept_id' => $concept->id,
        'status' => CampaignStatus::Active->value,
    ], $campaignAttributes));

    $offer = EnrollmentOffer::factory()->create(array_merge([
        'enrollment_campaign_id' => $campaign->id,
    ], $offerAttributes));

    // The public flow must resolve the tenant from the token by itself.
    app(TenantContext::class)->clear();

    return $offer;
}

it('completes the full public enrollment flow', function () {
    Storage::fake('local');
    $offer = makePublicOffer([
        'fee_cents' => 750000,
        'cycle' => '2026-2027',
        'contract_text' => 'Contrato de inscripción ciclo 2026-2027.',
        'required_documents' => ['CURP'],
    ]);

    // 1. Public landing.
    $show = $this->getJson("/api/enroll/{$offer->token}")->assertOk();
    expect($show->json('data.campaign.fee_cents'))->toBe(750000)
        ->and($show->json('data.campaign.cycle'))->toBe('2026-2027')
        ->and($show->json('data.campaign.required_documents'))->toBe(['CURP'])
        ->and($show->json('data.student.first_name'))->not->toBeNull()
        ->and($show->json('data.status'))->toBe(OfferStatus::Invited->value);

    // 2. Submit the form.
    $this->postJson("/api/enroll/{$offer->token}/form", [
        'form_data' => ['guardian_name' => 'Rosa Martínez', 'phone' => '528110001111', 'address' => 'Calle 1'],
    ])->assertOk()->assertJsonPath('data.status', OfferStatus::FormSubmitted->value);

    expect($offer->fresh()->form_data['guardian_name'])->toBe('Rosa Martínez');

    // 3. Upload a document.
    $this->post("/api/enroll/{$offer->token}/documents", [
        'name' => 'CURP',
        'file' => UploadedFile::fake()->create('curp.pdf', 200, 'application/pdf'),
    ], ['Accept' => 'application/json'])->assertOk();

    $document = EnrollmentDocument::withoutGlobalScopes()->where('enrollment_offer_id', $offer->id)->sole();
    expect($document->name)->toBe('CURP')
        ->and($document->path)->toStartWith("enrollment/{$offer->tenant_id}/{$offer->id}/");
    Storage::disk('local')->assertExists($document->path);

    // 4. Accept the contract.
    $this->postJson("/api/enroll/{$offer->token}/accept-contract", [
        'guardian_name' => 'Rosa Martínez',
    ])->assertOk()->assertJsonPath('data.status', OfferStatus::ContractAccepted->value);

    $offer->refresh();
    $campaign = $offer->campaign()->withoutGlobalScopes()->first();

    $acceptance = ContractAcceptance::withoutGlobalScopes()->where('enrollment_offer_id', $offer->id)->sole();
    expect($acceptance->guardian_name)->toBe('Rosa Martínez')
        ->and($acceptance->contract_snapshot)->toBe('Contrato de inscripción ciclo 2026-2027.')
        ->and($acceptance->ip)->not->toBeNull()
        ->and($acceptance->accepted_at)->not->toBeNull();

    $charge = Charge::withoutGlobalScopes()->where('id', $offer->charge_id)->sole();
    expect($charge->amount_cents)->toBe(750000)
        ->and($charge->charge_concept_id)->toBe($campaign->charge_concept_id)
        ->and($charge->student_id)->toBe($offer->student_id)
        ->and($charge->description)->toBe('Inscripción 2026-2027')
        ->and($charge->status)->toBe(ChargeStatus::Pending->value)
        ->and($charge->due_date->toDateString())->toBe($campaign->deadline->toDateString())
        ->and($charge->tenant_id)->toBe($offer->tenant_id);
});

it('uses today plus 30 days as due date when the campaign has no deadline', function () {
    $offer = makePublicOffer(['deadline' => null], ['status' => OfferStatus::FormSubmitted->value]);

    $this->postJson("/api/enroll/{$offer->token}/accept-contract", [
        'guardian_name' => 'Luis Pérez',
    ])->assertOk();

    $charge = Charge::withoutGlobalScopes()->where('id', $offer->fresh()->charge_id)->sole();
    expect($charge->due_date->toDateString())->toBe(today()->addDays(30)->toDateString());
});

it('returns 404 for an unknown token', function () {
    $this->getJson('/api/enroll/'.str_repeat('x', 40))->assertNotFound();
});

it('rejects a closed campaign', function () {
    $offer = makePublicOffer(['status' => CampaignStatus::Closed->value]);

    $this->getJson("/api/enroll/{$offer->token}")
        ->assertUnprocessable()
        ->assertJsonPath('message_code', 'campaign_closed');

    $this->postJson("/api/enroll/{$offer->token}/form", [
        'form_data' => ['guardian_name' => 'X', 'phone' => '1'],
    ])->assertUnprocessable()->assertJsonPath('message_code', 'campaign_closed');
});

it('rejects a campaign past its deadline', function () {
    $offer = makePublicOffer(['deadline' => now()->subDay()->toDateString()]);

    $this->getJson("/api/enroll/{$offer->token}")
        ->assertUnprocessable()
        ->assertJsonPath('message_code', 'campaign_closed');
});

it('rejects accepting the contract before submitting the form', function () {
    $offer = makePublicOffer();

    $this->postJson("/api/enroll/{$offer->token}/accept-contract", [
        'guardian_name' => 'Rosa Martínez',
    ])->assertUnprocessable()->assertJsonPath('message_code', 'invalid_offer_state');

    expect(Charge::withoutGlobalScopes()->count())->toBe(0)
        ->and($offer->fresh()->status)->toBe(OfferStatus::Invited->value);
});

it('rejects the form once the contract is accepted', function () {
    $offer = makePublicOffer([], ['status' => OfferStatus::ContractAccepted->value]);

    $this->postJson("/api/enroll/{$offer->token}/form", [
        'form_data' => ['guardian_name' => 'X', 'phone' => '528100000000'],
    ])->assertUnprocessable()->assertJsonPath('message_code', 'invalid_offer_state');
});

it('validates the form payload', function () {
    $offer = makePublicOffer();

    $this->postJson("/api/enroll/{$offer->token}/form", [
        'form_data' => ['phone' => '528100000000'],
    ])->assertUnprocessable()->assertJsonValidationErrors(['form_data.guardian_name']);
});

it('rejects disallowed document types', function () {
    Storage::fake('local');
    $offer = makePublicOffer();

    $this->post("/api/enroll/{$offer->token}/documents", [
        'name' => 'CURP',
        'file' => UploadedFile::fake()->create('virus.exe', 100, 'application/octet-stream'),
    ], ['Accept' => 'application/json'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['file']);

    expect(EnrollmentDocument::withoutGlobalScopes()->count())->toBe(0);
});

it('rejects documents over 5MB', function () {
    Storage::fake('local');
    $offer = makePublicOffer();

    $this->post("/api/enroll/{$offer->token}/documents", [
        'name' => 'CURP',
        'file' => UploadedFile::fake()->create('big.pdf', 6000, 'application/pdf'),
    ], ['Accept' => 'application/json'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['file']);
});
