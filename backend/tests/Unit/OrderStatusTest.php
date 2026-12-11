<?php

namespace Tests\Unit;

use App\Enums\OrderSource;
use App\Enums\OrderStatus;
use PHPUnit\Framework\TestCase;

class OrderStatusTest extends TestCase
{
    public function test_next(): void
    {
        $this->assertSame(OrderStatus::DepositPaid, OrderStatus::New->next());
        $this->assertSame(OrderStatus::Delivered, OrderStatus::Shipped->next());
        $this->assertNull(OrderStatus::Delivered->next());
        $this->assertNull(OrderStatus::Cancelled->next());
    }

    public function test_labels_and_tones(): void
    {
        $this->assertSame('بيتعمل', OrderStatus::InProgress->label());
        $this->assertSame('العربون اتدفع', OrderStatus::DepositPaid->label());
        $this->assertSame('اتلغى', OrderStatus::Cancelled->label());
        $this->assertSame('rose', OrderStatus::Shipped->tone());
        $this->assertSame('error', OrderStatus::Cancelled->tone());
        foreach (OrderStatus::cases() as $s) {
            $this->assertContains($s->tone(), ['lilac', 'cream', 'mauve', 'olive', 'rose', 'success', 'error']);
        }
    }

    public function test_source(): void
    {
        $this->assertSame([OrderSource::Whatsapp, OrderSource::Instagram, OrderSource::Other], OrderSource::adminChoices());
        foreach (OrderSource::cases() as $s) {
            $this->assertNotSame('', $s->label());
        }
    }
}
