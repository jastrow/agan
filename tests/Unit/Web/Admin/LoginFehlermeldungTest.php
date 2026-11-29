<?php

declare(strict_types=1);

namespace App\Tests\Unit\Web\Admin;

use App\Web\Admin\LoginFehlermeldung;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Exception\BadCredentialsException;
use Symfony\Component\Security\Core\Exception\InvalidCsrfTokenException;
use Symfony\Component\Security\Core\Exception\TooManyLoginAttemptsAuthenticationException;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;

final class LoginFehlermeldungTest extends TestCase
{
    public function testKeinFehlerKeineMeldung(): void
    {
        self::assertNull(new LoginFehlermeldung()->fuer(null));
    }

    public function testDrosselungMitMinuten(): void
    {
        $meldung = new LoginFehlermeldung()->fuer(new TooManyLoginAttemptsAuthenticationException(15));

        self::assertSame('Zu viele fehlgeschlagene Anmeldeversuche. Bitte in 15 Minuten erneut versuchen.', $meldung);
    }

    public function testCsrf(): void
    {
        self::assertSame(
            'Das Formular ist abgelaufen. Bitte erneut anmelden.',
            new LoginFehlermeldung()->fuer(new InvalidCsrfTokenException()),
        );
    }

    public function testFalschesPasswortUndUnbekannterNutzerGleicheMeldung(): void
    {
        $fehler = new LoginFehlermeldung();

        $a = $fehler->fuer(new BadCredentialsException());
        $b = $fehler->fuer(new UserNotFoundException());

        self::assertSame('Benutzername oder Passwort ist falsch.', $a);
        self::assertSame($a, $b);
    }
}
