<?php

namespace App\Enums;

enum OrderStatus: string
{
    case Draft = 'DRAFT';
    case Sent = 'SENT';
    case InProgress = 'IN_PROGRESS';
    case Completed = 'COMPLETED';
    case Cancelled = 'CANCELLED';
}
