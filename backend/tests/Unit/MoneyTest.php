<?php

namespace Tests\Unit;

use App\Support\Money;
use PHPUnit\Framework\TestCase;

class MoneyTest extends TestCase
{
    public function test_deposit_rounds_up_to_nearest_five(): void
    {
        $this->assertSame(295, Money::deposit(590, 50));
        $this->assertSame(615, Money::deposit(1230, 50));
        $this->assertSame(620, Money::deposit(1231, 50));
        $this->assertSame(0, Money::deposit(0, 50));
        $this->assertSame(0, Money::deposit(999, 0));
        $this->assertSame(1231, Money::deposit(1231, 100));
    }
}
