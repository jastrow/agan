<?php

declare(strict_types=1);

namespace App\Api\Problem;

use Symfony\Component\HttpFoundation\Response;

/** Stable `type` values (RFC 9457) of all domain API errors. */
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
    case ArticleSold = '/problems/ware-verkauft';
    case ArticleReserved = '/problems/ware-gesperrt';
    case ArticleNotFound = '/problems/ware-nicht-gefunden';
    case CartFull = '/problems/warenkorb-voll';
    case CartEmpty = '/problems/warenkorb-leer';
    case ArticlesNotOrderable = '/problems/waren-nicht-bestellbar';
    case OrderConflict = '/problems/bestellung-konflikt';
    case OrderNotFound = '/problems/bestellung-nicht-gefunden';
    case OrderExpired = '/problems/bestellung-abgelaufen';
    case OrderCanceled = '/problems/bestellung-abgebrochen';
    case OrderCompleted = '/problems/bestellung-abgeschlossen';
    case ProductAttributeDataTypeLocked = '/problems/eigenschaft-datentyp-gesperrt';
    case ConcurrentModification = '/problems/concurrent-modification';

    public function status(): int
    {
        return match ($this) {
            self::ValidationFailed => Response::HTTP_UNPROCESSABLE_ENTITY,
            self::LoginFailed,
            self::AuthenticationRequired,
            self::RefreshTokenInvalid => Response::HTTP_UNAUTHORIZED,
            self::TooManyRequests => Response::HTTP_TOO_MANY_REQUESTS,
            self::ArticleNotFound,
            self::OrderNotFound => Response::HTTP_NOT_FOUND,
            self::RevisionConflict,
            self::ArticleSold,
            self::ArticleReserved,
            self::CartFull,
            self::CartEmpty,
            self::ArticlesNotOrderable,
            self::OrderConflict,
            self::OrderExpired,
            self::OrderCanceled,
            self::OrderCompleted,
            self::ProductAttributeDataTypeLocked,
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
            self::ArticleSold => 'Ware bereits verkauft',
            self::ArticleReserved => 'Ware gesperrt',
            self::ArticleNotFound => 'Ware nicht gefunden',
            self::CartFull => 'Warenkorb voll',
            self::CartEmpty => 'Warenkorb leer',
            self::ArticlesNotOrderable => 'Waren nicht bestellbar',
            self::OrderConflict => 'Gleichzeitige Änderung der Bestellung',
            self::OrderNotFound => 'Bestellung nicht gefunden',
            self::OrderExpired => 'Bestellung abgelaufen',
            self::OrderCanceled => 'Bestellung abgebrochen',
            self::OrderCompleted => 'Bestellung bereits abgeschlossen',
            self::ProductAttributeDataTypeLocked => 'Datentyp der Eigenschaft gesperrt',
            self::ConcurrentModification => 'Gleichzeitige Änderung',
        };
    }
}
