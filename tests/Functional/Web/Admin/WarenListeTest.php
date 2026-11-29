<?php

declare(strict_types=1);

namespace App\Tests\Functional\Web\Admin;

use App\Tests\Factory\FarbeFactory;
use App\Tests\Factory\HerstellerFactory;
use App\Tests\Factory\ModellFactory;
use App\Tests\Factory\VersionFactory;
use App\Tests\Factory\WareFactory;
use App\Tests\Support\AdminWebLoginTrait;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Zenstruck\Foundry\Test\Factories;

final class WarenListeTest extends WebTestCase
{
    use AdminWebLoginTrait;
    use ClockSensitiveTrait;
    use Factories;

    public function testStandardZeigtNurAktiveWarenMitFeldern(): void
    {
        $client = $this->admin();
        $version = VersionFactory::createOne([
            'name' => 'S24',
            'modell' => ModellFactory::createOne([
                'name' => 'Galaxy',
                'hersteller' => HerstellerFactory::createOne(['name' => 'Samsung']),
            ]),
        ]);
        WareFactory::createOne([
            'version' => $version,
            'farbe' => FarbeFactory::createOne(['name' => 'Schwarz']),
            'preis' => 123456,
        ]);
        WareFactory::new()->geloescht()->create(['beschreibung' => 'weg']);

        $crawler = $client->request('GET', '/admin/waren');

        self::assertResponseStatusCodeSame(200);
        self::assertCount(1, $crawler->filter('table tbody tr'));
        $zeile = $crawler->filter('table tbody tr')->text();
        foreach (['Samsung', 'Galaxy', 'S24', 'Schwarz', 'Gut', '1.234,56 €'] as $teil) {
            self::assertStringContainsString($teil, $zeile);
        }
        self::assertSelectorExists('a[href="/admin/waren/neu"]');
    }

    public function testNurGeloeschteMitSchalter(): void
    {
        $client = $this->admin();
        WareFactory::createOne();
        WareFactory::new()->geloescht()->create();

        $crawler = $client->request('GET', '/admin/waren?geloescht=1');

        self::assertCount(1, $crawler->filter('table tbody tr'));
        self::assertSelectorTextContains('table tbody tr', 'Gelöscht');
        self::assertSelectorExists('a[href="/admin/waren"]');

        $client->request('GET', '/admin/waren');
        self::assertSelectorExists('a[href="/admin/waren?geloescht=1"]');
    }

    public function testStatusVerkauftGesperrtGeloescht(): void
    {
        self::mockTime('2026-06-15 10:00:00');
        $client = $this->admin();
        WareFactory::createOne(['beschreibung' => 'frei']);
        WareFactory::new()->verkauft()->create();
        WareFactory::new()->gesperrt(null, new \DateTimeImmutable('2026-06-15 10:30:00'))->create();

        $crawler = $client->request('GET', '/admin/waren');

        self::assertCount(3, $crawler->filter('table tbody tr'));
        self::assertCount(1, $crawler->filter('.badge:contains("Verkauft")'));
        self::assertCount(1, $crawler->filter('.badge:contains("Reserviert")'));
    }

    public function testZeilenGeloeschterUndVerkaufterOhneAktionen(): void
    {
        $client = $this->admin();
        WareFactory::new()->verkauft()->create();

        $crawler = $client->request('GET', '/admin/waren');
        self::assertCount(1, $crawler->filter('table tbody tr'));
        self::assertCount(0, $crawler->filter('table tbody tr a[href$="/bearbeiten"]'));
        self::assertCount(0, $crawler->filter('table tbody tr form'));
        self::assertCount(0, $crawler->filter('.modal'));

        $crawler = $client->request('GET', '/admin/waren?geloescht=1');
        self::assertCount(0, $crawler->filter('table tbody tr a[href$="/bearbeiten"]'));
    }

    public function testFreieWareHatBearbeitenLinkUndLoeschenModalMitToken(): void
    {
        $client = $this->admin();
        $ware = WareFactory::createOne();
        $id = $ware->getId()->toRfc4122();

        $crawler = $client->request('GET', '/admin/waren');

        self::assertSelectorExists(sprintf('a[href="/admin/waren/%s/bearbeiten"]', $id));
        $form = $crawler->filter(sprintf('#loeschen-%s form', $id));
        self::assertCount(1, $form);
        self::assertSame(sprintf('/admin/waren/%s/loeschen', $id), $form->attr('action'));
        self::assertSame('post', strtolower((string) $form->attr('method')));
        self::assertNotSame('', (string) $form->filter('input[name="_csrf_token"]')->attr('value'));
    }

    public function testPagination(): void
    {
        $client = $this->admin();
        WareFactory::createMany(21);

        $crawler = $client->request('GET', '/admin/waren');
        self::assertCount(20, $crawler->filter('table tbody tr'));
        self::assertSelectorExists('.pagination a[href="/admin/waren?page=2"]');

        $crawler = $client->request('GET', '/admin/waren?page=2');
        self::assertCount(1, $crawler->filter('table tbody tr'));
    }

    public function testPaginationBehaeltGeloeschtFilter(): void
    {
        $client = $this->admin();
        WareFactory::new()->geloescht()->many(21)->create();

        $client->request('GET', '/admin/waren?geloescht=1');

        self::assertSelectorExists('.pagination a[href="/admin/waren?geloescht=1&page=2"]');
    }

    public function testKeineWarenZeigtHinweis(): void
    {
        $client = $this->admin();
        $client->request('GET', '/admin/waren');

        self::assertSelectorTextContains('main', 'Keine Waren');
    }

    private function admin(): KernelBrowser
    {
        $client = self::createClient();
        $this->adminEinloggen($client);

        return $client;
    }
}
