<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class FeeScheduleResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'charge_concept_id' => $this->charge_concept_id,
            'cycle' => $this->cycle,
            'level' => $this->level,
            'grade' => $this->grade,
            'amount_cents' => $this->amount_cents,
            'due_day' => $this->due_day,
            'early_payment_before_day' => $this->early_payment_before_day,
            'early_payment_discount_bp' => $this->early_payment_discount_bp,
            'active' => $this->active,
            'concept' => ChargeConceptResource::make($this->whenLoaded('concept')),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
