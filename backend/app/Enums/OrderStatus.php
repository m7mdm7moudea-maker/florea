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
}
