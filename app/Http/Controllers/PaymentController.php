<?php

namespace App\Http\Controllers;

use App\Enums\CajaSessionStatus;
use App\Enums\PaymentChannel;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Http\Resources\PaymentResource;
use App\Models\CajaSession;
use App\Models\Payment;
use App\Services\AllocationService;
use App\Services\PaymentRefundService;
use App\Support\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

class PaymentController extends Controller
{
    public function __construct(
        protected TenantContext $tenant,
        protected AllocationService $allocations,
        protected PaymentRefundService $refunds,
    ) {}

    public function index(Request $request)
    {
        $input = $request->validate([
            'method' => ['nullable', Rule::enum(PaymentMethod::class)],
            'status' => ['nullable', Rule::enum(PaymentStatus::class)],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date'],
            'student_id' => ['nullable', 'string'],
            'family_id' => ['nullable', 'string'],
            'q' => ['nullable', 'string'],
        ]);

        $payments = Payment::query()
            ->with(['allocations.charge.concept', 'student', 'family'])
            ->when(data_get($input, 'method'), fn ($query, $method) => $query->where('method', $method))
            ->when(data_get($input, 'status'), fn ($query, $status) => $query->where('status', $status))
            ->when(data_get($input, 'date_from'), fn ($query, $from) => $query->whereDate('paid_at', '>=', $from))
            ->when(data_get($input, 'date_to'), fn ($query, $to) => $query->whereDate('paid_at', '<=', $to))
            ->when(data_get($input, 'student_id'), fn ($query, $studentId) => $query->where('student_id', $studentId))
            ->when(data_get($input, 'family_id'), fn ($query, $familyId) => $query->where('family_id', $familyId))
            ->when(data_get($input, 'q'), fn ($query, $q) => $query->where('reference', 'ilike', '%'.$q.'%'))
            ->orderByDesc('paid_at')
            ->paginate();

        return PaymentResource::collection($payments);
    }

    public function store(Request $request)
    {
        $tenantId = $this->tenant->id();

        $input = $request->validate([
            'family_id' => ['nullable', 'string', Rule::exists('families', 'id')->where('tenant_id', $tenantId)],
            'student_id' => ['nullable', 'string', Rule::exists('students', 'id')->where('tenant_id', $tenantId)],
            'method' => ['required', Rule::in([
                PaymentMethod::Cash->value,
                PaymentMethod::Check->value,
                PaymentMethod::Card->value,
                PaymentMethod::Transfer->value,
                PaymentMethod::Spei->value,
                PaymentMethod::Oxxo->value,
            ])],
            'amount_cents' => ['required', 'integer', 'min:1'],
            'reference' => ['nullable', 'string', 'max:255'],
            'paid_at' => ['nullable', 'date'],
            'allocations' => ['required', 'array', 'min:1'],
            'allocations.*.charge_id' => ['required', 'string', Rule::exists('charges', 'id')->where('tenant_id', $tenantId)],
            'allocations.*.amount_cents' => ['required', 'integer', 'min:1'],
        ]);

        $amountCents = (int) data_get($input, 'amount_cents');
        $allocations = data_get($input, 'allocations');

        $allocatedCents = collect($allocations)->sum(fn ($allocation) => (int) data_get($allocation, 'amount_cents'));

        if ($allocatedCents > $amountCents) {
            return $this->error('Allocations exceed the payment amount.', 'allocations_exceed_amount');
        }

        $method = data_get($input, 'method');

        $session = CajaSession::query()
            ->where('opened_by', $request->user()->id)
            ->where('status', CajaSessionStatus::Open->value)
            ->first();

        if ($method === PaymentMethod::Cash->value && ! $session) {
            return $this->error('Cash payments require an open caja session.', 'caja_session_required');
        }

        try {
            $payment = DB::transaction(function () use ($request, $input, $method, $amountCents, $allocations, $session) {
                $payment = Payment::query()->create([
                    'family_id' => data_get($input, 'family_id'),
                    'student_id' => data_get($input, 'student_id'),
                    'caja_session_id' => $session?->id,
                    'received_by' => $request->user()->id,
                    'method' => $method,
                    'channel' => PaymentChannel::Caja->value,
                    'amount_cents' => $amountCents,
                    'reference' => data_get($input, 'reference'),
                    'status' => PaymentStatus::Completed->value,
                    'paid_at' => data_get($input, 'paid_at') ?? now(),
                ]);

                return $this->allocations->allocate($payment, $allocations);
            });
        } catch (InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 'invalid_allocation');
        }

        return PaymentResource::make($payment->load(['allocations.charge.concept', 'student', 'family', 'receivedBy']))
            ->response()
            ->setStatusCode(201);
    }

    public function show(string $paymentId)
    {
        // Resolved manually (not implicit binding) so the TenantScope applies
        // after the tenant middleware has initialized the context.
        $payment = Payment::query()
            ->with(['allocations.charge.concept', 'student', 'family', 'receivedBy', 'cajaSession'])
            ->findOrFail($paymentId);

        return PaymentResource::make($payment);
    }

    public function receipt(string $paymentId)
    {
        $payment = Payment::query()
            ->with(['allocations.charge', 'student', 'family', 'receivedBy'])
            ->findOrFail($paymentId);

        return $this->data([
            'school' => $this->tenant->get()?->name,
            'folio' => $payment->id,
            'paid_at' => $payment->paid_at,
            'method' => $payment->method,
            'status' => $payment->status,
            'amount_cents' => $payment->amount_cents,
            'currency' => $payment->currency,
            'reference' => $payment->reference,
            'received_by' => $payment->receivedBy?->name,
            'family' => $payment->family?->name,
            'student' => $payment->student
                ? trim($payment->student->first_name.' '.$payment->student->last_name)
                : null,
            'lines' => $payment->allocations->map(fn ($allocation) => [
                'description' => $allocation->charge?->description,
                'amount_cents' => $allocation->amount_cents,
            ])->values(),
        ]);
    }

    public function refund(string $paymentId)
    {
        $payment = Payment::query()->findOrFail($paymentId);

        if ($payment->status !== PaymentStatus::Completed->value) {
            return $this->error('Only completed payments can be refunded.', 'payment_not_refundable');
        }

        $payment = $this->refunds->refund($payment);

        return PaymentResource::make($payment->load(['allocations', 'student', 'family']));
    }
}
