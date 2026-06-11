<?php

namespace App\Http\Controllers;

use App\Enums\AttendanceStatus;
use App\Enums\StudentLevel;
use App\Enums\StudentStatus;
use App\Enums\Term;
use App\Http\Resources\GradeEntryResource;
use App\Models\AttendanceRecord;
use App\Models\GradeEntry;
use App\Models\Student;
use App\Models\Subject;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class GradeController extends Controller
{
    public function roster(Request $request): JsonResponse
    {
        $input = $request->validate([
            'subject_id' => ['required', 'ulid'],
            'term' => ['required', Rule::enum(Term::class)],
            'level' => ['nullable', Rule::enum(StudentLevel::class)],
            'grade' => ['nullable', 'string'],
            'group' => ['nullable', 'string'],
        ]);

        $subject = Subject::query()->findOrFail(data_get($input, 'subject_id'));

        $students = Student::query()
            ->where('status', StudentStatus::Active->value)
            ->where('level', data_get($input, 'level', $subject->level))
            ->when(data_get($input, 'grade'), fn ($q, $grade) => $q->where('grade', $grade))
            ->when(data_get($input, 'group'), fn ($q, $group) => $q->where('group', $group))
            ->orderBy('last_name')
            ->get();

        $entries = GradeEntry::query()
            ->where('subject_id', $subject->id)
            ->where('term', data_get($input, 'term'))
            ->whereIn('student_id', $students->pluck('id'))
            ->get()
            ->keyBy('student_id');

        return $this->data([
            'subject' => ['id' => $subject->id, 'name' => $subject->name],
            'term' => data_get($input, 'term'),
            'students' => $students->map(fn (Student $student) => [
                'id' => $student->id,
                'full_name' => trim($student->first_name.' '.$student->last_name),
                'grade' => $student->grade,
                'group' => $student->group,
                'entry' => $entries->has($student->id)
                    ? GradeEntryResource::make($entries->get($student->id))
                    : null,
            ]),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $input = $request->validate([
            'subject_id' => ['required', 'ulid'],
            'term' => ['required', Rule::enum(Term::class)],
            'entries' => ['required', 'array', 'min:1'],
            'entries.*.student_id' => ['required', 'ulid'],
            'entries.*.score' => ['required', 'numeric', 'min:0', 'max:100'],
            'entries.*.comments' => ['nullable', 'string'],
        ]);

        $subject = Subject::query()->findOrFail(data_get($input, 'subject_id'));
        $term = data_get($input, 'term');
        $entries = data_get($input, 'entries');

        $validStudentIds = Student::query()
            ->whereIn('id', collect($entries)->pluck('student_id'))
            ->pluck('id')
            ->all();

        $saved = 0;

        DB::transaction(function () use ($entries, $subject, $term, $request, $validStudentIds, &$saved) {
            foreach ($entries as $entry) {
                $studentId = data_get($entry, 'student_id');

                if (! in_array($studentId, $validStudentIds, true)) {
                    continue;
                }

                GradeEntry::query()->updateOrCreate(
                    ['student_id' => $studentId, 'subject_id' => $subject->id, 'term' => $term],
                    [
                        'score' => data_get($entry, 'score'),
                        'comments' => data_get($entry, 'comments'),
                        'graded_by' => $request->user()->id,
                    ],
                );

                $saved++;
            }
        });

        return $this->data(['saved' => $saved]);
    }

    public function boleta(Request $request, string $studentId): JsonResponse
    {
        $student = Student::query()->with('family')->findOrFail($studentId);

        $input = $request->validate([
            'term' => ['nullable', Rule::enum(Term::class)],
        ]);

        $entries = GradeEntry::query()
            ->where('student_id', $student->id)
            ->when(data_get($input, 'term'), fn ($q, $term) => $q->where('term', $term))
            ->with('subject')
            ->get();

        $terms = $entries
            ->groupBy('term')
            ->sortKeys()
            ->map(function ($termEntries, $term) {
                return [
                    'term' => $term,
                    'subjects' => $termEntries->map(fn (GradeEntry $entry) => [
                        'subject' => $entry->subject?->name,
                        'score' => (float) $entry->score,
                        'comments' => $entry->comments,
                    ])->values(),
                    'average' => round((float) $termEntries->avg('score'), 2),
                ];
            })
            ->values();

        $attendance = AttendanceRecord::query()
            ->where('student_id', $student->id)
            ->select('status', DB::raw('count(*) as total'))
            ->groupBy('status')
            ->pluck('total', 'status');

        return $this->data([
            'student' => [
                'id' => $student->id,
                'full_name' => trim($student->first_name.' '.$student->last_name),
                'curp' => $student->curp,
                'level' => $student->level,
                'grade' => $student->grade,
                'group' => $student->group,
                'family' => $student->family?->name,
            ],
            'terms' => $terms,
            'attendance' => collect(AttendanceStatus::cases())
                ->mapWithKeys(fn (AttendanceStatus $status) => [$status->value => (int) $attendance->get($status->value, 0)]),
        ]);
    }
}
