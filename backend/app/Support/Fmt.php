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

    public static function num(int $n): string
    {
        return self::digits(number_format($n, 0, '.', '٬'));
    }

    public static function money(int $n): string
    {
        return self::num($n).' ج.م';
    }

    public static function date(CarbonInterface $d): string
    {
        return self::DAYS[$d->dayOfWeek].' '.self::digits((string) $d->day).' '.self::MONTHS[$d->month - 1];
    }
}
