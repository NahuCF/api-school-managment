<?php

namespace App\Models;

use App\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class EnrollmentOffer extends Model
{
    use BelongsToTenant, HasFactory, HasUlids;

    protected function casts(): array
    {
        return [
            'form_data' => 'array',
        ];
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(EnrollmentCampaign::class, 'enrollment_campaign_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function charge(): BelongsTo
    {
        return $this->belongsTo(Charge::class);
    }

    public function documents(): HasMany
    {
        return $this->hasMany(EnrollmentDocument::class);
    }

    public function acceptance(): HasOne
    {
        return $this->hasOne(ContractAcceptance::class);
    }
}
