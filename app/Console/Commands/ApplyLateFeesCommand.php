<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Services\BillingService;
use App\Support\TenantContext;
use Illuminate\Console\Command;

class ApplyLateFeesCommand extends Command
{
    protected $signature = 'charges:apply-late-fees';

    protected $description = 'Apply late fees to overdue charges for every tenant';

    public function handle(BillingService $billing, TenantContext $context): int
    {
        // Cross-tenant by design: the command applies late fees once per
        // tenant, scoping every query through the tenant context.
        Tenant::query()->orderBy('id')->get()->each(function (Tenant $tenant) use ($billing, $context) {
            $context->set($tenant);

            try {
                $applied = $billing->applyLateFees();
                $this->info("[{$tenant->name}] late fees applied to {$applied} charge(s).");
            } finally {
                $context->clear();
            }
        });

        return self::SUCCESS;
    }
}
