<?php

namespace Tests\Unit;

use App\Support\Fmt;
use App\Support\Today;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Tests\TestCase;

class TodayTest extends TestCase
{
    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_today_is_cairo_date(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-11 22:30:00', 'UTC'));
        $d = Today::date();
        $this->assertSame('2026-12-12', $d->toDateString());
        $this->assertSame('00:00:00', $d->format('H:i:s'));
        $this->assertSame('Africa/Cairo', $d->getTimezone()->getName());
    }

    public function test_today_with_test_now_in_cairo(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-11 23:30:00', 'Africa/Cairo'));
        $this->assertSame('2026-12-11', Today::date()->toDateString());
    }

    public function test_fmt(): void
    {
        $this->assertSame('١٬٢٥٠ ج.م', Fmt::money(1250));
        $this->assertSame('٠', Fmt::num(0));
        $this->assertSame('١٢٣', Fmt::num(123));
        $this->assertSame('١٬٢٣٤٬٥٦٧', Fmt::num(1234567));
        $this->assertSame('الخميس ٢٤ ديسمبر', Fmt::date(CarbonImmutable::parse('2026-12-24')));
    }
}
