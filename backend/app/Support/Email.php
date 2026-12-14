<?php

namespace App\Support;

use Illuminate\Support\Facades\Validator;

class Email
{
    public const MAX = 190;

    /** A plain address (no names, comments or line breaks, so nothing can be slipped into a mail header). */
    public const RULES = ['string', 'email:rfc,filter', 'max:'.self::MAX];

    /** What was typed as an address we can write to, or null. The store's order form drops a bad one: it is never a reason to refuse an order. */
    public static function clean(mixed $raw): ?string
    {
        if (! is_string($raw) || ($email = trim($raw)) === '') {
            return null;
        }

        return Validator::make(['e' => $email], ['e' => self::RULES])->passes() ? $email : null;
    }

    /** "salma@gmail.com" → "sa***@gmail.com": enough to recognise in the log, not enough to write to. */
    public static function mask(string $email): string
    {
        [$name, $host] = array_pad(explode('@', $email, 2), 2, '');

        return mb_substr($name, 0, mb_strlen($name) > 3 ? 2 : 1).'***@'.$host;
    }
}
