<?php

namespace App\Services;

use App\Enums\WaDirection;
use App\Enums\WaStatus;
use App\Jobs\SendWaMessageJob;
use App\Models\Guardian;
use App\Models\Student;
use App\Models\WaMessage;
use App\Models\WaTemplate;

class WaSenderService
{
    public function sendTemplate(Guardian $guardian, string $templateKey, array $vars, ?Student $student = null): WaMessage
    {
        $template = WaTemplate::query()
            ->where('tenant_id', $guardian->tenant_id)
            ->where('key', $templateKey)
            ->firstOrFail();

        $body = $this->render($template->body, $vars);

        return $this->queueMessage($guardian, $body, $templateKey, $student);
    }

    public function sendRaw(Guardian $guardian, string $body): WaMessage
    {
        return $this->queueMessage($guardian, $body);
    }

    protected function queueMessage(Guardian $guardian, string $body, ?string $templateKey = null, ?Student $student = null): WaMessage
    {
        $message = WaMessage::query()->create([
            'tenant_id' => $guardian->tenant_id,
            'guardian_id' => $guardian->id,
            'student_id' => $student?->id,
            'phone' => $guardian->phone,
            'template_key' => $templateKey,
            'body' => $body,
            'direction' => WaDirection::Out->value,
            'status' => WaStatus::Queued->value,
        ]);

        SendWaMessageJob::dispatch($message->id);

        return $message;
    }

    protected function render(string $body, array $vars): string
    {
        return preg_replace_callback(
            '/\{\{\s*([\w.]+)\s*\}\}/',
            fn (array $matches) => (string) data_get($vars, $matches[1], ''),
            $body
        );
    }
}
