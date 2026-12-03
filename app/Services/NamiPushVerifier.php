<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Verifies Nami Push API v1 deliveries (docs/nami/push-api-v1.md): an ES256-signed JWT
 * whose key is picked by `kid` from Nami's published keys (https://app.nami.surf/auth/keys).
 * Checks iss, aud (our client_id) and exp, and that place_id (or legacy sub) is present.
 */
class NamiPushVerifier
{
    /** Allowance for clock differences when checking exp (Nami sets exp one minute ahead). */
    private const LEEWAY_SECONDS = 30;

    /**
     * @return array<string, mixed> verified claims
     *
     * @throws RuntimeException when the token is not a valid Nami event (reply 401)
     * @throws NamiKeysUnavailable when Nami's keys cannot be loaded (reply 503 so Nami retries)
     */
    public function verify(string $token): array
    {
        $parts = explode('.', trim($token));
        if (count($parts) !== 3) {
            throw new RuntimeException('Request body must be a compact signed JWT.');
        }
        [$encodedHeader, $encodedClaims, $encodedSignature] = $parts;
        $header = json_decode($this->decode($encodedHeader), true);
        $claims = json_decode($this->decode($encodedClaims), true);
        $signature = $this->decode($encodedSignature);

        if (! is_array($header) || ($header['alg'] ?? null) !== 'ES256' || ! is_array($claims)) {
            throw new RuntimeException('Nami events must be ES256-signed JWTs.');
        }
        if (strlen($signature) !== 64) {
            throw new RuntimeException('Nami event signature has an invalid length.');
        }

        $key = $this->publicKey(isset($header['kid']) ? (string) $header['kid'] : null);
        $der = "\x30".chr(strlen($r = $this->derInteger(substr($signature, 0, 32))) + strlen($s = $this->derInteger(substr($signature, 32, 32)))).$r.$s;
        if (openssl_verify("{$encodedHeader}.{$encodedClaims}", $der, $key, OPENSSL_ALGO_SHA256) !== 1) {
            throw new RuntimeException('Nami event signature verification failed.');
        }

        if (($claims['iss'] ?? null) !== config('nami.webhook_issuer', 'https://nami.surf')) {
            throw new RuntimeException('Nami event has an unexpected issuer.');
        }
        $audience = (array) ($claims['aud'] ?? []);
        if (! config('nami.client_id') || ! in_array(config('nami.client_id'), $audience, true)) {
            throw new RuntimeException('Nami event is meant for another client.');
        }
        if (! isset($claims['exp']) || (int) $claims['exp'] + self::LEEWAY_SECONDS < now()->getTimestamp()) {
            throw new RuntimeException('Nami event has expired.');
        }
        if (! isset($claims['place_id']) && ! isset($claims['sub'])) {
            throw new RuntimeException('Nami event has no place.');
        }

        return $claims;
    }

    /** PEM key: a configured key file (override), else Nami's published key with this kid. */
    private function publicKey(?string $kid): string
    {
        $path = config('nami.webhook_public_key_path');
        if ($path && is_file($path)) {
            return (string) file_get_contents($path);
        }
        if (! config('nami.webhook_jwks_url')) {
            throw new NamiKeysUnavailable('Nami webhook verification is not configured.');
        }

        $keys = $this->keys(false);
        if ($kid === null || ! isset($keys[$kid])) {
            // Nami may have rotated its keys: reload once a minute at most.
            if (Cache::add('nami.jwks.reload', true, 60)) {
                $keys = $this->keys(true);
            }
        }
        $jwk = $kid !== null ? ($keys[$kid] ?? null) : (count($keys) === 1 ? reset($keys) : null);
        if (! $jwk) {
            throw new RuntimeException('Nami event is signed with an unknown key.');
        }

        return $this->jwkToPem($jwk);
    }

    /** @return array<string, array> keys by kid, cached for 6 hours */
    private function keys(bool $refresh): array
    {
        if (! $refresh && is_array($cached = Cache::get('nami.jwks'))) {
            return $cached;
        }
        try {
            $response = Http::acceptJson()->timeout(5)->get(config('nami.webhook_jwks_url'));
        } catch (\Throwable $e) {
            throw new NamiKeysUnavailable('Nami public keys could not be loaded: '.$e->getMessage());
        }
        if (! $response->successful() || ! is_array($response->json('keys'))) {
            throw new NamiKeysUnavailable('Nami public keys could not be loaded: HTTP '.$response->status());
        }
        $keys = [];
        foreach ($response->json('keys') as $jwk) {
            if (is_array($jwk) && ($jwk['kty'] ?? null) === 'EC' && ($jwk['crv'] ?? null) === 'P-256' && isset($jwk['kid'], $jwk['x'], $jwk['y'])) {
                $keys[(string) $jwk['kid']] = $jwk;
            }
        }
        Cache::put('nami.jwks', $keys, now()->addHours(6));

        return $keys;
    }

    /** A P-256 JWK (x, y) as a PEM SubjectPublicKeyInfo. */
    private function jwkToPem(array $jwk): string
    {
        $x = str_pad($this->decode($jwk['x']), 32, "\x00", STR_PAD_LEFT);
        $y = str_pad($this->decode($jwk['y']), 32, "\x00", STR_PAD_LEFT);
        $der = hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200')."\x04".$x.$y;

        return "-----BEGIN PUBLIC KEY-----\n".chunk_split(base64_encode($der), 64, "\n")."-----END PUBLIC KEY-----\n";
    }

    private function decode(string $part): string
    {
        $decoded = base64_decode(strtr($part, '-_', '+/'), true);
        if ($decoded === false) {
            throw new RuntimeException('Malformed Nami event token.');
        }

        return $decoded;
    }

    private function derInteger(string $integer): string
    {
        $integer = ltrim($integer, "\x00");
        if ($integer === '' || (ord($integer[0]) & 0x80) !== 0) {
            $integer = "\x00".$integer;
        }

        return "\x02".chr(strlen($integer)).$integer;
    }
}
