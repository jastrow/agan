<?php

declare(strict_types=1);

namespace App\Tests\Functional\Web;

use App\Tests\Factory\WareFactory;
use App\Tests\Support\GastWarenkorbTrait;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

final class BestellungUebersichtTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use GastWarenkorbTrait;

    protected function setUp(): void
    {
        self::mockTime('2026-06-15 10:00:00');
    }

    public function testUebersichtZeigtPositionenPreiseAbweichungSummeUndSperrzeit(): void
    {
        $client = static::createClient();
        $a = WareFactory::createOne(['preis' => 20000]);
        $b = WareFactory::createOne(['preis' => 10050]);
        $this->gastWarenkorbFuellen($client, [$a, $b], [$a->getId()->toRfc4122() => 15000]);
        $this->starten($client);

        $client->request('GET', '/bestellung');

        self::assertResponseIsSuccessful();
        $positionA = '#position-' . $a->getId()->toRfc4122();
        self::assertSelectorTextContains($positionA, $a->getModell()->getName());
        self::assertSelectorTextContains($positionA, 'Warenkorb-Preis: 150,00');
        self::assertSelectorTextContains($positionA, 'Bestellpreis: 200,00');
        self::assertSelectorTextContains($positionA, 'Preis geändert');
        $positionB = '#position-' . $b->getId()->toRfc4122();
        self::assertSelectorTextContains($positionB, 'Bestellpreis: 100,50');
        self::assertSelectorTextNotContains($positionB, 'Preis geändert');
        self::assertSelectorTextContains('#bestellung-summe', '300,50');
        self::assertSelectorTextContains('#bestellung-gesperrt-bis', '15.06.2026 13:00');
    }

    public function testOhneSessionRedirectOhneCookie(): void
    {
        $client = static::createClient();

        $client->request('GET', '/bestellung');

        self::assertResponseRedirects('http://localhost/warenkorb', 303);
        self::assertCount(0, $client->getResponse()->headers->getCookies());
    }

    public function testMitSessionOhneBestellungMeldetKeineBestellung(): void
    {
        $client = static::createClient();
        $this->gastWarenkorbFuellen($client, [WareFactory::createOne()]);

        $client->request('GET', '/bestellung');

        self::assertResponseRedirects('http://localhost/warenkorb', 303);
        $client->followRedirect();
        self::assertSelectorTextContains('#flash-meldungen .alert-info', 'Es läuft keine Bestellung.');
    }

    public function testAbgelaufeneBestellungLeitetMitMeldungUm(): void
    {
        $client = static::createClient();
        $this->gastWarenkorbFuellen($client, [WareFactory::createOne()]);
        $this->starten($client);

        self::mockTime('2026-06-15 11:00:00');
        $client->request('GET', '/bestellung');

        self::assertResponseRedirects('http://localhost/warenkorb', 303);
        $client->followRedirect();
        self::assertSelectorTextContains(
            '#flash-meldungen .alert-info',
            'Die Bestellung ist abgelaufen. Bitte neu bestellen.',
        );
    }

    public function testFremdeSessionErreichtBestellungNicht(): void
    {
        $client = static::createClient();
        $this->gastWarenkorbFuellen($client, [WareFactory::createOne()]);
        $this->starten($client);

        $client->restart();
        $this->gastWarenkorbFuellen($client, [WareFactory::createOne()]);
        $client->request('GET', '/bestellung');

        self::assertResponseRedirects('http://localhost/warenkorb', 303);
    }

    private function starten(KernelBrowser $client): void
    {
        $crawler = $client->request('GET', '/warenkorb');
        $client->submit($crawler->filter('form.bestellen')->form());
        self::assertResponseRedirects('http://localhost/bestellung', 303);
    }
}
