<?php

use App\Models\Charge;
use App\Models\ChargeConcept;
use App\Models\Family;
use App\Models\Guardian;
use App\Models\Student;

function cfdiIngresoSetup(array $guardianAttrs = [], string $level = 'primaria'): array
{
    $family = Family::factory()->create();

    $guardian = Guardian::factory()->create(array_merge([
        'family_id' => $family->id,
        'rfc' => 'GOAM840101AB1',
        'tax_zip_code' => '06700',
        'tax_regime' => '605',
    ], $guardianAttrs));

    $student = Student::factory()->create([
        'family_id' => $family->id,
        'level' => $level,
        'curp' => 'GOAM840101HDFLRN09',
        'first_name' => 'Ana',
        'last_name' => 'Gomez Lopez',
    ]);

    return [$guardian, $student];
}

it('builds a draft ingreso with items math, iedu and receptor fields', function () {
    $user = actingAsTenantUser();
    $user->tenant->update(['rvoe_by_level' => ['primaria' => 'RVOE-PRIM-001', 'secundaria' => 'RVOE-SEC-002']]);

    [$guardian, $student] = cfdiIngresoSetup();

    $concept = ChargeConcept::factory()->create(['iedu_eligible' => true, 'sat_product_key' => '86121500']);

    $charge = Charge::factory()->create([
        'student_id' => $student->id,
        'charge_concept_id' => $concept->id,
        'amount_cents' => 500000,
        'discount_cents' => 50000,
        'late_fee_cents' => 10000,
    ]);

    $response = $this->postJson('/api/cfdi', [
        'charge_ids' => [$charge->id],
        'guardian_id' => $guardian->id,
        'payment_method' => 'PUE',
        'payment_form' => '03',
    ])->assertCreated();

    $response
        ->assertJsonPath('data.type', 'ingreso')
        ->assertJsonPath('data.status', 'draft')
        ->assertJsonPath('data.series', 'A')
        ->assertJsonPath('data.folio', '1')
        ->assertJsonPath('data.receptor_rfc', 'GOAM840101AB1')
        ->assertJsonPath('data.receptor_zip', '06700')
        ->assertJsonPath('data.receptor_tax_regime', '605')
        ->assertJsonPath('data.cfdi_use', 'D10')
        ->assertJsonPath('data.payment_method', 'PUE')
        ->assertJsonPath('data.payment_form', '03')
        // amount - discount + late fee
        ->assertJsonPath('data.items.0.amount_cents', 460000)
        ->assertJsonPath('data.items.0.sat_product_key', '86121500')
        ->assertJsonPath('data.items.0.objeto_imp', '01')
        ->assertJsonPath('data.total_cents', 460000)
        ->assertJsonPath('data.iedu.0.curp', 'GOAM840101HDFLRN09')
        ->assertJsonPath('data.iedu.0.level', 'primaria')
        ->assertJsonPath('data.iedu.0.rvoe', 'RVOE-PRIM-001')
        ->assertJsonPath('data.iedu.0.student_name', 'Ana Gomez Lopez');
});

it('uses the RVOE matching the student level and sums multiple charges', function () {
    $user = actingAsTenantUser();
    $user->tenant->update(['rvoe_by_level' => ['primaria' => 'RVOE-PRIM-001', 'secundaria' => 'RVOE-SEC-002']]);

    [$guardian, $student] = cfdiIngresoSetup(level: 'secundaria');

    $ieduConcept = ChargeConcept::factory()->create(['iedu_eligible' => true]);
    $otherConcept = ChargeConcept::factory()->create(['iedu_eligible' => false, 'name' => 'Inscripcion', 'sat_product_key' => '86121800']);

    $tuition = Charge::factory()->create([
        'student_id' => $student->id,
        'charge_concept_id' => $ieduConcept->id,
        'amount_cents' => 300000,
    ]);
    $inscription = Charge::factory()->create([
        'student_id' => $student->id,
        'charge_concept_id' => $otherConcept->id,
        'amount_cents' => 150000,
        'discount_cents' => 25000,
    ]);

    $response = $this->postJson('/api/cfdi', [
        'charge_ids' => [$tuition->id, $inscription->id],
        'guardian_id' => $guardian->id,
        'payment_method' => 'PPD',
    ])->assertCreated();

    $response
        ->assertJsonPath('data.total_cents', 425000)
        ->assertJsonPath('data.payment_method', 'PPD')
        // PPD always stamps forma de pago 99 (por definir)
        ->assertJsonPath('data.payment_form', '99')
        ->assertJsonCount(2, 'data.items')
        // only the iedu-eligible concept gets an IEDU entry
        ->assertJsonCount(1, 'data.iedu')
        ->assertJsonPath('data.iedu.0.rvoe', 'RVOE-SEC-002')
        ->assertJsonPath('data.iedu.0.amount_cents', 300000);
});

