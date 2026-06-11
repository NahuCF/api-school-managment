<?php

namespace App\Services;

use App\Drivers\Processor\WebhookPayment;
use App\Enums\ChargeStatus;
use App\Enums\PaymentChannel;
use App\Enums\PaymentLinkStatus;
use App\Enums\PaymentStatus;
use App\Enums\WebhookStatus;
use App\Models\Charge;
use App\Models\Payment;
use App\Models\PaymentLink;
use App\Models\Tenant;
use App\Models\WebhookEvent;
use App\Support\TenantContext;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Throwable;

class ProcessorWebhookService
{
    public function __construct(
        protected ProcessorManager $processors,
        protected AllocationService $allocations,
        protected TenantContext $context,
    ) {}

    /**
     * Handle an incoming processor webhook for a tenant. Always returns
     * quietly — failures are stored on the WebhookEvent so the processor
     * gets a 2xx and does not retry forever.
     */
    public function handle(Tenant $tenant, string $processor, array $payload): void
    {
        $this->context->set($tenant);

        $webhookPayment = $this->processors->driver($tenant)->parseWebhook($payload);

        if ($webhookPayment === null) {
            return;
        }

        try {
            $event = WebhookEvent::query()->firstOrCreate(
                ['processor' => $processor, 'external_id' => $webhookPayment->externalId],
                [
                    'tenant_id' => $tenant->id,
                    'type' => $webhookPayment->type,
                    'payload' => $payload,
                    'status' => WebhookStatus::Received->value,
                ],
            );
        } catch (UniqueConstraintViolationException) {
            // Same (processor, external_id) already stored for another tenant.
            return;
        }

        if (! $event->wasRecentlyCreated) {
            return;
        }

        try {
            if ($webhookPayment->isPaid()) {
                $this->applyPaidEvent($tenant, $processor, $webhookPayment);
            }

            $event->status = WebhookStatus::Processed->value;
            $event->processed_at = now();
            $event->save();
        } catch (Throwable $e) {
            $event->status = WebhookStatus::Failed->value;
            $event->error = $e->getMessage();
            $event->save();
        }
    }

    protected function applyPaidEvent(Tenant $tenant, string $processor, WebhookPayment $webhookPayment): void
    {
        // Tenant scope is active (context set above), so the link lookup
        // can never reach another tenant's data.
        $link = PaymentLink::query()
            ->where('processor', $processor)
            ->where('external_id', $webhookPayment->linkExternalId)
            ->first();

        if (! $link || $link->status !== PaymentLinkStatus::Pending->value) {
            return;
        }

        DB::transaction(function () use ($tenant, $processor, $webhookPayment, $link) {
            $payment = Payment::query()->create([
                'tenant_id' => $tenant->id,
                'family_id' => $link->family_id,
                'student_id' => $link->student_id,
                'method' => $webhookPayment->method,
                'channel' => PaymentChannel::Processor->value,
                'amount_cents' => $webhookPayment->amountCents,
                'processor' => $processor,
                'processor_payment_id' => $webhookPayment->externalId,
                'status' => PaymentStatus::Completed->value,
                'paid_at' => $webhookPayment->paidAt ? Carbon::parse($webhookPayment->paidAt) : now(),
            ]);

            $allocations = $this->buildAllocations($link, $webhookPayment->amountCents);

            if ($allocations !== []) {
                $this->allocations->allocate($payment, $allocations);
            }

            $link->status = PaymentLinkStatus::Paid->value;
            $link->payment_id = $payment->id;
            $link->save();
        });
    }

    /**
     * Spread the paid amount across the link's charges in order, capping
     * each allocation at the charge's outstanding balance.
     */
    protected function buildAllocations(PaymentLink $link, int $amountCents): array
    {
        $charges = Charge::query()
            ->whereIn('id', $link->charge_ids ?? [])
            ->get()
            ->sortBy(fn (Charge $charge) => array_search($charge->id, $link->charge_ids))
            ->values();

        $remaining = $amountCents;
        $allocations = [];

        foreach ($charges as $charge) {
            if ($remaining <= 0) {
                break;
            }

            if ($charge->status === ChargeStatus::Cancelled->value) {
                continue;
            }

            $amount = min($remaining, $this->allocations->outstandingCents($charge));

            if ($amount <= 0) {
                continue;
            }

            $allocations[] = ['charge_id' => $charge->id, 'amount_cents' => $amount];
            $remaining -= $amount;
        }

        return $allocations;
    }
}
