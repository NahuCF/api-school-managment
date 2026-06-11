<?php

use App\Enums\ChargeStatus;
use App\Enums\LeadStatus;
use App\Enums\OfferStatus;
use App\Enums\PaymentStatus;
use App\Enums\StudentStatus;
use App\Models\Charge;
use App\Models\EnrollmentOffer;
use App\Models\Lead;
use App\Models\Payment;
use App\Models\Student;
use App\Models\WaMessage;
use App\Support\TenantContext;

it('computes collected, outstanding, overdue, delinquency and aging buckets', function () {
    // Mid-month noon: keeps "earlier this month" and "today" payments disjoint
    // and avoids midnight/1st-of-month flakiness. All dashboard date math uses
    // PHP-bound dates, so freezing Carbon is enough.
    $this->travelTo('2026-06-15 12:00:00');

    actingAsTenantUser();

    // Collected: 1000.00 earlier this month + 250.00 today = MTD; today only 250.00.
    Payment::factory()->create(['amount_cents' => 100000, 'paid_at' => now()->startOfMonth()->addHours(8)]);
    Payment::factory()->create(['amount_cents' => 25000, 'paid_at' => now()->startOfDay()->addHours(1)]);
    // Not counted: previous month and non-completed.
    Payment::factory()->create(['amount_cents' => 99900, 'paid_at' => now()->subMonthNoOverflow()]);
    Payment::factory()->create(['amount_cents' => 88800, 'paid_at' => now(), 'status' => PaymentStatus::Failed->value]);

    // Outstanding charges across aging boundaries (amount - discount + late fee - paid).
    Charge::factory()->create(['amount_cents' => 10000, 'due_date' => now()->addDays(3)->toDateString()]); // current
    Charge::factory()->create(['amount_cents' => 20000, 'due_date' => now()->toDateString()]); // due today => current
    Charge::factory()->create(['amount_cents' => 30000, 'due_date' => now()->subDays(1)->toDateString()]); // d1_30
    Charge::factory()->create(['amount_cents' => 40000, 'due_date' => now()->subDays(30)->toDateString()]); // d1_30 boundary
    Charge::factory()->create(['amount_cents' => 50000, 'due_date' => now()->subDays(31)->toDateString()]); // d31_60
    Charge::factory()->create(['amount_cents' => 60000, 'due_date' => now()->subDays(60)->toDateString()]); // d31_60 boundary
    Charge::factory()->create(['amount_cents' => 70000, 'due_date' => now()->subDays(90)->toDateString()]); // d61_90 boundary
    Charge::factory()->create(['amount_cents' => 80000, 'due_date' => now()->subDays(91)->toDateString()]); // d90_plus
    // Partial overdue: outstanding = 100000 - 5000 + 1000 - 40000 = 56000 (d1_30).
    Charge::factory()->create([
        'amount_cents' => 100000, 'discount_cents' => 5000, 'late_fee_cents' => 1000, 'paid_cents' => 40000,
        'status' => ChargeStatus::Partial->value, 'due_date' => now()->subDays(10)->toDateString(),
    ]);
    // Ignored: paid and cancelled.
    Charge::factory()->create(['amount_cents' => 12345, 'status' => ChargeStatus::Paid->value, 'paid_cents' => 12345, 'due_date' => now()->subDays(5)->toDateString()]);
    Charge::factory()->create(['amount_cents' => 54321, 'status' => ChargeStatus::Cancelled->value, 'due_date' => now()->subDays(5)->toDateString()]);

    $response = $this->getJson('/api/dashboard')->assertOk();

    $overdue = 30000 + 40000 + 50000 + 60000 + 70000 + 80000 + 56000; // 386000

    $response->assertJsonPath('data.collected_mtd_cents', 125000)
        ->assertJsonPath('data.collected_today_cents', 25000)
        ->assertJsonPath('data.outstanding_total_cents', 30000 + $overdue)
        ->assertJsonPath('data.overdue_cents', $overdue)
        ->assertJsonPath('data.delinquency_rate_bp', (int) round($overdue / ($overdue + 125000) * 10000))
        ->assertJsonPath('data.aging.current', 30000)
        ->assertJsonPath('data.aging.d1_30', 30000 + 40000 + 56000)
        ->assertJsonPath('data.aging.d31_60', 50000 + 60000)
        ->assertJsonPath('data.aging.d61_90', 70000)
        ->assertJsonPath('data.aging.d90_plus', 80000);
});

