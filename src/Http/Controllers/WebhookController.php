<?php

namespace Coinvoy\Laravel\Http\Controllers;

use Coinvoy\Laravel\Coinvoy;
use Coinvoy\Laravel\Events\WebhookReceived;
use Coinvoy\Laravel\Exceptions\UntrustedPayment;
use Coinvoy\Laravel\Models\WebhookEvent;
use Coinvoy\Laravel\Support\Signature;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * POST /coinvoy/webhook: signed events from the gateway. 2xx = handled (or nothing to do);
 * 4xx/5xx makes the gateway retry later.
 */
class WebhookController extends Controller
{
    public function __invoke(Request $request, Coinvoy $coinvoy, Signature $signature): JsonResponse
    {
        $body = $request->getContent();
        $event = json_decode($body, true);
        $eventId = is_array($event) ? (string) ($event['id'] ?? '') : '';

        $verified = $signature->verify($body, $request->header('X-Coinvoy-Signature'), $request->header('X-Coinvoy-Key-Id'));
        if ($verified !== true) {
            Log::warning('[coinvoy] webhook refused: '.$verified, ['ip' => $request->ip()]);
            $this->log('bad_'.Str::random(20), $event, false, $verified); // never touch a real event's row

            return response()->json(['error' => $verified], 401);
        }
        if (! is_array($event) || ! str_starts_with($eventId, 'evt_') || ! isset($event['type'])) {
            return response()->json(['error' => 'not an event'], 400);
        }

        // Already handled? Events can be delivered more than once.
        $seen = WebhookEvent::query()->where('event_id', $eventId)->where('verified', true)->first();
        if ($seen && $seen->result !== null && ! str_starts_with($seen->result, 'failed')) {
            return response()->json(['ok' => true, 'duplicate' => true]);
        }

        event(new WebhookReceived($event));

        try {
            $result = str_starts_with($event['type'], 'payment.') ? $coinvoy->handleEvent($event) : 'ignored';
        } catch (UntrustedPayment $e) {
            $this->log($eventId, $event, true, 'refused: '.$e->getMessage());

            return response()->json(['ok' => true]); // retrying would not change anything
        } catch (\Throwable $e) {
            report($e);
            $this->log($eventId, $event, true, 'failed: '.Str::limit($e->getMessage(), 170));

            return response()->json(['error' => 'handler failed'], 500); // the gateway retries
        }

        $this->log($eventId, $event, true, Str::limit($result, 190));

        return response()->json(['ok' => true]);
    }

    private function log(string $eventId, mixed $event, bool $verified, string $result): void
    {
        try {
            WebhookEvent::query()->updateOrCreate(['event_id' => $eventId], [
                'type' => is_array($event) ? Str::limit((string) ($event['type'] ?? 'unknown'), 60, '') : 'unreadable',
                'payment_id' => is_array($event) ? ($event['data']['id'] ?? null) : null,
                'verified' => $verified,
                'result' => $result,
                'payload' => $verified && is_array($event) ? $event : null, // never store unverified bodies
            ]);
        } catch (UniqueConstraintViolationException) {
            // a parallel delivery logged it first
        }
    }
}
