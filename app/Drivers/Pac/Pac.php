<?php

namespace App\Drivers\Pac;

use App\Models\CfdiDocument;
use App\Models\Tenant;

interface Pac
{
    /**
     * Stamp (timbrar) the CFDI with the PAC. Returns the fiscal UUID and
     * the stamped XML. Throws on PAC rejection.
     */
    public function stamp(CfdiDocument $cfdi, Tenant $tenant): StampResult;

    /**
     * Cancel a stamped CFDI. $reason is a SAT cancellation motive
     * ('01'..'04', default '02' — comprobante emitido con errores sin relación).
     */
    public function cancel(CfdiDocument $cfdi, Tenant $tenant, string $reason = '02'): bool;
}
