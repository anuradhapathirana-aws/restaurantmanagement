<?php

use App\Core\Models\IdempotencyKey;
use App\Core\Models\Outlet;
use App\Core\Models\Terminal;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

/* A stand-in POS write: it creates one outlet per call, so repeats are countable. */
beforeEach(function (): void {
    Route::middleware(['api', 'auth:sanctum', 'terminal', 'idempotent'])->post('api/_test/write', function () {
        if (request('fail')) {
            return response()->json(['message' => 'Enter the guest name.'], 422);
        }
        $outlet = Outlet::factory()->create(['name' => request('name')]);

        return response()->json(['data' => ['id' => $outlet->id]], 201);
    });

    $this->terminal = Terminal::factory()->create();
    Sanctum::actingAs($this->terminal);
});

it('returns 428 when the Idempotency-Key header is missing', function (): void {
    $this->postJson('api/_test/write', ['name' => 'Bar'])->assertStatus(428);
});

it('returns 422 when the Idempotency-Key is not a ULID', function (): void {
    $this->postJson('api/_test/write', ['name' => 'Bar'], ['Idempotency-Key' => 'abc'])->assertStatus(422);
});

it('returns the first result for a repeated request without doing the work twice', function (): void {
    $key = (string) Str::ulid();
    $before = Outlet::query()->count();

    $first = $this->postJson('api/_test/write', ['name' => 'Bar'], ['Idempotency-Key' => $key])->assertCreated();
    $again = $this->postJson('api/_test/write', ['name' => 'Bar'], ['Idempotency-Key' => $key])->assertCreated();

    expect($again->json())->toBe($first->json())
        ->and($again->headers->get('Idempotent-Replayed'))->toBe('true')
        ->and(Outlet::query()->count())->toBe($before + 1);
});

it('returns 422 when a key is reused for a different request', function (): void {
    $key = (string) Str::ulid();
    $this->postJson('api/_test/write', ['name' => 'Bar'], ['Idempotency-Key' => $key])->assertCreated();

    $this->postJson('api/_test/write', ['name' => 'Pool bar'], ['Idempotency-Key' => $key])->assertStatus(422);
});

it('returns 409 while the first request with that key is still running', function (): void {
    $key = (string) Str::ulid();
    IdempotencyKey::query()->create([
        'terminal_id' => $this->terminal->id, 'key' => $key, 'method' => 'POST', 'path' => 'api/_test/write',
        'request_hash' => hash('sha256', 'POST api/_test/write'."\n".json_encode(['name' => 'Bar'])),
        'expires_at' => now()->addDay(),
    ]);

    $this->postJson('api/_test/write', ['name' => 'Bar'], ['Idempotency-Key' => $key])->assertStatus(409);
});

it('runs the request again when the first attempt was abandoned mid-request', function (): void {
    $key = (string) Str::ulid();
    IdempotencyKey::query()->create([
        'terminal_id' => $this->terminal->id, 'key' => $key, 'method' => 'POST', 'path' => 'api/_test/write',
        'request_hash' => hash('sha256', 'POST api/_test/write'."\n".json_encode(['name' => 'Bar'])),
        'expires_at' => now()->addDay(),
    ]);

    $this->travel(config('pos.idempotency.abandon_after_seconds') + 1)->seconds();

    $this->postJson('api/_test/write', ['name' => 'Bar'], ['Idempotency-Key' => $key])->assertCreated();
    $this->postJson('api/_test/write', ['name' => 'Bar'], ['Idempotency-Key' => $key])
        ->assertCreated()
        ->assertHeader('Idempotent-Replayed', 'true');
});

it('keeps keys separate per terminal', function (): void {
    $key = (string) Str::ulid();
    $this->postJson('api/_test/write', ['name' => 'Bar'], ['Idempotency-Key' => $key])->assertCreated();

    Sanctum::actingAs(Terminal::factory()->create());
    $this->postJson('api/_test/write', ['name' => 'Bar'], ['Idempotency-Key' => $key])
        ->assertCreated()
        ->assertHeaderMissing('Idempotent-Replayed');
});

it('lets the device retry with the same key after a failed request', function (): void {
    $key = (string) Str::ulid();

    $this->postJson('api/_test/write', ['name' => 'Bar', 'fail' => true], ['Idempotency-Key' => $key])->assertStatus(422);
    expect(IdempotencyKey::query()->count())->toBe(0);

    $this->postJson('api/_test/write', ['name' => 'Bar', 'fail' => true], ['Idempotency-Key' => $key])->assertStatus(422);
});

it('prunes keys after they expire', function (): void {
    $this->postJson('api/_test/write', ['name' => 'Bar'], ['Idempotency-Key' => (string) Str::ulid()])->assertCreated();

    $this->travel(8)->days();
    $this->artisan('model:prune', ['--model' => [IdempotencyKey::class]])->assertSuccessful();

    expect(IdempotencyKey::query()->count())->toBe(0);
});
