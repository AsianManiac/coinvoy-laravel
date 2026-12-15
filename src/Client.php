<?php

namespace Coinvoy\Laravel;

use Coinvoy\Laravel\Exceptions\CoinvoyException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Thin client for the gateway API (see docs/API.md). Every method returns decoded JSON
 * or throws CoinvoyException with the API's error code, message and field errors.
 */
class Client
{
    public function __construct(
        private string $baseUrl,
        private ?string $apiKey = null,
        private int $timeout = 15,
    ) {
        $this->baseUrl = rtrim($baseUrl, '/');
    }

    /** Coins the gateway accepts (cached 5 minutes). */
    public function assets(bool $fresh = false): array
    {
        return $this->cached('assets', 300, fn () => $this->get('assets')['data'] ?? [], $fresh);
    }

    public function chains(bool $fresh = false): array
    {
        return $this->cached('chains', 300, fn () => $this->get('chains')['data'] ?? [], $fresh);
    }

    /**
     * Price of one whole coin per asset id in $currency (cached 60 seconds). Only used for
     * the "≈" estimates at checkout, so it gives up quickly and stays quiet for a minute
     * after a failure instead of slowing every page down.
     */
    public function rates(string $currency, int $timeout = 6): array
    {
        $currency = strtoupper($currency);
        $failed = 'coinvoy:'.md5($this->baseUrl).":rates-failed:{$currency}";
        if (Cache::has($failed)) {
            return [];
        }

        try {
            return $this->cached("rates:{$currency}", 60, fn () => $this->send('get', 'rates', ['currency' => $currency], [], $timeout)['rates'] ?? []);
        } catch (CoinvoyException $e) {
            Cache::put($failed, true, 60);

            throw $e;
        }
    }

    /** Webhook public keys by key id (cached 1 hour). */
    public function keys(bool $fresh = false): array
    {
        return $this->cached('keys', 3600, function () {
            $keys = [];
            foreach ($this->get('keys')['data'] ?? [] as $k) {
                $keys[$k['kid']] = $k['public_key'];
            }

            return $keys;
        }, $fresh);
    }

    public function health(): array
    {
        return $this->get('health');
    }

    public function quote(array $input): array
    {
        return $this->send('post', 'quotes', $input);
    }

    public function createPayment(array $input, ?string $idempotencyKey = null): array
    {
        return $this->send('post', 'payments', $input, $idempotencyKey ? ['Idempotency-Key' => $idempotencyKey] : []);
    }

    public function payment(string $id): array
    {
        return $this->get('payments/'.rawurlencode($id));
    }

    /** Ask the gateway to look at the chain now. At most once every 20 seconds per payment. */
    public function check(string $id): array
    {
        return $this->send('post', 'payments/'.rawurlencode($id).'/check');
    }

    public function qrUrl(string $data, int $size = 320): string
    {
        return $this->baseUrl.'/v1/qr?'.http_build_query(['data' => $data, 'size' => $size]);
    }

    public function baseUrl(): string
    {
        return $this->baseUrl;
    }

    public function get(string $path, array $query = []): array
    {
        return $this->send('get', $path, $query);
    }

    private function send(string $method, string $path, array $data = [], array $headers = [], ?int $timeout = null): array
    {
        try {
            /** @var Response $response */
            $response = $this->request()->timeout($timeout ?? $this->timeout)->withHeaders($headers)->{$method}($this->baseUrl.'/v1/'.$path, $data);
        } catch (ConnectionException $e) {
            throw new CoinvoyException('Could not reach the payment gateway: '.$e->getMessage(), 'connection_failed');
        }

        $json = $response->json();
        if ($response->failed() || ! is_array($json)) {
            $error = is_array($json) ? ($json['error'] ?? []) : [];

            throw new CoinvoyException(
                $error['message'] ?? 'The payment gateway answered with HTTP '.$response->status().'.',
                $error['code'] ?? 'http_'.$response->status(),
                $response->status(),
                $error['fields'] ?? [],
            );
        }

        return $json;
    }

    private function request(): PendingRequest
    {
        $request = Http::acceptJson()->asJson()->timeout($this->timeout)->connectTimeout(5)
            ->withUserAgent('coinvoy-laravel/1.0');

        return $this->apiKey ? $request->withToken($this->apiKey) : $request;
    }

    private function cached(string $key, int $seconds, callable $load, bool $fresh = false): mixed
    {
        $key = 'coinvoy:'.md5($this->baseUrl.'|'.$this->apiKey).':'.$key;
        if ($fresh) {
            Cache::forget($key);
        }

        return Cache::remember($key, $seconds, $load);
    }
}
