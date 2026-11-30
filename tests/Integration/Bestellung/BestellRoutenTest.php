<?php

declare(strict_types=1);

namespace App\Tests\Integration\Bestellung;

use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Routing\RouterInterface;

/**
 * Bestellen ist nur für angemeldete Customer per API möglich; Gäste haben keine HTTP-Route (Epic 2).
 */
final class BestellRoutenTest extends KernelTestCase
{
    private const string PRAEFIX = '/api/v1/me/bestellungen';

    public function testAllOrderRoutesLiveUnderCustomerPrefix(): void
    {
        self::bootKernel();
        $router = self::getContainer()->get(RouterInterface::class);
        self::assertInstanceOf(RouterInterface::class, $router);

        $bestellPfade = [];
        foreach ($router->getRouteCollection() as $name => $route) {
            if (!str_starts_with($route->getPath(), '/api')) {
                continue;
            }
            $controller = $route->getDefault('_controller');
            $istBestellRoute = str_contains($route->getPath(), 'bestell')
                || (\is_string($controller) && str_contains($controller, 'Bestellung'));
            if ($istBestellRoute) {
                $bestellPfade[$name] = $route->getPath();
            }
        }

        self::assertCount(3, $bestellPfade);
        foreach ($bestellPfade as $name => $pfad) {
            self::assertStringStartsWith(self::PRAEFIX, $pfad, $name);
        }
    }
}
