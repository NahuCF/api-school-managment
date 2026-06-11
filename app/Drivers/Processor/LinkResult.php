<?php

namespace App\Drivers\Processor;

final readonly class LinkResult
{
    public function __construct(
        public string $externalId,
        public string $url,
    ) {}
}
