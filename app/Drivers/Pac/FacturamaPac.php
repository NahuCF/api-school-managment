<?php

namespace App\Drivers\Pac;

use App\Enums\CfdiType;
use App\Models\CfdiDocument;
use App\Models\Tenant;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/**
 * Facturama PAC driver (sandbox). Thin HTTP client — not hit in tests.
 */
class FacturamaPac implements Pac
{
    public function stamp(CfdiDocument $cfdi, Tenant $tenant): StampResult
    {
        $response = $this->client()
            ->post('/3/cfdis', $this->payload($cfdi, $tenant))
            ->throw();

        $uuid = (string) $response->json('Complement.TaxStamp.Uuid');
        $facturamaId = (string) $response->json('Id');

        $xml = base64_decode((string) $this->client()
            ->get("/cfdi/xml/issued/{$facturamaId}")
            ->throw()
            ->json('Content'));

        return new StampResult(uuid: $uuid, xml: $xml);
    }

    public function cancel(CfdiDocument $cfdi, Tenant $tenant, string $reason = '02'): bool
    {
        return $this->client()
            ->delete("/cfdi/{$cfdi->uuid}", ['type' => 'issued', 'motive' => $reason])
            ->throw()
            ->successful();
    }

    protected function client(): PendingRequest
    {
        return Http::baseUrl(config('services.facturama.base_url', 'https://apisandbox.facturama.mx'))
            ->withBasicAuth(
                config('services.facturama.user', ''),
                config('services.facturama.password', ''),
            )
            ->acceptJson();
    }

    protected function payload(CfdiDocument $cfdi, Tenant $tenant): array
    {
        $items = collect($cfdi->items ?? [])->map(function (array $item) use ($cfdi) {
            $amount = ((int) data_get($item, 'amount_cents')) / 100;

            $concept = [
                'ProductCode' => data_get($item, 'sat_product_key'),
                'Description' => data_get($item, 'description'),
                'UnitCode' => 'E48',
                'Quantity' => 1,
                'UnitPrice' => $amount,
                'Subtotal' => $amount,
                'Total' => $amount,
                'TaxObject' => data_get($item, 'objeto_imp', '01'),
            ];

            $iedu = collect($cfdi->iedu ?? [])
                ->firstWhere('charge_id', data_get($item, 'charge_id'));

            if ($iedu) {
                $concept['Complement'] = [
                    'EducationalInstitution' => [
                        'StudentsName' => data_get($iedu, 'student_name'),
                        'Curp' => data_get($iedu, 'curp'),
                        'EducationLevel' => data_get($iedu, 'level'),
                        'AutRvoe' => data_get($iedu, 'rvoe'),
                        'PaymentRfc' => $cfdi->receptor_rfc,
                    ],
                ];
            }

            return $concept;
        })->values()->all();

        $payload = [
            'Serie' => $cfdi->series,
            'Folio' => $cfdi->folio,
            'CfdiType' => $cfdi->type === CfdiType::Pago->value ? 'P' : 'I',
            'Currency' => $cfdi->currency ?? 'MXN',
            'ExpeditionPlace' => $tenant->tax_zip_code,
            'PaymentForm' => $cfdi->payment_form,
            'PaymentMethod' => $cfdi->payment_method,
            'Receiver' => [
                'Rfc' => $cfdi->receptor_rfc,
                'Name' => $cfdi->receptor_name,
                'FiscalRegime' => $cfdi->receptor_tax_regime,
                'TaxZipCode' => $cfdi->receptor_zip,
                'CfdiUse' => $cfdi->cfdi_use,
            ],
            'Items' => $items,
        ];

        if ($cfdi->type === CfdiType::Pago->value) {
            $payload['Complement'] = [
                'Payments' => [[
                    'Date' => optional($cfdi->payment?->paid_at)->toDateString(),
                    'PaymentForm' => $cfdi->payment_form,
                    'Amount' => $cfdi->total_cents / 100,
                    'RelatedDocuments' => [[
                        'Uuid' => $cfdi->relatedCfdi?->uuid,
                        'Currency' => 'MXN',
                        'PaymentMethod' => 'PPD',
                        'AmountPaid' => $cfdi->total_cents / 100,
                    ]],
                ]],
            ];
        }

        return $payload;
    }
}
