<?php

namespace App\Services\Family;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/** Server-to-server calls to the hub (Rafeeq). Never made while a page is drawn or an order is placed: only after a response, from artisan, or from the dashboard screen. */
class FamilyHub
{
    public static function ready(): bool
    {
        return self::missing() === [];
    }

    /** What the dashboard has to say is missing. @return list<string> */
    public static function missing(): array
    {
        return array_values(array_filter([
            FamilyShops::hub() === null ? 'FAMILY_HUB_URL' : null,
            trim((string) config('family.key')) === '' ? 'FAMILY_KEY' : null,
        ]));
    }

    /** @throws ConnectionException */
    public function snapshot(): Response
    {
        return $this->request()->get('/family/v1/snapshot.json');
    }

    /** @throws ConnectionException */
    public function state(): Response
    {
        return $this->request()->get('/family/v1/admin/state');
    }

    /** @param array<string, mixed> $body @throws ConnectionException */
    public function save(array $body): Response
    {
        // the hub reads the products it does not know yet from their shops before it answers
        return $this->request(15)->put('/family/v1/admin/state', $body);
    }

    /** @throws ConnectionException */
    public function products(string $shop, string $q): Response
    {
        return $this->request(6)->get('/family/v1/admin/products', ['shop' => $shop, 'q' => $q]);
    }

    /** The JSON body, or null when it is not JSON, not an object or too big to be ours. */
    public static function json(Response $response): ?array
    {
        $body = $response->body();
        $json = strlen($body) > (int) config('family.max_bytes') ? null : json_decode($body, true);

        return is_array($json) ? $json : null;
    }

    private function request(?int $timeout = null): PendingRequest
    {
        $timeout ??= (int) config('family.timeout');

        return Http::baseUrl((string) FamilyShops::hub())
            ->withToken(trim((string) config('family.key')))
            ->acceptJson()->timeout($timeout)->connectTimeout((int) config('family.timeout'))
            ->withoutRedirecting(); // the key must not follow a redirect somewhere else
    }
}
