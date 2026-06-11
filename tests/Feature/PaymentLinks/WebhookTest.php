<?php

use App\Enums\ChargeStatus;
use App\Enums\PaymentChannel;
use App\Enums\PaymentLinkStatus;
use App\Enums\PaymentStatus;
use App\Enums\WebhookStatus;
use App\Models\Charge;
use App\Models\Payment;
use App\Models\PaymentLink;
use App\Models\Tenant;
use App\Models\WebhookEvent;
use App\Support\TenantContext;
use Illuminate\Support\Str;

/**
 * Create a tenant with a pending fake payment link covering charges of the
 * given amounts. Returns [Tenant, PaymentLink, Collection<Charge>].
 */
function webhookTestLink(array $chargeAmounts): array
{
    $tenant = Tenant::factory()->create();
    app(TenantContext::class)->set($tenant);

    $charges = collect($chargeAmounts)->map(
        fn (int $amount) => Charge::factory()->create(['amount_cents' => $amount])
    );

    $link = PaymentLink::factory()->create([
        'tenant_id' => $tenant->id,
        'charge_ids' => $charges->pluck('id')->all(),
        'amount_cents' => $charges->sum('amount_cents'),
        'external_id' => 'fake_'.Str::ulid(),
        'url' => 'https://pay.fake/whatever',
    ]);

    return [$tenant, $link, $charges];
}

function fakePaidPayload(PaymentLink $link, ?int $amountCents = null, ?string $paymentId = null): array
{
    return [
        'id' => $paymentId ?? 'fake_pay_'.Str::ulid(),
        'type' => 'payment.paid',
        'data' => [
            'link_id' => $link->external_id,
            'amount_cents' => $amountCents ?? $link->amount_cents,
            'method' => 'spei',
            'paid_at' => now()->toIso8601String(),
        ],
    ];
}

it('creates a payment with allocations and marks charges and link paid', function () {
    [$tenant, $link, $charges] = webhookTestLink([500000, 300000]);

    $this->postJson("/api/webhooks/fake/{$tenant->id}", fakePaidPayload($link))
        ->assertOk()
        ->assertJson(['data' => ['received' => true]]);

    $payment = Payment::withoutGlobalScopes()->where('tenant_id', $tenant->id)->sole();

    expect($payment->amount_cents)->toBe(800000)
        ->and($payment->channel)->toBe(PaymentChannel::Processor->value)
        ->and($payment->method)->toBe('spei')
        ->and($payment->status)->toBe(PaymentStatus::Completed->value)
        ->and($payment->processor)->toBe('fake')
        ->and($payment->processor_payment_id)->toStartWith('fake_pay_')
        ->and($payment->allocations()->count())->toBe(2);

    foreach ($charges as $charge) {
        $charge->refresh();
        expect($charge->status)->toBe(ChargeStatus::Paid->value)
            ->and($charge->paid_cents)->toBe($charge->amount_cents);
    }

    $link->refresh();
    expect($link->status)->toBe(PaymentLinkStatus::Paid->value)
        ->and($link->payment_id)->toBe($payment->id);

    $event = WebhookEvent::withoutGlobalScopes()->where('tenant_id', $tenant->id)->sole();
    expect($event->status)->toBe(WebhookStatus::Processed->value)
        ->and($event->processed_at)->not->toBeNull();
});

it('processes a duplicate external_id only once', function () {
    [$tenant, $link] = webhookTestLink([500000]);

    $payload = fakePaidPayload($link);

    $this->postJson("/api/webhooks/fake/{$tenant->id}", $payload)->assertOk();
    $this->postJson("/api/webhooks/fake/{$tenant->id}", $payload)
        ->assertOk()
        ->assertJson(['data' => ['received' => true]]);

    expect(Payment::withoutGlobalScopes()->where('tenant_id', $tenant->id)->count())->toBe(1)
        ->and(WebhookEvent::withoutGlobalScopes()->where('external_id', $payload['id'])->count())->toBe(1);
});

it('returns 404 for an unknown tenant', function () {
    $this->postJson('/api/webhooks/fake/'.Str::ulid(), ['id' => 'x', 'type' => 'payment.paid'])
        ->assertNotFound();
});

it('returns 404 when the processor does not match the tenant', function () {
    $tenant = Tenant::factory()->create(['payment_processor' => 'fake']);

    $this->postJson("/api/webhooks/mercadopago/{$tenant->id}", ['type' => 'payment'])
        ->assertNotFound();
});

it('allocates partially when the webhook amount is less than the total', function () {
    [$tenant, $link, $charges] = webhookTestLink([500000, 300000]);

    $this->postJson("/api/webhooks/fake/{$tenant->id}", fakePaidPayload($link, amountCents: 600000))
        ->assertOk();

    $payment = Payment::withoutGlobalScopes()->where('tenant_id', $tenant->id)->sole();
    expect($payment->amount_cents)->toBe(600000);

    $first = $charges[0]->refresh();
    $second = $charges[1]->refresh();

    expect($first->status)->toBe(ChargeStatus::Paid->value)
        ->and($first->paid_cents)->toBe(500000)
        ->and($second->status)->toBe(ChargeStatus::Partial->value)
        ->and($second->paid_cents)->toBe(100000);

    expect($link->refresh()->status)->toBe(PaymentLinkStatus::Paid->value);
});

it('cannot touch another tenant\'s charges or links', function () {
    [$tenantA, $linkA, $chargesA] = webhookTestLink([500000]);

    $tenantB = Tenant::factory()->create();

    // Webhook addressed to tenant B referencing tenant A's link external id.
    $this->postJson("/api/webhooks/fake/{$tenantB->id}", fakePaidPayload($linkA))
        ->assertOk();

    expect(Payment::withoutGlobalScopes()->count())->toBe(0)
        ->and($linkA->refresh()->status)->toBe(PaymentLinkStatus::Pending->value)
        ->and($chargesA[0]->refresh()->status)->toBe(ChargeStatus::Pending->value)
        ->and($chargesA[0]->refresh()->paid_cents)->toBe(0);
});

it('does not reprocess a paid link', function () {
    [$tenant, $link] = webhookTestLink([500000]);

    $this->postJson("/api/webhooks/fake/{$tenant->id}", fakePaidPayload($link))->assertOk();

    // A second, distinct payment event for the same (already paid) link.
    $this->postJson("/api/webhooks/fake/{$tenant->id}", fakePaidPayload($link))->assertOk();

    expect(Payment::withoutGlobalScopes()->count())->toBe(1)
        ->and(WebhookEvent::withoutGlobalScopes()->count())->toBe(2);
});
