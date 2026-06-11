<?php

namespace App\Http\Resources;

use App\Services\AllocationService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ChargeResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'student_id' => $this->student_id,
            'charge_concept_id' => $this->charge_concept_id,
            'fee_schedule_id' => $this->fee_schedule_id,
            'payment_plan_id' => $this->payment_plan_id,
            'description' => $this->description,
            'period' => $this->period,
            'amount_cents' => $this->amount_cents,
            'discount_cents' => $this->discount_cents,
            'late_fee_cents' => $this->late_fee_cents,
            'paid_cents' => $this->paid_cents,
            'outstanding_cents' => app(AllocationService::class)->outstandingCents($this->resource),
            'status' => $this->status,
            'due_date' => $this->due_date,
            'late_fee_applied_at' => $this->late_fee_applied_at,
            'student' => $this->whenLoaded('student', fn () => [
                'id' => $this->student->id,
                'first_name' => $this->student->first_name,
                'last_name' => $this->student->last_name,
                'level' => $this->student->level,
                'grade' => $this->student->grade,
            ]),
            'concept' => ChargeConceptResource::make($this->whenLoaded('concept')),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
