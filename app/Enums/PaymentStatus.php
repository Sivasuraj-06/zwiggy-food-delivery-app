<?php

namespace App\Enums;

enum PaymentStatus: string
{
    case Pending = 'PENDING';
    case Paid = 'PAID';
    case Failed = 'FAILED';
    case RefundPending = 'REFUND_PENDING';
    case Refunded = 'REFUNDED';
}
