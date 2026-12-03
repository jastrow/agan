<?php

declare(strict_types=1);

namespace App\Tests\Unit\Web;

use App\Security\Exception\AccountNotActive;
use App\Web\LoginErrorMessage;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Exception\BadCredentialsException;
use Symfony\Component\Security\Core\Exception\InvalidCsrfTokenException;
use Symfony\Component\Security\Core\Exception\TooManyLoginAttemptsAuthenticationException;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;

final class LoginErrorMessageTest extends TestCase
{
    private const string ADMIN = 'Benutzername oder Passwort ist falsch.';
    private const string CUSTOMER = 'E-Mail oder Passwort ist falsch.';

    public function testNoErrorNoMessage(): void
    {
        self::assertNull(new LoginErrorMessage()->forError(null, self::ADMIN));
    }

    public function testThrottlingWithMinutes(): void
    {
        $message = new LoginErrorMessage()->forError(new TooManyLoginAttemptsAuthenticationException(15), self::ADMIN);

        self::assertSame('Zu viele fehlgeschlagene Anmeldeversuche. Bitte in 15 Minuten erneut versuchen.', $message);
    }

    public function testCsrf(): void
    {
        self::assertSame(
            'Das Formular ist abgelaufen. Bitte erneut anmelden.',
            new LoginErrorMessage()->forError(new InvalidCsrfTokenException(), self::ADMIN),
        );
    }

    public function testWrongPasswordAndUnknownUserSameMessage(): void
    {
        $error = new LoginErrorMessage();

        $a = $error->forError(new BadCredentialsException(), self::ADMIN);
        $b = $error->forError(new UserNotFoundException(), self::ADMIN);

        self::assertSame('Benutzername oder Passwort ist falsch.', $a);
        self::assertSame($a, $b);
    }

    public function testCustomerErrorRevealsNoAccountStatus(): void
    {
        $error = new LoginErrorMessage();

        foreach ([new BadCredentialsException(), new UserNotFoundException(), new AccountNotActive()] as $exception) {
            self::assertSame(self::CUSTOMER, $error->forError($exception, self::CUSTOMER));
        }
    }

    public function testThrottlingNamesMinutesInCustomerText(): void
    {
        self::assertSame(
            'Zu viele fehlgeschlagene Anmeldeversuche. Bitte in 7 Minuten erneut versuchen.',
            new LoginErrorMessage()->forError(new TooManyLoginAttemptsAuthenticationException(7), self::CUSTOMER),
        );
    }
}
