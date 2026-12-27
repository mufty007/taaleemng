<?php

namespace App\Enums;

/**
 * Accepted and Rejected are a filing partner's answers. Paid is recorded by the bursar
 * once the money has gone, with the receipt number.
 */
enum RemittanceStatus: string
{
    case Accepted = 'accepted';
    case Rejected = 'rejected';
    case Paid = 'paid';
}
