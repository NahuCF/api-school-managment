<?php

namespace App\Http\Controllers;

use App\Enums\ConceptKind;
use App\Http\Resources\ChargeConceptResource;
use App\Models\Charge;
use App\Models\ChargeConcept;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ChargeConceptController extends Controller
{
    public function index()
    {
        return ChargeConceptResource::collection(
            ChargeConcept::query()->orderBy('name')->orderBy('id')->get()
        );
    }

    public function store(Request $request)
    {
        $input = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'code' => ['nullable', 'string', 'max:255'],
            'kind' => ['required', Rule::enum(ConceptKind::class)],
            'sat_product_key' => ['sometimes', 'string', 'max:255'],
            'iedu_eligible' => ['sometimes', 'boolean'],
            'taxable' => ['sometimes', 'boolean'],
            'active' => ['sometimes', 'boolean'],
        ]);

        $concept = ChargeConcept::query()->create($input)->refresh();

        return ChargeConceptResource::make($concept);
    }

    public function update(Request $request, string $id)
    {
        $concept = ChargeConcept::query()->findOrFail($id);

        $input = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'code' => ['sometimes', 'nullable', 'string', 'max:255'],
            'kind' => ['sometimes', Rule::enum(ConceptKind::class)],
            'sat_product_key' => ['sometimes', 'string', 'max:255'],
            'iedu_eligible' => ['sometimes', 'boolean'],
            'taxable' => ['sometimes', 'boolean'],
            'active' => ['sometimes', 'boolean'],
        ]);

        $concept->update($input);

        return ChargeConceptResource::make($concept);
    }

    public function destroy(string $id)
    {
        $concept = ChargeConcept::query()->findOrFail($id);

        $hasCharges = Charge::query()->where('charge_concept_id', $concept->id)->exists();

        if ($hasCharges) {
            $concept->update(['active' => false]);
        } else {
            $concept->delete();
        }

        return response()->noContent();
    }
}
