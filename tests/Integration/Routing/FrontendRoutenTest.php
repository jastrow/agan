<?php

declare(strict_types=1);

namespace App\Tests\Integration\Routing;

use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Routing\RouterInterface;

final class FrontendRoutenTest extends KernelTestCase
{
    public function testMailRoutenHabenControllerUndUnveraendertePfade(): void
    {
        $router = self::getContainer()->get(RouterInterface::class);
        $routen = $router->getRouteCollection();

        $erwartet = [
            'web_email_verification' => '/registrierung/bestaetigen',
            'web_password_reset' => '/passwort-zuruecksetzen',
        ];
        foreach ($erwartet as $name => $pfad) {
            $route = $routen->get($name) ?? self::fail("Route $name fehlt");
            self::assertSame($pfad, $route->getPath());
            self::assertNotNull($route->getDefault('_controller'), "Route $name ohne Controller");
        }
    }

    public function testFrontendLinksYamlExistiertNicht(): void
    {
        self::assertFileDoesNotExist(\dirname(__DIR__, 3) . '/config/routes/frontend_links.yaml');
    }
}
