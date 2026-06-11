<?php

namespace App\Http\Controllers;

use App\Enums\InterviewStatus;
use App\Http\Resources\InterviewResource;
use App\Models\Interview;
use App\Models\Lead;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class InterviewController extends Controller
{
    public function index(Request $request)
    {
        $input = $request->validate([
            'lead_id' => ['sometimes', 'string'],
            'upcoming' => ['sometimes', 'boolean'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $interviews = Interview::query()
            ->with('lead')
            ->when(data_get($input, 'lead_id'), fn ($query, $leadId) => $query->where('lead_id', $leadId))
            ->when($request->boolean('upcoming'), fn ($query) => $query
                ->where('scheduled_at', '>=', now())
                ->where('status', InterviewStatus::Scheduled->value))
            ->orderBy('scheduled_at')
            ->orderBy('id')
            ->paginate((int) data_get($input, 'per_page', 25));

        return InterviewResource::collection($interviews);
    }

    public function store(Request $request, string $leadId)
    {
        $lead = Lead::query()->findOrFail($leadId);

        $input = $request->validate([
            'scheduled_at' => ['required', 'date'],
            'location' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string'],
        ]);

        $interview = Interview::query()->create([
            'lead_id' => $lead->id,
            'scheduled_at' => data_get($input, 'scheduled_at'),
            'location' => data_get($input, 'location'),
            'notes' => data_get($input, 'notes'),
            'status' => InterviewStatus::Scheduled->value,
        ]);

        return InterviewResource::make($interview->load('lead'));
    }

    public function update(Request $request, string $id)
    {
        $interview = Interview::query()->findOrFail($id);

        $input = $request->validate([
            'scheduled_at' => ['sometimes', 'date'],
            'location' => ['sometimes', 'nullable', 'string', 'max:255'],
            'status' => ['sometimes', Rule::enum(InterviewStatus::class)],
            'notes' => ['sometimes', 'nullable', 'string'],
        ]);

        $interview->update($input);

        return InterviewResource::make($interview->load('lead'));
    }
}
