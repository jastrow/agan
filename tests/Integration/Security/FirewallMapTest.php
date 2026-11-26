<?php

declare(strict_types=1);

namespace App\Tests\Integration\Security;

use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Bundle\SecurityBundle\Security\FirewallMap;
use Symfony\Component\HttpFoundation\Request;

final class FirewallMapTest extends KernelTestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function pathProvider(): iterable
    {
        yield 'Admin-Login' => ['/api/v1/admin/login', 'api_admin_login'];
        yield 'Admin-Refresh' => ['/api/v1/admin/token/refresh', 'api_admin'];
        yield 'Admin-Logout' => ['/api/v1/admin/logout', 'api_admin'];
        yield 'Admin-Me' => ['/api/v1/admin/me', 'api_admin'];
        yield 'Admin-Präfix ohne Slash-Grenze' => ['/api/v1/administration', 'api'];
        yield 'Customer-Me' => ['/api/v1/me', 'api'];
        yield 'Customer-Login' => ['/api/v1/auth/login', 'api_login'];
    }

    #[DataProvider('pathProvider')]
    public function testPathBelongsToFirewall(string $path, string $expectedFirewall): void
    {
        self::bootKernel();
        $map = self::getContainer()->get('security.firewall.map');
        self::assertInstanceOf(FirewallMap::class, $map);

        $config = $map->getFirewallConfig(Request::create($path));

        self::assertNotNull($config);
        self::assertSame($expectedFirewall, $config->getName());
    }
}
