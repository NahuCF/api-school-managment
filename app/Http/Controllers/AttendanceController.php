<?php

namespace App\Http\Controllers;

use App\Enums\AttendanceStatus;
use App\Enums\StudentLevel;
use App\Enums\StudentStatus;
use App\Http\Resources\AttendanceRecordResource;
use App\Models\AttendanceRecord;
use App\Models\Student;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class AttendanceController extends Controller
{
    public function roster(Request $request): JsonResponse
    {
        $input = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'level' => ['nullable', Rule::enum(StudentLevel::class)],
            'grade' => ['nullable', 'string'],
            'group' => ['nullable', 'string'],
        ]);

        $date = data_get($input, 'date');

        $students = Student::query()
            ->where('status', StudentStatus::Active->value)
            ->when(data_get($input, 'level'), fn ($q, $level) => $q->where('level', $level))
            ->when(data_get($input, 'grade'), fn ($q, $grade) => $q->where('grade', $grade))
            ->when(data_get($input, 'group'), fn ($q, $group) => $q->where('group', $group))
            ->orderBy('last_name')
            ->get();

        $records = AttendanceRecord::query()
            ->whereIn('student_id', $students->pluck('id'))
            ->where('date', $date)
            ->get()
            ->keyBy('student_id');

        return $this->data([
            'date' => $date,
            'students' => $students->map(fn (Student $student) => [
                'id' => $student->id,
                'full_name' => trim($student->first_name.' '.$student->last_name),
                'level' => $student->level,
                'grade' => $student->grade,
                'group' => $student->group,
                'record' => $records->has($student->id)
                    ? AttendanceRecordResource::make($records->get($student->id))
                    : null,
            ]),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $input = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'records' => ['required', 'array', 'min:1'],
            'records.*.student_id' => ['required', 'ulid'],
            'records.*.status' => ['required', Rule::enum(AttendanceStatus::class)],
            'records.*.notes' => ['nullable', 'string', 'max:255'],
        ]);

        $date = data_get($input, 'date');
        $records = data_get($input, 'records');

        $validStudentIds = Student::query()
            ->whereIn('id', collect($records)->pluck('student_id'))
            ->pluck('id')
            ->all();

        $saved = 0;

        DB::transaction(function () use ($records, $date, $request, $validStudentIds, &$saved) {
            foreach ($records as $record) {
                $studentId = data_get($record, 'student_id');

                if (! in_array($studentId, $validStudentIds, true)) {
                    continue;
                }

                AttendanceRecord::query()->updateOrCreate(
                    ['student_id' => $studentId, 'date' => $date],
                    [
                        'status' => data_get($record, 'status'),
                        'notes' => data_get($record, 'notes'),
                        'registered_by' => $request->user()->id,
                    ],
                );

                $saved++;
            }
        });

        return $this->data(['saved' => $saved]);
    }

    public function studentHistory(Request $request, string $studentId): JsonResponse
    {
        $student = Student::query()->findOrFail($studentId);

        $input = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $query = AttendanceRecord::query()
            ->where('student_id', $student->id)
            ->when(data_get($input, 'from'), fn ($q, $from) => $q->where('date', '>=', $from))
            ->when(data_get($input, 'to'), fn ($q, $to) => $q->where('date', '<=', $to));

        $summary = (clone $query)
            ->select('status', DB::raw('count(*) as total'))
            ->groupBy('status')
            ->pluck('total', 'status');

        return $this->data([
            'records' => AttendanceRecordResource::collection($query->orderByDesc('date')->limit(120)->get()),
            'summary' => collect(AttendanceStatus::cases())
                ->mapWithKeys(fn (AttendanceStatus $status) => [$status->value => (int) $summary->get($status->value, 0)]),
        ]);
    }
}
