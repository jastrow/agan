<?php

declare(strict_types=1);

namespace App\Tests\Integration\Order;

use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Routing\RouterInterface;

/** Ordering via the API is possible only for logged-in customers; guests have no HTTP route (epic 2). */
final class OrderRoutesTest extends KernelTestCase
{
    private const string PREFIX = '/api/v1/me/bestellungen';

    public function testAllOrderRoutesLiveUnderCustomerPrefix(): void
    {
        self::bootKernel();
        $router = self::getContainer()->get(RouterInterface::class);
        self::assertInstanceOf(RouterInterface::class, $router);

        $orderPaths = [];
        foreach ($router->getRouteCollection() as $name => $route) {
            if (!str_starts_with($route->getPath(), '/api')) {
                continue;
            }
            $controller = $route->getDefault('_controller');
            $isOrderRoute = str_contains($route->getPath(), 'bestell')
                || (\is_string($controller) && str_contains($controller, 'Bestellung'));
            if ($isOrderRoute) {
                $orderPaths[$name] = $route->getPath();
            }
        }

        self::assertCount(3, $orderPaths);
        foreach ($orderPaths as $name => $path) {
            self::assertStringStartsWith(self::PREFIX, $path, $name);
        }
    }
}
