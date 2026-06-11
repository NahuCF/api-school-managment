<?php

namespace App\Jobs;

use App\Enums\ImportStatus;
use App\Models\Import;
use App\Models\Scopes\TenantScope;
use App\Services\ImportService;
use App\Support\TenantContext;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;
use Throwable;

class ValidateImportJob implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $importId) {}

    public function handle(ImportService $service): void
    {
        // Queue job runs outside a request — resolve the import cross-tenant
        // by id, then initialize the tenant context for scoped queries.
        $import = Import::withoutGlobalScope(TenantScope::class)
            ->with('tenant')
            ->findOrFail($this->importId);

        app(TenantContext::class)->set($import->tenant);

        try {
            $parsed = $service->parse(Storage::disk('local')->path($import->path));
        } catch (Throwable) {
            $import->update([
                'status' => ImportStatus::Failed->value,
                'errors' => [['row' => 0, 'field' => 'file', 'code' => 'file_unreadable']],
            ]);

            return;
        }

        $result = $service->validateRows($import, $parsed['rows']);

        $totalRows = count($parsed['rows']);
        $errorRowCount = count($result['error_rows']);

        $import->update([
            'total_rows' => $totalRows,
            'error_rows' => $errorRowCount,
            'errors' => $result['errors'],
            'status' => ($totalRows === 0 || $errorRowCount >= $totalRows)
                ? ImportStatus::Failed->value
                : ImportStatus::Ready->value,
        ]);
    }
}
