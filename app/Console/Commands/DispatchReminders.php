<?php

namespace App\Console\Commands;

use App\Enums\ChargeStatus;
use App\Models\Charge;
use App\Models\Guardian;
use App\Models\ReminderRule;
use App\Models\Tenant;
use App\Models\WaMessage;
use App\Models\WaTemplate;
use App\Services\CollectionsService;
use App\Services\WaSenderService;
use App\Support\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

class DispatchReminders extends Command
{
    protected $signature = 'reminders:dispatch';

    protected $description = 'Queue WhatsApp payment reminders for every tenant based on its active reminder rules';

    public function __construct(
        protected TenantContext $context,
        protected WaSenderService $sender,
        protected CollectionsService $collections,
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        $today = CarbonImmutable::today();
        $queued = 0;

        // Cross-tenant console run — each tenant is processed under its own context.
        foreach (Tenant::query()->cursor() as $tenant) {
            $this->context->set($tenant);

            try {
                $queued += $this->dispatchForTenant($today);
            } finally {
                $this->context->clear();
            }
        }

        $this->info("Queued {$queued} reminder(s).");

        return self::SUCCESS;
    }

    protected function dispatchForTenant(CarbonImmutable $today): int
    {
        $queued = 0;

        $rules = ReminderRule::query()->where('active', true)->get();

        foreach ($rules as $rule) {
            if (! WaTemplate::query()->where('key', $rule->template_key)->exists()) {
                continue;
            }

            // offset_days < 0 => remind before due date, > 0 => after due date.
            $targetDate = $today->subDays($rule->offset_days)->toDateString();

            $charges = Charge::query()
                ->whereIn('status', [ChargeStatus::Pending->value, ChargeStatus::Partial->value])
                ->where('due_date', $targetDate)
                ->with('student.family.guardians')
                ->get();

            foreach ($charges as $charge) {
                $guardian = $charge->student?->family?->guardians
                    ->first(fn (Guardian $guardian) => $guardian->is_primary && filled($guardian->phone));

                if (! $guardian) {
                    continue;
                }

                $alreadySentToday = WaMessage::query()
                    ->where('template_key', $rule->template_key)
                    ->where('student_id', $charge->student_id)
                    ->whereDate('created_at', $today)
                    ->exists();

                if ($alreadySentToday) {
                    continue;
                }

                $this->sender->sendTemplate($guardian, $rule->template_key, [
                    'nombre' => $guardian->name,
                    'monto' => $this->collections->formatMoney($this->collections->outstandingCents($charge)),
                    'vencimiento' => $charge->due_date->toDateString(),
                ], $charge->student);

                $queued++;
            }
        }

        return $queued;
    }
}
