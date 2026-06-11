<?php

namespace App\Drivers\WhatsApp;

use App\Enums\WaStatus;
use Illuminate\Support\Facades\Http;
use Throwable;

class MetaCloudWhatsApp implements WhatsAppDriver
{
    public function __construct(
        protected string $token,
        protected string $phoneNumberId,
    ) {}

    public function send(string $phone, string $body, ?string $templateKey = null): SendResult
    {
        try {
            $response = Http::withToken($this->token)
                ->acceptJson()
                ->post("https://graph.facebook.com/v21.0/{$this->phoneNumberId}/messages", [
                    'messaging_product' => 'whatsapp',
                    'recipient_type' => 'individual',
                    'to' => $phone,
                    'type' => 'text',
                    'text' => ['body' => $body],
                ]);

            if ($response->failed()) {
                return new SendResult(
                    null,
                    WaStatus::Failed->value,
                    (string) ($response->json('error.message') ?? $response->body()),
                );
            }

            return new SendResult(
                $response->json('messages.0.id'),
                WaStatus::Sent->value,
            );
        } catch (Throwable $e) {
            return new SendResult(null, WaStatus::Failed->value, $e->getMessage());
        }
    }
}
