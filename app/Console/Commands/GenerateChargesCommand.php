<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Services\BillingService;
use App\Support\TenantContext;
use Illuminate\Console\Command;

class GenerateChargesCommand extends Command
{
    protected $signature = 'charges:generate {period : Billing period, e.g. 2026-09}';

    protected $description = 'Generate the monthly colegiatura charges for every tenant';

    public function handle(BillingService $billing, TenantContext $context): int
    {
        $period = (string) $this->argument('period');

        if (! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $period)) {
            $this->error('Invalid period, expected YYYY-MM.');

            return self::FAILURE;
        }

        // Cross-tenant by design: the command runs the generation once per
        // tenant, scoping every query through the tenant context.
        Tenant::query()->orderBy('id')->get()->each(function (Tenant $tenant) use ($billing, $context, $period) {
            $context->set($tenant);

            try {
                $created = $billing->generateCharges($period);
                $this->info("[{$tenant->name}] {$created} charge(s) created for {$period}.");
            } finally {
                $context->clear();
            }
        });

        return self::SUCCESS;
    }
}
