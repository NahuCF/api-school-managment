<?php

namespace App\Models;

use App\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EnrollmentCampaign extends Model
{
    use BelongsToTenant, HasFactory, HasUlids;

    protected function casts(): array
    {
        return [
            'fee_cents' => 'integer',
            'deadline' => 'date',
            'required_documents' => 'array',
        ];
    }

    public function concept(): BelongsTo
    {
        return $this->belongsTo(ChargeConcept::class, 'charge_concept_id');
    }

    public function offers(): HasMany
    {
        return $this->hasMany(EnrollmentOffer::class);
    }
}
