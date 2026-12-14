<?php

namespace App\Support;

use Carbon\CarbonInterface;

class Fmt
{
    private const MONTHS = ['يناير', 'فبراير', 'مارس', 'أبريل', 'مايو', 'يونيو', 'يوليو', 'أغسطس', 'سبتمبر', 'أكتوبر', 'نوفمبر', 'ديسمبر'];

    private const DAYS = ['الأحد', 'الاتنين', 'التلات', 'الأربع', 'الخميس', 'الجمعة', 'السبت'];

    public static function digits(string $s): string
    {
        return strtr($s, ['0' => '٠', '1' => '١', '2' => '٢', '3' => '٣', '4' => '٤', '5' => '٥', '6' => '٦', '7' => '٧', '8' => '٨', '9' => '٩']);
    }

    /** Arabic digits typed in a number field, as the ones PHP reads. */
    public static function latin(mixed $s): mixed
    {
        return is_string($s) ? strtr($s, ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9']) : $s;
    }

    public static function num(int $n): string
    {
        return self::digits(number_format($n, 0, '.', '٬'));
    }

    public static function money(int $n): string
    {
        return self::num($n).' ج.م';
    }

    /** "١٤ ديسمبر ٢٠٢٦" */
    public static function day(CarbonInterface $d): string
    {
        return self::digits((string) $d->day).' '.self::MONTHS[$d->month - 1].' '.self::digits((string) $d->year);
    }

    public static function date(CarbonInterface $d): string
    {
        return self::DAYS[$d->dayOfWeek].' '.self::digits((string) $d->day).' '.self::MONTHS[$d->month - 1];
    }
}
