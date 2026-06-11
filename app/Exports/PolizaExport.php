<?php

namespace App\Exports;

use App\Enums\PaymentStatus;
use App\Models\PaymentAllocation;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;

class PolizaExport implements FromCollection, WithHeadings
{
    protected const METHOD_LABELS = [
        'cash' => 'efectivo',
        'check' => 'cheque',
        'card' => 'tarjeta',
        'transfer' => 'transferencia',
        'spei' => 'SPEI',
        'oxxo' => 'OXXO',
        'link' => 'link',
    ];

    public function __construct(public string $month) {}

    public function headings(): array
    {
        return ['Fecha', 'Folio', 'Concepto', 'Alumno', 'Familia', 'Método', 'Referencia', 'Cargo', 'Abono'];
    }

    public function collection(): Collection
    {
        $start = Carbon::createFromFormat('Y-m-d', $this->month.'-01')->startOfMonth();
        $end = $start->copy()->endOfMonth();

        return PaymentAllocation::query()
            ->with(['payment.family', 'charge.concept', 'charge.student'])
            ->whereHas('payment', fn ($query) => $query
                ->where('status', PaymentStatus::Completed->value)
                ->whereBetween('paid_at', [$start, $end]))
            ->orderBy('id')
            ->get()
            ->map(function (PaymentAllocation $allocation) {
                $payment = $allocation->payment;
                $student = $allocation->charge?->student;

                return [
                    'fecha' => $payment->paid_at->toDateString(),
                    'folio' => strtoupper(substr($payment->id, -8)),
                    'concepto' => $allocation->charge?->concept?->name,
                    'alumno' => $student ? trim($student->first_name.' '.$student->last_name) : null,
                    'familia' => $payment->family?->name,
                    'metodo' => self::METHOD_LABELS[$payment->method] ?? $payment->method,
                    'referencia' => $payment->reference,
                    'cargo' => 0,
                    'abono' => number_format($allocation->amount_cents / 100, 2, '.', ''),
                ];
            });
    }
}
