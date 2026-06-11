<?php

namespace App\Drivers\Processor;

use App\Models\PaymentLink;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

class ConektaProcessor implements PaymentProcessor
{
    public function createLink(PaymentLink $link, array $credentials): LinkResult
    {
        $response = Http::withToken((string) data_get($credentials, 'private_key'))
            ->withHeaders(['Accept' => 'application/vnd.conekta-v2.1.0+json'])
            ->post('https://api.conekta.io/orders', [
                'currency' => 'MXN',
                'metadata' => ['payment_link_id' => $link->id],
                'line_items' => [[
                    'name' => 'Pago escolar',
                    'unit_price' => $link->amount_cents,
                    'quantity' => 1,
                ]],
                'checkout' => [
                    'type' => 'HostedPayment',
                    'allowed_payment_methods' => ['card', 'cash', 'bank_transfer'],
                    'expires_at' => ($link->expires_at ?? now()->addDays(7))->getTimestamp(),
                ],
            ])
            ->throw()
            ->json();

        return new LinkResult(
            externalId: (string) data_get($response, 'id'),
            url: (string) data_get($response, 'checkout.url'),
        );
    }

    public function parseWebhook(array $payload): ?WebhookPayment
    {
        if (data_get($payload, 'type') !== 'order.paid') {
            return null;
        }

        $externalId = data_get($payload, 'id');
        $order = data_get($payload, 'data.object', []);

        if (! $externalId || ! data_get($order, 'id')) {
            return null;
        }

        $method = match (data_get($order, 'charges.data.0.payment_method.type')) {
            'cash', 'oxxo', 'oxxo_cash' => 'oxxo',
            'spei', 'bank_transfer' => 'spei',
            default => 'card',
        };

        $paidAt = data_get($order, 'charges.data.0.paid_at') ?? data_get($order, 'updated_at');

        return new WebhookPayment(
            externalId: (string) $externalId,
            linkExternalId: (string) data_get($order, 'id'),
            amountCents: (int) data_get($order, 'amount', 0),
            method: $method,
            paidAt: is_numeric($paidAt) ? Carbon::createFromTimestamp((int) $paidAt)->toIso8601String() : $paidAt,
            type: 'order.paid',
        );
    }
}
