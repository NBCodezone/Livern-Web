<?php

namespace App\Http\Controllers;

use App\Services\NamiKeysUnavailable;
use App\Services\NamiPushService;
use App\Services\NamiPushVerifier;
use App\Services\NamiWebhookMonitor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Nami Push API v1 endpoint (POST /api/nami/webhook). Nami posts one event per request as a
 * signed JWT in the body (Content-Type: application/jwt) and expects a 2xx within 5 seconds;
 * other replies are retried up to 4 times (after 4, 19, 84 and 259 seconds).
 *
 * 200: handled, a duplicate, or not ours to process (no retry wanted)
 * 401: not a valid Nami event (signature, issuer, audience, expiry)
 * 503: Nami's public keys could not be loaded right now (Nami retries)
 */
class NamiWebhookController extends Controller
{
    public function __invoke(Request $request, NamiPushVerifier $verifier, NamiPushService $push, NamiWebhookMonitor $monitor): JsonResponse
    {
        $body = $request->getContent();
        if (strlen($body) > 1_048_576) {
            $monitor->recordRejection($request, 413, 'Webhook payload exceeds the 1 MiB limit.');

            return response()->json(['error' => 'Webhook payload exceeds the 1 MiB limit.'], 413);
        }

        // The JWT is the raw body; a JSON body {"token": "..."} is accepted too (manual tests).
        $decoded = json_decode($body, true);
        $token = is_array($decoded) ? (string) ($decoded['token'] ?? $decoded['jwt'] ?? '') : trim($body);

        try {
            $claims = $verifier->verify($token);
        } catch (NamiKeysUnavailable $e) {
            Log::warning('Nami webhook: keys unavailable', ['error' => $e->getMessage()]);
            $monitor->recordRejection($request, 503, $e->getMessage());

            return response()->json(['error' => $e->getMessage()], 503);
        } catch (RuntimeException $e) {
            Log::notice('Nami webhook rejected', ['error' => $e->getMessage()]);
            $monitor->recordRejection($request, 401, $e->getMessage());

            return response()->json(['error' => $e->getMessage()], 401);
        }

        $result = $push->handle($claims);

        return response()->json(['accepted' => true, 'outcome' => $result['outcome']]);
    }
}
