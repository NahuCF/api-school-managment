<?php

namespace App\Enums;

enum ScholarshipKind: string
{
    case Beca = 'beca';
    case Hermanos = 'hermanos';
    case ProntoPago = 'pronto_pago';
    case Empleado = 'empleado';
}
