<?php

namespace App\Enums;

enum AttendanceStatus: string
{
    case Presente = 'presente';
    case Ausente = 'ausente';
    case Retardo = 'retardo';
    case Justificado = 'justificado';
}
