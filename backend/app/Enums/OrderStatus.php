<?php

namespace App\Enums;

enum OrderStatus: string
{
    case New = 'new';
    case DepositPaid = 'deposit_paid';
    case InProgress = 'in_progress';
    case Ready = 'ready';
    case Shipped = 'shipped';
    case Delivered = 'delivered';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::New => 'جديد',
            self::DepositPaid => 'العربون اتدفع',
            self::InProgress => 'بيتعمل',
            self::Ready => 'جاهز',
            self::Shipped => 'اتشحن',
            self::Delivered => 'اتسلّم',
            self::Cancelled => 'اتلغى',
        };
    }

    public function next(): ?self
    {
        return match ($this) {
            self::New => self::DepositPaid,
            self::DepositPaid => self::InProgress,
            self::InProgress => self::Ready,
            self::Ready => self::Shipped,
            self::Shipped => self::Delivered,
            self::Delivered, self::Cancelled => null,
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::New => 'lilac',
            self::DepositPaid => 'cream',
            self::InProgress => 'mauve',
            self::Ready => 'olive',
            self::Shipped => 'rose',
            self::Delivered => 'success',
            self::Cancelled => 'error',
        };
    }
}
