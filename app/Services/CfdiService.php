<?php

namespace App\Services;

use App\Enums\CfdiStatus;
use App\Enums\CfdiType;
use App\Enums\PaymentMethod;
use App\Models\CfdiDocument;
use App\Models\Charge;
use App\Models\Guardian;
use App\Models\Payment;
use App\Models\Tenant;
use App\Support\TenantContext;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use Throwable;

class CfdiService
{
    public function __construct(
        protected PacManager $pacs,
        protected TenantContext $context,
    ) {}

    /**
     * Build a draft CFDI 4.0 de ingreso for a set of charges, billed to a
     * guardian (persona física, required for the colegiaturas deduction).
     */
    public function buildIngreso(
        array $chargeIds,
        Guardian $receptor,
        string $paymentMethod,
        ?string $paymentForm = null,
    ): CfdiDocument {
        if (! $receptor->rfc) {
            throw new InvalidArgumentException('Guardian has no RFC.');
        }

        $tenant = $this->tenant();

        $charges = Charge::query()
            ->with(['concept', 'student'])
            ->whereIn('id', $chargeIds)
            ->get();

        if ($charges->count() !== count(array_unique($chargeIds))) {
            throw new InvalidArgumentException('One or more charges not found.');
        }

        $items = [];
        $iedu = [];

        foreach ($charges as $charge) {
            $amount = $charge->amount_cents - $charge->discount_cents + $charge->late_fee_cents;

            $items[] = [
                'charge_id' => $charge->id,
                'description' => $charge->description,
                'sat_product_key' => $charge->concept?->sat_product_key,
                'amount_cents' => $amount,
                // Colegiaturas are exempt from IVA → ObjetoImp '01' (no objeto de impuesto).
                'objeto_imp' => $charge->concept?->taxable ? '02' : '01',
            ];

            if ($charge->concept?->iedu_eligible && $charge->student) {
                $iedu[] = [
                    'charge_id' => $charge->id,
                    'student_name' => trim($charge->student->first_name.' '.$charge->student->last_name),
                    'curp' => $charge->student->curp,
                    'level' => $charge->student->level,
                    'rvoe' => data_get($tenant->rvoe_by_level, $charge->student->level),
                    'amount_cents' => $amount,
                ];
            }
        }

        return CfdiDocument::query()->create([
            'tenant_id' => $tenant->id,
            'student_id' => $charges->first()?->student_id,
            'type' => CfdiType::Ingreso->value,
            'status' => CfdiStatus::Draft->value,
            'charge_ids' => $charges->pluck('id')->values()->all(),
            'receptor_rfc' => $receptor->rfc,
            'receptor_name' => $receptor->name,
            'receptor_zip' => $receptor->tax_zip_code,
            'receptor_tax_regime' => $receptor->tax_regime,
            'cfdi_use' => $receptor->cfdi_use ?? 'D10',
            'series' => 'A',
            'folio' => $this->nextFolio($tenant->id, 'A'),
            'total_cents' => collect($items)->sum('amount_cents'),
            'currency' => 'MXN',
            'payment_method' => $paymentMethod,
            'payment_form' => $paymentMethod === 'PPD' ? '99' : $paymentForm,
            'items' => $items,
            'iedu' => $iedu === [] ? null : $iedu,
        ]);
    }

    /**
     * Stamp a draft (or previously failed) CFDI with the tenant's PAC.
     */
    public function stamp(CfdiDocument $cfdi): CfdiDocument
    {
        $tenant = $cfdi->tenant;

        try {
            $result = $this->pacs->driver($tenant)->stamp($cfdi, $tenant);

            $path = "cfdi/{$cfdi->tenant_id}/{$cfdi->id}.xml";
            Storage::disk('local')->put($path, $result->xml);

            $cfdi->forceFill([
                'uuid' => $result->uuid,
                'xml_path' => $path,
                'status' => CfdiStatus::Stamped->value,
                'stamped_at' => now(),
                'error' => null,
            ])->save();
        } catch (Throwable $e) {
            $cfdi->forceFill([
                'status' => CfdiStatus::Failed->value,
                'error' => $e->getMessage(),
            ])->save();

            throw $e;
        }

        return $cfdi;
    }

