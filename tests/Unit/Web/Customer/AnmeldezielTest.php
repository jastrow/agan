<?php

declare(strict_types=1);

namespace App\Tests\Unit\Web\Customer;

use App\Web\Customer\Anmeldeziel;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class AnmeldezielTest extends TestCase
{
    public function testRelativerPfadWirdUebernommen(): void
    {
        self::assertSame('/warenkorb?a=1', Anmeldeziel::pruefen('/warenkorb?a=1'));
        self::assertSame('/', Anmeldeziel::pruefen('/'));
    }

    public function testProtokollRelativeUrlWirdVerworfen(): void
    {
        self::assertNull(Anmeldeziel::pruefen('//evil.example/x'));
        self::assertNull(Anmeldeziel::pruefen('/\\evil.example'));
    }

    #[DataProvider('absoluteZiele')]
    public function testAbsoluteUrlWirdVerworfen(?string $ziel): void
    {
        self::assertNull(Anmeldeziel::pruefen($ziel));
    }

    /**
     * @return iterable<string, array{?string}>
     */
    public static function absoluteZiele(): iterable
    {
        yield 'https' => ['https://evil.example/'];
        yield 'javascript' => ['javascript:alert(1)'];
        yield 'ohne Slash' => ['warenkorb'];
        yield 'leer' => [''];
        yield 'null' => [null];
        yield 'Zeilenumbruch' => ["/x\r\nLocation: y"];
    }

    #[DataProvider('loginUndLogout')]
    public function testLoginUndLogoutPfadWerdenVerworfen(string $ziel): void
    {
        self::assertNull(Anmeldeziel::pruefen($ziel));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function loginUndLogout(): iterable
    {
        yield 'login' => ['/login'];
        yield 'login mit Query' => ['/login?ziel=/x'];
        yield 'logout' => ['/logout'];
        yield 'logout Slash' => ['/logout/'];
    }
}
