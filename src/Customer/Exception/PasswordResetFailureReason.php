<?php

declare(strict_types=1);

namespace App\Customer\Exception;

enum PasswordResetFailureReason
{
    /** Token unbekannt, manipuliert, bereits benutzt oder Konto inzwischen gelöscht bzw. unbestätigt. */
    case InvalidToken;
    case ExpiredToken;
}
