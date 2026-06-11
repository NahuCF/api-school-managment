<?php

use App\Enums\CajaSessionStatus;
use App\Enums\PaymentMethod;
use App\Models\CajaSession;
use App\Models\Payment;

it('opens a caja session', function () {
    $user = actingAsTenantUser();

    $response = $this->postJson('/api/caja/sessions', ['opening_cents' => 50000]);

    $response->assertCreated()
        ->assertJsonPath('data.status', CajaSessionStatus::Open->value)
        ->assertJsonPath('data.opening_cents', 50000)
        ->assertJsonPath('data.opened_by.id', $user->id);

    expect(CajaSession::query()->count())->toBe(1);
});

it('requires opening_cents to open a session', function () {
    actingAsTenantUser();

    $this->postJson('/api/caja/sessions', [])
        ->assertJsonValidationErrors(['opening_cents']);
});

it('rejects opening a second session for the same user', function () {
    $user = actingAsTenantUser();
    CajaSession::factory()->create(['opened_by' => $user->id]);

    $this->postJson('/api/caja/sessions', ['opening_cents' => 10000])
        ->assertUnprocessable()
        ->assertJsonPath('message_code', 'caja_session_already_open');
});

it('allows opening a session when the previous one is closed', function () {
    $user = actingAsTenantUser();
    CajaSession::factory()->create([
        'opened_by' => $user->id,
        'status' => CajaSessionStatus::Closed->value,
        'closed_at' => now(),
    ]);

    $this->postJson('/api/caja/sessions', ['opening_cents' => 10000])->assertCreated();
});

it('lists caja sessions paginated', function () {
    $user = actingAsTenantUser();
    CajaSession::factory()->count(3)->create(['opened_by' => $user->id, 'status' => CajaSessionStatus::Closed->value]);

    $this->getJson('/api/caja/sessions')
        ->assertOk()
        ->assertJsonCount(3, 'data')
        ->assertJsonStructure(['data', 'links', 'meta']);
});

it('returns the current open session of the requesting user', function () {
    $user = actingAsTenantUser();
    $session = CajaSession::factory()->create(['opened_by' => $user->id]);

    $this->getJson('/api/caja/sessions/current')
        ->assertOk()
        ->assertJsonPath('data.id', $session->id);
});

it('returns null when the user has no open session', function () {
    actingAsTenantUser();

    $this->getJson('/api/caja/sessions/current')
        ->assertOk()
        ->assertJsonPath('data', null);
});

it('closes a session counting only cash payments of that session', function () {
    $user = actingAsTenantUser();
    $session = CajaSession::factory()->create(['opened_by' => $user->id, 'opening_cents' => 50000]);

    // Cash payments in this session: 10000 + 5000
    Payment::factory()->create(['caja_session_id' => $session->id, 'method' => PaymentMethod::Cash->value, 'amount_cents' => 10000]);
    Payment::factory()->create(['caja_session_id' => $session->id, 'method' => PaymentMethod::Cash->value, 'amount_cents' => 5000]);
    // Card payment in this session — must NOT count.
    Payment::factory()->create(['caja_session_id' => $session->id, 'method' => PaymentMethod::Card->value, 'amount_cents' => 99999]);
    // Cash payment in another session — must NOT count.
    $otherSession = CajaSession::factory()->create(['status' => CajaSessionStatus::Closed->value]);
    Payment::factory()->create(['caja_session_id' => $otherSession->id, 'method' => PaymentMethod::Cash->value, 'amount_cents' => 77777]);
    // Cash payment with no session — must NOT count.
    Payment::factory()->create(['caja_session_id' => null, 'method' => PaymentMethod::Cash->value, 'amount_cents' => 33333]);

    $response = $this->postJson("/api/caja/sessions/{$session->id}/close", [
        'counted_cents' => 64000,
        'notes' => 'Faltó un billete',
    ]);

    $response->assertOk()
        ->assertJsonPath('data.status', CajaSessionStatus::Closed->value)
        ->assertJsonPath('data.expected_cents', 65000)
        ->assertJsonPath('data.counted_cents', 64000)
        ->assertJsonPath('data.difference_cents', -1000)
        ->assertJsonPath('data.closed_by.id', $user->id)
        ->assertJsonPath('data.notes', 'Faltó un billete');

    expect($session->fresh()->closed_at)->not->toBeNull();
});

it('rejects closing an already closed session', function () {
    $user = actingAsTenantUser();
    $session = CajaSession::factory()->create([
        'opened_by' => $user->id,
        'status' => CajaSessionStatus::Closed->value,
        'closed_at' => now(),
    ]);

    $this->postJson("/api/caja/sessions/{$session->id}/close", ['counted_cents' => 50000])
        ->assertUnprocessable()
        ->assertJsonPath('message_code', 'caja_session_already_closed');
});

it('requires counted_cents to close a session', function () {
    $user = actingAsTenantUser();
    $session = CajaSession::factory()->create(['opened_by' => $user->id]);

    $this->postJson("/api/caja/sessions/{$session->id}/close", [])
        ->assertJsonValidationErrors(['counted_cents']);
});

it('hides other tenants sessions from the list and current', function () {
    $user = actingAsTenantUser();
    CajaSession::factory()->create(['opened_by' => $user->id]);

    $other = otherTenantUser();
    $this->actingAs($other)->withHeader('X-Tenant', $other->tenant_id);

    $this->getJson('/api/caja/sessions')->assertOk()->assertJsonCount(0, 'data');
    $this->getJson('/api/caja/sessions/current')->assertOk()->assertJsonPath('data', null);
});

it('rejects closing another tenants session', function () {
    $user = actingAsTenantUser();
    $session = CajaSession::factory()->create(['opened_by' => $user->id]);

    $other = otherTenantUser();
    $this->actingAs($other)->withHeader('X-Tenant', $other->tenant_id)
        ->postJson("/api/caja/sessions/{$session->id}/close", ['counted_cents' => 50000])
        ->assertNotFound();
});
