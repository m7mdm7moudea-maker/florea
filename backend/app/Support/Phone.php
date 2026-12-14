<?php

namespace App\Support;

class Phone
{
    public static function normalize(string $raw): ?string
    {
        $s = strtr($raw, [
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
            '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
            '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
        ]);
        $s = preg_replace('/[\s\-().]/u', '', $s) ?? '';
        $s = ltrim($s, '+');
        if (! ctype_digit($s)) {
            return null;
        }
        if (str_starts_with($s, '0020')) {
            $s = substr($s, 4);
        } elseif (str_starts_with($s, '20') && strlen($s) === 12) {
            $s = substr($s, 2);
        } elseif (str_starts_with($s, '0')) {
            $s = substr($s, 1);
        }

        return preg_match('/^1[0125]\d{8}$/', $s) ? '0'.$s : null;
    }

    /** WhatsApp number: '20' + local mobile without the leading 0. */
    public static function whatsapp(string $normalized): string
    {
        return '20'.ltrim($normalized, '0');
    }

    /** The shop's own number as people write it: 201012345678 → 01012345678 */
    public static function local(string $whatsapp): string
    {
        return preg_match('/^20(1\d{9})$/', $whatsapp, $m) ? '0'.$m[1] : '+'.$whatsapp;
    }
}
