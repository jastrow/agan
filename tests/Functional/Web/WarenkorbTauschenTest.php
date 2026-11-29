<?php

declare(strict_types=1);

namespace App\Tests\Functional\Web;

use App\Entity\Ware;
use App\Tests\Factory\VersionFactory;
use App\Tests\Factory\WareFactory;
use App\Tests\Support\GastWarenkorbTrait;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class WarenkorbTauschenTest extends WebTestCase
{
    use GastWarenkorbTrait;

    public function testTauschenErsetztPositionAmEnde(): void
    {
        $client = static::createClient();
        $version = VersionFactory::createOne();
        $alt = WareFactory::createOne(['version' => $version]);
        $andere = WareFactory::createOne(['preis' => 1000]);
        $neu = WareFactory::createOne(['version' => $version, 'preis' => 4321]);
        $this->gastWarenkorbFuellen($client, [$alt, $andere]);

        $this->tauschenUeberFrame($client, $alt, $neu);

        self::assertResponseRedirects('http://localhost/warenkorb', 303);
        $client->followRedirect();
        self::assertSelectorTextContains('#flash-meldungen .alert-success', 'Die Ware wurde getauscht.');
        self::assertSelectorTextContains('#warenkorb-summe', '53,21');
        self::assertSame(
            [$andere->getId()->toRfc4122(), $neu->getId()->toRfc4122()],
            $this->gastWarenkorbWareIds($client),
        );
    }

    public function testFremdeVersionWirdAbgelehnt(): void
    {
        $client = static::createClient();
        $alt = WareFactory::createOne();
        $neu = WareFactory::createOne();
        $this->gastWarenkorbFuellen($client, [$alt]);

        $this->direktPost($client, $alt, $neu);

        self::assertResponseRedirects('http://localhost/warenkorb', 303);
        $client->followRedirect();
        self::assertSelectorTextContains(
            '#flash-meldungen .alert-danger',
            'Getauscht werden kann nur gegen eine Variante derselben Version.',
        );
        self::assertSame([$alt->getId()->toRfc4122()], $this->gastWarenkorbWareIds($client));
    }

    public function testVollerWarenkorbLaesstAltePositionStehen(): void
    {
        $client = static::createClient();
        $version = VersionFactory::createOne();
        $alt = WareFactory::createOne(['version' => $version]);
        $neu = WareFactory::createOne(['version' => $version]);
        $this->gastWarenkorbFuellen($client, [$alt, ...WareFactory::createMany(49)]);

        $this->direktPost($client, $alt, $neu);

        $client->followRedirect();
        self::assertSelectorTextContains(
            '#flash-meldungen .alert-warning',
            'Der Warenkorb ist voll. Zum Tauschen zuerst eine Position entfernen.',
        );
        $ids = $this->gastWarenkorbWareIds($client);
        self::assertCount(50, $ids);
        self::assertContains($alt->getId()->toRfc4122(), $ids);
    }

    public function testVerkaufteNeueWareLaesstAltePositionStehen(): void
    {
        $client = static::createClient();
        $version = VersionFactory::createOne();
        $alt = WareFactory::createOne(['version' => $version]);
        $neu = WareFactory::new()->verkauft()->create(['version' => $version]);
        $this->gastWarenkorbFuellen($client, [$alt]);

        $this->direktPost($client, $alt, $neu);

        $client->followRedirect();
        self::assertSelectorTextContains('#flash-meldungen .alert-warning', 'Die Ware ist nicht mehr verfügbar.');
        self::assertSame([$alt->getId()->toRfc4122()], $this->gastWarenkorbWareIds($client));
    }

    public function testAltNichtImWarenkorb(): void
    {
        $client = static::createClient();
        $version = VersionFactory::createOne();
        $alt = WareFactory::createOne(['version' => $version]);
        $neu = WareFactory::createOne(['version' => $version]);
        $this->gastWarenkorbFuellen($client, [WareFactory::createOne()]);

        $this->direktPost($client, $alt, $neu);

        $client->followRedirect();
        self::assertSelectorTextContains('#flash-meldungen .alert-warning', 'Die Ware liegt nicht im Warenkorb.');
        self::assertNotContains($neu->getId()->toRfc4122(), $this->gastWarenkorbWareIds($client));
    }

    public function testOhneCsrfIst403(): void
    {
        $client = static::createClient();
        $version = VersionFactory::createOne();
        $alt = WareFactory::createOne(['version' => $version]);
        $neu = WareFactory::createOne(['version' => $version]);
        $this->gastWarenkorbFuellen($client, [$alt]);

        $client->request('POST', $this->url($alt, $neu));

        self::assertResponseStatusCodeSame(403);
        self::assertSame([$alt->getId()->toRfc4122()], $this->gastWarenkorbWareIds($client));
    }

    private function tauschenUeberFrame(KernelBrowser $client, Ware $alt, Ware $neu): void
    {
        $crawler = $client->request('GET', '/warenkorb/alternativen/' . $alt->getId()->toRfc4122());
        $client->submit($crawler->filter('#alternative-' . $neu->getId()->toRfc4122() . ' form')->form());
    }

    private function direktPost(KernelBrowser $client, Ware $alt, Ware $neu): void
    {
        $crawler = $client->request('GET', '/warenkorb');
        $token = (string) $crawler->filter('input[name="_csrf_token"]')->first()->attr('value');
        $client->request('POST', $this->url($alt, $neu), ['_csrf_token' => $token]);
    }

    private function url(Ware $alt, Ware $neu): string
    {
        return '/warenkorb/tauschen/' . $alt->getId()->toRfc4122() . '/' . $neu->getId()->toRfc4122();
    }
}
