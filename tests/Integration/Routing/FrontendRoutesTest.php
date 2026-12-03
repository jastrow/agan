<?php

declare(strict_types=1);

namespace App\Tests\Integration\Routing;

use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Routing\RouterInterface;

final class FrontendRoutesTest extends KernelTestCase
{
    public function testMailRoutesHaveControllerAndUnchangedPaths(): void
    {
        $router = self::getContainer()->get(RouterInterface::class);
        $routes = $router->getRouteCollection();

        $expected = [
            'web_email_verification' => '/registrierung/bestaetigen',
            'web_password_reset' => '/passwort-zuruecksetzen',
        ];
        foreach ($expected as $name => $path) {
            $route = $routes->get($name) ?? self::fail("Route $name fehlt");
            self::assertSame($path, $route->getPath());
            self::assertNotNull($route->getDefault('_controller'), "Route $name ohne Controller");
        }
    }

    public function testFrontendLinksYamlDoesNotExist(): void
    {
        self::assertFileDoesNotExist(\dirname(__DIR__, 3) . '/config/routes/frontend_links.yaml');
    }
}
