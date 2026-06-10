<?php

namespace App\Enums;

enum IncidentType: string
{
    case Observation = 'observation';
    case Incident = 'incident';
}
