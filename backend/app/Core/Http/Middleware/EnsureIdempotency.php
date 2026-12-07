<?php

namespace App\Core\Http\Middleware;

use App\Core\Models\IdempotencyKey;
use App\Core\Terminals\CurrentTerminal;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * POS writes (Send, Pay, Void, Merge…) carry an Idempotency-Key: a ULID made on the
 * device. The first successful result is stored, so a double tap or an outbox replay
 * returns that result instead of doing the work twice (architecture-plan §3.6).
 *
 * - no key → 428; a key that is not a ULID → 422
 * - same key, same request → the stored response, with "Idempotent-Replayed: true"
 * - same key, different request → 422
 * - same key while the first request is still running → 409
 * - a failed request keeps no key, so the device can retry
 * - a key left unfinished longer than abandon_after_seconds (the worker died mid-request)
 *   is dropped, so the device's retry runs instead of getting 409 for a week
 *
 * Runs after AuthenticateTerminal: keys are per terminal.
 */
final class EnsureIdempotency
{
    public function handle(Request $request, Closure $next): Response
    {
        $terminal = CurrentTerminal::from($request);
        if ($terminal === null) {
            return response()->json(['message' => 'Only a terminal can make this request.'], 401);
        }

        $key = $request->header('Idempotency-Key');
        if ($key === null || $key === '') {
            return response()->json(['message' => 'This request needs an Idempotency-Key header.'], 428);
        }
        if (! Str::isUlid($key)) {
            return response()->json(['message' => 'The Idempotency-Key must be a ULID.'], 422);
        }

        $hash = hash('sha256', $request->method().' '.$request->path()."\n".$request->getContent());

        $seen = IdempotencyKey::query()->where('terminal_id', $terminal->getKey())->where('key', $key)->first();
        if ($seen !== null && ! $this->dropIfAbandoned($seen, $hash)) {
            return $this->replay($seen, $hash);
        }

        try {
            $record = IdempotencyKey::query()->create([
                'terminal_id' => $terminal->getKey(),
                'key' => $key,
                'method' => $request->method(),
                'path' => mb_substr($request->path(), 0, 255),
                'request_hash' => $hash,
                'expires_at' => now()->addHours((int) config('pos.idempotency.keep_hours')),
            ]);
        } catch (UniqueConstraintViolationException) {
            return $this->stillRunning();
        }

        try {
            $response = $next($request);
        } catch (\Throwable $e) {
            $record->delete();
            throw $e;
        }

        if (! $response->isSuccessful()) {
            $record->delete();

            return $response;
        }

        $record->forceFill([
            'response_status' => $response->getStatusCode(),
            'response_body' => $response instanceof JsonResponse ? $response->getData(true) : null,
        ])->save();

        return $response;
    }

    /**
     * Deletes a pending key for this same request once it is older than the timeout.
     * The delete is conditional, so of two retries racing here only one wins the row.
     */
    private function dropIfAbandoned(IdempotencyKey $seen, string $hash): bool
    {
        if ($seen->response_status !== null || ! hash_equals($seen->request_hash, $hash)) {
            return false;
        }
        $cutoff = now()->subSeconds((int) config('pos.idempotency.abandon_after_seconds'));
        if ($seen->created_at === null || $seen->created_at->greaterThan($cutoff)) {
            return false;
        }

        return IdempotencyKey::query()
            ->whereKey($seen->getKey())
            ->whereNull('response_status')
            ->delete() === 1;
    }

    private function replay(IdempotencyKey $seen, string $hash): Response
    {
        if (! hash_equals($seen->request_hash, $hash)) {
            return response()->json(['message' => 'This Idempotency-Key was already used for a different request.'], 422);
        }
        if ($seen->response_status === null) {
            return $this->stillRunning();
        }

        return response()->json($seen->response_body, $seen->response_status, ['Idempotent-Replayed' => 'true']);
    }

    private function stillRunning(): Response
    {
        return response()->json(['message' => 'This request is still being processed. Try again in a moment.'], 409);
    }
}
