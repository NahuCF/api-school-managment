<?php

use App\Enums\PaymentLinkStatus;
use App\Models\PaymentLink;

it('cancels a pending payment link', function () {
    actingAsTenantUser();

    $link = PaymentLink::factory()->create();

    $response = $this->postJson("/api/payment-links/{$link->id}/cancel")->assertOk();

    expect($response->json('data.status'))->toBe(PaymentLinkStatus::Cancelled->value)
        ->and($link->refresh()->status)->toBe(PaymentLinkStatus::Cancelled->value);
});

it('refuses to cancel a non-pending payment link', function () {
    actingAsTenantUser();

    $link = PaymentLink::factory()->create(['status' => PaymentLinkStatus::Paid->value]);

    $this->postJson("/api/payment-links/{$link->id}/cancel")
        ->assertUnprocessable()
        ->assertJson(['message_code' => 'link_not_pending']);

    expect($link->refresh()->status)->toBe(PaymentLinkStatus::Paid->value);
});

it('returns 404 when cancelling a link of another tenant', function () {
    actingAsTenantUser();

    $other = otherTenantUser();
    $foreignLink = PaymentLink::factory()->create([
        'tenant_id' => $other->tenant_id,
        'family_id' => null,
    ]);

    $this->postJson("/api/payment-links/{$foreignLink->id}/cancel")
        ->assertNotFound();

    expect($foreignLink->refresh()->status)->toBe(PaymentLinkStatus::Pending->value);
});
