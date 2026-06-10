<?php

namespace App\Enums;

enum CfdiStatus: string
{
    case Draft = 'draft';
    case Stamped = 'stamped';
    case Cancelled = 'cancelled';
    case Failed = 'failed';
}
