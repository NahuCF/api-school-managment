# Agendaria API conventions (Laravel/PHP)

## Controllers

- Extend `App\Http\Controllers\Controller`.
- Use the response helpers — **never** raw `response()->json()`:
  - `$this->error($message, $messageCode, $status = 422)` — errors.
  - `$this->data($data)` — non-resource payloads (stats, counts, custom shapes).
  - `Resource::make($model)` / `Resource::collection(...)` — entity responses.
  - `response()->noContent()` — destructive actions.
- Controllers are thin: validate → call service → return resource. Heavy logic lives in services.

### `error()` payload shape

```json
{ "message": "Human-readable for dev/Sentry", "message_code": "snake_case_key" }
```

The frontend i18n maps `message_code` → user-facing translated string. The `message` is for developers.

## Request validation

```php
$input = $request->validate([
    'email' => ['required', 'email'],
    'password' => ['required', 'string', 'min:8'],
]);
$email = data_get($input, 'email');
```

- Always validate first, then read with `data_get($input, ...)`.
- Move to a Form Request class once a form has ~3+ rules or is reused.
- Never `$request->input()` outside webhook controllers.

## Models

- No `$fillable` (global `Model::unguard()`).
- Casts in `casts(): array`:
  ```php
  protected function casts(): array
  {
      return [
          'price_cents' => 'integer',
          'metadata' => 'array',
      ];
  }
  ```
- Always type-hint relationship return types (`HasMany`, `BelongsTo`, etc.).
- Tenant-owned models: `use App\Concerns\BelongsToTenant;`.
- Eager load: `Tenant::with('users')->get()` — avoid N+1.

## Multi-tenancy implementation

- `App\Support\TenantContext` is a singleton holding the active tenant during a request:
  ```php
  $context = app(TenantContext::class);
  $context->set($tenant);
  $context->id();          // current tenant id
  $context->isInitialized(); // true if a tenant is set
  ```
- `App\Concerns\BelongsToTenant` (used on tenant-owned models):
  - Adds the `TenantScope` global scope.
  - On `creating`, auto-fills `tenant_id` from the context if not already set.
  - Provides a `tenant()` `BelongsTo` relation.
- `App\Models\Scopes\TenantScope` — applies `where {table}.tenant_id = {context.id}`.
- `App\Http\Middleware\ResolveTenant` (alias `tenant`):
  - Requires `auth:sanctum` to run first (so `$request->user()` is populated).
  - Reads `X-Tenant` header.
  - Verifies `(int) $headerTenantId === (int) $user->tenant_id`.
  - Loads the `Tenant` model and stores it in the context.

### Bypassing the scope

Only when you genuinely need cross-tenant access (admin commands, queue jobs running outside a request). Always justify it inline:

```php
// Cross-tenant analytics rollup — runs nightly
$counts = Conversation::withoutGlobalScope(TenantScope::class)
    ->select('tenant_id', DB::raw('count(*) as total'))
    ->groupBy('tenant_id')
    ->get();
```

## Enums

- Backed enums (PHP 8.3 syntax):
  ```php
  enum CallStatus: string
  {
      case Pending = 'pending';
      case Active = 'active';
      case Completed = 'completed';
      case Failed = 'failed';
  }
  ```
- Reference values via `CallStatus::Active->value`.
- Raw SQL: parameterize.
- No `label()` methods — frontend handles display.

## Dates

- Never format dates server-side. Return raw `Carbon` instances; Laravel serializes them ISO-formatted automatically through resources.
- Never call `toISOString()`, `toIso8601String()`, or `format(...)` when serializing.

## Notifications & i18n

```php
$locale = $user->language ?? 'es';
__('notifications.appointment_confirmed.title', ['name' => $user->name], $locale);
```

Lang files live in `resources/lang/{en,es}/notifications.php`.

## Services

- Services live in `app/Services/`.
- Inject via constructor (do **not** use the `app()` helper inside services — breaks Octane/Swoole compatibility):
  ```php
  public function __construct(protected MetaService $meta) {}
  ```
- Services should be stateless or explicitly stateful (not implicit).

## Jobs & events

- Jobs in `app/Jobs/`. Use `ShouldQueue`.
- Events in `app/Events/`. Use `ShouldBroadcast` only when the frontend listens for them.
- Pass IDs (not models) into jobs to avoid serialization issues:
  ```php
  CallPostProcessJob::dispatch($call->id);
  ```

## Configuration

- `env()` only inside `config/*.php`.
- Everywhere else: `config('services.retell.api_key')`.

## Pint

```bash
vendor/bin/pint --dirty
```

Don't use `--test` — just run `pint` to fix.

## Pest tests

- Create with `php artisan make:test --pest <Name>`.
- Most tests are feature tests in `tests/Feature/`.
- Use factories. Check for custom states first (`User::factory()->verified()`).
- Specific assertions: `assertForbidden()`, `assertNotFound()`, `assertJsonValidationErrors([...])` — not `assertStatus(403)`.
- Test happy + failure + weird path.
- Never delete tests without approval.
- Don't write verification scripts when a test would prove the same thing.

## Repo specifics (api-school-managment)

- Tenant = a school. All domain models use `BelongsToTenant` + ULIDs (`HasUlids`).
- Module routes live in `routes/modules/<module>.php` (already inside `auth:sanctum` + `tenant` middleware group). Public unauthenticated routes go in `routes/modules/public/<module>.php`.
- Money is always integer cents (`*_cents`). Percentages are basis points (`*_bp`, 10000 = 100%).
- Driver pattern: per-tenant external integrations (`payment_processor`, `pac_driver`, `whatsapp_driver` columns on tenants, default `fake`). Contracts in `app/Drivers/<Domain>/`, implementations resolved by a small manager class reading the tenant. The `fake` driver must make the full flow work without credentials.
- Use `App\Services\AllocationService::allocate()` for ANY money applied to charges — never update `paid_cents`/`status` by hand. It fires `App\Events\PaymentAllocated`.
- Tests: use the `actingAsTenantUser()` / `otherTenantUser()` Pest helpers; every endpoint gets a cross-tenant probe.
