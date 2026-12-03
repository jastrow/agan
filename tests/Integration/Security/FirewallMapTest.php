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
        yield 'Admin prefix without slash boundary' => ['GET', '/api/v1/administration', 'api', true];
        yield 'Customer-Me' => ['GET', '/api/v1/me', 'api', true];
        yield 'Customer-Login' => ['GET', '/api/v1/auth/login', 'api_login', true];
        yield 'Catalog articles GET' => ['GET', '/api/v1/articles', 'catalog', false];
        yield 'Catalog article HEAD' => ['HEAD', '/api/v1/articles/' . $uuid, 'catalog', false];
        yield 'Catalog product types' => ['GET', '/api/v1/product-types', 'catalog', false];
        yield 'Catalog manufacturers' => ['GET', '/api/v1/manufacturers', 'catalog', false];
        yield 'Catalog models' => ['GET', '/api/v1/product-models', 'catalog', false];
        yield 'Catalog versions' => ['GET', '/api/v1/product-versions', 'catalog', false];
        yield 'Catalog colors' => ['GET', '/api/v1/colors', 'catalog', false];
        yield 'Catalog articles POST' => ['POST', '/api/v1/articles', 'api', true];
        yield 'Catalog model PUT' => ['PUT', '/api/v1/product-models/' . $uuid, 'api', true];
        yield 'Catalog color DELETE' => ['DELETE', '/api/v1/colors/' . $uuid, 'api', true];
        yield 'Product attributes not public' => ['GET', '/api/v1/product-attributes', 'api', true];
        yield 'Old German path not catalog' => ['GET', '/api/v1/waren', 'api', true];
        yield 'Cart GET' => ['GET', '/api/v1/me/carts', 'api', true];
        yield 'Admin articles GET' => ['GET', '/api/v1/admin/articles', 'api_admin', true];
        yield 'Web-Admin-Login' => ['GET', '/admin/login', 'admin', true];
        yield 'Web admin root' => ['GET', '/admin', 'admin', true];
        yield 'Web admin articles' => ['GET', '/admin/waren/x', 'admin', true];
        yield 'Web admin prefix without slash boundary' => ['GET', '/administration', 'main', true];
        yield 'Web homepage' => ['GET', '/', 'main', true];
        yield 'Web-Login' => ['GET', '/login', 'main', true];
        yield 'Web-Logout' => ['POST', '/logout', 'main', true];
        yield 'Web account' => ['GET', '/konto', 'main', true];
        yield 'Web cart' => ['GET', '/warenkorb', 'main', true];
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
