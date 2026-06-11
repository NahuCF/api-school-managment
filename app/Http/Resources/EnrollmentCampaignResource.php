<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class EnrollmentCampaignResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'charge_concept_id' => $this->charge_concept_id,
            'name' => $this->name,
            'cycle' => $this->cycle,
            'fee_cents' => $this->fee_cents,
            'deadline' => $this->deadline,
            'contract_text' => $this->contract_text,
            'required_documents' => $this->required_documents,
            'status' => $this->status,
            'concept' => ChargeConceptResource::make($this->whenLoaded('concept')),
            'offers_count' => $this->whenCounted('offers'),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
