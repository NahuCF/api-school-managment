<?php

namespace App\Enums;

enum PaymentChannel: string
{
    case Caja = 'caja';
    case Processor = 'processor';
    case Import = 'import';
}
