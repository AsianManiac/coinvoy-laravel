<?php

namespace Coinvoy\Laravel\Support;

use Coinvoy\Laravel\Client;
use Coinvoy\Laravel\Exceptions\CoinvoyException;

/**
 * Verifies "X-Coinvoy-Signature: t=<unix>,v1=<base64 Ed25519>" over "{t}.{raw body}"
 * with the public key named by X-Coinvoy-Key-Id (from GET /v1/keys).
 */
class Signature
{
    public function __construct(private Client $client, private int $tolerance = 300) {}

    /** @return true|string true, or the reason it failed */
    public function verify(string $body, ?string $header, ?string $keyId): true|string
    {
        if (! $header || ! $keyId) {
            return 'missing signature headers';
        }

        // Split on "," then on the FIRST "=" only: base64 contains "=" and "+".
        $parts = [];
        foreach (explode(',', $header) as $part) {
            $pair = explode('=', trim($part), 2);
            if (count($pair) === 2) {
                $parts[$pair[0]] = $pair[1];
            }
        }
        $t = $parts['t'] ?? '';
        $sig = base64_decode($parts['v1'] ?? '', true);
        if (! ctype_digit($t) || $sig === false || strlen($sig) !== SODIUM_CRYPTO_SIGN_BYTES) {
            return 'malformed signature header';
        }
        if (abs(time() - (int) $t) > $this->tolerance) {
            return 'signature timestamp too old or in the future';
        }

        try {
            $keys = $this->client->keys();
            if (! isset($keys[$keyId])) {
                $keys = $this->client->keys(fresh: true); // a new key was rotated in
            }
        } catch (CoinvoyException $e) {
            return 'could not load the public keys: '.$e->getMessage();
        }
        $public = isset($keys[$keyId]) ? base64_decode($keys[$keyId], true) : false;
        if ($public === false || strlen($public) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES) {
            return 'unknown signing key';
        }

        return sodium_crypto_sign_verify_detached($sig, $t.'.'.$body, $public) ? true : 'bad signature';
    }
}
