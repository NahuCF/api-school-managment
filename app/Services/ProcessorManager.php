<?php

namespace App\Services;

use App\Drivers\Processor\ConektaProcessor;
use App\Drivers\Processor\FakeProcessor;
use App\Drivers\Processor\MercadoPagoProcessor;
use App\Drivers\Processor\PaymentProcessor;
use App\Models\Tenant;
use InvalidArgumentException;

class ProcessorManager
{
    public function driver(Tenant $tenant): PaymentProcessor
    {
        return match ($tenant->payment_processor) {
            'fake' => new FakeProcessor,
            'mercadopago' => new MercadoPagoProcessor,
            'conekta' => new ConektaProcessor,
            default => throw new InvalidArgumentException("Unknown payment processor [{$tenant->payment_processor}]."),
        };
    }

    public function credentials(Tenant $tenant): array
    {
        $credentials = $tenant->processor_credentials;

        if (is_string($credentials)) {
            $credentials = json_decode($credentials, true);
        }

        return is_array($credentials) ? $credentials : [];
    }
}
