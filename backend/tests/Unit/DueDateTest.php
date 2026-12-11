<?php

namespace Tests\Unit;

use App\Support\DueDate;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\TestCase;

class DueDateTest extends TestCase
{
    private function d(string $s): CarbonImmutable
    {
        return CarbonImmutable::parse($s, 'Africa/Cairo')->startOfDay();
    }

    private function check(?string $wanted, string $due, bool $rush): void
    {
        $r = DueDate::compute($wanted ? $this->d($wanted) : null, 5, $this->d('2026-12-11'));
        $this->assertSame($due, $r['due']->toDateString());
        $this->assertSame($rush, $r['rush']);
    }

    public function test_cases(): void
    {
        $this->check('2026-12-20', '2026-12-20', false);
        $this->check('2026-12-16', '2026-12-16', false);
        $this->check('2026-12-13', '2026-12-16', true);
        $this->check(null, '2026-12-16', false);
        $this->check('2026-12-01', '2026-12-16', true);
    }
}
