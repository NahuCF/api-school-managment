<?php

namespace App\Http\Controllers;

use App\Enums\IncidentSeverity;
use App\Enums\IncidentType;
use App\Http\Resources\IncidentResource;
use App\Models\Incident;
use App\Models\Student;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class IncidentController extends Controller
{
    public function index(Request $request, string $studentId): JsonResponse
    {
        $student = Student::query()->findOrFail($studentId);

        $incidents = Incident::query()
            ->where('student_id', $student->id)
            ->with('reporter')
            ->orderByDesc('occurred_at')
            ->paginate(20);

        return IncidentResource::collection($incidents)->response();
    }

    public function store(Request $request, string $studentId): JsonResponse
    {
        $student = Student::query()->findOrFail($studentId);

        $input = $request->validate([
            'type' => ['required', Rule::enum(IncidentType::class)],
            'severity' => ['required', Rule::enum(IncidentSeverity::class)],
            'title' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string'],
            'occurred_at' => ['nullable', 'date'],
            'parent_visible' => ['nullable', 'boolean'],
        ]);

        $incident = Incident::query()->create([
            'student_id' => $student->id,
            'reported_by' => $request->user()->id,
            'type' => data_get($input, 'type'),
            'severity' => data_get($input, 'severity'),
            'title' => data_get($input, 'title'),
            'description' => data_get($input, 'description'),
            'occurred_at' => data_get($input, 'occurred_at', now()),
            'parent_visible' => (bool) data_get($input, 'parent_visible', false),
        ]);

        return IncidentResource::make($incident->load('reporter'))->response()->setStatusCode(201);
    }
}
