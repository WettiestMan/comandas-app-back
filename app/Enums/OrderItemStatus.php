<?php

namespace App\Enums;

enum OrderItemStatus: string
{
    case Draft = 'DRAFT';
    case Pending = 'PENDING';
    case InPreparation = 'IN_PREPARATION';
    case Ready = 'READY';
    case WaitingCoordination = 'WAITING_COORDINATION';
    case ReadyToServe = 'READY_TO_SERVE';
    case Served = 'SERVED';
    case Cancelled = 'CANCELLED';
    case Rejected = 'REJECTED';
}
