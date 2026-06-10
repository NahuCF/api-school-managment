<?php

use App\Models\Tenant;
use App\Models\User;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature', 'Unit');

/**
 * Authenticate as a user of a fresh tenant and set the X-Tenant header
 * on subsequent requests. Returns the user (its tenant is loaded).
 */
function actingAsTenantUser(string $role = 'admin'): User
{
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id, 'role' => $role]);

    test()->actingAs($user);
    test()->withHeader('X-Tenant', $tenant->id);

    app(TenantContext::class)->set($tenant);

    return $user->setRelation('tenant', $tenant);
}

/**
 * A second tenant + user for cross-tenant probes.
 */
function otherTenantUser(string $role = 'admin'): User
{
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id, 'role' => $role]);

    return $user->setRelation('tenant', $tenant);
}