it('increments the folio per tenant and series', function () {
    actingAsTenantUser();

    [$guardian, $student] = cfdiIngresoSetup();
    $concept = ChargeConcept::factory()->create();

    foreach ([1, 2] as $i) {
        $charge = Charge::factory()->create([
            'student_id' => $student->id,
            'charge_concept_id' => $concept->id,
        ]);

        $this->postJson('/api/cfdi', [
            'charge_ids' => [$charge->id],
            'guardian_id' => $guardian->id,
            'payment_method' => 'PUE',
            'payment_form' => '01',
        ])->assertCreated()->assertJsonPath('data.folio', (string) $i);
    }
});

it('rejects a guardian without rfc', function () {
    actingAsTenantUser();

    [$guardian, $student] = cfdiIngresoSetup(['rfc' => null]);
    $charge = Charge::factory()->create(['student_id' => $student->id]);

    $this->postJson('/api/cfdi', [
        'charge_ids' => [$charge->id],
        'guardian_id' => $guardian->id,
        'payment_method' => 'PUE',
        'payment_form' => '01',
    ])->assertUnprocessable()->assertJsonPath('message_code', 'guardian_missing_rfc');
});

it('rejects cancelled charges', function () {
    actingAsTenantUser();

    [$guardian, $student] = cfdiIngresoSetup();
    $charge = Charge::factory()->create(['student_id' => $student->id, 'status' => 'cancelled']);

    $this->postJson('/api/cfdi', [
        'charge_ids' => [$charge->id],
        'guardian_id' => $guardian->id,
        'payment_method' => 'PUE',
        'payment_form' => '01',
    ])->assertUnprocessable()->assertJsonPath('message_code', 'charge_cancelled');
});

it('validates payment_method', function () {
    actingAsTenantUser();

    [$guardian, $student] = cfdiIngresoSetup();
    $charge = Charge::factory()->create(['student_id' => $student->id]);

    $this->postJson('/api/cfdi', [
        'charge_ids' => [$charge->id],
        'guardian_id' => $guardian->id,
        'payment_method' => 'CASH',
    ])->assertUnprocessable()->assertJsonValidationErrors(['payment_method']);
});

it('cannot build a cfdi from another tenants charges or guardian', function () {
    actingAsTenantUser();

    [$guardian, $student] = cfdiIngresoSetup();
    $charge = Charge::factory()->create(['student_id' => $student->id]);

    $other = otherTenantUser();
    $this->actingAs($other)->withHeader('X-Tenant', $other->tenant_id);

    $this->postJson('/api/cfdi', [
        'charge_ids' => [$charge->id],
        'guardian_id' => $guardian->id,
        'payment_method' => 'PUE',
        'payment_form' => '01',
    ])->assertNotFound();
});

it('does not list another tenants cfdis', function () {
    actingAsTenantUser();

    [$guardian, $student] = cfdiIngresoSetup();
    $charge = Charge::factory()->create(['student_id' => $student->id]);

    $this->postJson('/api/cfdi', [
        'charge_ids' => [$charge->id],
        'guardian_id' => $guardian->id,
        'payment_method' => 'PUE',
        'payment_form' => '01',
    ])->assertCreated();

    $this->getJson('/api/cfdi')->assertOk()->assertJsonCount(1, 'data');

    $other = otherTenantUser();
    $this->actingAs($other)->withHeader('X-Tenant', $other->tenant_id);

    $this->getJson('/api/cfdi')->assertOk()->assertJsonCount(0, 'data');
});
