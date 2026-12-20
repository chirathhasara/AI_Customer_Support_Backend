<?php

namespace App\Enums;

enum AgentExecutionStatus: string
{
    case Queued = 'queued';
    case Running = 'running';
    case Completed = 'completed';
    case Failed = 'failed';
}
