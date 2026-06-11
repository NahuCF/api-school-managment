<?php

namespace App\Enums;

enum SchoolEventType: string
{
    case Aviso = 'aviso';
    case Evento = 'evento';
    case Suspension = 'suspension';
}
