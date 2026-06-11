<?php

namespace App\Http\Controllers;

use App\Enums\StudentLevel;
use App\Http\Resources\FeeScheduleResource;
use App\Models\ChargeConcept;
use App\Models\FeeSchedule;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class FeeScheduleController extends Controller
{
    public function index()
    {
        return FeeScheduleResource::collection(
            FeeSchedule::query()->with('concept')->orderBy('cycle')->orderBy('level')->orderBy('id')->get()
        );
    }

    public function store(Request $request)
    {
        $input = $request->validate([
            'charge_concept_id' => ['required', 'string'],
            'cycle' => ['required', 'string', 'max:255'],
            'level' => ['required', Rule::enum(StudentLevel::class)],
            'grade' => ['nullable', 'string', 'max:255'],
            'amount_cents' => ['required', 'integer', 'min:1'],
            'due_day' => ['sometimes', 'integer', 'min:1', 'max:31'],
            'early_payment_before_day' => ['nullable', 'integer', 'min:1', 'max:31'],
            'early_payment_discount_bp' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'active' => ['sometimes', 'boolean'],
        ]);

        // Tenant-scoped lookup: a concept of another tenant is invisible here.
        if (! ChargeConcept::query()->whereKey(data_get($input, 'charge_concept_id'))->exists()) {
            return $this->error('Charge concept not found.', 'charge_concept_not_found', 404);
        }

        $fee = FeeSchedule::query()->create($input)->refresh();

        return FeeScheduleResource::make($fee->load('concept'));
    }

    public function update(Request $request, string $id)
    {
        $fee = FeeSchedule::query()->findOrFail($id);

        $input = $request->validate([
            'charge_concept_id' => ['sometimes', 'required', 'string'],
            'cycle' => ['sometimes', 'string', 'max:255'],
            'level' => ['sometimes', Rule::enum(StudentLevel::class)],
            'grade' => ['sometimes', 'nullable', 'string', 'max:255'],
            'amount_cents' => ['sometimes', 'integer', 'min:1'],
            'due_day' => ['sometimes', 'integer', 'min:1', 'max:31'],
            'early_payment_before_day' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:31'],
            'early_payment_discount_bp' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:10000'],
            'active' => ['sometimes', 'boolean'],
        ]);

        $conceptId = data_get($input, 'charge_concept_id');

        if ($conceptId !== null && ! ChargeConcept::query()->whereKey($conceptId)->exists()) {
            return $this->error('Charge concept not found.', 'charge_concept_not_found', 404);
        }

        $fee->update($input);

        return FeeScheduleResource::make($fee->load('concept'));
    }

    public function destroy(string $id)
    {
        FeeSchedule::query()->findOrFail($id)->delete();

        return response()->noContent();
    }
}
