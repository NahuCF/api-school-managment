<?php

namespace App\Services;

use App\Enums\ChargeStatus;
use App\Events\PaymentAllocated;
use App\Models\Charge;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class AllocationService
{
    /**
     * Allocate a payment across charges. $allocations is a list of
     * ['charge_id' => string, 'amount_cents' => int]. Updates each charge's
     * paid_cents/status and fires PaymentAllocated once.
     */
    public function allocate(Payment $payment, array $allocations): Payment
    {
        return DB::transaction(function () use ($payment, $allocations) {
            $total = 0;

            foreach ($allocations as $allocation) {
                $chargeId = data_get($allocation, 'charge_id');
                $amount = (int) data_get($allocation, 'amount_cents');

                if ($amount <= 0) {
                    throw new InvalidArgumentException('Allocation amount must be positive.');
                }

                $charge = Charge::query()->lockForUpdate()->findOrFail($chargeId);

                if ($charge->status === ChargeStatus::Cancelled->value) {
                    throw new InvalidArgumentException('Cannot allocate to a cancelled charge.');
                }

                if ($amount > $this->outstandingCents($charge)) {
                    throw new InvalidArgumentException('Allocation exceeds outstanding balance of charge.');
                }

                PaymentAllocation::query()->create([
                    'tenant_id' => $payment->tenant_id,
                    'payment_id' => $payment->id,
                    'charge_id' => $charge->id,
                    'amount_cents' => $amount,
                ]);

                $charge->paid_cents += $amount;
                $charge->status = $this->outstandingCents($charge) === 0
                    ? ChargeStatus::Paid->value
                    : ChargeStatus::Partial->value;
                $charge->save();

                $total += $amount;
            }

            if ($total > $payment->amount_cents) {
                throw new InvalidArgumentException('Allocations exceed payment amount.');
            }

            PaymentAllocated::dispatch($payment->id);

            return $payment->load('allocations.charge');
        });
    }

    public function outstandingCents(Charge $charge): int
    {
        return max(0, $charge->amount_cents - $charge->discount_cents + $charge->late_fee_cents - $charge->paid_cents);
    }
}
