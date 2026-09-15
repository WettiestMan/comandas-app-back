<?php

namespace App\Enums;

enum KitchenTicketStatus: string
{
    case Pending = 'PENDING';
    case InPreparation = 'IN_PREPARATION';
    case Ready = 'READY';
    case Completed = 'COMPLETED';
    case Cancelled = 'CANCELLED';
}
