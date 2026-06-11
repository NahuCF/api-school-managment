<?php

namespace App\Services;

use App\Drivers\Pac\FacturamaPac;
use App\Drivers\Pac\FakePac;
use App\Drivers\Pac\Pac;
use App\Models\Tenant;

class PacManager
{
    public function driver(Tenant $tenant): Pac
    {
        return match ($tenant->pac_driver) {
            'facturama' => new FacturamaPac,
            default => new FakePac,
        };
    }
}
