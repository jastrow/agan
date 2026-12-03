<?php

declare(strict_types=1);

namespace App\Tests\Integration\Routing;

use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Routing\RouterInterface;

final class FrontendRoutesTest extends KernelTestCase
{
    public function testMailRoutesHaveControllerAndUnchangedPaths(): void
    {
        $router = self::getContainer()->get(RouterInterface::class);
        $routes = $router->getRouteCollection();

        $expected = [
            'web_email_verification' => '/registration/verify',
            'web_password_reset' => '/reset-password',
        ];
        foreach ($expected as $name => $path) {
            $route = $routes->get($name) ?? self::fail("Route $name fehlt");
            self::assertSame($path, $route->getPath());
            self::assertNotNull($route->getDefault('_controller'), "Route $name ohne Controller");
        }
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function webRouteProvider(): iterable
    {
        $routes = [
            'web_shop' => '/',
            'web_shop_detail' => '/articles/{id}',
            'web_cart' => '/cart',
            'web_cart_add' => '/cart/add/{id}',
            'web_cart_remove' => '/cart/remove/{id}',
            'web_cart_clear' => '/cart/clear',
            'web_cart_alternatives' => '/cart/alternatives/{id}',
            'web_cart_swap' => '/cart/swap/{current}/{replacement}',
            'web_order' => '/order',
            'web_order_start' => '/order/start',
            'web_order_cancel' => '/order/cancel',
            'web_order_complete' => '/order/complete',
            'web_order_confirmation' => '/order/confirmation',
            'admin_articles_list' => '/admin/articles',
            'admin_articles_new' => '/admin/articles/new',
            'admin_articles_edit' => '/admin/articles/{id}/edit',
            'admin_articles_delete' => '/admin/articles/{id}/delete',
            'web_account' => '/account',
            'web_account_profile' => '/account/profile',
            'web_account_email' => '/account/email',
            'web_account_password' => '/account/password',
            'web_account_delete' => '/account/delete',
            'web_registration' => '/registration',
            'web_email_verification' => '/registration/verify',
            'web_resend_verification' => '/registration/resend-verification',
            'web_forgot_password' => '/forgot-password',
            'web_password_reset' => '/reset-password',
            'web_login' => '/login',
            'admin_login' => '/admin/login',
        ];
        foreach ($routes as $name => $path) {
            yield $name => [$name, $path];
        }
    }

    #[DataProvider('webRouteProvider')]
    public function testWebRoutePathIsEnglish(string $name, string $path): void
    {
        $router = self::getContainer()->get(RouterInterface::class);
        $route = $router->getRouteCollection()->get($name) ?? self::fail("Route $name fehlt");

        self::assertSame($path, $route->getPath());
    }

    public function testFrontendLinksYamlDoesNotExist(): void
    {
        self::assertFileDoesNotExist(\dirname(__DIR__, 3) . '/config/routes/frontend_links.yaml');
    }
}
