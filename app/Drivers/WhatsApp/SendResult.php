<?php

namespace App\Drivers\WhatsApp;

class SendResult
{
    public function __construct(
        public readonly ?string $externalId,
        public readonly string $status,
        public readonly ?string $error = null,
    ) {}
}
