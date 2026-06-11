<?php

namespace App\Http\Controllers;

use App\Enums\LeadStatus;
use App\Enums\StudentLevel;
use App\Http\Resources\LeadResource;
use App\Models\Lead;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class LeadController extends Controller
{
    public function index(Request $request)
    {
        $input = $request->validate([
            'status' => ['sometimes', Rule::enum(LeadStatus::class)],
            'level' => ['sometimes', Rule::enum(StudentLevel::class)],
            'q' => ['sometimes', 'string', 'max:255'],
            'board' => ['sometimes', 'boolean'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $query = Lead::query()
            ->when(data_get($input, 'status'), fn ($query, $status) => $query->where('status', $status))
            ->when(data_get($input, 'level'), fn ($query, $level) => $query->where('level', $level))
            ->when(data_get($input, 'q'), fn ($query, $term) => $query->where(fn ($where) => $where
                ->where('contact_name', 'ilike', "%{$term}%")
                ->orWhere('student_name', 'ilike', "%{$term}%")))
            ->orderByDesc('created_at')
            ->orderBy('id');

        if ($request->boolean('board')) {
            $leads = $query->get()->groupBy('status');

            $board = [];

            foreach (LeadStatus::cases() as $status) {
                $board[$status->value] = LeadResource::collection(
                    $leads->get($status->value, collect())->values()
                )->resolve();
            }

            return $this->data($board);
        }

        return LeadResource::collection($query->paginate((int) data_get($input, 'per_page', 25)));
    }

    public function store(Request $request)
    {
        $input = $request->validate([
            'contact_name' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'],
            'student_name' => ['nullable', 'string', 'max:255'],
            'level' => ['nullable', Rule::enum(StudentLevel::class)],
            'grade' => ['nullable', 'string', 'max:20'],
            'source' => ['nullable', 'string', 'max:100'],
            'status' => ['sometimes', Rule::enum(LeadStatus::class)],
            'notes' => ['nullable', 'string'],
            'assigned_to' => ['nullable', 'string'],
        ]);

        $assignedTo = data_get($input, 'assigned_to');

        if ($assignedTo !== null && ! User::query()->whereKey($assignedTo)->exists()) {
            return $this->error('Assigned user not found.', 'user_not_found', 404);
        }

        $lead = Lead::query()->create([
            ...$input,
            'status' => data_get($input, 'status', LeadStatus::Nuevo->value),
        ]);

        return LeadResource::make($lead);
    }

    public function update(Request $request, string $id)
    {
        $lead = Lead::query()->findOrFail($id);

        $input = $request->validate([
            'contact_name' => ['sometimes', 'string', 'max:255'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:30'],
            'email' => ['sometimes', 'nullable', 'email', 'max:255'],
            'student_name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'level' => ['sometimes', 'nullable', Rule::enum(StudentLevel::class)],
            'grade' => ['sometimes', 'nullable', 'string', 'max:20'],
            'source' => ['sometimes', 'nullable', 'string', 'max:100'],
            'status' => ['sometimes', Rule::enum(LeadStatus::class)],
            'notes' => ['sometimes', 'nullable', 'string'],
            'assigned_to' => ['sometimes', 'nullable', 'string'],
        ]);

        $assignedTo = data_get($input, 'assigned_to');

        if ($assignedTo !== null && ! User::query()->whereKey($assignedTo)->exists()) {
            return $this->error('Assigned user not found.', 'user_not_found', 404);
        }

        $lead->update($input);

        return LeadResource::make($lead);
    }

    public function destroy(string $id)
    {
        Lead::query()->findOrFail($id)->delete();

        return response()->noContent();
    }

    public function status(Request $request, string $id)
    {
        $lead = Lead::query()->findOrFail($id);

        $input = $request->validate([
            'status' => ['required', Rule::enum(LeadStatus::class)],
        ]);

        $lead->update(['status' => data_get($input, 'status')]);

        return LeadResource::make($lead);
    }
}
