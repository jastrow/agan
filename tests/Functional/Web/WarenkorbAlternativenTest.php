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
}
