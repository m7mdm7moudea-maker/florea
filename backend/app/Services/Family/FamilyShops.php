<?php

namespace App\Services\Family;

/** The three shops and their addresses: which links of a sibling's product are its own, and where its pages open. */
class FamilyShops
{
    /** This store's id. */
    public static function me(): string
    {
        return (string) config('family.shop');
    }

    /** @return list<string> */
    public static function ids(): array
    {
        return array_keys(config('family.shops'));
    }

    public static function known(mixed $id): bool
    {
        return is_string($id) && in_array($id, self::ids(), true);
    }

    public static function name(string $id): string
    {
        return (string) config("family.shops.{$id}.name", $id);
    }

    public static function url(string $id): string
    {
        return rtrim(self::dev(config("family.dev_urls.{$id}")) ?? (string) config("family.shops.{$id}.url"), '/');
    }

    /** The hub, or null when its address is missing or is not one this store may talk to (the key goes with every request). */
    public static function hub(): ?string
    {
        $url = rtrim(trim((string) config('family.hub_url')), '/');

        return self::dev($url) ?? (preg_match('#^https://[a-z0-9.-]+$#i', $url) === 1 ? $url : null);
    }

    /** A link of that shop: https on its own address, nothing else. Floréa has two (the store, and the dashboard's host for uploaded photos). */
    public static function owns(string $id, mixed $url): bool
    {
        if (! is_string($url) || strlen($url) > 600 || preg_match('/[\s"<>\\\\]/', $url)) {
            return false;
        }
        $bases = [self::url($id)];
        if ($id === 'florea') {
            $bases[] = rtrim(self::dev(config('family.dev_api_florea')) ?? (string) config('family.shops.florea.api'), '/');
        }
        foreach ($bases as $base) {
            if ($url === $base || str_starts_with($url, $base.'/')) {
                return true;
            }
        }

        return false;
    }

    /** Local trials only: never in production, and only https or http://127.0.0.1:<port>. */
    private static function dev(mixed $url): ?string
    {
        if (! is_string($url) || $url === '' || app()->environment('production')) {
            return null;
        }

        return preg_match('#^(https://[a-z0-9.-]+(:\d+)?|http://127\.0\.0\.1:\d+)/?$#i', $url) === 1 ? $url : null;
    }
}
