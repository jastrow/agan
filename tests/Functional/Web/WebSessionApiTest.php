<?php

declare(strict_types=1);

namespace App\Tests\Functional\Web;

use App\Tests\Factory\WareFactory;
use App\Tests\Support\GastWarenkorbTrait;
use App\Tests\Factory\CustomerFactory;
use App\Tests\Support\CustomerWebLoginTrait;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class WebSessionApiTest extends WebTestCase
{
    use CustomerWebLoginTrait;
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

    public function testApiMitAngemeldeterWebSessionOhneJwtIst401(): void
    {
        $client = static::createClient();
        CustomerFactory::new()->verified()->create(['email' => 'max@example.com']);
        $this->customerEinloggen($client, 'max@example.com');

        $client->request('GET', '/api/v1/me');

        self::assertResponseStatusCodeSame(401);
    }
}
