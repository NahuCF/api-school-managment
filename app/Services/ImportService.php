<?php

namespace App\Services;

use App\Enums\ImportType;
use App\Enums\StudentLevel;
use App\Models\Import;
use App\Models\Student;
use Carbon\Carbon;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Reader\Csv as CsvReader;
use RuntimeException;

class ImportService
{
    public const CURP_REGEX = '/^[A-Z]{4}[0-9]{6}[A-Z]{6}[0-9A-Z]{2}$/';

    public const MAX_ERRORS = 200;

    /**
     * Target fields per import type. `required` marks fields the mapping must
     * provide. For balances, student identity is required as curp OR
     * (student_first_name + student_last_name) — handled separately.
     *
     * @return array<int, array{field: string, required: bool}>
     */
    public static function targetFields(ImportType $type): array
    {
        return match ($type) {
            ImportType::Students => [
                ['field' => 'family_name', 'required' => true],
                ['field' => 'student_first_name', 'required' => true],
                ['field' => 'student_last_name', 'required' => true],
                ['field' => 'curp', 'required' => false],
                ['field' => 'level', 'required' => true],
                ['field' => 'grade', 'required' => false],
                ['field' => 'group', 'required' => false],
                ['field' => 'guardian_name', 'required' => true],
                ['field' => 'guardian_phone', 'required' => false],
                ['field' => 'guardian_email', 'required' => false],
            ],
            ImportType::Balances => [
                ['field' => 'curp', 'required' => false],
                ['field' => 'student_first_name', 'required' => false],
                ['field' => 'student_last_name', 'required' => false],
                ['field' => 'concept_name', 'required' => true],
                ['field' => 'description', 'required' => false],
                ['field' => 'amount', 'required' => true],
                ['field' => 'due_date', 'required' => true],
            ],
        };
    }

    /**
     * Required target fields missing from a proposed mapping.
     *
     * @return array<int, string>
     */
    public static function missingMappingTargets(ImportType $type, array $mapping): array
    {
        $mapped = fn (string $field): bool => filled(data_get($mapping, $field));

        $missing = collect(static::targetFields($type))
            ->filter(fn (array $target) => $target['required'] && ! $mapped($target['field']))
            ->pluck('field')
            ->values()
            ->all();

        if ($type === ImportType::Balances
            && ! $mapped('curp')
            && ! ($mapped('student_first_name') && $mapped('student_last_name'))) {
            $missing[] = 'curp';
        }

        return $missing;
    }

    /**
     * Parse a CSV/XLSX file into headers + associative data rows.
     * CSV delimiter (comma vs semicolon) is auto-detected.
     *
     * @return array{headers: array<int, string>, rows: array<int, array{number: int, data: array<string, string|null>}>}
     */
    public function parse(string $absolutePath): array
    {
        if (! is_file($absolutePath)) {
            throw new RuntimeException("Import file not found: {$absolutePath}");
        }

        $extension = strtolower(pathinfo($absolutePath, PATHINFO_EXTENSION));

        if (in_array($extension, ['csv', 'txt'])) {
            $reader = new CsvReader;
            $reader->setDelimiter($this->detectDelimiter($absolutePath));
        } else {
            $reader = IOFactory::createReaderForFile($absolutePath);
        }

        $sheet = $reader->load($absolutePath)->getActiveSheet();
        $raw = $sheet->toArray(null, true, false, false);

        $headers = [];
        $rows = [];
        $headerRowNumber = null;

        foreach ($raw as $index => $cells) {
            $cells = array_map(fn ($cell) => is_string($cell) ? trim($cell) : $cell, $cells);

            if (collect($cells)->every(fn ($cell) => $cell === null || $cell === '')) {
                continue;
            }

            if ($headerRowNumber === null) {
                $headerRowNumber = $index + 1;
                $headers = collect($cells)
                    ->map(fn ($cell) => (string) $cell)
                    ->filter(fn ($cell) => $cell !== '')
                    ->values()
                    ->all();

                continue;
            }

            $data = [];
            foreach ($headers as $position => $header) {
                $value = $cells[$position] ?? null;
                $data[$header] = ($value === '' || $value === null) ? null : (string) $value;
            }

            // File row number (header row counts), used for error reporting.
            $rows[] = ['number' => $index + 1, 'data' => $data];
        }

        if ($headers === []) {
            throw new RuntimeException('No header row found in import file.');
        }

        return ['headers' => $headers, 'rows' => $rows];
    }

    /**
     * Detect the CSV delimiter (comma vs semicolon) from the first line.
     */
    protected function detectDelimiter(string $absolutePath): string
    {
        $handle = fopen($absolutePath, 'r');
        $firstLine = $handle ? (fgets($handle) ?: '') : '';

        if ($handle) {
            fclose($handle);
        }

        return substr_count($firstLine, ';') > substr_count($firstLine, ',') ? ';' : ',';
    }

