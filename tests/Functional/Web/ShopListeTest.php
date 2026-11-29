<?php

declare(strict_types=1);

namespace App\Tests\Functional\Web;

use App\Tests\Factory\WareFactory;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\DomCrawler\Crawler;

final class ShopListeTest extends WebTestCase
{
    use ClockSensitiveTrait;

    public function testListeIstOeffentlichUndZeigtWareMitAngaben(): void
    {
        $client = static::createClient();
        $ware = WareFactory::createOne(['preis' => 123456]);
        $id = $ware->getId()->toRfc4122();

        $client->request('GET', '/');

        self::assertResponseStatusCodeSame(200);
        self::assertSelectorExists('#ware-' . $id);
        self::assertSelectorTextContains('#ware-' . $id, $ware->getHersteller()->getName());
        self::assertSelectorTextContains('#ware-' . $id, $ware->getModell()->getName());
        self::assertSelectorTextContains('#ware-' . $id, $ware->getVersion()->getName());
        self::assertSelectorTextContains('#ware-' . $id, $ware->getFarbe()->getName());
        self::assertSelectorTextContains('#ware-' . $id, $ware->getZustand()->label());
        self::assertSelectorTextContains('#ware-' . $id, '1.234,56 €');
        self::assertSelectorExists(sprintf('#ware-%s a[href="/waren/%s"]', $id, $id));
        self::assertSelectorExists(
            sprintf('#ware-%s form[action="/warenkorb/hinzufuegen/%s"][method="post"]', $id, $id),
        );
        self::assertSelectorExists(
            sprintf('#ware-%s input[name="_csrf_token"][data-controller="csrf-protection"]', $id),
        );
        self::assertSelectorTextContains('#ware-' . $id, 'In den Warenkorb');
    }

    public function testListeSetztKeinSessionCookie(): void
    {
        $client = static::createClient();
        WareFactory::createOne();

        $client->request('GET', '/');

        self::assertCount(0, $client->getResponse()->headers->getCookies());
    }

    public function testVerkaufteUndGeloeschteWarenFehlen(): void
    {
        $client = static::createClient();
        $sichtbar = WareFactory::createOne();
        $verkauft = WareFactory::new()->verkauft()->create();
        $geloescht = WareFactory::new()->geloescht()->create();

        $client->request('GET', '/');

        self::assertSelectorExists('#ware-' . $sichtbar->getId()->toRfc4122());
        self::assertSelectorNotExists('#ware-' . $verkauft->getId()->toRfc4122());
        self::assertSelectorNotExists('#ware-' . $geloescht->getId()->toRfc4122());
    }

    public function testGesperrteWareZeigtReserviert(): void
    {
        self::mockTime('2026-06-15 10:00:00');
        $client = static::createClient();
        $gesperrt = WareFactory::new()->gesperrt(null, new \DateTimeImmutable('2026-06-15 10:30:00'))->create();
        $frei = WareFactory::createOne();

        $client->request('GET', '/');

        self::assertSelectorTextContains('#ware-' . $gesperrt->getId()->toRfc4122(), 'reserviert');
        self::assertSelectorTextNotContains('#ware-' . $frei->getId()->toRfc4122(), 'reserviert');
    }

    public function testLeereListeZeigtHinweis(): void
    {
        $client = static::createClient();

        $client->request('GET', '/');

        self::assertResponseStatusCodeSame(200);
        self::assertSelectorTextContains('main', 'Keine Waren vorhanden.');
    }

    public function testStandardSortierungNeuesteZuerst(): void
    {
        $client = static::createClient();
        $alt = WareFactory::createOne(['eingestelltAm' => new \DateTimeImmutable('2026-01-01 10:00:00')]);
        $neu = WareFactory::createOne(['eingestelltAm' => new \DateTimeImmutable('2026-03-01 10:00:00')]);

        $client->request('GET', '/');

        self::assertSame(
            ['ware-' . $neu->getId()->toRfc4122(), 'ware-' . $alt->getId()->toRfc4122()],
            $this->wareIds($client->getCrawler()),
        );
    }

