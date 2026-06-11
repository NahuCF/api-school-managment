<?php

namespace App\Listeners;

use App\Enums\CfdiType;
use App\Events\PaymentAllocated;
use App\Models\CfdiDocument;
use App\Models\Payment;
use App\Services\CfdiService;

class IssueRepForPayment
{
    public function __construct(protected CfdiService $cfdi) {}

    public function handle(PaymentAllocated $event): void
    {
        $payment = Payment::query()->with('allocations')->find($event->paymentId);

        if (! $payment) {
            return;
        }

        // Idempotency: one REP per payment — skip if already issued.
        $alreadyIssued = CfdiDocument::query()
            ->where('payment_id', $payment->id)
            ->where('type', CfdiType::Pago->value)
            ->exists();

        if ($alreadyIssued) {
            return;
        }

        $this->cfdi->buildRep($payment);
    }
}
