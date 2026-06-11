<?php

namespace App\Services;

use App\Drivers\WhatsApp\FakeWhatsApp;
use App\Drivers\WhatsApp\MetaCloudWhatsApp;
use App\Drivers\WhatsApp\WhatsAppDriver;
use App\Models\Tenant;
use InvalidArgumentException;

class WhatsAppManager
{
    public function driver(Tenant $tenant): WhatsAppDriver
    {
        return match ($tenant->whatsapp_driver) {
            'fake' => new FakeWhatsApp,
            'meta' => $this->meta($tenant),
            default => throw new InvalidArgumentException(
                "Unsupported WhatsApp driver [{$tenant->whatsapp_driver}]."
            ),
        };
    }

    protected function meta(Tenant $tenant): MetaCloudWhatsApp
    {
        $credentials = $tenant->whatsapp_credentials;

        if (is_string($credentials)) {
            $credentials = json_decode($credentials, true);
        }

        $token = data_get($credentials, 'token');
        $phoneNumberId = data_get($credentials, 'phone_number_id');

        if (! $token || ! $phoneNumberId) {
            throw new InvalidArgumentException('Tenant is missing Meta WhatsApp credentials.');
        }

        return new MetaCloudWhatsApp($token, $phoneNumberId);
    }
}
