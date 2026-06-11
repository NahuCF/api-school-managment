<?php

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Exports\PolizaExport;
use App\Models\Charge;
use App\Models\ChargeConcept;
use App\Models\Family;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Models\Student;
use App\Support\TenantContext;
use Maatwebsite\Excel\Facades\Excel;

function seedPolizaAllocation(array $payment = [], array $charge = [], int $amountCents = 150000): PaymentAllocation
{
    $family = Family::factory()->create(['name' => 'Familia Perez']);
    $student = Student::factory()->create([
        'family_id' => $family->id,
        'first_name' => 'Juan',
        'last_name' => 'Perez',
    ]);
    $concept = ChargeConcept::factory()->create(['name' => 'Colegiatura']);

    $model = Payment::factory()->create(array_merge([
        'family_id' => $family->id,
        'method' => PaymentMethod::Cash->value,
        'amount_cents' => $amountCents,
        'reference' => 'REF-001',
        'paid_at' => '2026-06-05 12:00:00',
    ], $payment));

    $chargeModel = Charge::factory()->create(array_merge([
        'student_id' => $student->id,
        'charge_concept_id' => $concept->id,
        'amount_cents' => $amountCents,
        'paid_cents' => $amountCents,
    ], $charge));

    return PaymentAllocation::factory()->create([
        'payment_id' => $model->id,
        'charge_id' => $chargeModel->id,
        'amount_cents' => $amountCents,
    ]);
}

it('downloads the poliza xlsx for a month', function () {
    actingAsTenantUser();
    Excel::fake();

    seedPolizaAllocation();

    $this->get('/api/exports/poliza?month=2026-06')->assertOk();

    Excel::assertDownloaded('poliza-2026-06.xlsx', function (PolizaExport $export) {
        $rows = $export->collection();

        return $export->month === '2026-06'
            && $rows->count() === 1
            && $export->headings() === ['Fecha', 'Folio', 'Concepto', 'Alumno', 'Familia', 'Método', 'Referencia', 'Cargo', 'Abono'];
    });
});

it('returns xlsx response headers on a real download', function () {
    actingAsTenantUser();
    seedPolizaAllocation();

    $response = $this->get('/api/exports/poliza?month=2026-06');

    $response->assertOk()
        ->assertHeader('content-disposition', 'attachment; filename=poliza-2026-06.xlsx');
});

it('builds one row per allocation with spanish labels and pesos amounts', function () {
    actingAsTenantUser();

    $allocation = seedPolizaAllocation(amountCents: 123450);

    // Second allocation on the same payment, different method label check via separate payment.
    seedPolizaAllocation(payment: ['method' => PaymentMethod::Spei->value, 'paid_at' => '2026-06-20 09:00:00', 'reference' => 'SPEI-9']);

    // Outside the month and non-completed — excluded.
    seedPolizaAllocation(payment: ['paid_at' => '2026-07-01 00:00:00']);
    seedPolizaAllocation(payment: ['status' => PaymentStatus::Pending->value]);

    $rows = (new PolizaExport('2026-06'))->collection()->values();

    expect($rows)->toHaveCount(2);

    $first = $rows->first();
    expect($first['fecha'])->toBe('2026-06-05')
        ->and($first['folio'])->toBe(strtoupper(substr($allocation->payment->id, -8)))
        ->and($first['concepto'])->toBe('Colegiatura')
        ->and($first['alumno'])->toBe('Juan Perez')
        ->and($first['familia'])->toBe('Familia Perez')
        ->and($first['metodo'])->toBe('efectivo')
        ->and($first['referencia'])->toBe('REF-001')
        ->and($first['cargo'])->toBe(0)
        ->and($first['abono'])->toBe('1234.50');

    expect($rows->last()['metodo'])->toBe('SPEI');
});

it('does not include other tenant allocations', function () {
    $other = otherTenantUser();
    test()->withHeader('X-Tenant', $other->tenant_id);
    app(TenantContext::class)->set($other->tenant);
    seedPolizaAllocation();

    actingAsTenantUser();

    expect((new PolizaExport('2026-06'))->collection())->toHaveCount(0);
});

it('rejects an invalid month format', function () {
    actingAsTenantUser();

    $this->getJson('/api/exports/poliza?month=junio')
        ->assertUnprocessable()
        ->assertJsonPath('message_code', 'invalid_month');

    $this->getJson('/api/exports/poliza?month=2026-13')
        ->assertUnprocessable()
        ->assertJsonPath('message_code', 'invalid_month');

    $this->getJson('/api/exports/poliza')
        ->assertUnprocessable()
        ->assertJsonPath('message_code', 'invalid_month');
});
