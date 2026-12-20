<?php

namespace App\Enums;

enum WorkflowStatus: string
{
    case Queued = 'queued';
    case Running = 'running';
    case Completed = 'completed';
    case Escalated = 'escalated';
    case Failed = 'failed';
}
