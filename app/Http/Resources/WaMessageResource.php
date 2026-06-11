<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class WaMessageResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'guardian_id' => $this->guardian_id,
            'student_id' => $this->student_id,
            'phone' => $this->phone,
            'template_key' => $this->template_key,
            'body' => $this->body,
            'direction' => $this->direction,
            'status' => $this->status,
            'external_id' => $this->external_id,
            'error' => $this->error,
            'sent_at' => $this->sent_at,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
