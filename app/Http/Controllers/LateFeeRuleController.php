<?php

namespace App\Http\Controllers;

use App\Enums\LateFeeType;
use App\Http\Resources\LateFeeRuleResource;
use App\Models\ChargeConcept;
use App\Models\LateFeeRule;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class LateFeeRuleController extends Controller
{
    public function index()
    {
        return LateFeeRuleResource::collection(
            LateFeeRule::query()->with('concept')->orderBy('created_at')->orderBy('id')->get()
        );
    }

    public function store(Request $request)
    {
        $input = $request->validate([
            'charge_concept_id' => ['nullable', 'string'],
            'type' => ['required', Rule::enum(LateFeeType::class)],
            'value' => ['required', 'integer', 'min:1'],
            'grace_days' => ['sometimes', 'integer', 'min:0', 'max:255'],
            'active' => ['sometimes', 'boolean'],
        ]);

        // percent late fees are basis points: 10000 = 100%.
        if (data_get($input, 'type') === LateFeeType::Percent->value && data_get($input, 'value') > 10000) {
            return $this->error('Percent late fees cannot exceed 10000 basis points.', 'late_fee_value_exceeds_max');
        }

        $conceptId = data_get($input, 'charge_concept_id');

        if ($conceptId !== null && ! ChargeConcept::query()->whereKey($conceptId)->exists()) {
            return $this->error('Charge concept not found.', 'charge_concept_not_found', 404);
        }

        $rule = LateFeeRule::query()->create($input)->refresh();

        return LateFeeRuleResource::make($rule->load('concept'));
    }

    public function update(Request $request, string $id)
    {
        $rule = LateFeeRule::query()->findOrFail($id);

        $input = $request->validate([
            'charge_concept_id' => ['sometimes', 'nullable', 'string'],
            'type' => ['sometimes', Rule::enum(LateFeeType::class)],
            'value' => ['sometimes', 'integer', 'min:1'],
            'grace_days' => ['sometimes', 'integer', 'min:0', 'max:255'],
            'active' => ['sometimes', 'boolean'],
        ]);

        $type = data_get($input, 'type', $rule->type);
        $value = data_get($input, 'value', $rule->value);

        if ($type === LateFeeType::Percent->value && $value > 10000) {
            return $this->error('Percent late fees cannot exceed 10000 basis points.', 'late_fee_value_exceeds_max');
        }

        $conceptId = data_get($input, 'charge_concept_id');

        if ($conceptId !== null && ! ChargeConcept::query()->whereKey($conceptId)->exists()) {
            return $this->error('Charge concept not found.', 'charge_concept_not_found', 404);
        }

        $rule->update($input);

        return LateFeeRuleResource::make($rule->load('concept'));
    }

    public function destroy(string $id)
    {
        LateFeeRule::query()->findOrFail($id)->delete();

        return response()->noContent();
    }
}
