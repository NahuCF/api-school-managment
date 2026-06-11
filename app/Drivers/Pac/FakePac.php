<?php

namespace App\Drivers\Pac;

use App\Enums\CfdiType;
use App\Models\CfdiDocument;
use App\Models\Tenant;
use Illuminate\Support\Str;

/**
 * Local PAC driver. Generates a UUID v4 and a minimal but well-formed
 * CFDI 4.0 XML so the whole invoicing flow works without credentials.
 */
class FakePac implements Pac
{
    public function stamp(CfdiDocument $cfdi, Tenant $tenant): StampResult
    {
        return new StampResult(
            uuid: (string) Str::uuid(),
            xml: $this->buildXml($cfdi, $tenant),
        );
    }

    public function cancel(CfdiDocument $cfdi, Tenant $tenant, string $reason = '02'): bool
    {
        return true;
    }

    protected function buildXml(CfdiDocument $cfdi, Tenant $tenant): string
    {
        $tipo = match ($cfdi->type) {
            CfdiType::Pago->value => 'P',
            CfdiType::Egreso->value => 'E',
            default => 'I',
        };

        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n";
        $xml .= '<cfdi:Comprobante xmlns:cfdi="http://www.sat.gob.mx/cfd/4" Version="4.0"';
        $xml .= $this->attr('Serie', $cfdi->series);
        $xml .= $this->attr('Folio', $cfdi->folio);
        $xml .= $this->attr('TipoDeComprobante', $tipo);
        $xml .= $this->attr('Moneda', $cfdi->currency ?? 'MXN');
        $xml .= $this->attr('Total', $this->money($cfdi->total_cents));
        $xml .= $this->attr('MetodoPago', $cfdi->payment_method);
        $xml .= $this->attr('FormaPago', $cfdi->payment_form);
        $xml .= $this->attr('LugarExpedicion', $tenant->tax_zip_code);
        $xml .= '>';

        $xml .= '<cfdi:Emisor'
            .$this->attr('Rfc', $tenant->rfc)
            .$this->attr('Nombre', $tenant->legal_name)
            .$this->attr('RegimenFiscal', $tenant->tax_regime)
            .'/>';

        $xml .= '<cfdi:Receptor'
            .$this->attr('Rfc', $cfdi->receptor_rfc)
            .$this->attr('Nombre', $cfdi->receptor_name)
            .$this->attr('DomicilioFiscalReceptor', $cfdi->receptor_zip)
            .$this->attr('RegimenFiscalReceptor', $cfdi->receptor_tax_regime)
            .$this->attr('UsoCFDI', $cfdi->cfdi_use)
            .'/>';

        $xml .= '<cfdi:Conceptos>';

        foreach ($cfdi->items ?? [] as $item) {
            $xml .= '<cfdi:Concepto'
                .$this->attr('ClaveProdServ', data_get($item, 'sat_product_key'))
                .$this->attr('Cantidad', '1')
                .$this->attr('Descripcion', data_get($item, 'description'))
                .$this->attr('ValorUnitario', $this->money((int) data_get($item, 'amount_cents')))
                .$this->attr('Importe', $this->money((int) data_get($item, 'amount_cents')))
                .$this->attr('ObjetoImp', data_get($item, 'objeto_imp', '01'))
                .'/>';
        }

        if ($cfdi->type === CfdiType::Pago->value) {
            $xml .= '<cfdi:Concepto ClaveProdServ="84111506" Cantidad="1" Descripcion="Pago" ValorUnitario="0" Importe="0" ObjetoImp="01"/>';
        }

        $xml .= '</cfdi:Conceptos>';

        $complemento = '';

        if (! empty($cfdi->iedu)) {
            foreach ($cfdi->iedu as $entry) {
                $complemento .= '<iedu:instEducativas xmlns:iedu="http://www.sat.gob.mx/iedu" version="1.0"'
                    .$this->attr('nombreAlumno', data_get($entry, 'student_name'))
                    .$this->attr('CURP', data_get($entry, 'curp'))
                    .$this->attr('nivelEducativo', data_get($entry, 'level'))
                    .$this->attr('autRVOE', data_get($entry, 'rvoe'))
                    .$this->attr('pago', $this->money((int) data_get($entry, 'amount_cents')))
                    .'/>';
            }
        }

        if ($cfdi->type === CfdiType::Pago->value) {
            $complemento .= '<pago20:Pagos xmlns:pago20="http://www.sat.gob.mx/Pagos20" Version="2.0">'
                .'<pago20:Pago'
                .$this->attr('FechaPago', optional($cfdi->payment?->paid_at)->toDateString())
                .$this->attr('FormaDePagoP', $cfdi->payment_form)
                .$this->attr('MonedaP', $cfdi->currency ?? 'MXN')
                .$this->attr('Monto', $this->money($cfdi->total_cents))
                .'>'
                .'<pago20:DoctoRelacionado'
                .$this->attr('IdDocumento', $cfdi->relatedCfdi?->uuid)
                .$this->attr('MonedaDR', 'MXN')
                .$this->attr('ImpPagado', $this->money($cfdi->total_cents))
                .'/>'
                .'</pago20:Pago>'
                .'</pago20:Pagos>';
        }

        if ($complemento !== '') {
            $xml .= '<cfdi:Complemento>'.$complemento.'</cfdi:Complemento>';
        }

        $xml .= '</cfdi:Comprobante>';

        return $xml;
    }

    protected function attr(string $name, ?string $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        return ' '.$name.'="'.htmlspecialchars($value, ENT_QUOTES | ENT_XML1).'"';
    }

    protected function money(int $cents): string
    {
        return number_format($cents / 100, 2, '.', '');
    }
}
