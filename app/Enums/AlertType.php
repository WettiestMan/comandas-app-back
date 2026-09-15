<?php

namespace App\Enums;

enum AlertType: string
{
    case Stock = 'STOCK';
    case Kitchen = 'KITCHEN';
    case System = 'SYSTEM';
}
