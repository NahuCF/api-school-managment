<?php

namespace App\Enums;

enum LeadStatus: string
{
    case Nuevo = 'nuevo';
    case Contactado = 'contactado';
    case Entrevista = 'entrevista';
    case Aplico = 'aplico';
    case Inscrito = 'inscrito';
    case Perdido = 'perdido';
}
