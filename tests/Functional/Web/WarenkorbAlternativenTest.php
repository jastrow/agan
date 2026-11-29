<?php

declare(strict_types=1);

namespace App\Tests\Functional\Web;

use App\Tests\Factory\VersionFactory;
use App\Tests\Factory\WareFactory;
use App\Tests\Support\GastWarenkorbTrait;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Uid\Uuid;

final class WarenkorbAlternativenTest extends WebTestCase
{
    use GastWarenkorbTrait;

    public function testNurGleicheVersionOhneAktuelleUndImKorbGesperrteEnthalten(): void
    {
        $client = static::createClient();
        $version = VersionFactory::createOne();
        $aktuell = WareFactory::createOne(['version' => $version]);
        $imKorb = WareFactory::createOne(['version' => $version]);
        $frei = WareFactory::createOne(['version' => $version]);
        $gesperrt = WareFactory::new()->gesperrt()->create(['version' => $version]);
        $fremd = WareFactory::createOne();
        $id = $aktuell->getId()->toRfc4122();
        $this->gastWarenkorbFuellen($client, [$aktuell, $imKorb]);

        $client->request('GET', '/warenkorb/alternativen/' . $id);

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('turbo-frame#tauschen-' . $id);
        self::assertSelectorExists('#alternative-' . $frei->getId()->toRfc4122());
        self::assertSelectorExists('#alternative-' . $gesperrt->getId()->toRfc4122());
        self::assertSelectorTextContains('#alternative-' . $gesperrt->getId()->toRfc4122(), 'reserviert');
        self::assertSelectorNotExists('#alternative-' . $aktuell->getId()->toRfc4122());
        self::assertSelectorNotExists('#alternative-' . $imKorb->getId()->toRfc4122());
        self::assertSelectorNotExists('#alternative-' . $fremd->getId()->toRfc4122());
        self::assertSelectorTextContains('#alternative-' . $frei->getId()->toRfc4122(), $frei->getFarbe()->getName());
    }

    public function testTauschFormularZieltAufGanzeSeite(): void
    {
        $client = static::createClient();
        $version = VersionFactory::createOne();
        $aktuell = WareFactory::createOne(['version' => $version]);
        $frei = WareFactory::createOne(['version' => $version]);
        $this->gastWarenkorbFuellen($client, [$aktuell]);

        $client->request('GET', '/warenkorb/alternativen/' . $aktuell->getId()->toRfc4122());

        $form = '#alternative-' . $frei->getId()->toRfc4122() . ' form';
        self::assertSelectorExists($form . '[data-turbo-frame="_top"]');
        self::assertSelectorExists($form . '[action="/warenkorb/tauschen/' . $aktuell->getId()->toRfc4122()
            . '/' . $frei->getId()->toRfc4122() . '"]');
        self::assertSelectorExists($form . ' input[name="_csrf_token"]');
    }

    public function testWareNichtImWarenkorbIst404(): void
    {
        $client = static::createClient();
        $ware = WareFactory::createOne();

        $client->request('GET', '/warenkorb/alternativen/' . $ware->getId()->toRfc4122());

        self::assertResponseStatusCodeSame(404);
    }

    public function testUnbekannteWareIst404(): void
    {
        $client = static::createClient();
        $this->gastWarenkorbFuellen($client, [WareFactory::createOne()]);

        $client->request('GET', '/warenkorb/alternativen/' . Uuid::v7()->toRfc4122());

        self::assertResponseStatusCodeSame(404);
    }

    public function testSeiteVerlinktAufWarenkorbSeiteMitTauschenLink(): void
    {
        $client = static::createClient();
        $ware = WareFactory::createOne();
        $id = $ware->getId()->toRfc4122();
        $this->gastWarenkorbFuellen($client, [$ware]);

        $client->request('GET', '/warenkorb');

        self::assertSelectorExists('#position-' . $id . ' turbo-frame#tauschen-' . $id
            . ' a[href="/warenkorb/alternativen/' . $id . '"]');
    }

    public function testRahmenHatAbbrechenLinkUeberschriftUndTauschenKontext(): void
    {
        $client = static::createClient();
        $version = VersionFactory::createOne();
        $aktuell = WareFactory::createOne(['version' => $version]);
        $frei = WareFactory::createOne(['version' => $version]);
        $id = $aktuell->getId()->toRfc4122();
        $this->gastWarenkorbFuellen($client, [$aktuell]);

        $client->request('GET', '/warenkorb/alternativen/' . $id);

        self::assertSelectorExists('turbo-frame a[href="/warenkorb"][data-turbo-frame="_top"]');
        self::assertSelectorTextContains('turbo-frame h2', $aktuell->getVersion()->getName());
        self::assertSelectorExists(sprintf(
            '#alternative-%s form button[aria-label="Tauschen: %s %s %s %s"]',
            $frei->getId()->toRfc4122(),
            $frei->getHersteller()->getName(),
            $frei->getModell()->getName(),
            $frei->getVersion()->getName(),
            $frei->getFarbe()->getName(),
        ));
    }

    public function testMehrAlsEineSeiteHatPaginationImFrame(): void
    {
        $client = static::createClient();
        $version = VersionFactory::createOne();
        $aktuell = WareFactory::createOne(['version' => $version, 'preis' => 999000]);
        foreach (range(1, 21) as $i) {
            WareFactory::createOne(['version' => $version, 'preis' => $i * 1000]);
        }
        $id = $aktuell->getId()->toRfc4122();
        $this->gastWarenkorbFuellen($client, [$aktuell]);

        $crawler = $client->request('GET', '/warenkorb/alternativen/' . $id);

        self::assertSelectorCount(20, '[id^="alternative-"]');
        $link = $crawler->filter('turbo-frame .pagination a.page-link')->reduce(
            static fn ($n): bool => $n->text() === '2',
        )->first();
        self::assertSame('/warenkorb/alternativen/' . $id . '?page=2', $link->attr('href'));

        $client->click($link->link());

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('turbo-frame#tauschen-' . $id);
        self::assertSelectorCount(1, '[id^="alternative-"]');
    }
}
