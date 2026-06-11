<?php

namespace App\Http\Resources;

use App\Enums\CajaSessionStatus;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CajaSessionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $closed = $this->status === CajaSessionStatus::Closed->value;

        return [
            'id' => $this->id,
            'status' => $this->status,
            'opened_at' => $this->opened_at,
            'closed_at' => $this->closed_at,
            'opening_cents' => $this->opening_cents,
            'expected_cents' => $this->when($closed, $this->expected_cents),
            'counted_cents' => $this->when($closed, $this->counted_cents),
            'difference_cents' => $this->when($closed, $this->difference_cents),
            'notes' => $this->notes,
            'opened_by' => $this->whenLoaded('openedBy', fn () => $this->openedBy ? [
                'id' => $this->openedBy->id,
                'name' => $this->openedBy->name,
            ] : null),
            'closed_by' => $this->whenLoaded('closedBy', fn () => $this->closedBy ? [
                'id' => $this->closedBy->id,
                'name' => $this->closedBy->name,
            ] : null),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
