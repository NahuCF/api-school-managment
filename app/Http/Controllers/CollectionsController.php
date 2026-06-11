<?php

namespace App\Http\Controllers;

use App\Models\WaTemplate;
use App\Services\CollectionsService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CollectionsController extends Controller
{
    public function __construct(protected CollectionsService $collections) {}

    public function aging(): JsonResponse
    {
        return $this->data($this->collections->aging(CarbonImmutable::today()));
    }

    public function delinquent(Request $request): JsonResponse
    {
        $input = $request->validate([
            'min_days' => ['sometimes', 'integer', 'min:1'],
            'level' => ['sometimes', 'string'],
            'q' => ['sometimes', 'string'],
        ]);

        $paginator = $this->collections->delinquent(
            CarbonImmutable::today(),
            data_get($input, 'min_days') !== null ? (int) data_get($input, 'min_days') : null,
            data_get($input, 'level'),
            data_get($input, 'q'),
        );

        return $this->data($paginator);
    }

    public function remind(Request $request): JsonResponse
    {
        $input = $request->validate([
            'family_ids' => ['required', 'array', 'min:1'],
            'family_ids.*' => ['required', 'string'],
            'template_key' => ['required', 'string'],
        ]);

        $templateKey = data_get($input, 'template_key');

        if (! WaTemplate::query()->where('key', $templateKey)->exists()) {
            return $this->error('WhatsApp template not found.', 'wa_template_not_found', 404);
        }

        $queued = $this->collections->remind(
            data_get($input, 'family_ids'),
            $templateKey,
            CarbonImmutable::today(),
        );

        return $this->data(['queued' => $queued]);
    }
}
