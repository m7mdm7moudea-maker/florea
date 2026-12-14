<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;

class CustomerSearch
{
    /** Store accounts by name, or by three digits of the mobile or more; the accounts page and its report find the same people. */
    public static function accounts(Builder $query, string $q): void
    {
        if ($q === '') {
            return;
        }
        $digits = preg_replace('/\D/', '', (string) Fmt::latin($q)) ?? '';
        $query->where(fn ($w) => $w->where('name', 'like', '%'.addcslashes($q, '%_\\').'%')
            ->when(strlen($digits) >= 3, fn ($w) => $w->orWhere('phone', 'like', '%'.ltrim(preg_replace('/^(0020|20)(?=1)/', '', $digits), '0').'%')));
    }
}
