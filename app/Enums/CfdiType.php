<?php

namespace App\Enums;

enum CfdiType: string
{
    case Ingreso = 'ingreso';
    case Pago = 'pago';
    case Egreso = 'egreso';
}