    /**
     * Cancel a stamped CFDI with the PAC.
     */
    public function cancel(CfdiDocument $cfdi, string $reason = '02'): CfdiDocument
    {
        $tenant = $cfdi->tenant;

        $this->pacs->driver($tenant)->cancel($cfdi, $tenant, $reason);

        $cfdi->forceFill([
            'status' => CfdiStatus::Cancelled->value,
            'cancelled_at' => now(),
        ])->save();

        return $cfdi;
    }

    /**
     * Issue REP (complemento de pago) CFDIs for a payment: one per stamped
     * PPD ingreso CFDI whose charges intersect the payment's allocations.
     *
     * @return Collection<int, CfdiDocument> the stamped pago CFDIs
     */
    public function buildRep(Payment $payment): Collection
    {
        $payment->loadMissing('allocations');

        $allocatedByCharge = $payment->allocations
            ->groupBy('charge_id')
            ->map(fn ($allocations) => (int) $allocations->sum('amount_cents'));

        if ($allocatedByCharge->isEmpty()) {
            return collect();
        }

        $ingresos = CfdiDocument::query()
            ->where('type', CfdiType::Ingreso->value)
            ->where('status', CfdiStatus::Stamped->value)
            ->where('payment_method', 'PPD')
            ->get()
            ->filter(fn (CfdiDocument $ingreso) => collect($ingreso->charge_ids ?? [])
                ->intersect($allocatedByCharge->keys())
                ->isNotEmpty());

        return $ingresos->map(function (CfdiDocument $ingreso) use ($payment, $allocatedByCharge) {
            $chargeIds = collect($ingreso->charge_ids ?? [])
                ->intersect($allocatedByCharge->keys())
                ->values();

            $rep = CfdiDocument::query()->create([
                'tenant_id' => $payment->tenant_id,
                'student_id' => $ingreso->student_id,
                'payment_id' => $payment->id,
                'related_cfdi_id' => $ingreso->id,
                'type' => CfdiType::Pago->value,
                'status' => CfdiStatus::Draft->value,
                'charge_ids' => $chargeIds->all(),
                'receptor_rfc' => $ingreso->receptor_rfc,
                'receptor_name' => $ingreso->receptor_name,
                'receptor_zip' => $ingreso->receptor_zip,
                'receptor_tax_regime' => $ingreso->receptor_tax_regime,
                'cfdi_use' => 'CP01',
                'series' => 'P',
                'folio' => $this->nextFolio($payment->tenant_id, 'P'),
                'total_cents' => $chargeIds->sum(fn (string $id) => $allocatedByCharge->get($id, 0)),
                'currency' => 'MXN',
                'payment_form' => $this->paymentFormFor($payment->method),
            ]);

            return $this->stamp($rep);
        })->values();
    }

    /**
     * SAT forma de pago code for an internal payment method.
     */
    public function paymentFormFor(?string $method): string
    {
        return match ($method) {
            PaymentMethod::Cash->value, PaymentMethod::Oxxo->value => '01',
            PaymentMethod::Check->value => '02',
            PaymentMethod::Transfer->value, PaymentMethod::Spei->value => '03',
            PaymentMethod::Card->value, PaymentMethod::Link->value => '04',
            default => '99',
        };
    }

    protected function nextFolio(string $tenantId, string $series): string
    {
        $max = CfdiDocument::query()
            ->withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('series', $series)
            ->pluck('folio')
            ->map(fn (?string $folio) => (int) $folio)
            ->max();

        return (string) (($max ?? 0) + 1);
    }

    protected function tenant(): Tenant
    {
        $tenant = $this->context->get();

        if (! $tenant) {
            throw new InvalidArgumentException('No tenant in context.');
        }

        return $tenant;
    }
}
