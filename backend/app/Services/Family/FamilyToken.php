<?php

namespace App\Services\Family;

/** The benefit code, word for word the same in the three shops: F1.<payload>.<HMAC-SHA256>. It proves a shop of the family wrote it, and says nothing about the customer. */
class FamilyToken
{
    public const MAX = 400;

    private const KEYS = ['v', 'iss', 'aud', 'offer', 'rev', 'jti', 'iat', 'exp'];

    /** The signing key is there and long enough (32 bytes). */
    public static function ready(): bool
    {
        return strlen(self::key()) >= 32;
    }

    /** @param array{v:int,iss:string,aud:string,offer:int,rev:int,jti:string,iat:int,exp:int} $payload */
    public static function sign(array $payload): string
    {
        $ordered = [];
        foreach (self::KEYS as $k) {
            $ordered[$k] = $payload[$k];
        }
        $segment = self::encode((string) json_encode($ordered, JSON_UNESCAPED_SLASHES));

        return "F1.{$segment}.".self::mac($segment);
    }

    public static function jti(): string
    {
        return self::encode(random_bytes(16));
    }

    /** The payload of a code this key signed, or null. Dates, shops and offers are FamilyOffers' business. */
    public static function read(string $token): ?array
    {
        if (! self::ready() || strlen($token) > self::MAX || preg_match('/^F1\.([A-Za-z0-9_-]+)\.([A-Za-z0-9_-]{43})$/D', $token, $m) !== 1
            || ! hash_equals(self::mac($m[1]), $m[2])) {
            return null;
        }
        $p = json_decode((string) base64_decode(strtr($m[1], '-_', '+/'), true), true);
        if (! is_array($p) || ($p['v'] ?? null) !== 1) {
            return null;
        }
        foreach (['offer', 'rev', 'iat', 'exp'] as $k) {
            if (! is_int($p[$k] ?? null)) {
                return null;
            }
        }
        foreach (['iss', 'aud'] as $k) {
            if (! FamilyShops::known($p[$k] ?? null)) {
                return null;
            }
        }

        return is_string($p['jti'] ?? null) && preg_match('/^[A-Za-z0-9_-]{16,64}$/D', $p['jti']) ? $p : null;
    }

    private static function mac(string $segment): string
    {
        return self::encode(hash_hmac('sha256', 'family-token-v1.'.$segment, self::key(), true));
    }

    private static function encode(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }

    private static function key(): string
    {
        return trim((string) config('family.sign_key'));
    }
}
