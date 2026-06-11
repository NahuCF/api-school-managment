<?php

namespace App\Services;

use App\Enums\ChargeStatus;
use App\Enums\ConceptKind;
use App\Enums\LateFeeType;
use App\Enums\ScholarshipType;
use App\Enums\StudentStatus;
use App\Models\Charge;
use App\Models\FeeSchedule;
use App\Models\LateFeeRule;
use App\Models\Student;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use InvalidArgumentException;

class BillingService
{
    public function __construct(protected AllocationService $allocations) {}

    /**
     * Generate the monthly colegiatura charges for a period ('2026-09').
     * One charge per (student, concept, period) — idempotent. Active
     * scholarships are applied as discount_cents at generation time.
     *
     * Runs inside the current tenant context. Returns # charges created.
     */
    public function generateCharges(string $period): int
    {
        if (! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $period)) {
            throw new InvalidArgumentException('Period must be formatted as YYYY-MM.');
        }

        [$year, $month] = array_map(intval(...), explode('-', $period));
        $monthStart = CarbonImmutable::create($year, $month, 1);

        $fees = FeeSchedule::query()
            ->where('active', true)
            ->whereHas('concept', fn ($query) => $query
                ->where('kind', ConceptKind::Colegiatura->value)
                ->where('active', true))
            ->get();

        if ($fees->isEmpty()) {
            return 0;
        }

        $students = Student::query()
            ->where('status', StudentStatus::Active->value)
            ->with(['scholarships' => fn ($query) => $query->where('active', true)])
            ->get();

        $description = 'Colegiatura '.Str::ucfirst($monthStart->locale('es')->monthName).' '.$year;

        $created = 0;

        foreach ($students as $student) {
            foreach ($fees as $fee) {
                if ($fee->level !== $student->level) {
                    continue;
                }

                if ($fee->grade !== null && $fee->grade !== $student->grade) {
                    continue;
                }

                $exists = Charge::query()
                    ->where('student_id', $student->id)
                    ->where('charge_concept_id', $fee->charge_concept_id)
                    ->where('period', $period)
                    ->exists();

                if ($exists) {
                    continue;
                }

                $dueDate = $monthStart->day(min($fee->due_day, $monthStart->daysInMonth));

                Charge::query()->create([
                    'tenant_id' => $student->tenant_id,
                    'student_id' => $student->id,
                    'charge_concept_id' => $fee->charge_concept_id,
                    'fee_schedule_id' => $fee->id,
                    'description' => $description,
                    'period' => $period,
                    'amount_cents' => $fee->amount_cents,
                    'discount_cents' => $this->scholarshipDiscount($student, $fee->charge_concept_id, $fee->amount_cents, $dueDate),
                    'status' => ChargeStatus::Pending->value,
                    'due_date' => $dueDate,
                ]);

                $created++;
            }
        }

        return $created;
    }

    /**
     * Total scholarship discount for a student on a concept. Scholarships
     * targeting a null concept apply to everything; the sum is capped at
     * the charge amount.
     */
    protected function scholarshipDiscount(Student $student, string $conceptId, int $amountCents, CarbonImmutable $dueDate): int
    {
        $discount = 0;

        foreach ($student->scholarships as $scholarship) {
            if ($scholarship->charge_concept_id !== null && $scholarship->charge_concept_id !== $conceptId) {
                continue;
            }

            if ($scholarship->starts_on !== null && $scholarship->starts_on->gt($dueDate)) {
                continue;
            }

            if ($scholarship->ends_on !== null && $scholarship->ends_on->lt($dueDate)) {
                continue;
            }

            $discount += $scholarship->type === ScholarshipType::Percent->value
                ? (int) round($amountCents * $scholarship->value / 10000)
                : min($scholarship->value, $amountCents);
        }

        return min($discount, $amountCents);
    }

    /**
     * Apply late fees to overdue pending/partial charges that have none yet.
     * Concept-specific rules win over the tenant-wide (null concept) rule.
     * Idempotent via late_fee_applied_at.
     *
     * Runs inside the current tenant context. Returns # charges updated.
     */
    public function applyLateFees(): int
    {
        $rules = LateFeeRule::query()->where('active', true)->get();

        if ($rules->isEmpty()) {
            return 0;
        }

        $conceptRules = $rules->whereNotNull('charge_concept_id')->keyBy('charge_concept_id');
        $tenantRule = $rules->whereNull('charge_concept_id')->first();

        $today = CarbonImmutable::today();
        $applied = 0;

        $charges = Charge::query()
            ->whereIn('status', [ChargeStatus::Pending->value, ChargeStatus::Partial->value])
            ->whereNull('late_fee_applied_at')
            ->where('due_date', '<', $today)
            ->orderBy('id')
            ->get();

        foreach ($charges as $charge) {
            $rule = $conceptRules->get($charge->charge_concept_id) ?? $tenantRule;

            if ($rule === null) {
                continue;
            }

            if (! $charge->due_date->copy()->addDays($rule->grace_days)->lt($today)) {
                continue;
            }

            $outstanding = $this->allocations->outstandingCents($charge);

            $charge->late_fee_cents = $rule->type === LateFeeType::Percent->value
                ? (int) round($outstanding * $rule->value / 10000)
                : $rule->value;
            $charge->late_fee_applied_at = now();
            $charge->save();

            $applied++;
        }

        return $applied;
    }
}