    public function testSortierungPreisAufsteigendUndAbsteigend(): void
    {
        $client = static::createClient();
        $teuer = WareFactory::createOne(['preis' => 30000]);
        $billig = WareFactory::createOne(['preis' => 10000]);
        $mittel = WareFactory::createOne(['preis' => 20000]);

        $client->request('GET', '/?sort=preis_asc');
        self::assertSame(
            array_map(static fn ($w): string => 'ware-' . $w->getId()->toRfc4122(), [$billig, $mittel, $teuer]),
            $this->wareIds($client->getCrawler()),
        );

        $client->request('GET', '/?sort=preis_desc');
        self::assertSame(
            array_map(static fn ($w): string => 'ware-' . $w->getId()->toRfc4122(), [$teuer, $mittel, $billig]),
            $this->wareIds($client->getCrawler()),
        );
    }

    public function testUngueltigeSortierungFaelltAufStandardZurueck(): void
    {
        $client = static::createClient();
        WareFactory::createOne();

        $client->request('GET', '/?sort=quatsch');

        self::assertResponseStatusCodeSame(200);
    }

    public function testSortierungsLinksMitAktiverMarkierung(): void
    {
        $client = static::createClient();

        $client->request('GET', '/?sort=preis_asc');

        self::assertSelectorCount(3, '#shop-sortierung a');
        self::assertSelectorExists('#shop-sortierung a.active[href*="preis_asc"]');
        self::assertSelectorExists('#shop-sortierung a[href*="preis_desc"]');
        self::assertSelectorTextContains('#shop-sortierung', 'Neueste');
    }

    public function testPaginationBehaeltSortierungBei(): void
    {
        $client = static::createClient();
        foreach (range(1, 20) as $i) {
            WareFactory::createOne(['preis' => $i * 1000]);
        }
        $teuerste = WareFactory::createOne(['preis' => 99000]);

        $crawler = $client->request('GET', '/?sort=preis_asc');
        self::assertCount(20, $this->wareIds($crawler));
        $link = $crawler->filter('.pagination a.page-link')->reduce(
            static fn ($n): bool => $n->text() === '2',
        )->first();
        self::assertStringContainsString('sort=preis_asc', (string) $link->attr('href'));

        $crawler = $client->click($link->link());
        self::assertSame(['ware-' . $teuerste->getId()->toRfc4122()], $this->wareIds($crawler));
    }

    public function testAktiveSortierungUndPaginationSindFuerScreenreaderMarkiert(): void
    {
        $client = static::createClient();
        WareFactory::createMany(21);

        $client->request('GET', '/?sort=preis_asc');

        self::assertSelectorCount(1, '#shop-sortierung a[aria-current="page"]');
        self::assertSelectorExists('#shop-sortierung a.active[aria-current="page"][href*="preis_asc"]');
        self::assertSelectorExists('.pagination .active a[aria-current="page"]');
        self::assertSelectorExists('.pagination .disabled a[aria-disabled="true"][tabindex="-1"]');
    }

    public function testInDenWarenkorbButtonNenntDieWare(): void
    {
        $client = static::createClient();
        $ware = WareFactory::createOne();
        $name = $ware->getHersteller()->getName() . ' ' . $ware->getModell()->getName() . ' '
            . $ware->getVersion()->getName() . ' ' . $ware->getFarbe()->getName();

        $client->request('GET', '/');

        self::assertSelectorExists(
            sprintf('#ware-%s form button[aria-label="In den Warenkorb: %s"]', $ware->getId()->toRfc4122(), $name),
        );
    }

    /**
     * @return list<string>
     */
    private function wareIds(Crawler $crawler): array
    {
        return $crawler->filter('[id^="ware-"]')->each(
            static fn ($n): string => (string) $n->attr('id'),
        );
    }
}
