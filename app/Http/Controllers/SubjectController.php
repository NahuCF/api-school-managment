<?php

namespace App\Http\Controllers;

use App\Enums\StudentLevel;
use App\Http\Resources\SubjectResource;
use App\Models\Subject;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

class SubjectController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $input = $request->validate([
            'level' => ['nullable', Rule::enum(StudentLevel::class)],
        ]);

        $subjects = Subject::query()
            ->when(data_get($input, 'level'), fn ($q, $level) => $q->where('level', $level))
            ->orderBy('name')
            ->get();

        return SubjectResource::collection($subjects)->response();
    }

    public function store(Request $request): JsonResponse
    {
        $input = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'level' => ['required', Rule::enum(StudentLevel::class)],
            'grade' => ['nullable', 'string', 'max:10'],
        ]);

        $subject = Subject::query()->create([
            'name' => data_get($input, 'name'),
            'level' => data_get($input, 'level'),
            'grade' => data_get($input, 'grade'),
            'active' => true,
        ]);

        return SubjectResource::make($subject)->response()->setStatusCode(201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $subject = Subject::query()->findOrFail($id);

        $input = $request->validate([
            'name' => ['sometimes', 'string', 'max:120'],
            'level' => ['sometimes', Rule::enum(StudentLevel::class)],
            'grade' => ['nullable', 'string', 'max:10'],
            'active' => ['sometimes', 'boolean'],
        ]);

        $subject->update($input);

        return SubjectResource::make($subject)->response();
    }

    public function destroy(string $id): Response
    {
        $subject = Subject::query()->findOrFail($id);

        if ($subject->gradeEntries()->exists()) {
            $subject->update(['active' => false]);
        } else {
            $subject->delete();
        }

        return response()->noContent();
    }
}
