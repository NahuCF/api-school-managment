<?php

namespace App\Drivers\Processor;

use App\Models\PaymentLink;

interface PaymentProcessor
{
    /**
     * Create a hosted checkout / payment link at the processor.
     */
    public function createLink(PaymentLink $link, array $credentials): LinkResult;

    /**
     * Normalize an incoming webhook payload. Returns null when the event
     * is not a payment notification this module cares about.
     */
    public function parseWebhook(array $payload): ?WebhookPayment;
}
