<?php

declare(strict_types=1);

namespace App\Tests\Functional\Web;

use App\Tests\Factory\ArticleFactory;
use App\Tests\Factory\CustomerFactory;
use App\Tests\Support\CustomerWebLoginTrait;
use App\Tests\Support\GuestCartTrait;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class WebSessionApiTest extends WebTestCase
{
    use CustomerWebLoginTrait;
    use GuestCartTrait;

    public function testApiWithWebSessionWithoutJwtIs401AndSetsNoSessionCookie(): void
    {
        $client = static::createClient();
        $this->fillGuestCart($client, [ArticleFactory::createOne()]);
        $client->request('GET', '/');

        $client->request('GET', '/api/v1/me/warenkoerbe');

        self::assertResponseStatusCodeSame(401);
        self::assertCount(0, $client->getResponse()->headers->getCookies());
    }

    public function testApiWithLoggedInWebSessionWithoutJwtIs401(): void
    {
        $client = static::createClient();
        CustomerFactory::new()->verified()->create(['email' => 'max@example.com']);
        $this->customerLogin($client, 'max@example.com');

        $client->request('GET', '/api/v1/me');

        self::assertResponseStatusCodeSame(401);
    }
}
