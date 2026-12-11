<?php

namespace App\Support;

class Money
{
    /** Deposit = percent of items total (no shipping), rounded UP to the nearest 5 EGP, capped at items total. */
    public static function deposit(int $itemsTotal, int $percent): int
    {
        if ($itemsTotal <= 0 || $percent <= 0) {
            return 0;
        }

        return min($itemsTotal, (int) (ceil($itemsTotal * $percent / 100 / 5) * 5));
    }
}
