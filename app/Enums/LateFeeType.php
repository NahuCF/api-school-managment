<?php

namespace App\Enums;

enum LateFeeType: string
{
    case Percent = 'percent';
    case Fixed = 'fixed';
}
