<?php

namespace App\Services;

use App\Enums\ChargeStatus;
use App\Models\Charge;
use App\Models\Family;
use App\Models\Guardian;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

class CollectionsService
{
    public function __construct(protected WaSenderService $sender) {}

    /**
     * Outstanding totals for pending/partial charges, bucketed by days overdue.
     */
    public function aging(CarbonImmutable $today): array
    {
        $buckets = [
            'current' => [$today->toDateString(), null],
            '1_30' => [$today->subDays(30)->toDateString(), $today->subDay()->toDateString()],
            '31_60' => [$today->subDays(60)->toDateString(), $today->subDays(31)->toDateString()],
            '61_90' => [$today->subDays(90)->toDateString(), $today->subDays(61)->toDateString()],
            '90_plus' => [null, $today->subDays(91)->toDateString()],
        ];

        $result = [];

        foreach ($buckets as $key => [$from, $to]) {
            $row = $this->openCharges()
                ->when($from !== null, fn ($query) => $query->where('due_date', '>=', $from))
                ->when($to !== null, fn ($query) => $query->where('due_date', '<=', $to))
                ->selectRaw('count(*) as count, coalesce(sum(amount_cents - discount_cents + late_fee_cents - paid_cents), 0) as outstanding_cents')
                ->first();

            $result[$key] = [
                'count' => (int) $row->count,
                'outstanding_cents' => (int) $row->outstanding_cents,
            ];
        }

        return $result;
    }

    /**
     * Families with overdue charges, with overdue totals and primary guardian.
     */
    public function delinquent(CarbonImmutable $today, ?int $minDays, ?string $level, ?string $search): LengthAwarePaginator
    {
        $cutoff = $minDays && $minDays > 0
            ? $today->subDays($minDays)->toDateString()
            : $today->subDay()->toDateString();

        $families = Family::query()
            ->when($search, fn ($query) => $query->where('name', 'ilike', '%'.$search.'%'))
            ->whereHas('students', function ($students) use ($level, $cutoff) {
                $students
                    ->when($level, fn ($query) => $query->where('level', $level))
                    ->whereHas('charges', fn ($charges) => $charges
                        ->whereIn('status', [ChargeStatus::Pending->value, ChargeStatus::Partial->value])
                        ->where('due_date', '<=', $cutoff));
            })
            ->with(['guardians' => fn ($query) => $query->where('is_primary', true), 'students'])
            ->orderBy('name')
            ->paginate();

        $aggregates = $this->overdueAggregatesByFamily($families->getCollection()->pluck('id')->all(), $cutoff, $level);

        return $families->through(function (Family $family) use ($aggregates) {
            $aggregate = $aggregates->get($family->id);
            $guardian = $family->guardians->first(fn (Guardian $guardian) => filled($guardian->phone))
                ?? $family->guardians->first();

            return [
                'id' => $family->id,
                'name' => $family->name,
                'primary_guardian' => $guardian ? [
                    'id' => $guardian->id,
                    'name' => $guardian->name,
                    'phone' => $guardian->phone,
                ] : null,
                'students' => $family->students->map(fn ($student) => [
                    'id' => $student->id,
                    'first_name' => $student->first_name,
                    'last_name' => $student->last_name,
                    'level' => $student->level,
                    'grade' => $student->grade,
                ])->values(),
                'overdue_cents' => (int) ($aggregate->overdue_cents ?? 0),
                'oldest_due_date' => $aggregate->oldest_due_date ?? null,
            ];
        });
    }

    /**
     * Queue an overdue-reminder template send to each family's primary
     * guardian with a phone. Returns the number of messages queued.
     */
    public function remind(array $familyIds, string $templateKey, CarbonImmutable $today): int
    {
        $cutoff = $today->subDay()->toDateString();

        $families = Family::query()
            ->whereIn('id', $familyIds)
            ->with(['guardians' => fn ($query) => $query->where('is_primary', true)])
            ->get();

        $aggregates = $this->overdueAggregatesByFamily($families->pluck('id')->all(), $cutoff, null);

        $queued = 0;

        foreach ($families as $family) {
            $guardian = $family->guardians->first(fn (Guardian $guardian) => filled($guardian->phone));
            $aggregate = $aggregates->get($family->id);

            if (! $guardian || ! $aggregate) {
                continue;
            }

            $this->sender->sendTemplate($guardian, $templateKey, [
                'nombre' => $guardian->name,
                'monto' => $this->formatMoney((int) $aggregate->overdue_cents),
                'vencimiento' => $aggregate->oldest_due_date,
            ]);

            $queued++;
        }

        return $queued;
    }

    public function formatMoney(int $cents): string
    {
        return '$'.number_format($cents / 100, 2);
    }

    public function outstandingCents(Charge $charge): int
    {
        return max(0, $charge->amount_cents - $charge->discount_cents + $charge->late_fee_cents - $charge->paid_cents);
    }

    protected function openCharges()
    {
        return Charge::query()->whereIn('charges.status', [
            ChargeStatus::Pending->value,
            ChargeStatus::Partial->value,
        ]);
    }

    /**
     * @return Collection<string, object{family_id: string, overdue_cents: string, oldest_due_date: string}>
     */
    protected function overdueAggregatesByFamily(array $familyIds, string $cutoff, ?string $level): Collection
    {
        if ($familyIds === []) {
            return collect();
        }

        return $this->openCharges()
            ->join('students', 'students.id', '=', 'charges.student_id')
            ->whereIn('students.family_id', $familyIds)
            ->when($level, fn ($query) => $query->where('students.level', $level))
            ->where('charges.due_date', '<=', $cutoff)
            ->groupBy('students.family_id')
            ->selectRaw('students.family_id, coalesce(sum(charges.amount_cents - charges.discount_cents + charges.late_fee_cents - charges.paid_cents), 0) as overdue_cents, min(charges.due_date) as oldest_due_date')
            ->get()
            ->keyBy('family_id');
    }
}
