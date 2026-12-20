<?php

namespace App\Enums;

enum MessageSenderType: string
{
    case Customer = 'customer';
    case SupportAgent = 'support_agent';
    case AiAgent = 'ai_agent';
    case System = 'system';
}
