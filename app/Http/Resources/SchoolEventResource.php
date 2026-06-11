<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SchoolEventResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'description' => $this->description,
            'type' => $this->type,
            'starts_on' => $this->starts_on,
            'ends_on' => $this->ends_on,
            'audience' => $this->audience,
            'created_at' => $this->created_at,
        ];
    }
}
