<?php

namespace App\Http\Controllers;

use App\Enums\ChargeStatus;
use App\Enums\ConceptKind;
use App\Enums\PaymentPlanStatus;
use App\Http\Resources\PaymentPlanResource;
use App\Models\Charge;
use App\Models\ChargeConcept;
use App\Models\PaymentPlan;
use App\Models\Student;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PaymentPlanController extends Controller
{
    public function index(Request $request)
    {
        $input = $request->validate([
            'student_id' => ['sometimes', 'string'],
        ]);

        $plans = PaymentPlan::query()
            ->with('charges.concept')
            ->when(data_get($input, 'student_id'), fn ($query, $studentId) => $query->where('student_id', $studentId))
            ->orderByDesc('created_at')
            ->orderBy('id')
            ->get();

        return PaymentPlanResource::collection($plans);
    }

    public function store(Request $request)
    {
        $input = $request->validate([
            'student_id' => ['required', 'string'],
            'name' => ['required', 'string', 'max:255'],
            'notes' => ['nullable', 'string'],
            'source_charge_ids' => ['sometimes', 'array'],
            'source_charge_ids.*' => ['string'],
            'installments' => ['required', 'array', 'min:1'],
            'installments.*.description' => ['required', 'string', 'max:255'],
            'installments.*.amount_cents' => ['required', 'integer', 'min:1'],
            'installments.*.due_date' => ['required', 'date'],
        ]);

        $student = Student::query()->find(data_get($input, 'student_id'));

        if ($student === null) {
            return $this->error('Student not found.', 'student_not_found', 404);
        }

        $sourceIds = array_values(array_unique(data_get($input, 'source_charge_ids', [])));

        $sourceCharges = $sourceIds === [] ? collect() : Charge::query()
            ->whereIn('id', $sourceIds)
            ->where('student_id', $student->id)
            ->where('status', '!=', ChargeStatus::Cancelled->value)
            ->get();

        if ($sourceCharges->count() !== count($sourceIds)) {
            return $this->error('One or more source charges are invalid.', 'invalid_source_charges');
        }

        $installments = data_get($input, 'installments');

        $plan = DB::transaction(function () use ($input, $student, $sourceCharges, $installments) {
            $concept = ChargeConcept::query()->firstOrCreate(
                ['code' => 'convenio'],
                ['name' => 'Convenio', 'kind' => ConceptKind::Extra->value, 'active' => true],
            );

            $plan = PaymentPlan::query()->create([
                'student_id' => $student->id,
                'name' => data_get($input, 'name'),
                'notes' => data_get($input, 'notes'),
                'total_cents' => (int) collect($installments)->sum('amount_cents'),
                'status' => PaymentPlanStatus::Active->value,
            ]);

            foreach ($installments as $installment) {
                Charge::query()->create([
                    'student_id' => $student->id,
                    'charge_concept_id' => $concept->id,
                    'payment_plan_id' => $plan->id,
                    'description' => data_get($installment, 'description'),
                    'amount_cents' => data_get($installment, 'amount_cents'),
                    'due_date' => data_get($installment, 'due_date'),
                    'status' => ChargeStatus::Pending->value,
                ]);
            }

            foreach ($sourceCharges as $charge) {
                $charge->update(['status' => ChargeStatus::Cancelled->value]);
            }

            return $plan;
        });

        return PaymentPlanResource::make($plan->load('charges.concept'));
    }
}
