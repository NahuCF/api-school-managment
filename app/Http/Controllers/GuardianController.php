<?php

namespace App\Http\Controllers;

use App\Http\Resources\GuardianResource;
use App\Models\Family;
use App\Models\Guardian;
use App\Models\Student;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class GuardianController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $input = $request->validate([
            'family_id' => ['required', 'ulid'],
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:20'],
            'email' => ['nullable', 'email'],
            'rfc' => ['nullable', 'string', 'max:13'],
            'tax_zip_code' => ['nullable', 'string', 'max:5'],
            'tax_regime' => ['nullable', 'string', 'max:3'],
            'cfdi_use' => ['nullable', 'string', 'max:4'],
            'is_primary' => ['nullable', 'boolean'],
            'student_ids' => ['nullable', 'array'],
            'student_ids.*' => ['ulid'],
            'kinship' => ['nullable', 'string', 'max:30'],
        ]);

        $family = Family::query()->findOrFail(data_get($input, 'family_id'));

        $guardian = Guardian::query()->create([
            'family_id' => $family->id,
            'name' => data_get($input, 'name'),
            'phone' => data_get($input, 'phone'),
            'email' => data_get($input, 'email'),
            'rfc' => data_get($input, 'rfc') ? strtoupper(data_get($input, 'rfc')) : null,
            'tax_zip_code' => data_get($input, 'tax_zip_code'),
            'tax_regime' => data_get($input, 'tax_regime'),
            'cfdi_use' => data_get($input, 'cfdi_use'),
            'is_primary' => (bool) data_get($input, 'is_primary', false),
        ]);

        $studentIds = Student::query()
            ->whereIn('id', data_get($input, 'student_ids', []))
            ->pluck('id');

        foreach ($studentIds as $studentId) {
            $guardian->students()->attach($studentId, [
                'kinship' => data_get($input, 'kinship'),
                'pickup_authorized' => true,
            ]);
        }

        return GuardianResource::make($guardian)->response()->setStatusCode(201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $guardian = Guardian::query()->findOrFail($id);

        $input = $request->validate([
            'name' => ['sometimes', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:20'],
            'email' => ['nullable', 'email'],
            'rfc' => ['nullable', 'string', 'max:13'],
            'tax_zip_code' => ['nullable', 'string', 'max:5'],
            'tax_regime' => ['nullable', 'string', 'max:3'],
            'cfdi_use' => ['nullable', 'string', 'max:4'],
            'is_primary' => ['nullable', 'boolean'],
        ]);

        if (array_key_exists('rfc', $input) && $input['rfc']) {
            $input['rfc'] = strtoupper($input['rfc']);
        }

        $guardian->update($input);

        return GuardianResource::make($guardian)->response();
    }

    public function attachStudent(Request $request, string $id): JsonResponse
    {
        $guardian = Guardian::query()->findOrFail($id);

        $input = $request->validate([
            'student_id' => ['required', 'ulid'],
            'kinship' => ['nullable', 'string', 'max:30'],
            'pickup_authorized' => ['nullable', 'boolean'],
        ]);

        $student = Student::query()->findOrFail(data_get($input, 'student_id'));

        $guardian->students()->syncWithoutDetaching([
            $student->id => [
                'kinship' => data_get($input, 'kinship'),
                'pickup_authorized' => (bool) data_get($input, 'pickup_authorized', true),
            ],
        ]);

        return $this->data(['ok' => true]);
    }
}
