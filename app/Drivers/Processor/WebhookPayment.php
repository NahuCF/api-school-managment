<?php

namespace App\Drivers\Processor;

final readonly class WebhookPayment
{
    /**
     * Events that represent a completed payment, per processor.
     */
    private const PAID_TYPES = ['payment.paid', 'payment', 'order.paid'];

    public function __construct(
        public string $externalId,
        public ?string $linkExternalId,
        public int $amountCents,
        public string $method,
        public ?string $paidAt,
        public string $type,
    ) {}

    public function isPaid(): bool
    {
        return in_array($this->type, self::PAID_TYPES, true);
    }
}
