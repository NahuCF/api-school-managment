<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ScholarshipResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'student_id' => $this->student_id,
            'charge_concept_id' => $this->charge_concept_id,
            'kind' => $this->kind,
            'type' => $this->type,
            'value' => $this->value,
            'reason' => $this->reason,
            'starts_on' => $this->starts_on,
            'ends_on' => $this->ends_on,
            'active' => $this->active,
            'concept' => ChargeConceptResource::make($this->whenLoaded('concept')),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
