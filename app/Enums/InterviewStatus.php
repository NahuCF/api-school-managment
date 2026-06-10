<?php

namespace App\Enums;

enum InterviewStatus: string
{
    case Scheduled = 'scheduled';
    case Done = 'done';
    case NoShow = 'no_show';
    case Cancelled = 'cancelled';
}
