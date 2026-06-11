<?php

namespace App\Services;

use App\Enums\ChargeStatus;
use App\Enums\PaymentStatus;
use App\Models\Charge;
use App\Models\Payment;
use Illuminate\Support\Facades\DB;

class PaymentRefundService
{
    public function __construct(protected AllocationService $allocations) {}

    /**
     * Refund a completed payment: reverse its allocations (decrementing each
     * charge's paid_cents and recomputing the charge status from the fresh
     * outstanding balance) and mark the payment as refunded.
     */
    public function refund(Payment $payment): Payment
    {
        return DB::transaction(function () use ($payment) {
            foreach ($payment->allocations()->get() as $allocation) {
                $charge = Charge::query()->lockForUpdate()->findOrFail($allocation->charge_id);

                $charge->paid_cents = max(0, $charge->paid_cents - $allocation->amount_cents);

                if ($charge->status !== ChargeStatus::Cancelled->value) {
                    if ($charge->paid_cents === 0) {
                        $charge->status = ChargeStatus::Pending->value;
                    } else {
                        $charge->status = $this->allocations->outstandingCents($charge) === 0
                            ? ChargeStatus::Paid->value
                            : ChargeStatus::Partial->value;
                    }
                }

                $charge->save();

                $allocation->delete();
            }

            $payment->status = PaymentStatus::Refunded->value;
            $payment->save();

            return $payment->load('allocations');
        });
    }
}
