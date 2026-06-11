<?php

namespace App\Http\Controllers;

use App\Enums\ScholarshipKind;
use App\Enums\ScholarshipType;
use App\Http\Resources\ScholarshipResource;
use App\Models\ChargeConcept;
use App\Models\Scholarship;
use App\Models\Student;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ScholarshipController extends Controller
{
    public function index(Request $request)
    {
        $input = $request->validate([
            'student_id' => ['sometimes', 'string'],
        ]);

        $scholarships = Scholarship::query()
            ->with('concept')
            ->when(data_get($input, 'student_id'), fn ($query, $studentId) => $query->where('student_id', $studentId))
            ->orderByDesc('created_at')
            ->orderBy('id')
            ->get();

        return ScholarshipResource::collection($scholarships);
    }

    public function store(Request $request)
    {
        $input = $request->validate([
            'student_id' => ['required', 'string'],
            'charge_concept_id' => ['nullable', 'string'],
            'kind' => ['required', Rule::enum(ScholarshipKind::class)],
            'type' => ['required', Rule::enum(ScholarshipType::class)],
            'value' => ['required', 'integer', 'min:1'],
            'reason' => ['nullable', 'string', 'max:255'],
            'starts_on' => ['nullable', 'date'],
            'ends_on' => ['nullable', 'date', 'after_or_equal:starts_on'],
            'active' => ['sometimes', 'boolean'],
        ]);

        // percent scholarships are basis points: 10000 = 100%.
        if (data_get($input, 'type') === ScholarshipType::Percent->value && data_get($input, 'value') > 10000) {
            return $this->error('Percent scholarships cannot exceed 10000 basis points.', 'scholarship_value_exceeds_max');
        }

        if (! Student::query()->whereKey(data_get($input, 'student_id'))->exists()) {
            return $this->error('Student not found.', 'student_not_found', 404);
        }

        $conceptId = data_get($input, 'charge_concept_id');

        if ($conceptId !== null && ! ChargeConcept::query()->whereKey($conceptId)->exists()) {
            return $this->error('Charge concept not found.', 'charge_concept_not_found', 404);
        }

        $scholarship = Scholarship::query()->create($input)->refresh();

        return ScholarshipResource::make($scholarship->load('concept'));
    }

    public function update(Request $request, string $id)
    {
        $scholarship = Scholarship::query()->findOrFail($id);

        $input = $request->validate([
            'charge_concept_id' => ['sometimes', 'nullable', 'string'],
            'kind' => ['sometimes', Rule::enum(ScholarshipKind::class)],
            'type' => ['sometimes', Rule::enum(ScholarshipType::class)],
            'value' => ['sometimes', 'integer', 'min:1'],
            'reason' => ['sometimes', 'nullable', 'string', 'max:255'],
            'starts_on' => ['sometimes', 'nullable', 'date'],
            'ends_on' => ['sometimes', 'nullable', 'date'],
            'active' => ['sometimes', 'boolean'],
        ]);

        $type = data_get($input, 'type', $scholarship->type);
        $value = data_get($input, 'value', $scholarship->value);

        if ($type === ScholarshipType::Percent->value && $value > 10000) {
            return $this->error('Percent scholarships cannot exceed 10000 basis points.', 'scholarship_value_exceeds_max');
        }

        $conceptId = data_get($input, 'charge_concept_id');

        if ($conceptId !== null && ! ChargeConcept::query()->whereKey($conceptId)->exists()) {
            return $this->error('Charge concept not found.', 'charge_concept_not_found', 404);
        }

        $scholarship->update($input);

        return ScholarshipResource::make($scholarship->load('concept'));
    }

    public function destroy(string $id)
    {
        Scholarship::query()->findOrFail($id)->delete();

        return response()->noContent();
    }
}
