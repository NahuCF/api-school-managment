<?php

namespace App\Enums;

enum IncidentSeverity: string
{
    case Info = 'info';
    case Minor = 'minor';
    case Major = 'major';
}
