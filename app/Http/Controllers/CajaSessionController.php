<?php

namespace App\Http\Controllers;

use App\Enums\CajaSessionStatus;
use App\Enums\PaymentMethod;
use App\Http\Resources\CajaSessionResource;
use App\Models\CajaSession;
use Illuminate\Http\Request;

class CajaSessionController extends Controller
{
    public function index(Request $request)
    {
        $sessions = CajaSession::query()
            ->with(['openedBy', 'closedBy'])
            ->orderByDesc('opened_at')
            ->paginate();

        return CajaSessionResource::collection($sessions);
    }

    public function current(Request $request)
    {
        $session = CajaSession::query()
            ->with(['openedBy', 'closedBy'])
            ->where('opened_by', $request->user()->id)
            ->where('status', CajaSessionStatus::Open->value)
            ->first();

        if (! $session) {
            return $this->data(null);
        }

        return CajaSessionResource::make($session);
    }

    public function store(Request $request)
    {
        $input = $request->validate([
            'opening_cents' => ['required', 'integer', 'min:0'],
        ]);

        $alreadyOpen = CajaSession::query()
            ->where('opened_by', $request->user()->id)
            ->where('status', CajaSessionStatus::Open->value)
            ->exists();

        if ($alreadyOpen) {
            return $this->error('You already have an open caja session.', 'caja_session_already_open');
        }

        $session = CajaSession::query()->create([
            'opened_by' => $request->user()->id,
            'opened_at' => now(),
            'opening_cents' => data_get($input, 'opening_cents'),
            'status' => CajaSessionStatus::Open->value,
        ]);

        return CajaSessionResource::make($session->load('openedBy'))
            ->response()
            ->setStatusCode(201);
    }

    public function close(Request $request, string $cajaSessionId)
    {
        // Resolved manually (not implicit binding) so the TenantScope applies
        // after the tenant middleware has initialized the context.
        $cajaSession = CajaSession::query()->findOrFail($cajaSessionId);

        $input = $request->validate([
            'counted_cents' => ['required', 'integer', 'min:0'],
            'notes' => ['nullable', 'string'],
        ]);

        if ($cajaSession->status === CajaSessionStatus::Closed->value) {
            return $this->error('Caja session is already closed.', 'caja_session_already_closed');
        }

        $cashCents = (int) $cajaSession->payments()
            ->where('method', PaymentMethod::Cash->value)
            ->sum('amount_cents');

        $expected = $cajaSession->opening_cents + $cashCents;
        $counted = (int) data_get($input, 'counted_cents');

        $cajaSession->update([
            'expected_cents' => $expected,
            'counted_cents' => $counted,
            'difference_cents' => $counted - $expected,
            'notes' => data_get($input, 'notes'),
            'closed_by' => $request->user()->id,
            'closed_at' => now(),
            'status' => CajaSessionStatus::Closed->value,
        ]);

        return CajaSessionResource::make($cajaSession->load(['openedBy', 'closedBy']));
    }
}
