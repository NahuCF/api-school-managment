<?php

namespace App\Drivers\Processor;

use App\Models\PaymentLink;
use Illuminate\Support\Str;

/**
 * Fake processor used in demos and tests. Makes the full payment-link
 * flow work without external credentials or HTTP calls.
 *
 * Fake webhook payload shape:
 *
 * {
 *     "id": "fake_pay_01J...",           // processor payment id (idempotency key)
 *     "type": "payment.paid",
 *     "data": {
 *         "link_id": "fake_01J...",      // PaymentLink->external_id
 *         "amount_cents": 500000,
 *         "method": "card",              // card|spei|oxxo
 *         "paid_at": "2026-06-10T12:00:00+00:00"
 *     }
 * }
 */
class FakeProcessor implements PaymentProcessor
{
    public function createLink(PaymentLink $link, array $credentials): LinkResult
    {
        $externalId = 'fake_'.Str::ulid();

        return new LinkResult(
            externalId: $externalId,
            url: 'https://pay.fake/'.$externalId,
        );
    }

    public function parseWebhook(array $payload): ?WebhookPayment
    {
        $externalId = data_get($payload, 'id');
        $type = data_get($payload, 'type');

        if (! $externalId || ! $type) {
            return null;
        }

        return new WebhookPayment(
            externalId: (string) $externalId,
            linkExternalId: data_get($payload, 'data.link_id'),
            amountCents: (int) data_get($payload, 'data.amount_cents', 0),
            method: (string) data_get($payload, 'data.method', 'card'),
            paidAt: data_get($payload, 'data.paid_at'),
            type: (string) $type,
        );
    }
}
