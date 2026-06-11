<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class StudentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'family_id' => $this->family_id,
            'first_name' => $this->first_name,
            'last_name' => $this->last_name,
            'full_name' => trim($this->first_name.' '.$this->last_name),
            'curp' => $this->curp,
            'level' => $this->level,
            'grade' => $this->grade,
            'group' => $this->group,
            'status' => $this->status,
            'enrolled_at' => $this->enrolled_at,
            'birth_date' => $this->birth_date,
            'allergies' => $this->allergies,
            'medical_notes' => $this->medical_notes,
            'emergency_contact_name' => $this->emergency_contact_name,
            'emergency_contact_phone' => $this->emergency_contact_phone,
            'family' => $this->whenLoaded('family', fn () => [
                'id' => $this->family->id,
                'name' => $this->family->name,
                'guardians' => $this->family->relationLoaded('guardians')
                    ? GuardianResource::collection($this->family->guardians)
                    : null,
            ]),
            'guardians' => GuardianResource::collection($this->whenLoaded('guardians')),
            'authorized_pickups' => AuthorizedPickupResource::collection($this->whenLoaded('authorizedPickups')),
            'incidents' => IncidentResource::collection($this->whenLoaded('incidents')),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
