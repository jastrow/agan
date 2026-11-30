<?php

declare(strict_types=1);

namespace App\Tests\Functional\Web;

use App\Tests\Factory\WareFactory;
use App\Tests\Support\GastWarenkorbTrait;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class WebSessionApiTest extends WebTestCase
{
    use GastWarenkorbTrait;

    public function testApiMitWebSessionOhneJwtIst401UndSetztKeinSessionCookie(): void
    {
        $client = static::createClient();
        $this->gastWarenkorbFuellen($client, [WareFactory::createOne()]);
        $client->request('GET', '/');

        $client->request('GET', '/api/v1/me/warenkoerbe');

        self::assertResponseStatusCodeSame(401);
        self::assertCount(0, $client->getResponse()->headers->getCookies());
    }
}
