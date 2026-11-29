<?php

declare(strict_types=1);

namespace App\Tests\Functional\Web\Admin;

use App\Repository\WareRepository;
use App\Tests\Factory\EigenschaftFactory;
use App\Tests\Factory\FarbeFactory;
use App\Tests\Factory\VersionFactory;
use App\Tests\Support\AdminWebLoginTrait;
use App\Tests\Support\WareTestdaten;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;

use function Zenstruck\Foundry\Persistence\save;

final class WareAnlegenTest extends WebTestCase
{
    use AdminWebLoginTrait;
    use Factories;

    public function testOhneVersionNurVersionswahl(): void
    {
        $client = $this->admin();
        WareTestdaten::smartphone();

        $client->request('GET', '/admin/waren/neu');

        self::assertResponseStatusCodeSame(200);
        self::assertSelectorExists('form[method="get"] select[name="version"]');
        self::assertSelectorTextContains('select[name="version"]', 'Samsung Galaxy S24');
        self::assertSelectorNotExists('textarea');
    }

    public function testUnbekannteVersionZeigtHinweisUndVersionswahl(): void
    {
        $client = $this->admin();

        $client->request('GET', '/admin/waren/neu?version=0198a000-0000-7000-8000-000000000001');

        self::assertResponseStatusCodeSame(200);
        self::assertSelectorTextContains('main', 'Version unbekannt oder gelöscht.');
        self::assertSelectorExists('select[name="version"]');
    }

    public function testMitVersionZeigtEigenschaftsfelder(): void
    {
        $client = $this->admin();
        $daten = WareTestdaten::smartphone();
        $fremd = EigenschaftFactory::createOne(['name' => 'Fremd']);
        $weg = EigenschaftFactory::new()->geloescht()->create([
            'warentyp' => $daten->version->getModell()->getWarentyp(),
            'name' => 'Weg',
        ]);

        $crawler = $client->request('GET', $this->neuUrl($daten));

        self::assertResponseStatusCodeSame(200);
        $speicher = 'ware[eigenschaftswerte][' . $daten->speicher->getId()->toRfc4122() . ']';
        self::assertSelectorExists(sprintf('input[name="%s"]', $speicher));
        $speicherId = $daten->speicher->getId()->toRfc4122();
        self::assertSelectorTextContains('label[for="ware_eigenschaftswerte_' . $speicherId . '"]', 'Speicher (GB)');
        self::assertSelectorExists('select[name="ware[farbeId]"]');
        self::assertSelectorExists('select[name="ware[zustand]"]');
        self::assertSelectorExists('input[name="ware[preis]"]');
        self::assertSelectorExists('textarea[name="ware[beschreibung]"]');
        self::assertCount(0, $crawler->filter('input[name*="' . $fremd->getId()->toRfc4122() . '"]'));
        self::assertCount(0, $crawler->filter('input[name*="' . $weg->getId()->toRfc4122() . '"]'));
        $hinweisId = $daten->hinweis->getId()->toRfc4122();
        self::assertSelectorExists('input[name="ware[eigenschaftswerte][' . $hinweisId . ']"]');
        self::assertSelectorExists('select[name="ware[version]"][disabled]');
        self::assertSelectorNotExists('input[name="ware[revision]"]');
    }

