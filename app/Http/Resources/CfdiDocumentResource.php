<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CfdiDocumentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'student_id' => $this->student_id,
            'payment_id' => $this->payment_id,
            'related_cfdi_id' => $this->related_cfdi_id,
            'type' => $this->type,
            'status' => $this->status,
            'charge_ids' => $this->charge_ids,
            'receptor_rfc' => $this->receptor_rfc,
            'receptor_name' => $this->receptor_name,
            'receptor_zip' => $this->receptor_zip,
            'receptor_tax_regime' => $this->receptor_tax_regime,
            'cfdi_use' => $this->cfdi_use,
            'series' => $this->series,
            'folio' => $this->folio,
            'uuid' => $this->uuid,
            'total_cents' => $this->total_cents,
            'currency' => $this->currency,
            'payment_form' => $this->payment_form,
            'payment_method' => $this->payment_method,
            'iedu' => $this->iedu,
            'items' => $this->items,
            'error' => $this->error,
            'stamped_at' => $this->stamped_at,
            'cancelled_at' => $this->cancelled_at,
            'created_at' => $this->created_at,
            'student' => $this->whenLoaded('student'),
        ];
    }
}
