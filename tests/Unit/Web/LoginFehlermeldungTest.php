<?php

declare(strict_types=1);

namespace App\Tests\Unit\Web;

use App\Web\LoginFehlermeldung;
use App\Security\Exception\AccountNotActive;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Exception\BadCredentialsException;
use Symfony\Component\Security\Core\Exception\InvalidCsrfTokenException;
use Symfony\Component\Security\Core\Exception\TooManyLoginAttemptsAuthenticationException;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;

final class LoginFehlermeldungTest extends TestCase
{
    private const string ADMIN = 'Benutzername oder Passwort ist falsch.';
    private const string CUSTOMER = 'E-Mail oder Passwort ist falsch.';

    public function testKeinFehlerKeineMeldung(): void
    {
        self::assertNull(new LoginFehlermeldung()->fuer(null, self::ADMIN));
    }

    public function testDrosselungMitMinuten(): void
    {
        $meldung = new LoginFehlermeldung()->fuer(new TooManyLoginAttemptsAuthenticationException(15), self::ADMIN);

        self::assertSame('Zu viele fehlgeschlagene Anmeldeversuche. Bitte in 15 Minuten erneut versuchen.', $meldung);
    }

    public function testCsrf(): void
    {
        self::assertSame(
            'Das Formular ist abgelaufen. Bitte erneut anmelden.',
            new LoginFehlermeldung()->fuer(new InvalidCsrfTokenException(), self::ADMIN),
        );
    }

    public function testFalschesPasswortUndUnbekannterNutzerGleicheMeldung(): void
    {
        $fehler = new LoginFehlermeldung();

        $a = $fehler->fuer(new BadCredentialsException(), self::ADMIN);
        $b = $fehler->fuer(new UserNotFoundException(), self::ADMIN);

        self::assertSame('Benutzername oder Passwort ist falsch.', $a);
        self::assertSame($a, $b);
    }

    public function testCustomerFehlerVerraetKeinenKontostatus(): void
    {
        $fehler = new LoginFehlermeldung();

        foreach ([new BadCredentialsException(), new UserNotFoundException(), new AccountNotActive()] as $ausnahme) {
            self::assertSame(self::CUSTOMER, $fehler->fuer($ausnahme, self::CUSTOMER));
        }
    }

    public function testDrosselungNenntMinutenBeiCustomerText(): void
    {
        self::assertSame(
            'Zu viele fehlgeschlagene Anmeldeversuche. Bitte in 7 Minuten erneut versuchen.',
            new LoginFehlermeldung()->fuer(new TooManyLoginAttemptsAuthenticationException(7), self::CUSTOMER),
        );
    }
}
