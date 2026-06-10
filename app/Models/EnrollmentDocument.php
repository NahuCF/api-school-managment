<?php

namespace App\Models;

use App\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EnrollmentDocument extends Model
{
    use BelongsToTenant, HasFactory, HasUlids;

    public function offer(): BelongsTo
    {
        return $this->belongsTo(EnrollmentOffer::class, 'enrollment_offer_id');
    }
}
