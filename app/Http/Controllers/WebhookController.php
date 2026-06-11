<?php

namespace App\Http\Controllers;

use App\Models\Tenant;
use App\Services\ProcessorWebhookService;
use Illuminate\Http\Request;

class WebhookController extends Controller
{
    public function __construct(protected ProcessorWebhookService $webhooks) {}

    /**
     * Public endpoint hit by payment processors. Always answers 200 once
     * the tenant is resolved — processors retry on non-2xx, and failures
     * are stored on the webhook event instead.
     */
    public function __invoke(Request $request, string $processor, string $tenant)
    {
        $tenantModel = Tenant::query()->find($tenant);

        if (! $tenantModel || $tenantModel->payment_processor !== $processor) {
            return $this->error('Unknown webhook target.', 'webhook_target_not_found', 404);
        }

        $this->webhooks->handle($tenantModel, $processor, $request->all());

        return $this->data(['received' => true]);
    }
}
