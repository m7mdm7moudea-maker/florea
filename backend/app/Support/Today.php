<?php

namespace App\Support;

use Carbon\CarbonImmutable;

class Today
{
    /** Today's date in Cairo (app timezone), at 00:00. */
    public static function date(): CarbonImmutable
    {
        return CarbonImmutable::now(config('app.timezone', 'Africa/Cairo'))->startOfDay();
    }
}
