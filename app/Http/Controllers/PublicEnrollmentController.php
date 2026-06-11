<?php

namespace App\Http\Controllers;

use App\Enums\CampaignStatus;
use App\Enums\ChargeStatus;
use App\Enums\OfferStatus;
use App\Models\Charge;
use App\Models\ContractAcceptance;
use App\Models\EnrollmentDocument;
use App\Models\EnrollmentOffer;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PublicEnrollmentController extends Controller
{
    public function __construct(protected TenantContext $context) {}

    public function show(string $token)
    {
        $offer = $this->resolveOffer($token);

        if ($closed = $this->campaignClosed($offer)) {
            return $closed;
        }

        $offer->load(['campaign', 'student']);

        return $this->data([
            'campaign' => [
                'name' => $offer->campaign->name,
                'cycle' => $offer->campaign->cycle,
                'deadline' => $offer->campaign->deadline,
                'fee_cents' => $offer->campaign->fee_cents,
                'contract_text' => $offer->campaign->contract_text,
                'required_documents' => $offer->campaign->required_documents,
            ],
            'student' => [
                'first_name' => $offer->student->first_name,
                'last_name' => $offer->student->last_name,
            ],
            'status' => $offer->status,
        ]);
    }

    public function submitForm(Request $request, string $token)
    {
        $offer = $this->resolveOffer($token);

        if ($closed = $this->campaignClosed($offer)) {
            return $closed;
        }

        if (! in_array($offer->status, [OfferStatus::Invited->value, OfferStatus::FormSubmitted->value], true)) {
            return $this->error('The offer is not in a state that accepts the form.', 'invalid_offer_state');
        }

        $input = $request->validate([
            'form_data' => ['required', 'array'],
            'form_data.guardian_name' => ['required', 'string', 'max:255'],
            'form_data.phone' => ['required', 'string', 'max:30'],
        ]);

        $offer->update([
            'form_data' => data_get($input, 'form_data'),
            'status' => OfferStatus::FormSubmitted->value,
        ]);

        return $this->data(['status' => $offer->status]);
    }

    public function uploadDocument(Request $request, string $token)
    {
        $offer = $this->resolveOffer($token);

        if ($closed = $this->campaignClosed($offer)) {
            return $closed;
        }

        $input = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'file' => ['required', 'file', 'max:5120', 'mimes:pdf,jpg,jpeg,png'],
        ]);

        $path = $request->file('file')->store(
            'enrollment/'.$offer->tenant_id.'/'.$offer->id,
            'local',
        );

        $document = EnrollmentDocument::query()->create([
            'enrollment_offer_id' => $offer->id,
            'name' => data_get($input, 'name'),
            'path' => $path,
        ]);

        return $this->data([
            'id' => $document->id,
            'name' => $document->name,
            'path' => $document->path,
        ]);
    }

    public function acceptContract(Request $request, string $token)
    {
        $offer = $this->resolveOffer($token);

        if ($closed = $this->campaignClosed($offer)) {
            return $closed;
        }

        if (! in_array($offer->status, [OfferStatus::FormSubmitted->value, OfferStatus::DocsPending->value], true)) {
            return $this->error('The contract can only be accepted after submitting the form.', 'invalid_offer_state');
        }

        $input = $request->validate([
            'guardian_name' => ['required', 'string', 'max:255'],
        ]);

        $campaign = $offer->campaign;

        DB::transaction(function () use ($offer, $campaign, $input, $request) {
            ContractAcceptance::query()->create([
                'enrollment_offer_id' => $offer->id,
                'guardian_name' => data_get($input, 'guardian_name'),
                'ip' => $request->ip(),
                'contract_snapshot' => $campaign->contract_text ?? '',
                'accepted_at' => now(),
            ]);

            $charge = Charge::query()->create([
                'student_id' => $offer->student_id,
                'charge_concept_id' => $campaign->charge_concept_id,
                'description' => 'Inscripción '.$campaign->cycle,
                'amount_cents' => $campaign->fee_cents,
                'due_date' => $campaign->deadline ?? today()->addDays(30),
                'status' => ChargeStatus::Pending->value,
            ]);

            $offer->update([
                'status' => OfferStatus::ContractAccepted->value,
                'charge_id' => $charge->id,
            ]);
        });

        return $this->data([
            'status' => $offer->status,
            'charge_id' => $offer->charge_id,
        ]);
    }

    /**
     * Public flow: the offer is looked up by its unguessable token before any
     * tenant is known, so the global scope must be bypassed for this query only.
     */
    protected function resolveOffer(string $token): EnrollmentOffer
    {
        $offer = EnrollmentOffer::withoutGlobalScopes()
            ->where('token', $token)
            ->firstOrFail();

        $this->context->set($offer->tenant);

        return $offer;
    }

    protected function campaignClosed(EnrollmentOffer $offer): ?JsonResponse
    {
        $campaign = $offer->campaign;

        if ($campaign->status !== CampaignStatus::Active->value) {
            return $this->error('The enrollment campaign is not active.', 'campaign_closed');
        }

        if ($campaign->deadline !== null && $campaign->deadline->isBefore(today())) {
            return $this->error('The enrollment campaign deadline has passed.', 'campaign_closed');
        }

        return null;
    }
}
