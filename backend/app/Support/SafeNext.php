<?php

namespace App\Support;

use Illuminate\Http\Request;

/** Post-login redirect targets: same-host relative /admin paths only. */
class SafeNext
{
    public const FALLBACK = '/admin';

    public static function clean(mixed $next): string
    {
        if (! is_string($next) || $next === '' || strlen($next) > 2000) {
            return self::FALLBACK;
        }
        if (preg_match('/[\x00-\x1f\x7f\\\\]/', $next) || str_contains($next, '//')) {
            return self::FALLBACK;
        }
        if (! preg_match('#^/admin(?:[/?\#]|$)#', $next)) {
            return self::FALLBACK;
        }

        return $next;
    }

    /** The page the guest was trying to reach: the URL for GET, same-host Referer otherwise. */
    public static function fromGuestRequest(Request $request): string
    {
        if ($request->isMethod('GET') || $request->isMethod('HEAD')) {
            return self::clean($request->getRequestUri());
        }
        $ref = $request->headers->get('referer');
        $parts = is_string($ref) ? parse_url($ref) : false;
        if (! is_array($parts) || ($parts['host'] ?? null) !== $request->getHost()) {
            return self::FALLBACK;
        }

        return self::clean(($parts['path'] ?? '/').(isset($parts['query']) ? '?'.$parts['query'] : ''));
    }
}
