<?php

namespace App\Http\Controllers;

use App\Enums\WaStatus;
use App\Http\Resources\WaMessageResource;
use App\Models\WaMessage;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class WaMessageController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $input = $request->validate([
            'status' => ['sometimes', 'string', Rule::enum(WaStatus::class)],
            'q' => ['sometimes', 'string'],
        ]);

        $messages = WaMessage::query()
            ->when(data_get($input, 'status'), fn ($query, $status) => $query->where('status', $status))
            ->when(data_get($input, 'q'), fn ($query, $q) => $query->where('phone', 'ilike', '%'.$q.'%'))
            ->latest()
            ->paginate();

        return WaMessageResource::collection($messages);
    }
}
