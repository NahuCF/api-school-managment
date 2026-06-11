<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class InterviewResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'lead_id' => $this->lead_id,
            'scheduled_at' => $this->scheduled_at,
            'location' => $this->location,
            'status' => $this->status,
            'notes' => $this->notes,
            'lead' => LeadResource::make($this->whenLoaded('lead')),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
