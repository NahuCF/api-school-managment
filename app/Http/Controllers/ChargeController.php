<?php

namespace App\Http\Controllers;

use App\Enums\ChargeStatus;
use App\Enums\StudentLevel;
use App\Http\Resources\ChargeResource;
use App\Models\Charge;
use App\Models\ChargeConcept;
use App\Models\Student;
use App\Services\AllocationService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ChargeController extends Controller
{
    public function __construct(protected AllocationService $allocations) {}

    public function index(Request $request)
    {
        $input = $request->validate([
            'status' => ['sometimes', Rule::enum(ChargeStatus::class)],
            'period' => ['sometimes', 'string'],
            'student_id' => ['sometimes', 'string'],
            'level' => ['sometimes', Rule::enum(StudentLevel::class)],
            'q' => ['sometimes', 'string', 'max:255'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $charges = Charge::query()
            ->with(['student', 'concept'])
            ->when(data_get($input, 'status'), fn ($query, $status) => $query->where('status', $status))
            ->when(data_get($input, 'period'), fn ($query, $period) => $query->where('period', $period))
            ->when(data_get($input, 'student_id'), fn ($query, $studentId) => $query->where('student_id', $studentId))
            ->when(data_get($input, 'level'), fn ($query, $level) => $query->whereHas(
                'student', fn ($student) => $student->where('level', $level)
            ))
            ->when(data_get($input, 'q'), fn ($query, $term) => $query->where(fn ($where) => $where
                ->where('description', 'ilike', "%{$term}%")
                ->orWhereHas('student', fn ($student) => $student->whereRaw(
                    "(first_name || ' ' || last_name) ilike ?", ["%{$term}%"]
                ))))
            ->orderBy('due_date')
            ->orderBy('id')
            ->paginate((int) data_get($input, 'per_page', 25));

        return ChargeResource::collection($charges);
    }

    public function store(Request $request)
    {
        $input = $request->validate([
            'student_id' => ['required', 'string'],
            'charge_concept_id' => ['required', 'string'],
            'description' => ['required', 'string', 'max:255'],
            'amount_cents' => ['required', 'integer', 'min:1'],
            'due_date' => ['required', 'date'],
        ]);

        if (! Student::query()->whereKey(data_get($input, 'student_id'))->exists()) {
            return $this->error('Student not found.', 'student_not_found', 404);
        }

        if (! ChargeConcept::query()->whereKey(data_get($input, 'charge_concept_id'))->exists()) {
            return $this->error('Charge concept not found.', 'charge_concept_not_found', 404);
        }

        $charge = Charge::query()->create([
            'student_id' => data_get($input, 'student_id'),
            'charge_concept_id' => data_get($input, 'charge_concept_id'),
            'description' => data_get($input, 'description'),
            'amount_cents' => data_get($input, 'amount_cents'),
            'due_date' => data_get($input, 'due_date'),
            'status' => ChargeStatus::Pending->value,
        ])->refresh();

        return ChargeResource::make($charge->load(['student', 'concept']));
    }

    public function cancel(string $id)
    {
        $charge = Charge::query()->findOrFail($id);

        if ($charge->paid_cents > 0) {
            return $this->error('Cannot cancel a charge with payments applied.', 'charge_has_payments');
        }

        $charge->update(['status' => ChargeStatus::Cancelled->value]);

        return ChargeResource::make($charge->load(['student', 'concept']));
    }

    public function statement(string $id)
    {
        $student = Student::query()->findOrFail($id);

        $charges = Charge::query()
            ->with(['student', 'concept'])
            ->where('student_id', $student->id)
            ->where('status', '!=', ChargeStatus::Cancelled->value)
            ->orderBy('due_date')
            ->orderBy('id')
            ->get();

        return $this->data([
            'student' => [
                'id' => $student->id,
                'first_name' => $student->first_name,
                'last_name' => $student->last_name,
                'level' => $student->level,
                'grade' => $student->grade,
                'group' => $student->group,
                'status' => $student->status,
            ],
            'charges' => ChargeResource::collection($charges),
            'totals' => [
                'billed_cents' => (int) $charges->sum('amount_cents'),
                'discount_cents' => (int) $charges->sum('discount_cents'),
                'late_fee_cents' => (int) $charges->sum('late_fee_cents'),
                'paid_cents' => (int) $charges->sum('paid_cents'),
                'outstanding_cents' => (int) $charges->sum(
                    fn (Charge $charge) => $this->allocations->outstandingCents($charge)
                ),
            ],
        ]);
    }
}
