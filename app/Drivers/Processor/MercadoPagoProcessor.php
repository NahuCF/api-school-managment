<?php

namespace App\Drivers\Processor;

use App\Models\PaymentLink;
use Illuminate\Support\Facades\Http;

class MercadoPagoProcessor implements PaymentProcessor
{
    public function createLink(PaymentLink $link, array $credentials): LinkResult
    {
        $response = Http::withToken((string) data_get($credentials, 'access_token'))
            ->acceptJson()
            ->post('https://api.mercadopago.com/checkout/preferences', [
                'external_reference' => $link->id,
                'items' => [[
                    'id' => $link->id,
                    'title' => 'Pago escolar',
                    'quantity' => 1,
                    'currency_id' => 'MXN',
                    'unit_price' => round($link->amount_cents / 100, 2),
                ]],
                'expires' => $link->expires_at !== null,
                'expiration_date_to' => $link->expires_at?->toIso8601String(),
            ])
            ->throw()
            ->json();

        return new LinkResult(
            externalId: (string) data_get($response, 'id'),
            url: (string) data_get($response, 'init_point'),
        );
    }

    public function parseWebhook(array $payload): ?WebhookPayment
    {
        if (data_get($payload, 'type') !== 'payment') {
            return null;
        }

        $externalId = data_get($payload, 'data.id');

        if (! $externalId) {
            return null;
        }

        $method = match (data_get($payload, 'data.payment_method_id')) {
            'oxxo' => 'oxxo',
            'spei', 'clabe', 'bank_transfer' => 'spei',
            default => 'card',
        };

        return new WebhookPayment(
            externalId: (string) $externalId,
            linkExternalId: data_get($payload, 'data.preference_id'),
            amountCents: (int) round(((float) data_get($payload, 'data.transaction_amount', 0)) * 100),
            method: $method,
            paidAt: data_get($payload, 'data.date_approved'),
            type: 'payment',
        );
    }
}
