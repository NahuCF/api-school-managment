<?php

use App\Enums\CfdiStatus;
use App\Enums\CfdiType;
use App\Models\CfdiDocument;
use App\Models\Charge;
use App\Models\ChargeConcept;
use App\Models\Family;
use App\Models\Guardian;
use App\Models\Payment;
use App\Models\Student;
use App\Services\AllocationService;
use Illuminate\Support\Facades\Storage;

/**
 * Builds and stamps an ingreso CFDI for a fresh charge.
 * Returns [Charge, CfdiDocument (stamped ingreso), Family].
 */
function repStampedIngreso(string $paymentMethod = 'PPD'): array
{
    $family = Family::factory()->create();

    $guardian = Guardian::factory()->create([
        'family_id' => $family->id,
        'rfc' => 'GOAM840101AB1',
        'tax_zip_code' => '06700',
        'tax_regime' => '605',
    ]);

    $student = Student::factory()->create(['family_id' => $family->id]);
    $concept = ChargeConcept::factory()->create();

    $charge = Charge::factory()->create([
        'student_id' => $student->id,
        'charge_concept_id' => $concept->id,
        'amount_cents' => 500000,
    ]);

    $build = test()->postJson('/api/cfdi', [
        'charge_ids' => [$charge->id],
        'guardian_id' => $guardian->id,
        'payment_method' => $paymentMethod,
        'payment_form' => $paymentMethod === 'PUE' ? '01' : null,
    ])->assertCreated();

    $cfdiId = $build->json('data.id');
    test()->postJson("/api/cfdi/{$cfdiId}/stamp")->assertOk();

    return [$charge, CfdiDocument::findOrFail($cfdiId), $family];
}

it('auto-issues a stamped REP when a payment allocates to a stamped PPD ingreso', function () {
    Storage::fake('local');
    actingAsTenantUser();

    [$charge, $ingreso, $family] = repStampedIngreso('PPD');

    $payment = Payment::factory()->create([
        'family_id' => $family->id,
        'method' => 'transfer',
        'amount_cents' => 200000,
    ]);

    app(AllocationService::class)->allocate($payment, [
        ['charge_id' => $charge->id, 'amount_cents' => 200000],
    ]);

    $rep = CfdiDocument::query()->where('type', CfdiType::Pago->value)->sole();

    expect($rep->related_cfdi_id)->toBe($ingreso->id)
        ->and($rep->payment_id)->toBe($payment->id)
        ->and($rep->total_cents)->toBe(200000)
        ->and($rep->payment_form)->toBe('03')
        ->and($rep->status)->toBe(CfdiStatus::Stamped->value)
        ->and($rep->uuid)->not->toBeNull()
        ->and($rep->receptor_rfc)->toBe($ingreso->receptor_rfc)
        ->and($rep->series)->toBe('P')
        ->and($rep->folio)->toBe('1');

    // the REP XML references the ingreso UUID
    $xml = Storage::disk('local')->get($rep->xml_path);
    expect($xml)->toContain('pago20:Pagos')
        ->toContain('IdDocumento="'.$ingreso->uuid.'"')
        ->toContain('FormaDePagoP="03"')
        ->toContain('Monto="2000.00"');
});

it('maps cash payments to forma de pago 01', function () {
    Storage::fake('local');
    actingAsTenantUser();

    [$charge, $ingreso, $family] = repStampedIngreso('PPD');

    $payment = Payment::factory()->create([
        'family_id' => $family->id,
        'method' => 'cash',
        'amount_cents' => 100000,
    ]);

    app(AllocationService::class)->allocate($payment, [
        ['charge_id' => $charge->id, 'amount_cents' => 100000],
    ]);

    $rep = CfdiDocument::query()->where('type', CfdiType::Pago->value)->sole();

    expect($rep->payment_form)->toBe('01')
        ->and($rep->total_cents)->toBe(100000);
});

it('does not issue a REP for a PUE ingreso', function () {
    Storage::fake('local');
    actingAsTenantUser();

    [$charge, $ingreso, $family] = repStampedIngreso('PUE');

    $payment = Payment::factory()->create([
        'family_id' => $family->id,
        'method' => 'cash',
        'amount_cents' => 500000,
    ]);

    app(AllocationService::class)->allocate($payment, [
        ['charge_id' => $charge->id, 'amount_cents' => 500000],
    ]);

    expect(CfdiDocument::query()->where('type', CfdiType::Pago->value)->exists())->toBeFalse();
});

it('does not issue a REP when the ingreso is still a draft', function () {
    Storage::fake('local');
    actingAsTenantUser();

    $family = Family::factory()->create();
    $guardian = Guardian::factory()->create(['family_id' => $family->id, 'rfc' => 'GOAM840101AB1']);
    $student = Student::factory()->create(['family_id' => $family->id]);
    $charge = Charge::factory()->create(['student_id' => $student->id]);

    $this->postJson('/api/cfdi', [
        'charge_ids' => [$charge->id],
        'guardian_id' => $guardian->id,
        'payment_method' => 'PPD',
    ])->assertCreated();

    $payment = Payment::factory()->create(['family_id' => $family->id, 'amount_cents' => 100000]);

    app(AllocationService::class)->allocate($payment, [
        ['charge_id' => $charge->id, 'amount_cents' => 100000],
    ]);

    expect(CfdiDocument::query()->where('type', CfdiType::Pago->value)->exists())->toBeFalse();
});

it('does not duplicate the REP when the same payment allocates again', function () {
    Storage::fake('local');
    actingAsTenantUser();

    [$charge, $ingreso, $family] = repStampedIngreso('PPD');

    $payment = Payment::factory()->create([
        'family_id' => $family->id,
        'method' => 'transfer',
        'amount_cents' => 300000,
    ]);

    $allocator = app(AllocationService::class);

    $allocator->allocate($payment, [['charge_id' => $charge->id, 'amount_cents' => 200000]]);
    $allocator->allocate($payment, [['charge_id' => $charge->id, 'amount_cents' => 100000]]);

    expect(CfdiDocument::query()->where('type', CfdiType::Pago->value)->count())->toBe(1);
});
