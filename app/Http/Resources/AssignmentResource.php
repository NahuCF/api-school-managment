<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AssignmentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'subject_id' => $this->subject_id,
            'title' => $this->title,
            'description' => $this->description,
            'level' => $this->level,
            'grade' => $this->grade,
            'group' => $this->group,
            'due_date' => $this->due_date,
            'created_at' => $this->created_at,
        ];
    }
}
