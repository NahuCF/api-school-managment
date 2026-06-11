<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PaymentLinkResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'tenant_id' => $this->tenant_id,
            'family_id' => $this->family_id,
            'student_id' => $this->student_id,
            'charge_ids' => $this->charge_ids,
            'processor' => $this->processor,
            'external_id' => $this->external_id,
            'url' => $this->url,
            'amount_cents' => $this->amount_cents,
            'status' => $this->status,
            'payment_id' => $this->payment_id,
            'expires_at' => $this->expires_at,
            'family' => $this->whenLoaded('family', fn () => $this->family === null ? null : [
                'id' => $this->family->id,
                'name' => $this->family->name,
            ]),
            'student' => $this->whenLoaded('student', fn () => $this->student === null ? null : [
                'id' => $this->student->id,
                'first_name' => $this->student->first_name,
                'last_name' => $this->student->last_name,
            ]),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
