<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class EnrollmentOfferResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'enrollment_campaign_id' => $this->enrollment_campaign_id,
            'student_id' => $this->student_id,
            'charge_id' => $this->charge_id,
            'token' => $this->token,
            'status' => $this->status,
            'form_data' => $this->form_data,
            'student' => $this->whenLoaded('student', fn () => [
                'id' => $this->student->id,
                'first_name' => $this->student->first_name,
                'last_name' => $this->student->last_name,
                'level' => $this->student->level,
                'grade' => $this->student->grade,
            ]),
            'campaign' => EnrollmentCampaignResource::make($this->whenLoaded('campaign')),
            'documents' => $this->whenLoaded('documents', fn () => $this->documents->map(fn ($document) => [
                'id' => $document->id,
                'name' => $document->name,
                'path' => $document->path,
                'created_at' => $document->created_at,
            ])),
            'acceptance' => $this->whenLoaded('acceptance', fn () => $this->acceptance === null ? null : [
                'id' => $this->acceptance->id,
                'guardian_name' => $this->acceptance->guardian_name,
                'ip' => $this->acceptance->ip,
                'accepted_at' => $this->acceptance->accepted_at,
            ]),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
