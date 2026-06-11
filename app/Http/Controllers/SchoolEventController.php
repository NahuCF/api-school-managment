<?php

namespace App\Http\Controllers;

use App\Enums\SchoolEventType;
use App\Http\Resources\SchoolEventResource;
use App\Models\SchoolEvent;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

class SchoolEventController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $input = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'type' => ['nullable', Rule::enum(SchoolEventType::class)],
        ]);

        $events = SchoolEvent::query()
            ->when(data_get($input, 'from'), fn ($q, $from) => $q->where('starts_on', '>=', $from))
            ->when(data_get($input, 'to'), fn ($q, $to) => $q->where('starts_on', '<=', $to))
            ->when(data_get($input, 'type'), fn ($q, $type) => $q->where('type', $type))
            ->orderBy('starts_on')
            ->paginate(50);

        return SchoolEventResource::collection($events)->response();
    }

    public function store(Request $request): JsonResponse
    {
        $input = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string'],
            'type' => ['required', Rule::enum(SchoolEventType::class)],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
        ]);

        $event = SchoolEvent::query()->create([
            'title' => data_get($input, 'title'),
            'description' => data_get($input, 'description'),
            'type' => data_get($input, 'type'),
            'starts_on' => data_get($input, 'starts_on'),
            'ends_on' => data_get($input, 'ends_on'),
            'audience' => 'all',
        ]);

        return SchoolEventResource::make($event)->response()->setStatusCode(201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $event = SchoolEvent::query()->findOrFail($id);

        $input = $request->validate([
            'title' => ['sometimes', 'string', 'max:150'],
            'description' => ['nullable', 'string'],
            'type' => ['sometimes', Rule::enum(SchoolEventType::class)],
            'starts_on' => ['sometimes', 'date_format:Y-m-d'],
            'ends_on' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $event->update($input);

        return SchoolEventResource::make($event)->response();
    }

    public function destroy(string $id): Response
    {
        SchoolEvent::query()->findOrFail($id)->delete();

        return response()->noContent();
    }
}
