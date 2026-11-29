<?php

declare(strict_types=1);

namespace App\Tests\Functional\Web;

use App\Tests\Factory\WareFactory;
use App\Tests\Support\WareTestdaten;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Uid\Uuid;

final class ShopDetailTest extends WebTestCase
{
    public function testDetailZeigtAlleAngabenOeffentlichOhneCookie(): void
    {
        $client = static::createClient();
        $daten = WareTestdaten::smartphone();
        $ware = WareFactory::new()
            ->mitEigenschaftswert($daten->speicher, 256)
            ->create(['version' => $daten->version, 'preis' => 99900, 'beschreibung' => 'Kaum benutzt, mit Hülle.']);

        $client->request('GET', '/waren/' . $ware->getId()->toRfc4122());

        self::assertResponseStatusCodeSame(200);
        self::assertCount(0, $client->getResponse()->headers->getCookies());
        self::assertSelectorExists('#ware-detail');
        $text = $client->getCrawler()->filter('#ware-detail')->text();
        $erwartet = [
            'Samsung', 'Galaxy', 'S24', $ware->getFarbe()->getName(), 'Gut', 'Speicher: 256 GB', '999,00 €',
            'Kaum benutzt, mit Hülle.',
        ];
        foreach ($erwartet as $teil) {
            self::assertStringContainsString($teil, $text);
        }
        self::assertSelectorExists(
            '#ware-detail form[action="/warenkorb/hinzufuegen/' . $ware->getId()->toRfc4122() . '"]',
        );
    }

    public function testDetailZeigtReserviertBeiSperre(): void
    {
        $client = static::createClient();
        $ware = WareFactory::new()->gesperrt(null, new \DateTimeImmutable('+1 hour'))->create();

        $client->request('GET', '/waren/' . $ware->getId()->toRfc4122());

        self::assertResponseStatusCodeSame(200);
        self::assertSelectorTextContains('#ware-detail', 'reserviert');
    }

    public function testEigenschaftswertOhneEinheit(): void
    {
        $client = static::createClient();
        $daten = WareTestdaten::smartphone();
        $ware = WareFactory::new()
            ->mitEigenschaftswert($daten->hinweis, 'Mit Originalverpackung')
            ->create(['version' => $daten->version]);

        $client->request('GET', '/waren/' . $ware->getId()->toRfc4122());

        self::assertSelectorTextContains('#ware-detail', 'Hinweis: Mit Originalverpackung');
        self::assertSelectorExists('#ware-detail ul.list-unstyled li');
    }

    public function testVerkaufteWare404(): void
    {
        $client = static::createClient();
        $ware = WareFactory::new()->verkauft()->create();

        $client->request('GET', '/waren/' . $ware->getId()->toRfc4122());

        self::assertResponseStatusCodeSame(404);
    }

    public function testGeloeschteWare404(): void
    {
        $client = static::createClient();
        $ware = WareFactory::new()->geloescht()->create();

        $client->request('GET', '/waren/' . $ware->getId()->toRfc4122());

        self::assertResponseStatusCodeSame(404);
    }

    public function testUnbekannteWare404(): void
    {
        $client = static::createClient();

        $client->request('GET', '/waren/' . Uuid::v7()->toRfc4122());

        self::assertResponseStatusCodeSame(404);
    }

    public function testKeineUuid404(): void
    {
        $client = static::createClient();

        $client->request('GET', '/waren/abc');

        self::assertResponseStatusCodeSame(404);
    }
}
