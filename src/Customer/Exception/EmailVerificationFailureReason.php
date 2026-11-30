<?php

declare(strict_types=1);

namespace App\Customer\Exception;

enum EmailVerificationFailureReason
{
    case InvalidLink;
    case ExpiredLink;
    /** Link war gültig, ist aber durch einen neueren Link, eine andere Adresse oder eine erfolgte Bestätigung überholt. */
    case SupersededLink;
    case AccountDeleted;
    /** Ausstehende Adresse gehört inzwischen einem anderen (aktiven oder gelöschten) Konto. */
    case EmailAlreadyTaken;
}
