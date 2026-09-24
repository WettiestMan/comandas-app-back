<?php

namespace App\Enums;

enum TimerAction: string
{
    case Start = 'START';
    case Pause = 'PAUSE';
    case Resume = 'RESUME';
    case Complete = 'COMPLETE';
}
