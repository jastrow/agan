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
     * @return iterable<string, array{string, string, string, bool}>
     */
    public static function pathProvider(): iterable
    {
        $uuid = '0198f3a0-7b1c-7000-8000-000000000001';

        yield 'Admin-Login' => ['GET', '/api/v1/admin/login', 'api_admin_login', true];
        yield 'Admin-Refresh' => ['GET', '/api/v1/admin/token/refresh', 'api_admin', true];
        yield 'Admin-Logout' => ['GET', '/api/v1/admin/logout', 'api_admin', true];
        yield 'Admin-Me' => ['GET', '/api/v1/admin/me', 'api_admin', true];
        yield 'Admin-Präfix ohne Slash-Grenze' => ['GET', '/api/v1/administration', 'api', true];
        yield 'Customer-Me' => ['GET', '/api/v1/me', 'api', true];
        yield 'Customer-Login' => ['GET', '/api/v1/auth/login', 'api_login', true];
        yield 'Katalog Waren GET' => ['GET', '/api/v1/waren', 'katalog', false];
        yield 'Katalog Ware HEAD' => ['HEAD', '/api/v1/waren/' . $uuid, 'katalog', false];
        yield 'Katalog Warentypen' => ['GET', '/api/v1/warentypen', 'katalog', false];
        yield 'Katalog Hersteller' => ['GET', '/api/v1/hersteller', 'katalog', false];
        yield 'Katalog Modelle' => ['GET', '/api/v1/modelle', 'katalog', false];
        yield 'Katalog Versionen' => ['GET', '/api/v1/versionen', 'katalog', false];
        yield 'Katalog Farben' => ['GET', '/api/v1/farben', 'katalog', false];
        yield 'Katalog Waren POST' => ['POST', '/api/v1/waren', 'api', true];
        yield 'Katalog Modell PUT' => ['PUT', '/api/v1/modelle/' . $uuid, 'api', true];
        yield 'Katalog Farbe DELETE' => ['DELETE', '/api/v1/farben/' . $uuid, 'api', true];
        yield 'Warenkorb GET' => ['GET', '/api/v1/me/warenkoerbe', 'api', true];
        yield 'Admin-Waren GET' => ['GET', '/api/v1/admin/waren', 'api_admin', true];
        yield 'Web-Admin-Login' => ['GET', '/admin/login', 'admin', true];
        yield 'Web-Admin-Wurzel' => ['GET', '/admin', 'admin', true];
        yield 'Web-Admin-Waren' => ['GET', '/admin/waren/x', 'admin', true];
        yield 'Web-Admin-Präfix ohne Slash-Grenze' => ['GET', '/administration', 'main', true];
        yield 'Web-Startseite' => ['GET', '/', 'main', true];
        yield 'Web-Login' => ['GET', '/login', 'main', true];
        yield 'Web-Logout' => ['POST', '/logout', 'main', true];
        yield 'Web-Konto' => ['GET', '/konto', 'main', true];
        yield 'Web-Warenkorb' => ['GET', '/warenkorb', 'main', true];
    }

    #[DataProvider('pathProvider')]
    public function testPathBelongsToFirewall(
        string $method,
        string $path,
        string $expectedFirewall,
        bool $securityEnabled,
    ): void {
        self::bootKernel();
        $map = self::getContainer()->get('security.firewall.map');
        self::assertInstanceOf(FirewallMap::class, $map);

        $config = $map->getFirewallConfig(Request::create($path, $method));

        self::assertNotNull($config);
        self::assertSame($expectedFirewall, $config->getName());
        self::assertSame($securityEnabled, $config->isSecurityEnabled());
    }
}
