<?php

use App\Models\Tenant;
use App\Models\User;

it('logs in with valid credentials and returns token, user and tenant', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id, 'email' => 'dir@colegio.mx']);

    $response = $this->postJson('/api/login', [
        'email' => 'dir@colegio.mx',
        'password' => 'password',
    ]);

    $response->assertOk()
        ->assertJsonPath('data.tenant_id', $tenant->id)
        ->assertJsonPath('data.user.id', $user->id);

    expect($response->json('data.token'))->toBeString()->not->toBeEmpty();
});

it('rejects invalid credentials', function () {
    User::factory()->create(['email' => 'dir@colegio.mx']);

    $this->postJson('/api/login', [
        'email' => 'dir@colegio.mx',
        'password' => 'wrong',
    ])->assertUnauthorized()->assertJsonPath('message_code', 'invalid_credentials');
});

it('requires the X-Tenant header on authenticated routes', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->getJson('/api/me')
        ->assertStatus(400)
        ->assertJsonPath('message_code', 'tenant_header_missing');
});

it('rejects a mismatched X-Tenant header', function () {
    $user = actingAsTenantUser();
    $other = otherTenantUser();

    $this->withHeader('X-Tenant', $other->tenant_id)->getJson('/api/me')
        ->assertForbidden()
        ->assertJsonPath('message_code', 'tenant_mismatch');
});

it('returns the current user with a valid tenant header', function () {
    $user = actingAsTenantUser();

    $this->getJson('/api/me')
        ->assertOk()
        ->assertJsonPath('data.user.email', $user->email);
});
