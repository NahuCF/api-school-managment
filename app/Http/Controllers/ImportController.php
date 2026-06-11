<?php

namespace App\Http\Controllers;

use App\Enums\ImportStatus;
use App\Enums\ImportType;
use App\Http\Resources\ImportResource;
use App\Jobs\CommitImportJob;
use App\Jobs\ValidateImportJob;
use App\Models\Import;
use App\Services\ImportService;
use App\Support\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Throwable;

class ImportController extends Controller
{
    public function __construct(
        protected ImportService $service,
        protected TenantContext $tenant,
    ) {}

    public function index()
    {
        return ImportResource::collection(
            Import::query()->latest()->paginate()
        );
    }

    public function store(Request $request)
    {
        $input = $request->validate([
            'type' => ['required', Rule::enum(ImportType::class)],
            'file' => ['required', 'file', 'mimes:csv,txt,xlsx', 'max:10240'],
        ]);

        $type = ImportType::from(data_get($input, 'type'));
        $file = data_get($input, 'file');

        $path = $file->store('imports/'.$this->tenant->id(), 'local');

        try {
            $parsed = $this->service->parse(Storage::disk('local')->path($path));
        } catch (Throwable) {
            Storage::disk('local')->delete($path);

            return $this->error('The uploaded file could not be parsed.', 'file_unreadable');
        }

        $import = Import::query()->create([
            'created_by' => $request->user()->id,
            'type' => $type->value,
            'original_filename' => $file->getClientOriginalName(),
            'path' => $path,
            'status' => ImportStatus::Pending->value,
            'total_rows' => count($parsed['rows']),
        ]);

        return ImportResource::make($import)->additional([
            'headers' => $parsed['headers'],
            'preview' => collect($parsed['rows'])->take(5)->pluck('data')->values(),
            'target_fields' => ImportService::targetFields($type),
        ]);
    }

    public function show(Import $import)
    {
        return ImportResource::make($import);
    }

    public function mapping(Request $request, Import $import)
    {
        $input = $request->validate([
            'mapping' => ['required', 'array'],
            'mapping.*' => ['nullable', 'string'],
        ]);

        if (! in_array($import->status, [ImportStatus::Pending->value, ImportStatus::Ready->value, ImportStatus::Failed->value])) {
            return $this->error('Mapping can no longer be changed for this import.', 'import_not_editable');
        }

        $mapping = data_get($input, 'mapping');
        $missing = ImportService::missingMappingTargets(ImportType::from($import->type), $mapping);

        if ($missing !== []) {
            return $this->error(
                'Required target fields are not mapped: '.implode(', ', $missing),
                'missing_required_mapping',
            );
        }

        $import->update([
            'mapping' => $mapping,
            'status' => ImportStatus::Pending->value,
            'errors' => null,
            'error_rows' => 0,
            'processed_rows' => 0,
        ]);

        return ImportResource::make($import);
    }

    public function validateImport(Import $import)
    {
        if (blank($import->mapping)) {
            return $this->error('A column mapping must be set before validating.', 'mapping_required');
        }

        if (! in_array($import->status, [ImportStatus::Pending->value, ImportStatus::Ready->value, ImportStatus::Failed->value])) {
            return $this->error('This import can no longer be validated.', 'import_not_editable');
        }

        $import->update(['status' => ImportStatus::Validating->value, 'errors' => null, 'error_rows' => 0]);

        ValidateImportJob::dispatch($import->id);

        return ImportResource::make($import->refresh());
    }

    public function commit(Request $request, Import $import)
    {
        $input = $request->validate([
            'skip_errors' => ['sometimes', 'boolean'],
        ]);

        if ($import->status !== ImportStatus::Ready->value) {
            return $this->error('Import must be validated and ready before committing.', 'import_not_ready');
        }

        $import->update(['status' => ImportStatus::Processing->value, 'processed_rows' => 0]);

        CommitImportJob::dispatch($import->id, (bool) data_get($input, 'skip_errors', true));

        return ImportResource::make($import->refresh());
    }
}
