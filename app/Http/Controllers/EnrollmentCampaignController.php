<?php

namespace App\Http\Controllers;

use App\Enums\CampaignStatus;
use App\Enums\ConceptKind;
use App\Enums\OfferStatus;
use App\Enums\StudentLevel;
use App\Enums\StudentStatus;
use App\Http\Resources\EnrollmentCampaignResource;
use App\Http\Resources\EnrollmentOfferResource;
use App\Models\ChargeConcept;
use App\Models\EnrollmentCampaign;
use App\Models\EnrollmentOffer;
use App\Models\Student;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class EnrollmentCampaignController extends Controller
{
    public function index(Request $request)
    {
        $input = $request->validate([
            'status' => ['sometimes', Rule::enum(CampaignStatus::class)],
            'cycle' => ['sometimes', 'string', 'max:50'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $campaigns = EnrollmentCampaign::query()
            ->with('concept')
            ->withCount('offers')
            ->when(data_get($input, 'status'), fn ($query, $status) => $query->where('status', $status))
            ->when(data_get($input, 'cycle'), fn ($query, $cycle) => $query->where('cycle', $cycle))
            ->orderByDesc('created_at')
            ->orderBy('id')
            ->paginate((int) data_get($input, 'per_page', 25));

        return EnrollmentCampaignResource::collection($campaigns);
    }

    public function store(Request $request)
    {
        $input = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'cycle' => ['required', 'string', 'max:50'],
            'fee_cents' => ['required', 'integer', 'min:0'],
            'deadline' => ['nullable', 'date'],
            'contract_text' => ['nullable', 'string'],
            'required_documents' => ['sometimes', 'array'],
            'required_documents.*' => ['string', 'max:255'],
        ]);

        $concept = ChargeConcept::query()->firstOrCreate(
            ['kind' => ConceptKind::Inscripcion->value],
            ['name' => 'Inscripción', 'active' => true],
        );

        $campaign = EnrollmentCampaign::query()->create([
            'charge_concept_id' => $concept->id,
            'name' => data_get($input, 'name'),
            'cycle' => data_get($input, 'cycle'),
            'fee_cents' => data_get($input, 'fee_cents'),
            'deadline' => data_get($input, 'deadline'),
            'contract_text' => data_get($input, 'contract_text'),
            'required_documents' => data_get($input, 'required_documents', []),
            'status' => CampaignStatus::Draft->value,
        ]);

        return EnrollmentCampaignResource::make($campaign->load('concept'));
    }

    public function update(Request $request, string $id)
    {
        $campaign = EnrollmentCampaign::query()->findOrFail($id);

        $input = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'cycle' => ['sometimes', 'string', 'max:50'],
            'fee_cents' => ['sometimes', 'integer', 'min:0'],
            'deadline' => ['sometimes', 'nullable', 'date'],
            'contract_text' => ['sometimes', 'nullable', 'string'],
            'required_documents' => ['sometimes', 'array'],
            'required_documents.*' => ['string', 'max:255'],
        ]);

        $campaign->update($input);

        return EnrollmentCampaignResource::make($campaign->load('concept'));
    }

    public function activate(string $id)
    {
        $campaign = EnrollmentCampaign::query()->findOrFail($id);

        $campaign->update(['status' => CampaignStatus::Active->value]);

        return EnrollmentCampaignResource::make($campaign->load('concept'));
    }

    public function close(string $id)
    {
        $campaign = EnrollmentCampaign::query()->findOrFail($id);

        $campaign->update(['status' => CampaignStatus::Closed->value]);

        return EnrollmentCampaignResource::make($campaign->load('concept'));
    }

    public function createOffers(Request $request, string $id)
    {
        $campaign = EnrollmentCampaign::query()->findOrFail($id);

        $input = $request->validate([
            'level' => ['sometimes', Rule::enum(StudentLevel::class)],
            'grade' => ['sometimes', 'string', 'max:20'],
            'student_ids' => ['sometimes', 'array'],
            'student_ids.*' => ['string'],
        ]);

        $alreadyOffered = $campaign->offers()->pluck('student_id');

        $students = Student::query()
            ->where('status', StudentStatus::Active->value)
            ->when(data_get($input, 'level'), fn ($query, $level) => $query->where('level', $level))
            ->when(data_get($input, 'grade'), fn ($query, $grade) => $query->where('grade', $grade))
            ->when(data_get($input, 'student_ids'), fn ($query, $ids) => $query->whereIn('id', $ids))
            ->whereNotIn('id', $alreadyOffered)
            ->get();

        foreach ($students as $student) {
            EnrollmentOffer::query()->create([
                'enrollment_campaign_id' => $campaign->id,
                'student_id' => $student->id,
                'token' => Str::random(40),
                'status' => OfferStatus::Invited->value,
            ]);
        }

        return $this->data(['created' => $students->count()]);
    }

    public function funnel(Request $request, string $id)
    {
        $campaign = EnrollmentCampaign::query()->findOrFail($id);

        $input = $request->validate([
            'status' => ['sometimes', Rule::enum(OfferStatus::class)],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $rawCounts = $campaign->offers()
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $counts = [];

        foreach (OfferStatus::cases() as $status) {
            $counts[$status->value] = (int) $rawCounts->get($status->value, 0);
        }

        $offers = $campaign->offers()
            ->with('student')
            ->when(data_get($input, 'status'), fn ($query, $status) => $query->where('status', $status))
            ->orderBy('created_at')
            ->orderBy('id')
            ->paginate((int) data_get($input, 'per_page', 25));

        return $this->data([
            'counts' => $counts,
            'offers' => EnrollmentOfferResource::collection($offers->getCollection())->resolve(),
            'meta' => [
                'current_page' => $offers->currentPage(),
                'last_page' => $offers->lastPage(),
                'per_page' => $offers->perPage(),
                'total' => $offers->total(),
            ],
        ]);
    }

    public function remind(string $id)
    {
        $offer = EnrollmentOffer::query()->findOrFail($id);

        return $this->data(['url' => '/enroll/'.$offer->token]);
    }
}
