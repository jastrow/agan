<?php

declare(strict_types=1);

namespace App\Customer\Exception;

enum PasswordResetFailureReason
{
    /** Token unknown, tampered with, already used, or account meanwhile deleted or unconfirmed. */
    case InvalidToken;
    case ExpiredToken;
}
