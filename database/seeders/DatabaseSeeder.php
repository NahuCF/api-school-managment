<?php

namespace Database\Seeders;

use App\Enums\ChargeStatus;
use App\Enums\ConceptKind;
use App\Enums\LeadStatus;
use App\Enums\PaymentChannel;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\Role;
use App\Enums\ScholarshipKind;
use App\Enums\ScholarshipType;
use App\Enums\StudentLevel;
use App\Models\Assignment;
use App\Models\AttendanceRecord;
use App\Models\Charge;
use App\Models\ChargeConcept;
use App\Models\Family;
use App\Models\FeeSchedule;
use App\Models\GradeEntry;
use App\Models\Guardian;
use App\Models\LateFeeRule;
use App\Models\Lead;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Models\ReminderRule;
use App\Models\Scholarship;
use App\Models\SchoolEvent;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Tenant;
use App\Models\User;
use App\Models\WaTemplate;
use App\Support\TenantContext;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $tenant = Tenant::query()->create([
            'name' => 'Colegio Benito Juárez',
            'legal_name' => 'Colegio Benito Juárez SC',
            'rfc' => 'CBJ010101AAA',
            'tax_regime' => '601',
            'tax_zip_code' => '06600',
            'rvoe_by_level' => [
                StudentLevel::Preescolar->value => 'RVOE-PRE-1001',
                StudentLevel::Primaria->value => 'RVOE-PRI-2002',
                StudentLevel::Secundaria->value => 'RVOE-SEC-3003',
            ],
            'school_cycle' => '2026-2027',
            'pac_driver' => 'fake',
            'payment_processor' => 'fake',
            'whatsapp_driver' => 'fake',
        ]);

        app(TenantContext::class)->set($tenant);

        User::query()->create([
            'tenant_id' => $tenant->id,
            'name' => 'Director Demo',
            'email' => 'director@demo.mx',
            'password' => Hash::make('password'),
            'role' => Role::Owner->value,
            'language' => 'es',
        ]);

        User::query()->create([
            'tenant_id' => $tenant->id,
            'name' => 'Secretaria Demo',
            'email' => 'secretaria@demo.mx',
            'password' => Hash::make('password'),
            'role' => Role::Secretary->value,
            'language' => 'es',
        ]);

        $colegiatura = ChargeConcept::query()->create([
            'name' => 'Colegiatura',
            'code' => 'COL',
            'kind' => ConceptKind::Colegiatura->value,
            'iedu_eligible' => true,
        ]);

        ChargeConcept::query()->create([
            'name' => 'Inscripción',
            'code' => 'INS',
            'kind' => ConceptKind::Inscripcion->value,
            'iedu_eligible' => true,
        ]);

        ChargeConcept::query()->create([
            'name' => 'Comedor',
            'code' => 'COM',
            'kind' => ConceptKind::Extra->value,
        ]);

        foreach ([StudentLevel::Preescolar, StudentLevel::Primaria, StudentLevel::Secundaria] as $level) {
            FeeSchedule::query()->create([
                'charge_concept_id' => $colegiatura->id,
                'cycle' => '2026-2027',
                'level' => $level->value,
                'amount_cents' => match ($level) {
                    StudentLevel::Preescolar => 380000,
                    StudentLevel::Primaria => 450000,
                    default => 520000,
                },
                'due_day' => 10,
            ]);
        }

        LateFeeRule::query()->create([
            'type' => 'percent',
            'value' => 500,
            'grace_days' => 5,
        ]);

        WaTemplate::query()->create([
            'key' => 'overdue_reminder',
            'name' => 'Recordatorio de adeudo',
            'body' => 'Hola {{nombre}}, le recordamos que tiene un adeudo de {{monto}} con vencimiento {{vencimiento}}. Puede pagar en caja o solicitar su liga de pago.',
        ]);

        WaTemplate::query()->create([
            'key' => 'payment_confirmation',
            'name' => 'Confirmación de pago',
            'body' => 'Hola {{nombre}}, confirmamos su pago de {{monto}}. ¡Gracias!',
        ]);

        ReminderRule::query()->create([
            'name' => '3 días antes del vencimiento',
            'offset_days' => -3,
            'template_key' => 'overdue_reminder',
        ]);

        ReminderRule::query()->create([
            'name' => '5 días después de vencido',
            'offset_days' => 5,
            'template_key' => 'overdue_reminder',
        ]);

        $surnames = ['García', 'Hernández', 'López', 'Martínez', 'Pérez', 'Ramírez', 'Sánchez', 'Torres', 'Flores', 'Rivera'];

        foreach ($surnames as $i => $surname) {
            $family = Family::query()->create(['name' => "Familia {$surname}"]);

            $guardian = Guardian::query()->create([
                'family_id' => $family->id,
                'name' => fake()->firstNameFemale().' '.$surname,
                'phone' => fake()->numerify('5255########'),
                'email' => strtolower($surname).$i.'@example.com',
                'rfc' => strtoupper(fake()->bothify('????######???')),
                'tax_zip_code' => '06600',
                'tax_regime' => '605',
                'cfdi_use' => 'D10',
                'is_primary' => true,
            ]);

            $studentCount = $i % 3 === 0 ? 2 : 1;

            for ($s = 0; $s < $studentCount; $s++) {
                $level = [StudentLevel::Preescolar, StudentLevel::Primaria, StudentLevel::Secundaria][($i + $s) % 3];

                $student = Student::query()->create([
                    'family_id' => $family->id,
                    'first_name' => fake()->firstName(),
                    'last_name' => $surname.' '.fake()->lastName(),
                    'curp' => strtoupper(fake()->bothify('????######??????##')),
                    'level' => $level->value,
                    'grade' => (string) fake()->numberBetween(1, 6),
                    'group' => ['A', 'B'][$s % 2],
                    'status' => 'active',
                    'enrolled_at' => '2026-08-24',
                ]);

                $guardian->students()->attach($student->id, ['kinship' => 'madre', 'pickup_authorized' => true]);

                if ($i % 4 === 0 && $s === 0) {
                    Scholarship::query()->create([
                        'student_id' => $student->id,
                        'charge_concept_id' => $colegiatura->id,
                        'kind' => ScholarshipKind::Beca->value,
                        'type' => ScholarshipType::Percent->value,
                        'value' => 2500,
                        'reason' => 'Beca académica',
                    ]);
                }

                $amount = match ($level) {
                    StudentLevel::Preescolar => 380000,
                    StudentLevel::Primaria => 450000,
                    default => 520000,
                };

                foreach ([['2026-04', -2], ['2026-05', -1], ['2026-06', 0], ['2026-07', 1]] as [$period, $offset]) {
                    $dueDate = now()->startOfMonth()->addMonths($offset)->setDay(10);

                    $charge = Charge::query()->create([
                        'student_id' => $student->id,
                        'charge_concept_id' => $colegiatura->id,
                        'description' => 'Colegiatura '.$dueDate->locale('es')->isoFormat('MMMM YYYY'),
                        'period' => $period,
                        'amount_cents' => $amount,
                        'discount_cents' => $i % 4 === 0 && $s === 0 ? (int) round($amount * 0.25) : 0,
                        'status' => ChargeStatus::Pending->value,
                        'due_date' => $dueDate->toDateString(),
                    ]);

                    $shouldPay = $offset === -2 || ($offset === -1 && $i % 3 !== 0);

                    if ($shouldPay) {
                        $total = $charge->amount_cents - $charge->discount_cents;

                        $payment = Payment::query()->create([
                            'family_id' => $family->id,
                            'student_id' => $student->id,
                            'method' => [PaymentMethod::Cash, PaymentMethod::Transfer, PaymentMethod::Card][$i % 3]->value,
                            'channel' => PaymentChannel::Caja->value,
                            'amount_cents' => $total,
                            'status' => PaymentStatus::Completed->value,
                            'paid_at' => $dueDate->copy()->subDays(2),
                        ]);

                        PaymentAllocation::query()->create([
                            'payment_id' => $payment->id,
                            'charge_id' => $charge->id,
                            'amount_cents' => $total,
                        ]);

                        $charge->update(['paid_cents' => $total, 'status' => ChargeStatus::Paid->value]);
                    }
                }
            }
        }

        $subjects = collect(['Matemáticas', 'Español', 'Ciencias Naturales', 'Historia', 'Inglés'])
            ->map(fn (string $name) => Subject::query()->create([
                'name' => $name,
                'level' => StudentLevel::Primaria->value,
            ]));

        foreach (Student::query()->where('level', StudentLevel::Primaria->value)->get() as $student) {
            foreach ($subjects as $subject) {
                GradeEntry::query()->create([
                    'student_id' => $student->id,
                    'subject_id' => $subject->id,
                    'term' => 'T1',
                    'score' => fake()->randomFloat(2, 65, 100),
                ]);
            }

            foreach (range(0, 4) as $daysAgo) {
                $date = now()->subDays($daysAgo + 1);

                if ($date->isWeekend()) {
                    continue;
                }

                AttendanceRecord::query()->create([
                    'student_id' => $student->id,
                    'date' => $date->toDateString(),
                    'status' => fake()->randomElement(['presente', 'presente', 'presente', 'retardo', 'ausente']),
                ]);
            }
        }

        Assignment::query()->create([
            'subject_id' => $subjects->first()->id,
            'title' => 'Ejercicios de fracciones pág. 42',
            'level' => StudentLevel::Primaria->value,
            'grade' => '3',
            'due_date' => now()->addDays(3)->toDateString(),
        ]);

        SchoolEvent::query()->create([
            'title' => 'Junta de padres de familia',
            'type' => 'evento',
            'starts_on' => now()->addDays(10)->toDateString(),
        ]);

        SchoolEvent::query()->create([
            'title' => 'Suspensión de labores (consejo técnico)',
            'type' => 'suspension',
            'starts_on' => now()->addDays(17)->toDateString(),
        ]);

        foreach ([
            ['Mariana Soto', LeadStatus::Nuevo],
            ['Carlos Ibarra', LeadStatus::Contactado],
            ['Lucía Méndez', LeadStatus::Entrevista],
            ['Jorge Ortega', LeadStatus::Aplico],
            ['Renata Cruz', LeadStatus::Inscrito],
        ] as [$name, $status]) {
            Lead::query()->create([
                'contact_name' => $name,
                'phone' => fake()->numerify('5255########'),
                'email' => fake()->safeEmail(),
                'student_name' => fake()->firstName(),
                'level' => StudentLevel::Primaria->value,
                'source' => fake()->randomElement(['referencia', 'facebook', 'sitio web']),
                'status' => $status->value,
            ]);
        }

        app(TenantContext::class)->clear();
    }
}
