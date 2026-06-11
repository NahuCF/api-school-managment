<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class GuardianResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'family_id' => $this->family_id,
            'name' => $this->name,
            'phone' => $this->phone,
            'email' => $this->email,
            'rfc' => $this->rfc,
            'tax_zip_code' => $this->tax_zip_code,
            'tax_regime' => $this->tax_regime,
            'cfdi_use' => $this->cfdi_use,
            'is_primary' => $this->is_primary,
            'kinship' => $this->whenPivotLoaded('guardian_student', fn () => $this->pivot->kinship),
            'pickup_authorized' => $this->whenPivotLoaded('guardian_student', fn () => $this->pivot->pickup_authorized),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
