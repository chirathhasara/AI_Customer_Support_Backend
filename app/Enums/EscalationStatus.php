<?php

namespace App\Enums;

enum EscalationStatus: string
{
    case Open = 'open';
    case InProgress = 'in_progress';
    case Resolved = 'resolved';
}
