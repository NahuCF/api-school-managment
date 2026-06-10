<?php

namespace App\Enums;

enum ImportStatus: string
{
    case Pending = 'pending';
    case Validating = 'validating';
    case Ready = 'ready';
    case Processing = 'processing';
    case Done = 'done';
    case Failed = 'failed';
}
