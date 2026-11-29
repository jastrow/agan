<?php

declare(strict_types=1);

namespace App\Tests\Functional\Web\Admin;

use App\Entity\Ware;
use App\Tests\Factory\FarbeFactory;
use App\Tests\Factory\WareFactory;
use App\Tests\Support\AdminWebLoginTrait;
use App\Tests\Support\WareTestdaten;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Zenstruck\Foundry\Test\Factories;

use function Zenstruck\Foundry\Persistence\save;

final class WareBearbeitenTest extends WebTestCase
{
    use AdminWebLoginTrait;
    use ClockSensitiveTrait;
    use Factories;

    public function testBearbeitenBehaeltVersionUndSpeichertAenderungen(): void
    {
        $client = $this->admin();
        $daten = WareTestdaten::smartphone();
        $blau = FarbeFactory::createOne(['name' => 'Blau']);
        $ware = WareFactory::new(['version' => $daten->version, 'preis' => 1000])
            ->mitEigenschaftswert($daten->speicher, 64)
            ->create();
        $speicher = 'ware[eigenschaftswerte][' . $daten->speicher->getId()->toRfc4122() . ']';

        $crawler = $client->request('GET', $this->url($ware));

        self::assertResponseStatusCodeSame(200);
        self::assertSelectorExists('select[name="ware[version]"][disabled]');
        self::assertSelectorTextContains('select[name="ware[version]"]', 'Samsung Galaxy S24');
        $form = $crawler->selectButton('Speichern')->form();
        $werte = $form->getValues();
        self::assertSame('64', $werte[$speicher]);
        self::assertSame('10.00', $werte['ware[preis]']);

        $client->submit($form, [
            'ware[farbeId]' => $blau->getId()->toRfc4122(),
            'ware[preis]' => '12.50',
            $speicher => '256',
        ]);

        self::assertResponseRedirects('/admin/waren', 303);
        $client->followRedirect();
        self::assertSelectorTextContains('#flash-meldungen .alert-success', 'Ware gespeichert.');
        $this->entityManager()->clear();
        $neu = $this->entityManager()->find(Ware::class, $ware->getId());
        self::assertNotNull($neu);
        self::assertSame(1250, $neu->getPreis());
        self::assertSame('Blau', $neu->getFarbe()->getName());
        self::assertSame($daten->version->getId()->toRfc4122(), $neu->getVersion()->getId()->toRfc4122());
        $wert = $neu->getEigenschaftswerte()->first();
        self::assertNotFalse($wert);
        self::assertSame(256, $wert->getWert());
    }

    public function testGeloeschteFarbeBleibtAuswaehlbar(): void
    {
        $client = $this->admin();
        $farbe = FarbeFactory::createOne(['name' => 'Alt']);
        $ware = WareFactory::createOne(['farbe' => $farbe]);
        $farbe->loeschen(new \DateTimeImmutable('2026-01-01'));
        save($farbe);

        $crawler = $client->request('GET', $this->url($ware));

        self::assertSelectorTextContains('select[name="ware[farbeId]"]', 'Alt');
        $client->submit($crawler->selectButton('Speichern')->form(['ware[beschreibung]' => 'Geändert']));
        self::assertResponseRedirects('/admin/waren', 303);
    }

    public function testGesperrteWarePreisaenderungAbgelehnt422(): void
    {
        self::mockTime('2026-06-15 10:00:00');
        $client = $this->admin();
        $ware = WareFactory::new(['preis' => 1000])
            ->gesperrt(null, new \DateTimeImmutable('2026-06-15 10:30:00'))
            ->create();

        $crawler = $client->request('GET', $this->url($ware));
        $client->submit($crawler->selectButton('Speichern')->form(['ware[preis]' => '20.00']));

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.invalid-feedback', 'reserviert');
        self::assertSelectorTextContains('.invalid-feedback', '15.06.2026 10:30');
        $this->entityManager()->clear();
        self::assertSame(1000, $this->entityManager()->find(Ware::class, $ware->getId())?->getPreis());
    }