    /**
     * Validate mapped rows. Returns row-level errors [{row, field, code}]
     * (capped at MAX_ERRORS) plus the set of row numbers with errors.
     *
     * @param  array<int, array{number: int, data: array<string, string|null>}>  $rows
     * @return array{errors: array<int, array{row: int, field: string, code: string}>, error_rows: array<int, int>}
     */
    public function validateRows(Import $import, array $rows): array
    {
        $type = ImportType::from($import->type);
        $mapping = $import->mapping ?? [];

        $errors = [];
        $errorRows = [];
        $seenCurps = [];

        $existingCurps = [];
        if ($type === ImportType::Students) {
            // Tenant scope applies (context set by caller).
            $existingCurps = Student::query()->whereNotNull('curp')->pluck('curp')
                ->map(fn ($curp) => strtoupper($curp))->flip()->all();
        }

        $push = function (int $row, string $field, string $code) use (&$errors, &$errorRows) {
            if (count($errors) < self::MAX_ERRORS) {
                $errors[] = ['row' => $row, 'field' => $field, 'code' => $code];
            }
            $errorRows[$row] = true;
        };

        foreach ($rows as $row) {
            $number = $row['number'];
            $value = fn (string $field) => $this->mappedValue($row['data'], $mapping, $field);

            if ($type === ImportType::Students) {
                foreach (['family_name', 'student_first_name', 'student_last_name', 'level', 'guardian_name'] as $field) {
                    if (blank($value($field))) {
                        $push($number, $field, 'required');
                    }
                }

                if (filled($value('level')) && $this->normalizeLevel($value('level')) === null) {
                    $push($number, 'level', 'invalid_level');
                }

                $curp = $this->normalizeCurp($value('curp'));
                if (filled($value('curp')) && $curp === null) {
                    $push($number, 'curp', 'invalid_curp');
                } elseif ($curp !== null) {
                    if (isset($seenCurps[$curp]) || isset($existingCurps[$curp])) {
                        $push($number, 'curp', 'duplicate_curp');
                    }
                    $seenCurps[$curp] = true;
                }
            } else {
                $hasCurp = filled($value('curp'));
                $hasName = filled($value('student_first_name')) && filled($value('student_last_name'));

                if (! $hasCurp && ! $hasName) {
                    $push($number, 'curp', 'required');
                }

                if ($hasCurp && $this->normalizeCurp($value('curp')) === null) {
                    $push($number, 'curp', 'invalid_curp');
                }

                if (blank($value('concept_name'))) {
                    $push($number, 'concept_name', 'required');
                }

                if (blank($value('amount'))) {
                    $push($number, 'amount', 'required');
                } elseif ($this->parseAmountCents($value('amount')) === null) {
                    $push($number, 'amount', 'invalid_amount');
                }

                if (blank($value('due_date'))) {
                    $push($number, 'due_date', 'required');
                } elseif ($this->parseDate($value('due_date')) === null) {
                    $push($number, 'due_date', 'invalid_date');
                }
            }
        }

        return ['errors' => $errors, 'error_rows' => array_keys($errorRows)];
    }

    public function mappedValue(array $data, array $mapping, string $field): ?string
    {
        $source = data_get($mapping, $field);

        if (blank($source)) {
            return null;
        }

        $value = data_get($data, $source);

        return is_string($value) ? trim($value) : $value;
    }

    public function normalizeCurp(?string $value): ?string
    {
        if (blank($value)) {
            return null;
        }

        $curp = strtoupper(trim($value));

        return preg_match(self::CURP_REGEX, $curp) ? $curp : null;
    }

    public function normalizeLevel(?string $value): ?string
    {
        if (blank($value)) {
            return null;
        }

        return StudentLevel::tryFrom(mb_strtolower(trim($value)))?->value;
    }

    /**
     * Parse a pesos amount (decimals, optional thousands separators / $) into
     * integer cents. Returns null when not numeric or not positive.
     */
    public function parseAmountCents(?string $value): ?int
    {
        if (blank($value)) {
            return null;
        }

        $clean = str_replace(['$', ',', ' '], '', trim($value));

        if (! is_numeric($clean)) {
            return null;
        }

        $cents = (int) round(((float) $clean) * 100);

        return $cents > 0 ? $cents : null;
    }

    /**
     * Accepts YYYY-MM-DD and DD/MM/YYYY. Returns a Carbon date or null.
     */
    public function parseDate(?string $value): ?Carbon
    {
        if (blank($value)) {
            return null;
        }

        $value = trim($value);

        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return Carbon::create((int) $m[1], (int) $m[2], (int) $m[3]);
        }

        if (preg_match('#^(\d{1,2})/(\d{1,2})/(\d{4})$#', $value, $m) && checkdate((int) $m[2], (int) $m[1], (int) $m[3])) {
            return Carbon::create((int) $m[3], (int) $m[2], (int) $m[1]);
        }

        return null;
    }
}
