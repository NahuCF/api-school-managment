<?php

namespace App\Enums;

enum OfferStatus: string
{
    case Invited = 'invited';
    case FormSubmitted = 'form_submitted';
    case DocsPending = 'docs_pending';
    case ContractAccepted = 'contract_accepted';
    case Paid = 'paid';
    case Completed = 'completed';
    case Declined = 'declined';
}
