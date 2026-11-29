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
        self::assertNull($client->getCookieJar()->get('MOCKSESSID'));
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
        self::assertSelectorTextSame('#warenkorb-badge', '2');
    }

    public function testPreisabweichungZeigtAktuellenPreis(): void
    {
        $client = static::createClient();
        $ware = WareFactory::createOne(['preis' => 20000]);
        $this->gastWarenkorbFuellen($client, [$ware], [$ware->getId()->toRfc4122() => 15000]);

        $client->request('GET', '/warenkorb');

        self::assertSelectorTextContains('#position-' . $ware->getId()->toRfc4122(), 'Aktueller Preis: 200,00');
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

    public function testKeinZurKasse(): void
    {
        $client = static::createClient();
        $this->gastWarenkorbFuellen($client, [WareFactory::createOne()]);

        $client->request('GET', '/warenkorb');

        self::assertStringNotContainsStringIgnoringCase('Zur Kasse', (string) $client->getResponse()->getContent());
    }

    private function gastWarenkorbUnbekanntHinzufuegen(
        \Symfony\Bundle\FrameworkBundle\KernelBrowser $client,
        Uuid $id,
    ): void {
        $session = $this->sessionFactory()->createSession();
        $cookie = $client->getCookieJar()->get($session->getName());
        self::assertNotNull($cookie);
        $session->setId($cookie->getValue());
        $session->start();
        $korb = $session->get(\App\Warenkorb\SessionWarenkorb::SESSION_KEY, []);
        self::assertIsArray($korb);
        $korb[] = [
            'wareId' => $id->toRfc4122(),
            'preisSnapshot' => 100,
            'hinzugefuegtAm' => (new \DateTimeImmutable('2026-06-15 10:00:00'))->format(\DATE_ATOM),
        ];
        $session->set(\App\Warenkorb\SessionWarenkorb::SESSION_KEY, $korb);
        $session->save();
    }
}
