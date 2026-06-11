<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PaymentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'family_id' => $this->family_id,
            'student_id' => $this->student_id,
            'caja_session_id' => $this->caja_session_id,
            'method' => $this->method,
            'channel' => $this->channel,
            'status' => $this->status,
            'amount_cents' => $this->amount_cents,
            'currency' => $this->currency,
            'reference' => $this->reference,
            'paid_at' => $this->paid_at,
            'received_by' => $this->whenLoaded('receivedBy', fn () => $this->receivedBy ? [
                'id' => $this->receivedBy->id,
                'name' => $this->receivedBy->name,
            ] : null),
            'student' => $this->whenLoaded('student', fn () => $this->student ? [
                'id' => $this->student->id,
                'first_name' => $this->student->first_name,
                'last_name' => $this->student->last_name,
            ] : null),
            'family' => $this->whenLoaded('family', fn () => $this->family ? [
                'id' => $this->family->id,
                'name' => $this->family->name,
            ] : null),
            'allocations' => $this->whenLoaded('allocations', fn () => $this->allocations->map(fn ($allocation) => [
                'id' => $allocation->id,
                'charge_id' => $allocation->charge_id,
                'amount_cents' => $allocation->amount_cents,
                'charge' => $allocation->relationLoaded('charge') && $allocation->charge ? [
                    'id' => $allocation->charge->id,
                    'description' => $allocation->charge->description,
                    'period' => $allocation->charge->period,
                    'status' => $allocation->charge->status,
                    'amount_cents' => $allocation->charge->amount_cents,
                    'paid_cents' => $allocation->charge->paid_cents,
                    'concept' => $allocation->charge->relationLoaded('concept') && $allocation->charge->concept ? [
                        'id' => $allocation->charge->concept->id,
                        'name' => $allocation->charge->concept->name,
                        'code' => $allocation->charge->concept->code,
                    ] : null,
                ] : null,
            ])->values()),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