it('returns zero delinquency when nothing is collected and nothing is overdue', function () {
    actingAsTenantUser();

    $this->getJson('/api/dashboard')->assertOk()
        ->assertJsonPath('data.collected_mtd_cents', 0)
        ->assertJsonPath('data.overdue_cents', 0)
        ->assertJsonPath('data.delinquency_rate_bp', 0)
        ->assertJsonPath('data.outstanding_total_cents', 0);
});

it('lists the next five upcoming charges with outstanding amounts', function () {
    actingAsTenantUser();

    $student = Student::factory()->create(['first_name' => 'Juan', 'last_name' => 'Perez']);

    foreach (range(1, 6) as $days) {
        Charge::factory()->create([
            'student_id' => $student->id,
            'description' => "Cargo {$days}",
            'amount_cents' => 10000,
            'due_date' => now()->addDays($days)->toDateString(),
        ]);
    }
    // Overdue and paid charges are excluded from upcoming.
    Charge::factory()->create(['student_id' => $student->id, 'due_date' => now()->subDay()->toDateString()]);
    $first = Charge::factory()->create([
        'student_id' => $student->id,
        'description' => 'Hoy',
        'amount_cents' => 20000,
        'paid_cents' => 5000,
        'status' => ChargeStatus::Partial->value,
        'due_date' => now()->toDateString(),
    ]);

    $response = $this->getJson('/api/dashboard')->assertOk();

    $upcoming = $response->json('data.upcoming_due');
    expect($upcoming)->toHaveCount(5);

    expect($upcoming[0]['id'])->toBe($first->id);
    expect($upcoming[0]['student_name'])->toBe('Juan Perez');
    expect($upcoming[0]['description'])->toBe('Hoy');
    expect($upcoming[0]['outstanding_cents'])->toBe(15000);
    expect($upcoming[1]['description'])->toBe('Cargo 1');
    expect($upcoming[4]['description'])->toBe('Cargo 4');
});

it('returns funnels, recent payments, active students and wa messages today', function () {
    actingAsTenantUser();

    Lead::factory()->count(2)->create(['status' => LeadStatus::Nuevo->value]);
    Lead::factory()->create(['status' => LeadStatus::Inscrito->value]);

    EnrollmentOffer::factory()->count(3)->create(['status' => OfferStatus::Invited->value]);
    EnrollmentOffer::factory()->create(['status' => OfferStatus::Paid->value]);

    Student::factory()->count(2)->create();
    Student::factory()->create(['status' => StudentStatus::Withdrawn->value]);

    foreach (range(1, 6) as $i) {
        Payment::factory()->create(['amount_cents' => $i * 1000, 'paid_at' => now()->subMinutes($i)]);
    }
    Payment::factory()->create(['status' => PaymentStatus::Pending->value, 'paid_at' => now()]);

    WaMessage::factory()->count(2)->create();
    WaMessage::factory()->create(['created_at' => now()->subDays(2)]);

    $response = $this->getJson('/api/dashboard')->assertOk();

    $response->assertJsonPath('data.admissions_funnel.nuevo', 2)
        ->assertJsonPath('data.admissions_funnel.inscrito', 1)
        ->assertJsonPath('data.admissions_funnel.perdido', 0)
        ->assertJsonPath('data.enrollment_funnel.invited', 3)
        ->assertJsonPath('data.enrollment_funnel.paid', 1)
        ->assertJsonPath('data.enrollment_funnel.declined', 0)
        ->assertJsonPath('data.wa_messages_today', 2);

    // Each enrollment offer creates a student; +3 created here, withdrawn excluded.
    expect($response->json('data.students_active'))->toBe(2 + 4);

    $recent = $response->json('data.recent_payments');
    expect($recent)->toHaveCount(5)
        ->and($recent[0]['amount_cents'])->toBe(1000)
        ->and($recent[0]['method'])->toBe('cash')
        ->and($recent[0]['family_name'])->not->toBeNull();
});

it('only counts the current tenant data', function () {
    $other = otherTenantUser();
    app(TenantContext::class)->set($other->tenant);

    Payment::factory()->create(['amount_cents' => 70000, 'paid_at' => now()]);
    Charge::factory()->create(['amount_cents' => 30000, 'due_date' => now()->subDays(5)->toDateString()]);
    Lead::factory()->create();
    Student::factory()->create();

    actingAsTenantUser();

    $this->getJson('/api/dashboard')->assertOk()
        ->assertJsonPath('data.collected_mtd_cents', 0)
        ->assertJsonPath('data.outstanding_total_cents', 0)
        ->assertJsonPath('data.overdue_cents', 0)
        ->assertJsonPath('data.admissions_funnel.nuevo', 0)
        ->assertJsonPath('data.students_active', 0)
        ->assertJsonPath('data.upcoming_due', [])
        ->assertJsonPath('data.recent_payments', []);
});
