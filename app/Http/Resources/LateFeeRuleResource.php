<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class LateFeeRuleResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'charge_concept_id' => $this->charge_concept_id,
            'type' => $this->type,
            'value' => $this->value,
            'grace_days' => $this->grace_days,
            'active' => $this->active,
            'concept' => ChargeConceptResource::make($this->whenLoaded('concept')),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
