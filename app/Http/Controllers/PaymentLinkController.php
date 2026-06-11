<?php

namespace App\Http\Controllers;

use App\Enums\ChargeStatus;
use App\Enums\PaymentLinkStatus;
use App\Http\Resources\PaymentLinkResource;
use App\Models\Charge;
use App\Models\PaymentLink;
use App\Services\AllocationService;
use App\Services\ProcessorManager;
use App\Services\ProcessorWebhookService;
use App\Support\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class PaymentLinkController extends Controller
{
    public function __construct(
        protected TenantContext $context,
        protected ProcessorManager $processors,
        protected AllocationService $allocations,
        protected ProcessorWebhookService $webhooks,
    ) {}

    public function index(Request $request)
    {
        $input = $request->validate([
            'status' => ['nullable', 'string', Rule::enum(PaymentLinkStatus::class)],
        ]);

        $links = PaymentLink::query()
            ->with(['family', 'student'])
            ->when(data_get($input, 'status'), fn ($query, $status) => $query->where('status', $status))
            ->latest('created_at')
            ->paginate();

        return PaymentLinkResource::collection($links);
    }

    public function store(Request $request)
    {
        $tenant = $this->context->get();

        $input = $request->validate([
            'family_id' => ['nullable', 'string', Rule::exists('families', 'id')->where('tenant_id', $tenant->id)],
            'student_id' => ['nullable', 'string', Rule::exists('students', 'id')->where('tenant_id', $tenant->id)],
            'charge_ids' => ['required', 'array', 'min:1'],
            'charge_ids.*' => ['required', 'string', 'distinct'],
            'expires_at' => ['nullable', 'date', 'after:now'],
        ]);

        $chargeIds = data_get($input, 'charge_ids');

        $charges = Charge::query()->whereIn('id', $chargeIds)->get();

        if ($charges->count() !== count($chargeIds)) {
            return $this->error('One or more charges were not found.', 'charges_not_found', 404);
        }

        foreach ($charges as $charge) {
            if (in_array($charge->status, [ChargeStatus::Cancelled->value, ChargeStatus::Paid->value], true)) {
                return $this->error('Charges must not be cancelled or already paid.', 'charge_not_payable');
            }
        }

        $amountCents = $charges->sum(fn (Charge $charge) => $this->allocations->outstandingCents($charge));

        if ($amountCents <= 0) {
            return $this->error('Selected charges have no outstanding balance.', 'nothing_outstanding');
        }

        $link = PaymentLink::query()->create([
            'tenant_id' => $tenant->id,
            'family_id' => data_get($input, 'family_id'),
            'student_id' => data_get($input, 'student_id'),
            'charge_ids' => array_values($chargeIds),
            'processor' => $tenant->payment_processor,
            'amount_cents' => $amountCents,
            'status' => PaymentLinkStatus::Pending->value,
            'expires_at' => data_get($input, 'expires_at'),
        ]);

        $result = $this->processors->driver($tenant)->createLink($link, $this->processors->credentials($tenant));

        $link->external_id = $result->externalId;
        $link->url = $result->url;
        $link->save();

        return PaymentLinkResource::make($link->load(['family', 'student']))
            ->response()
            ->setStatusCode(201);
    }

    public function cancel(string $id)
    {
        $link = PaymentLink::query()->findOrFail($id);

        if ($link->status !== PaymentLinkStatus::Pending->value) {
            return $this->error('Only pending payment links can be cancelled.', 'link_not_pending');
        }

        $link->status = PaymentLinkStatus::Cancelled->value;
        $link->save();

        return PaymentLinkResource::make($link);
    }

    /**
     * Demo helper: simulate the processor confirming the payment, going
     * through the exact same webhook handling code path.
     */
    public function simulatePayment(string $id)
    {
        $tenant = $this->context->get();

        $link = PaymentLink::query()->findOrFail($id);

        if ($tenant->payment_processor !== 'fake') {
            return $this->error('Payment simulation is only available for the fake processor.', 'simulation_only_for_fake');
        }

        $payload = [
            'id' => 'fake_pay_'.Str::ulid(),
            'type' => 'payment.paid',
            'data' => [
                'link_id' => $link->external_id,
                'amount_cents' => $link->amount_cents,
                'method' => 'card',
                'paid_at' => now()->toIso8601String(),
            ],
        ];

        $this->webhooks->handle($tenant, 'fake', $payload);

        return PaymentLinkResource::make($link->refresh()->load(['family', 'student']));
    }
}
