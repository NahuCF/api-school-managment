<?php

namespace App\Drivers\WhatsApp;

use App\Enums\WaStatus;
use Illuminate\Support\Str;

class FakeWhatsApp implements WhatsAppDriver
{
    /**
     * Every send performed by the fake driver, for test assertions.
     *
     * @var array<int, array{phone: string, body: string, template_key: ?string, external_id: string}>
     */
    public static array $sends = [];

    public static function reset(): void
    {
        static::$sends = [];
    }

    public function send(string $phone, string $body, ?string $templateKey = null): SendResult
    {
        $externalId = 'fake-wa-'.Str::ulid();

        static::$sends[] = [
            'phone' => $phone,
            'body' => $body,
            'template_key' => $templateKey,
            'external_id' => $externalId,
        ];

        return new SendResult($externalId, WaStatus::Sent->value);
    }
}
