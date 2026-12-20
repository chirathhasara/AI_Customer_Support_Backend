<?php

namespace App\Enums;

enum AiDraftStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case AutoSent = 'auto_sent';
    case Rejected = 'rejected';
}
