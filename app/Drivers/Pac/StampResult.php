<?php

namespace App\Drivers\Pac;

class StampResult
{
    public function __construct(
        public readonly string $uuid,
        public readonly string $xml,
    ) {}
}
