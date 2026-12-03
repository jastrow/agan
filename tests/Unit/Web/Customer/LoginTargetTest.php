<?php

declare(strict_types=1);

namespace App\Tests\Unit\Web\Customer;

use App\Web\Customer\LoginTarget;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class LoginTargetTest extends TestCase
{
    public function testRelativePathIsAccepted(): void
    {
        self::assertSame('/warenkorb?a=1', LoginTarget::validate('/warenkorb?a=1'));
        self::assertSame('/', LoginTarget::validate('/'));
    }

    public function testProtocolRelativeUrlIsDiscarded(): void
    {
        self::assertNull(LoginTarget::validate('//evil.example/x'));
        self::assertNull(LoginTarget::validate('/\\evil.example'));
    }

    #[DataProvider('absoluteTargets')]
    public function testAbsoluteUrlIsDiscarded(?string $target): void
    {
        self::assertNull(LoginTarget::validate($target));
    }

    /**
     * @return iterable<string, array{?string}>
     */
    public static function absoluteTargets(): iterable
    {
        yield 'https' => ['https://evil.example/'];
        yield 'javascript' => ['javascript:alert(1)'];
        yield 'without slash' => ['warenkorb'];
        yield 'empty' => [''];
        yield 'null' => [null];
        yield 'line break' => ["/x\r\nLocation: y"];
    }

    #[DataProvider('loginAndLogout')]
    public function testLoginAndLogoutPathsAreDiscarded(string $target): void
    {
        self::assertNull(LoginTarget::validate($target));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function loginAndLogout(): iterable
    {
        yield 'login' => ['/login'];
        yield 'login with query' => ['/login?ziel=/x'];
        yield 'logout' => ['/logout'];
        yield 'logout slash' => ['/logout/'];
    }
}
