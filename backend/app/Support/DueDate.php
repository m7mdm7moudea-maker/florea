<?php

namespace App\Support;

use Carbon\CarbonImmutable;

class DueDate
{
    /**
     * @return array{due: CarbonImmutable, rush: bool}
     */
    public static function compute(?CarbonImmutable $wanted, int $maxLead, CarbonImmutable $today): array
    {
        $earliest = $today->startOfDay()->addDays($maxLead);
        if ($wanted === null) {
            return ['due' => $earliest, 'rush' => false];
        }
        $wanted = $wanted->startOfDay();
        if ($wanted->lessThan($earliest)) {
            return ['due' => $earliest, 'rush' => true];
        }

        return ['due' => $wanted, 'rush' => false];
    }
}
