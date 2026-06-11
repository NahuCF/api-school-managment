<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ImportResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            'original_filename' => $this->original_filename,
            'status' => $this->status,
            'mapping' => $this->mapping,
            'total_rows' => $this->total_rows,
            'processed_rows' => $this->processed_rows,
            'error_rows' => $this->error_rows,
            'errors' => $this->errors ?? [],
            'created_by' => $this->created_by,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
