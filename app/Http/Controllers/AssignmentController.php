<?php

namespace App\Http\Controllers;

use App\Enums\StudentLevel;
use App\Http\Resources\AssignmentResource;
use App\Models\Assignment;
use App\Models\Subject;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

class AssignmentController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $input = $request->validate([
            'level' => ['nullable', Rule::enum(StudentLevel::class)],
            'grade' => ['nullable', 'string'],
            'group' => ['nullable', 'string'],
            'upcoming' => ['nullable', 'boolean'],
        ]);

        $assignments = Assignment::query()
            ->with('subject')
            ->when(data_get($input, 'level'), fn ($q, $level) => $q->where('level', $level))
            ->when(data_get($input, 'grade'), fn ($q, $grade) => $q->where('grade', $grade))
            ->when(data_get($input, 'group'), fn ($q, $group) => $q->where('group', $group))
            ->when($request->boolean('upcoming'), fn ($q) => $q->where('due_date', '>=', now()->toDateString()))
            ->orderBy('due_date')
            ->paginate(20);

        return AssignmentResource::collection($assignments)->response();
    }

    public function store(Request $request): JsonResponse
    {
        $input = $request->validate([
            'subject_id' => ['nullable', 'ulid'],
            'title' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string'],
            'level' => ['required', Rule::enum(StudentLevel::class)],
            'grade' => ['nullable', 'string', 'max:10'],
            'group' => ['nullable', 'string', 'max:10'],
            'due_date' => ['required', 'date_format:Y-m-d'],
        ]);

        if (data_get($input, 'subject_id')) {
            Subject::query()->findOrFail(data_get($input, 'subject_id'));
        }

        $assignment = Assignment::query()->create([
            'subject_id' => data_get($input, 'subject_id'),
            'title' => data_get($input, 'title'),
            'description' => data_get($input, 'description'),
            'level' => data_get($input, 'level'),
            'grade' => data_get($input, 'grade'),
            'group' => data_get($input, 'group'),
            'due_date' => data_get($input, 'due_date'),
            'created_by' => $request->user()->id,
        ]);

        return AssignmentResource::make($assignment)->response()->setStatusCode(201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $assignment = Assignment::query()->findOrFail($id);

        $input = $request->validate([
            'subject_id' => ['nullable', 'ulid'],
            'title' => ['sometimes', 'string', 'max:150'],
            'description' => ['nullable', 'string'],
            'level' => ['sometimes', Rule::enum(StudentLevel::class)],
            'grade' => ['nullable', 'string', 'max:10'],
            'group' => ['nullable', 'string', 'max:10'],
            'due_date' => ['sometimes', 'date_format:Y-m-d'],
        ]);

        $assignment->update($input);

        return AssignmentResource::make($assignment)->response();
    }

    public function destroy(string $id): Response
    {
        Assignment::query()->findOrFail($id)->delete();

        return response()->noContent();
    }
}