    public function testGesperrteWareBeschreibungAenderbarBeiGleichemPreis(): void
    {
        self::mockTime('2026-06-15 10:00:00');
        $client = $this->admin();
        $ware = WareFactory::new(['preis' => 1000])
            ->gesperrt(null, new \DateTimeImmutable('2026-06-15 10:30:00'))
            ->create();

        $crawler = $client->request('GET', $this->url($ware));
        $client->submit($crawler->selectButton('Speichern')->form(['ware[beschreibung]' => 'Neu']));

        self::assertResponseRedirects('/admin/waren', 303);
    }

    public function testVerkaufteWareNichtAenderbar(): void
    {
        $client = $this->admin();
        $ware = WareFactory::new()->verkauft()->create();

        $client->request('GET', $this->url($ware));

        self::assertResponseRedirects('/admin/waren', 303);
        $client->followRedirect();
        self::assertSelectorTextContains(
            '#flash-meldungen .alert-warning',
            'Verkaufte Waren können nicht geändert werden.',
        );
    }

    public function testRevisionskonfliktMeldungKeineUeberschreibung(): void
    {
        $client = $this->admin();
        $ware = WareFactory::new(['beschreibung' => 'Original'])->create();

        $crawler = $client->request('GET', $this->url($ware));
        $form = $crawler->selectButton('Speichern')->form(['ware[beschreibung]' => 'Meine Änderung']);
        // Zwischenzeitliche Änderung durch jemand anderen.
        $this->entityManager()->getConnection()->executeStatement(
            'UPDATE ware SET revision = revision + 1, beschreibung = :b WHERE id = :id',
            ['b' => 'Fremde Änderung', 'id' => $ware->getId()->toRfc4122()],
        );
        $this->entityManager()->clear();
        $client->submit($form);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main', 'Die Ware wurde zwischenzeitlich geändert.');
        self::assertSelectorExists('main a[href="' . $this->url($ware) . '"]');
        $this->entityManager()->clear();
        $aktuell = $this->entityManager()->find(Ware::class, $ware->getId());
        self::assertSame('Fremde Änderung', $aktuell?->getBeschreibung());
    }

    public function testGeloeschteWare404(): void
    {
        $client = $this->admin();
        $ware = WareFactory::new()->geloescht()->create();

        $client->request('GET', $this->url($ware));

        self::assertResponseStatusCodeSame(404);
    }

    public function testUnbekannteIdUndUngueltigeIdLiefern404(): void
    {
        $client = $this->admin();

        $client->request('GET', '/admin/waren/0198a000-0000-7000-8000-000000000001/bearbeiten');
        self::assertResponseStatusCodeSame(404);
        $client->request('GET', '/admin/waren/keine-uuid/bearbeiten');
        self::assertResponseStatusCodeSame(404);
    }

    public function testUngueltigeEingabeLiefert422UndBehaeltWerte(): void
    {
        $client = $this->admin();
        $ware = WareFactory::createOne();

        $crawler = $client->request('GET', $this->url($ware));
        $client->submit($crawler->selectButton('Speichern')->form([
            'ware[beschreibung]' => '',
            'ware[preis]' => '2000000',
        ]));

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main', 'Beschreibung fehlt');
        self::assertSelectorTextContains('main', 'Der Preis darf höchstens 1.000.000 € betragen.');
        self::assertSelectorExists('input[name="ware[revision]"]');
    }

    private function url(Ware $ware): string
    {
        return '/admin/waren/' . $ware->getId()->toRfc4122() . '/bearbeiten';
    }

    private function entityManager(): EntityManagerInterface
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $em);

        return $em;
    }

    private function admin(): KernelBrowser
    {
        $client = self::createClient();
        $this->adminEinloggen($client);

        return $client;
    }
}
