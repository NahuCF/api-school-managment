<?php

namespace App\Http\Controllers;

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

class DashboardController extends Controller
{
    protected const OUTSTANDING_SQL = '(amount_cents - discount_cents + late_fee_cents - paid_cents)';

    public function index()
    {
        $now = now();
        $today = $now->toDateString();

        $collected = Payment::query()
            ->where('status', PaymentStatus::Completed->value)
            ->whereBetween('paid_at', [$now->copy()->startOfMonth(), $now->copy()->endOfMonth()])
            ->selectRaw('COALESCE(SUM(amount_cents), 0) as mtd, COALESCE(SUM(CASE WHEN paid_at >= ? THEN amount_cents ELSE 0 END), 0) as today', [$now->copy()->startOfDay()])
            ->first();

        $out = self::OUTSTANDING_SQL;

        $charges = Charge::query()
            ->whereIn('status', [ChargeStatus::Pending->value, ChargeStatus::Partial->value])
            ->selectRaw("
                COALESCE(SUM({$out}), 0) as outstanding_total,
                COALESCE(SUM(CASE WHEN due_date < ?::date THEN {$out} ELSE 0 END), 0) as overdue,
                COALESCE(SUM(CASE WHEN due_date >= ?::date THEN {$out} ELSE 0 END), 0) as bucket_current,
                COALESCE(SUM(CASE WHEN ?::date - due_date BETWEEN 1 AND 30 THEN {$out} ELSE 0 END), 0) as bucket_d1_30,
                COALESCE(SUM(CASE WHEN ?::date - due_date BETWEEN 31 AND 60 THEN {$out} ELSE 0 END), 0) as bucket_d31_60,
                COALESCE(SUM(CASE WHEN ?::date - due_date BETWEEN 61 AND 90 THEN {$out} ELSE 0 END), 0) as bucket_d61_90,
                COALESCE(SUM(CASE WHEN ?::date - due_date > 90 THEN {$out} ELSE 0 END), 0) as bucket_d90_plus
            ", array_fill(0, 6, $today))
            ->first();

        $collectedMtd = (int) $collected->mtd;
        $overdue = (int) $charges->overdue;

        $delinquencyRateBp = ($overdue + $collectedMtd) > 0
            ? (int) round($overdue / ($overdue + $collectedMtd) * 10000)
            : 0;

        $upcomingDue = Charge::query()
            ->with('student:id,first_name,last_name')
            ->whereIn('status', [ChargeStatus::Pending->value, ChargeStatus::Partial->value])
            ->whereDate('due_date', '>=', $today)
            ->orderBy('due_date')
            ->limit(5)
            ->get()
            ->map(fn (Charge $charge) => [
                'id' => $charge->id,
                'student_name' => trim($charge->student->first_name.' '.$charge->student->last_name),
                'description' => $charge->description,
                'due_date' => $charge->due_date,
                'outstanding_cents' => $charge->amount_cents - $charge->discount_cents + $charge->late_fee_cents - $charge->paid_cents,
            ]);

        $leadCounts = Lead::query()
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $offerCounts = EnrollmentOffer::query()
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $recentPayments = Payment::query()
            ->with('family:id,name')
            ->where('status', PaymentStatus::Completed->value)
            ->orderByDesc('paid_at')
            ->limit(5)
            ->get()
            ->map(fn (Payment $payment) => [
                'id' => $payment->id,
                'family_name' => $payment->family?->name,
                'amount_cents' => $payment->amount_cents,
                'method' => $payment->method,
                'paid_at' => $payment->paid_at,
            ]);

        return $this->data([
            'collected_mtd_cents' => $collectedMtd,
            'collected_today_cents' => (int) $collected->today,
            'outstanding_total_cents' => (int) $charges->outstanding_total,
            'overdue_cents' => $overdue,
            'delinquency_rate_bp' => $delinquencyRateBp,
            'aging' => [
                'current' => (int) $charges->bucket_current,
                'd1_30' => (int) $charges->bucket_d1_30,
                'd31_60' => (int) $charges->bucket_d31_60,
                'd61_90' => (int) $charges->bucket_d61_90,
                'd90_plus' => (int) $charges->bucket_d90_plus,
            ],
            'upcoming_due' => $upcomingDue,
            'admissions_funnel' => collect(LeadStatus::cases())
                ->mapWithKeys(fn (LeadStatus $status) => [$status->value => (int) ($leadCounts[$status->value] ?? 0)]),
            'enrollment_funnel' => collect(OfferStatus::cases())
                ->mapWithKeys(fn (OfferStatus $status) => [$status->value => (int) ($offerCounts[$status->value] ?? 0)]),
            'recent_payments' => $recentPayments,
            'students_active' => Student::query()->where('status', StudentStatus::Active->value)->count(),
            'wa_messages_today' => WaMessage::query()->whereDate('created_at', $today)->count(),
        ]);
    }
}
