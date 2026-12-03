<?php

declare(strict_types=1);

namespace App\Customer\Exception;

enum EmailVerificationFailureReason
{
    case InvalidLink;
    case ExpiredLink;
    /** Link was valid but is superseded by a newer link, another address or a completed confirmation. */
    case SupersededLink;
    case AccountDeleted;
    /** The pending address now belongs to another (active or deleted) account. */
    case EmailAlreadyTaken;
}
