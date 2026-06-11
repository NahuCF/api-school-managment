<?php

namespace App\Jobs;

use App\Enums\ChargeStatus;
use App\Enums\ConceptKind;
use App\Enums\ImportStatus;
use App\Enums\ImportType;
use App\Enums\StudentStatus;
use App\Models\Charge;
use App\Models\ChargeConcept;
use App\Models\Family;
use App\Models\Guardian;
use App\Models\Import;
use App\Models\Scopes\TenantScope;
use App\Models\Student;
use App\Services\ImportService;
use App\Support\TenantContext;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;
use Throwable;

class CommitImportJob implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $importId, public bool $skipErrors = true) {}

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

        // Re-derive invalid rows deterministically (validate output is capped at 200).
        $validation = $service->validateRows($import, $parsed['rows']);
        $invalidRows = array_flip($validation['error_rows']);

        $errors = $validation['errors'];
        $errorRows = $invalidRows;
        $processed = 0;

        foreach ($parsed['rows'] as $row) {
            $number = $row['number'];

            if (isset($invalidRows[$number])) {
                if ($this->skipErrors) {
                    continue;
                }
                // Not skipping: still impossible to import an invalid row.
                $processed++;
                $import->update(['processed_rows' => $processed]);

                continue;
            }

            try {
                $rowErrors = $import->type === ImportType::Students->value
                    ? $this->commitStudentRow($service, $import, $row)
                    : $this->commitBalanceRow($service, $import, $row);
            } catch (Throwable) {
                $rowErrors = [['row' => $number, 'field' => 'row', 'code' => 'commit_failed']];
            }

            foreach ($rowErrors as $error) {
                if (count($errors) < ImportService::MAX_ERRORS) {
                    $errors[] = $error;
                }
                $errorRows[$error['row']] = true;
            }

            $processed++;
            $import->update([
                'processed_rows' => $processed,
                'error_rows' => count($errorRows),
                'errors' => $errors,
            ]);
        }

        $import->update([
            'status' => ImportStatus::Done->value,
            'processed_rows' => $processed,
            'error_rows' => count($errorRows),
            'errors' => $errors,
        ]);
    }

    /**
     * @return array<int, array{row: int, field: string, code: string}>
     */
    protected function commitStudentRow(ImportService $service, Import $import, array $row): array
    {
        $mapping = $import->mapping ?? [];
        $value = fn (string $field) => $service->mappedValue($row['data'], $mapping, $field);

        $family = Family::query()->firstOrCreate(['name' => $value('family_name')]);

        $guardian = Guardian::query()->firstOrCreate(
            ['family_id' => $family->id, 'name' => $value('guardian_name')],
            [
                'phone' => $value('guardian_phone'),
                'email' => $value('guardian_email'),
                'is_primary' => true,
            ],
        );

        $student = Student::query()->create([
            'family_id' => $family->id,
            'first_name' => $value('student_first_name'),
            'last_name' => $value('student_last_name'),
            'curp' => $service->normalizeCurp($value('curp')),
            'level' => $service->normalizeLevel($value('level')),
            'grade' => $value('grade'),
            'group' => $value('group'),
            'status' => StudentStatus::Active->value,
        ]);

        $student->guardians()->attach($guardian->id);

        return [];
    }

    /**
     * @return array<int, array{row: int, field: string, code: string}>
     */
    protected function commitBalanceRow(ImportService $service, Import $import, array $row): array
    {
        $mapping = $import->mapping ?? [];
        $value = fn (string $field) => $service->mappedValue($row['data'], $mapping, $field);

        $curp = $service->normalizeCurp($value('curp'));

        $student = $curp
            ? Student::query()->where('curp', $curp)->first()
            : null;

        if (! $student && filled($value('student_first_name')) && filled($value('student_last_name'))) {
            $student = Student::query()
                ->where('first_name', $value('student_first_name'))
                ->where('last_name', $value('student_last_name'))
                ->first();
        }

        if (! $student) {
            return [['row' => $row['number'], 'field' => 'curp', 'code' => 'student_not_found']];
        }

        $conceptName = $value('concept_name');
        $lower = mb_strtolower($conceptName);

        $kind = ConceptKind::Extra->value;
        if (str_contains($lower, 'colegiatura')) {
            $kind = ConceptKind::Colegiatura->value;
        } elseif (str_contains($lower, 'inscri')) {
            $kind = ConceptKind::Inscripcion->value;
        }

        $concept = ChargeConcept::query()->firstOrCreate(
            ['name' => $conceptName],
            ['kind' => $kind, 'active' => true],
        );

        Charge::query()->create([
            'student_id' => $student->id,
            'charge_concept_id' => $concept->id,
            'description' => $value('description') ?: $conceptName,
            'amount_cents' => $service->parseAmountCents($value('amount')),
            'status' => ChargeStatus::Pending->value,
            'due_date' => $service->parseDate($value('due_date'))->toDateString(),
        ]);

        return [];
    }
}
