<?php

namespace App\Enums;

enum PaymentMethod: string
{
    case Cash = 'cash';
    case Check = 'check';
    case Card = 'card';
    case Transfer = 'transfer';
    case Spei = 'spei';
    case Oxxo = 'oxxo';
    case Link = 'link';
}
