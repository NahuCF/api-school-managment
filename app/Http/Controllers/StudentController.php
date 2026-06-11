<?php

namespace App\Http\Controllers;

use App\Enums\StudentLevel;
use App\Enums\StudentStatus;
use App\Http\Resources\StudentResource;
use App\Models\Family;
use App\Models\Student;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class StudentController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $input = $request->validate([
            'level' => ['nullable', Rule::enum(StudentLevel::class)],
            'status' => ['nullable', Rule::enum(StudentStatus::class)],
            'q' => ['nullable', 'string'],
            'family_id' => ['nullable', 'ulid'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $students = Student::query()
            ->with('family')
            ->when(data_get($input, 'level'), fn ($q, $level) => $q->where('level', $level))
            ->when(data_get($input, 'status'), fn ($q, $status) => $q->where('status', $status))
            ->when(data_get($input, 'family_id'), fn ($q, $familyId) => $q->where('family_id', $familyId))
            ->when(data_get($input, 'q'), function ($q, $search) {
                $q->where(function ($query) use ($search) {
                    $query->where('first_name', 'ilike', "%{$search}%")
                        ->orWhere('last_name', 'ilike', "%{$search}%")
                        ->orWhere('curp', 'ilike', "%{$search}%");
                });
            })
            ->orderBy('last_name')
            ->paginate((int) data_get($input, 'per_page', 15));

        return StudentResource::collection($students)->response();
    }

    public function show(string $id): JsonResponse
    {
        $student = Student::query()
            ->with(['family.guardians', 'guardians', 'authorizedPickups', 'incidents.reporter'])
            ->findOrFail($id);

        return StudentResource::make($student)->response();
    }

    public function store(Request $request): JsonResponse
    {
        $input = $request->validate([
            'family_id' => ['nullable', 'ulid'],
            'family_name' => ['required_without:family_id', 'string', 'max:120'],
            'first_name' => ['required', 'string', 'max:120'],
            'last_name' => ['required', 'string', 'max:120'],
            'curp' => ['nullable', 'string', 'size:18'],
            'level' => ['required', Rule::enum(StudentLevel::class)],
            'grade' => ['nullable', 'string', 'max:10'],
            'group' => ['nullable', 'string', 'max:10'],
            'birth_date' => ['nullable', 'date'],
            'allergies' => ['nullable', 'string', 'max:255'],
            'medical_notes' => ['nullable', 'string'],
            'emergency_contact_name' => ['nullable', 'string', 'max:120'],
            'emergency_contact_phone' => ['nullable', 'string', 'max:20'],
        ]);

        $familyId = data_get($input, 'family_id');

        if ($familyId) {
            Family::query()->findOrFail($familyId);
        } else {
            $familyId = Family::query()->create(['name' => data_get($input, 'family_name')])->id;
        }

        $student = Student::query()->create([
            'family_id' => $familyId,
            'first_name' => data_get($input, 'first_name'),
            'last_name' => data_get($input, 'last_name'),
            'curp' => data_get($input, 'curp') ? strtoupper(data_get($input, 'curp')) : null,
            'level' => data_get($input, 'level'),
            'grade' => data_get($input, 'grade'),
            'group' => data_get($input, 'group'),
            'status' => StudentStatus::Active->value,
            'enrolled_at' => now()->toDateString(),
            'birth_date' => data_get($input, 'birth_date'),
            'allergies' => data_get($input, 'allergies'),
            'medical_notes' => data_get($input, 'medical_notes'),
            'emergency_contact_name' => data_get($input, 'emergency_contact_name'),
            'emergency_contact_phone' => data_get($input, 'emergency_contact_phone'),
        ]);

        return StudentResource::make($student->load('family'))->response()->setStatusCode(201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $student = Student::query()->findOrFail($id);

        $input = $request->validate([
            'first_name' => ['sometimes', 'string', 'max:120'],
            'last_name' => ['sometimes', 'string', 'max:120'],
            'curp' => ['nullable', 'string', 'size:18'],
            'level' => ['sometimes', Rule::enum(StudentLevel::class)],
            'grade' => ['nullable', 'string', 'max:10'],
            'group' => ['nullable', 'string', 'max:10'],
            'status' => ['sometimes', Rule::enum(StudentStatus::class)],
            'birth_date' => ['nullable', 'date'],
            'allergies' => ['nullable', 'string', 'max:255'],
            'medical_notes' => ['nullable', 'string'],
            'emergency_contact_name' => ['nullable', 'string', 'max:120'],
            'emergency_contact_phone' => ['nullable', 'string', 'max:20'],
        ]);

        if (array_key_exists('curp', $input) && $input['curp']) {
            $input['curp'] = strtoupper($input['curp']);
        }

        $student->update($input);

        return StudentResource::make($student->load('family'))->response();
    }
}
