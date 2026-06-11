<?php

namespace App\Jobs;

use App\Enums\WaStatus;
use App\Models\Scopes\TenantScope;
use App\Models\WaMessage;
use App\Services\WhatsAppManager;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SendWaMessageJob implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $waMessageId) {}

    public function handle(WhatsAppManager $manager): void
    {
        // Queue workers run outside a request, so there is no tenant context.
        $message = WaMessage::withoutGlobalScope(TenantScope::class)
            ->with('tenant')
            ->find($this->waMessageId);

        if (! $message) {
            return;
        }

        $result = $manager->driver($message->tenant)->send(
            $message->phone,
            $message->body,
            $message->template_key,
        );

        $message->status = $result->status;
        $message->external_id = $result->externalId;
        $message->error = $result->error;
        $message->sent_at = $result->status === WaStatus::Sent->value ? now() : null;
        $message->save();
    }
}
