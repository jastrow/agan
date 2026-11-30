<?php

declare(strict_types=1);

namespace App\Tests\Functional\Web;

use App\Tests\Factory\WareFactory;
use App\Tests\Support\GastWarenkorbTrait;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Uid\Uuid;

final class WarenkorbSeiteTest extends WebTestCase
{
    use GastWarenkorbTrait;

    public function testLeererWarenkorbZeigtHinweisUndShopLinkOhneSessionCookie(): void
    {
        $client = static::createClient();

        $client->request('GET', '/warenkorb');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('#warenkorb-inhalt', 'Der Warenkorb ist leer.');
        self::assertSelectorExists('#warenkorb-inhalt a[href="/"]');
        self::assertCount(0, $client->getResponse()->headers->getCookies());
    }

    public function testPositionenUndSummeWerdenAngezeigt(): void
    {
        $client = static::createClient();
        $a = WareFactory::createOne(['preis' => 10000]);
        $b = WareFactory::createOne(['preis' => 25050]);
        $this->gastWarenkorbFuellen($client, [$a, $b]);

        $client->request('GET', '/warenkorb');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('#position-' . $a->getId()->toRfc4122());
        self::assertSelectorTextContains('#position-' . $a->getId()->toRfc4122(), $a->getVersion()->getName());
        self::assertSelectorTextContains('#position-' . $b->getId()->toRfc4122(), $b->getModell()->getName());
        self::assertSelectorTextContains('#warenkorb-summe', '350,50');
        self::assertSelectorTextSame('#warenkorb-badge .badge', '2');
    }

    public function testPreisabweichungZeigtAktuellenPreis(): void
    {
        $client = static::createClient();
        $ware = WareFactory::createOne(['preis' => 20000]);
        $this->gastWarenkorbFuellen($client, [$ware], [$ware->getId()->toRfc4122() => 15000]);

        $client->request('GET', '/warenkorb');

        $position = '#position-' . $ware->getId()->toRfc4122();
        self::assertSelectorTextContains($position, 'Aktueller Preis: 200,00');
        self::assertSelectorTextContains($position . ' .fw-bold', '150,00');
        self::assertSelectorTextContains('#warenkorb-summe', '150,00');
    }

    public function testGesperrteWareIstReserviert(): void
    {
        $client = static::createClient();
        $ware = WareFactory::new()->gesperrt()->create();
        $this->gastWarenkorbFuellen($client, [$ware]);

        $client->request('GET', '/warenkorb');

        self::assertSelectorTextContains('#position-' . $ware->getId()->toRfc4122(), 'reserviert');
    }

    public function testVerkaufteWareNichtVerfuegbarUndNichtInSumme(): void
    {
        $client = static::createClient();
        $frei = WareFactory::createOne(['preis' => 10000]);
        $verkauft = WareFactory::new()->verkauft()->create(['preis' => 50000]);
        $this->gastWarenkorbFuellen($client, [$frei, $verkauft]);

        $client->request('GET', '/warenkorb');

        $position = '#position-' . $verkauft->getId()->toRfc4122();
        self::assertSelectorTextContains($position, 'nicht mehr verfügbar');
        self::assertSelectorNotExists($position . ' turbo-frame');
        self::assertSelectorTextContains('#warenkorb-summe', '100,00');
        self::assertSelectorTextNotContains('#warenkorb-summe', '600,00');
    }

    public function testUnbekannteWareOhneFehler(): void
    {
        $client = static::createClient();
        $ware = WareFactory::createOne();
        $unbekannt = Uuid::v7();
        $this->gastWarenkorbFuellen($client, [$ware]);
        $this->gastWarenkorbUnbekanntHinzufuegen($client, $unbekannt);

        $client->request('GET', '/warenkorb');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('#position-' . $unbekannt->toRfc4122(), 'Unbekannte Ware');
    }

    public function testButtonsHabenKontextUndLeerenFragtNach(): void
    {
        $client = static::createClient();
        $ware = WareFactory::createOne();
        $this->gastWarenkorbFuellen($client, [$ware]);
        $name = $ware->getHersteller()->getName() . ' ' . $ware->getModell()->getName() . ' '
            . $ware->getVersion()->getName() . ' ' . $ware->getFarbe()->getName();

        $client->request('GET', '/warenkorb');

        $position = '#position-' . $ware->getId()->toRfc4122();
        self::assertSelectorExists(sprintf('%s form.entfernen button[aria-label="Entfernen: %s"]', $position, $name));
        self::assertSelectorExists(sprintf('%s turbo-frame a[aria-label="Variante tauschen: %s"]', $position, $name));
        self::assertSelectorExists('form.leeren[data-turbo-confirm="Warenkorb wirklich leeren?"]');
    }

    public function testKeinZurKasse(): void
    {
        $client = static::createClient();
        $this->gastWarenkorbFuellen($client, [WareFactory::createOne()]);

        $client->request('GET', '/warenkorb');

        self::assertStringNotContainsStringIgnoringCase('Zur Kasse', (string) $client->getResponse()->getContent());
    }

    public function testBestellenNurMitPositionenUndMitDemoHinweis(): void
    {
        $client = static::createClient();

        $client->request('GET', '/warenkorb');
        self::assertSelectorNotExists('form.bestellen');

        $this->gastWarenkorbFuellen($client, [WareFactory::createOne()]);
        $client->request('GET', '/warenkorb');

        self::assertSelectorExists('form.bestellen[action="/bestellung/starten"] button');
        self::assertSelectorTextContains('#warenkorb-inhalt', 'Nur Demo');
        self::assertSelectorTextContains('#warenkorb-inhalt', '60 Minuten');
    }

    public function testLaufendeBestellungZeigtLinkStattButton(): void
    {
        $client = static::createClient();
        $this->gastWarenkorbFuellen($client, [WareFactory::createOne()]);
        $crawler = $client->request('GET', '/warenkorb');
        $client->submit($crawler->filter('form.bestellen')->form());

        $client->request('GET', '/warenkorb');

        self::assertSelectorNotExists('form.bestellen');
        self::assertSelectorExists('#warenkorb-inhalt a[href="/bestellung"]');
        self::assertSelectorTextContains('#warenkorb-inhalt', 'Zur laufenden Bestellung');
    }
}
