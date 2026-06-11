<?php

use App\Drivers\WhatsApp\FakeWhatsApp;
use App\Enums\WaStatus;
use App\Models\Charge;
use App\Models\Family;
use App\Models\Guardian;
use App\Models\Student;
use App\Models\WaMessage;
use App\Models\WaTemplate;
use Carbon\CarbonImmutable;

beforeEach(function () {
    FakeWhatsApp::reset();
    $this->travelTo(CarbonImmutable::parse('2026-09-15'));
});

function remindFamily(array $guardianAttributes = []): Family
{
    $family = Family::factory()->create();
    Guardian::factory()->create(array_merge([
        'family_id' => $family->id,
        'name' => 'Juan Perez',
        'phone' => '5215512345678',
        'is_primary' => true,
    ], $guardianAttributes));

    $student = Student::factory()->create(['family_id' => $family->id]);
    Charge::factory()->create(['student_id' => $student->id, 'due_date' => '2026-09-01', 'amount_cents' => 150000]);
    Charge::factory()->create(['student_id' => $student->id, 'due_date' => '2026-08-20', 'amount_cents' => 100000]);

    return $family;
}

it('queues a rendered reminder to each family primary guardian', function () {
    actingAsTenantUser();
    WaTemplate::factory()->create();
    $family = remindFamily();

    $this->postJson('/api/collections/remind', [
        'family_ids' => [$family->id],
        'template_key' => 'overdue_reminder',
    ])->assertOk()->assertJsonPath('data.queued', 1);

    expect(FakeWhatsApp::$sends)->toHaveCount(1)
        ->and(FakeWhatsApp::$sends[0]['phone'])->toBe('5215512345678')
        ->and(FakeWhatsApp::$sends[0]['body'])
        ->toBe('Hola Juan Perez, le recordamos su adeudo de $2,500.00 con vencimiento 2026-08-20.');

    $message = WaMessage::query()->sole();
    expect($message->status)->toBe(WaStatus::Sent->value)
        ->and($message->template_key)->toBe('overdue_reminder')
        ->and($message->external_id)->not->toBeNull()
        ->and($message->sent_at)->not->toBeNull();
});

it('allows secretaries to send reminders', function () {
    actingAsTenantUser('secretary');
    WaTemplate::factory()->create();
    $family = remindFamily();

    $this->postJson('/api/collections/remind', [
        'family_ids' => [$family->id],
        'template_key' => 'overdue_reminder',
    ])->assertOk()->assertJsonPath('data.queued', 1);
});

it('denies teachers', function () {
    actingAsTenantUser('teacher');

    $this->postJson('/api/collections/remind', [
        'family_ids' => ['any'],
        'template_key' => 'overdue_reminder',
    ])->assertForbidden();
});

it('returns 404 for an unknown template key', function () {
    actingAsTenantUser();
    $family = remindFamily();

    $this->postJson('/api/collections/remind', [
        'family_ids' => [$family->id],
        'template_key' => 'missing_template',
    ])->assertNotFound()->assertJsonPath('message_code', 'wa_template_not_found');
});

it('validates the payload', function () {
    actingAsTenantUser();

    $this->postJson('/api/collections/remind', [])
        ->assertJsonValidationErrors(['family_ids', 'template_key']);
});

it('skips families whose primary guardian has no phone', function () {
    actingAsTenantUser();
    WaTemplate::factory()->create();
    $family = remindFamily(['phone' => null]);

    $this->postJson('/api/collections/remind', [
        'family_ids' => [$family->id],
        'template_key' => 'overdue_reminder',
    ])->assertOk()->assertJsonPath('data.queued', 0);

    expect(FakeWhatsApp::$sends)->toBeEmpty();
});

it('skips families without overdue charges', function () {
    actingAsTenantUser();
    WaTemplate::factory()->create();
    $family = Family::factory()->create();
    Guardian::factory()->create(['family_id' => $family->id, 'is_primary' => true]);

    $this->postJson('/api/collections/remind', [
        'family_ids' => [$family->id],
        'template_key' => 'overdue_reminder',
    ])->assertOk()->assertJsonPath('data.queued', 0);
});

it('does not send reminders to families of another tenant', function () {
    actingAsTenantUser();
    $family = remindFamily();

    $other = otherTenantUser();
    WaTemplate::factory()->create(['tenant_id' => $other->tenant_id]);

    $this->actingAs($other)
        ->withHeader('X-Tenant', $other->tenant_id)
        ->postJson('/api/collections/remind', [
            'family_ids' => [$family->id],
            'template_key' => 'overdue_reminder',
        ])->assertOk()->assertJsonPath('data.queued', 0);

    expect(FakeWhatsApp::$sends)->toBeEmpty();
});

it('lists sent messages on the wa messages log with filters', function () {
    actingAsTenantUser();
    WaMessage::factory()->create(['phone' => '5215511111111', 'status' => WaStatus::Sent->value]);
    WaMessage::factory()->create(['phone' => '5215522222222', 'status' => WaStatus::Failed->value]);

    $this->getJson('/api/wa/messages')->assertOk()->assertJsonCount(2, 'data');

    $this->getJson('/api/wa/messages?status=failed')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.phone', '5215522222222');

    $this->getJson('/api/wa/messages?q=11111')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.phone', '5215511111111');
});

it('does not list wa messages of another tenant', function () {
    actingAsTenantUser();
    WaMessage::factory()->create();

    $other = otherTenantUser();

    $this->actingAs($other)
        ->withHeader('X-Tenant', $other->tenant_id)
        ->getJson('/api/wa/messages')
        ->assertOk()
        ->assertJsonCount(0, 'data');
});
