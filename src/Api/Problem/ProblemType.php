<?php

declare(strict_types=1);

namespace App\Api\Problem;

use Symfony\Component\HttpFoundation\Response;

/**
 * Stabile `type`-Werte (RFC 9457) aller fachlichen API-Fehler.
 */
enum ProblemType: string
{
    case ValidationFailed = '/problems/validation-failed';
    case LoginFailed = '/problems/login-failed';
    case AuthenticationRequired = '/problems/authentication-required';
    case RefreshTokenInvalid = '/problems/refresh-token-invalid';
    case TooManyRequests = '/problems/too-many-requests';
    case VerificationLinkInvalid = '/problems/verification-link-invalid';
    case VerificationLinkExpired = '/problems/verification-link-expired';
    case VerificationLinkSuperseded = '/problems/verification-link-superseded';
    case VerificationAccountDeleted = '/problems/verification-account-deleted';
    case EmailAlreadyTaken = '/problems/email-already-taken';
    case ResetTokenInvalid = '/problems/reset-token-invalid';
    case ResetTokenExpired = '/problems/reset-token-expired';
    case RevisionConflict = '/problems/revision-conflict';
    case WareVerkauft = '/problems/ware-verkauft';
    case WareNichtGefunden = '/problems/ware-nicht-gefunden';
    case WarenkorbVoll = '/problems/warenkorb-voll';
    case EigenschaftDatentypGesperrt = '/problems/eigenschaft-datentyp-gesperrt';
    case ConcurrentModification = '/problems/concurrent-modification';

    public function status(): int
    {
        return match ($this) {
            self::ValidationFailed => Response::HTTP_UNPROCESSABLE_ENTITY,
            self::LoginFailed,
            self::AuthenticationRequired,
            self::RefreshTokenInvalid => Response::HTTP_UNAUTHORIZED,
            self::TooManyRequests => Response::HTTP_TOO_MANY_REQUESTS,
            self::WareNichtGefunden => Response::HTTP_NOT_FOUND,
            self::RevisionConflict,
            self::WareVerkauft,
            self::WarenkorbVoll,
            self::EigenschaftDatentypGesperrt,
            self::ConcurrentModification => Response::HTTP_CONFLICT,
            self::VerificationLinkInvalid,
            self::VerificationLinkExpired,
            self::VerificationLinkSuperseded,
            self::VerificationAccountDeleted,
            self::EmailAlreadyTaken,
            self::ResetTokenInvalid,
            self::ResetTokenExpired => Response::HTTP_BAD_REQUEST,
        };
    }

    public function title(): string
    {
        return match ($this) {
            self::ValidationFailed => 'Validierung fehlgeschlagen',
            self::LoginFailed => 'Login fehlgeschlagen',
            self::AuthenticationRequired => 'Anmeldung erforderlich',
            self::RefreshTokenInvalid => 'Refresh-Token ungültig',
            self::TooManyRequests => 'Zu viele Anfragen',
            self::VerificationLinkInvalid => 'Bestätigungslink ungültig',
            self::VerificationLinkExpired => 'Bestätigungslink abgelaufen',
            self::VerificationLinkSuperseded => 'Bestätigungslink nicht mehr gültig',
            self::VerificationAccountDeleted => 'Konto gelöscht',
            self::EmailAlreadyTaken => 'E-Mail bereits vergeben',
            self::ResetTokenInvalid => 'Reset-Token ungültig',
            self::ResetTokenExpired => 'Reset-Token abgelaufen',
            self::RevisionConflict => 'Revision veraltet',
            self::WareVerkauft => 'Ware bereits verkauft',
            self::WareNichtGefunden => 'Ware nicht gefunden',
            self::WarenkorbVoll => 'Warenkorb voll',
            self::EigenschaftDatentypGesperrt => 'Datentyp der Eigenschaft gesperrt',
            self::ConcurrentModification => 'Gleichzeitige Änderung',
        };
    }
}