    public function testAnlegenSpeichertPreisInCent(): void
    {
        $client = $this->admin();
        $daten = WareTestdaten::smartphone();
        $farbe = FarbeFactory::createOne(['name' => 'Schwarz']);

        $crawler = $client->request('GET', $this->neuUrl($daten));
        $form = $crawler->selectButton('Speichern')->form([
            'ware[farbeId]' => $farbe->getId()->toRfc4122(),
            'ware[zustand]' => 'neu',
            'ware[preis]' => '19.99',
            'ware[beschreibung]' => '  Neu im Karton  ',
            'ware[eigenschaftswerte][' . $daten->speicher->getId()->toRfc4122() . ']' => '128',
        ]);
        $client->submit($form);

        self::assertResponseRedirects('/admin/waren', 303);
        $client->followRedirect();
        self::assertSelectorTextContains('#flash-meldungen .alert-success', 'Ware angelegt.');
        $ware = $this->repository()->findeSeite(1, 20, false, null)->items[0];
        self::assertSame(1999, $ware->getPreis());
        self::assertSame($daten->version->getId()->toRfc4122(), $ware->getVersion()->getId()->toRfc4122());
        $wert = $ware->getEigenschaftswerte()->first();
        self::assertNotFalse($wert);
        self::assertSame(128, $wert->getWert());
    }

    public function testPflichtEigenschaftFehltLiefert422AmFeld(): void
    {
        $client = $this->admin();
        $daten = WareTestdaten::smartphone();
        $farbe = FarbeFactory::createOne();

        $crawler = $client->request('GET', $this->neuUrl($daten));
        $client->submit($crawler->selectButton('Speichern')->form([
            'ware[farbeId]' => $farbe->getId()->toRfc4122(),
            'ware[zustand]' => 'gut',
            'ware[preis]' => '10',
            'ware[beschreibung]' => 'Text',
        ]));

        self::assertResponseStatusCodeSame(422);
        $feld = 'ware_eigenschaftswerte_' . $daten->speicher->getId()->toRfc4122();
        self::assertSelectorExists('#' . $feld . '.is-invalid');
        self::assertSelectorTextContains('.invalid-feedback', 'Wert fehlt');
        self::assertSame(0, $this->repository()->findeSeite(1, 20, false, null)->total);
    }

    public function testUngueltigeEingabeLiefert422(): void
    {
        $client = $this->admin();
        $daten = WareTestdaten::smartphone();

        $crawler = $client->request('GET', $this->neuUrl($daten));
        $values = $crawler->selectButton('Speichern')->form()->getPhpValues();
        $values['ware']['preis'] = '-5';
        $values['ware']['beschreibung'] = '   ';
        $values['ware']['eigenschaftswerte'][$daten->speicher->getId()->toRfc4122()] = '128';
        $client->request('POST', $this->neuUrl($daten), $values, server: [
            'HTTP_REFERER' => 'http://localhost/admin/waren/neu',
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorExists('.invalid-feedback');
        self::assertSelectorTextContains('main', 'Farbe fehlt');
        self::assertSelectorTextContains('main', 'Zustand fehlt');
        self::assertSelectorTextContains('main', 'Der Preis darf nicht negativ sein.');
        self::assertSelectorTextContains('main', 'Beschreibung fehlt');
        self::assertSame(0, $this->repository()->findeSeite(1, 20, false, null)->total);
    }

    public function testNeuOhneLoginLeitetAufLogin(): void
    {
        $client = self::createClient();
        $client->request('GET', '/admin/waren/neu');

        self::assertResponseRedirects('/admin/login');
    }

    public function testGeloeschteVersionWirdAlsUnbekanntBehandelt(): void
    {
        $client = $this->admin();
        $version = VersionFactory::createOne();
        $version->loeschen(new \DateTimeImmutable('2026-01-01'));
        save($version);

        $client->request('GET', '/admin/waren/neu?version=' . $version->getId()->toRfc4122());

        self::assertSelectorTextContains('main', 'Version unbekannt oder gelöscht.');
    }

    private function neuUrl(WareTestdaten $daten): string
    {
        return '/admin/waren/neu?version=' . $daten->version->getId()->toRfc4122();
    }

    private function repository(): WareRepository
    {
        $repository = self::getContainer()->get(WareRepository::class);
        self::assertInstanceOf(WareRepository::class, $repository);

        return $repository;
    }

    private function admin(): KernelBrowser
    {
        $client = self::createClient();
        $this->adminEinloggen($client);

        return $client;
    }
}
