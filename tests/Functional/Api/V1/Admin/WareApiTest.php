<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api\V1\Admin;

use App\Entity\Eigenschaft;
use App\Entity\Farbe;
use App\Entity\Version;
use App\Entity\Ware;
use App\Tests\Factory\BestellungFactory;
use App\Tests\Factory\CustomerFactory;
use App\Tests\Factory\EigenschaftFactory;
use App\Tests\Factory\FarbeFactory;
use App\Tests\Factory\HerstellerFactory;
use App\Tests\Factory\ModellFactory;
use App\Tests\Factory\VersionFactory;
use App\Tests\Factory\WareFactory;
use App\Tests\Factory\WarentypFactory;
use App\Tests\Support\AdminApiRequestTrait;
use App\Tests\Support\AdminAuthenticatedClientTrait;
use App\Tests\Support\AuthenticatedClientTrait;
use App\Tests\Support\ProblemDetailsAssertionsTrait;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Uid\Uuid;

final class WareApiTest extends WebTestCase
{
    use AdminApiRequestTrait;
    use AdminAuthenticatedClientTrait;
    use AuthenticatedClientTrait;
    use ClockSensitiveTrait;
    use ProblemDetailsAssertionsTrait;

    private const string PFAD = '/api/v1/admin/waren';
    private const string JETZT = '2026-06-15T10:00:00+00:00';
    private const string UNBEKANNT_MELDUNG = 'Unbekannt oder gelöscht.';

    /** @var list<string> */
    private const array DETAIL_KEYS = [
        'id',
        'version',
        'modell',
        'hersteller',
        'warentyp',
        'farbe',
        'zustand',
        'preis',
        'beschreibung',
        'eigenschaftswerte',
        'eingestelltAm',
        'geaendertAm',
        'revision',
        'locked',
        'lockedUntil',
        'lockedBestellungId',
        'verkauft',
        'verkauftAm',
        'bestellungId',
        'geloeschtAm',
    ];

    public function testBeispielwareKomplettUeberApiAnlegbarUndDetailEnthaeltAlleFelder(): void
    {
        self::mockTime('2026-06-15 10:00:00');
        $client = self::createClient();

        $warentyp = $this->anlegen($client, 'warentypen', ['name' => 'Smartphone']);
        $hersteller = $this->anlegen($client, 'hersteller', ['name' => 'Apple']);
        $modell = $this->anlegen($client, 'modelle', [
            'name' => 'iPhone',
            'herstellerId' => $hersteller,
            'warentypId' => $warentyp,
        ]);
        $version = $this->anlegen($client, 'versionen', ['name' => '13 pro max', 'modellId' => $modell]);
        $farbe = $this->anlegen($client, 'farben', ['name' => 'Obsidian']);
        $speicher = $this->anlegen($client, 'eigenschaften', [
            'name' => 'Speicher',
            'warentypId' => $warentyp,
            'datentyp' => 'ganzzahl',
            'einheit' => 'GB',
            'pflicht' => true,
        ]);

        $angelegt = $this->anfrage($client, 'POST', self::PFAD, [
            'versionId' => $version,
            'farbeId' => $farbe,
            'zustand' => 'sehr_gut',
            'preis' => 79900,
            'beschreibung' => 'Kaum benutzt, mit Originalverpackung.',
            'eigenschaftswerte' => [['eigenschaftId' => $speicher, 'wert' => 256]],
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $id = $angelegt['id'];
        self::assertIsString($id);
        self::assertResponseHeaderSame('Location', self::PFAD . '/' . $id);

        $detail = $this->anfrage($client, 'GET', self::PFAD . '/' . $id);

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        self::assertSame(self::DETAIL_KEYS, array_keys($detail));
        self::assertSame($detail, $angelegt);
        self::assertSame([
            'id' => $id,
            'version' => ['id' => $version, 'name' => '13 pro max'],
            'modell' => ['id' => $modell, 'name' => 'iPhone'],
            'hersteller' => ['id' => $hersteller, 'name' => 'Apple'],
            'warentyp' => ['id' => $warentyp, 'name' => 'Smartphone'],
            'farbe' => ['id' => $farbe, 'name' => 'Obsidian'],
            'zustand' => 'sehr_gut',
            'preis' => 79900,
            'beschreibung' => 'Kaum benutzt, mit Originalverpackung.',
            'eigenschaftswerte' => [
                ['eigenschaftId' => $speicher, 'name' => 'Speicher', 'wert' => 256, 'einheit' => 'GB'],
            ],
            'eingestelltAm' => self::JETZT,
            'geaendertAm' => self::JETZT,
            'revision' => 1,
            'locked' => false,
            'lockedUntil' => null,
            'lockedBestellungId' => null,
            'verkauft' => false,
            'verkauftAm' => null,
            'bestellungId' => null,
            'geloeschtAm' => null,
        ], $detail);
    }

    public function testZweiterWarentypMitEigenenEigenschaftenAnlegbar(): void
    {
        $client = self::createClient();

        $warentyp = $this->anlegen($client, 'warentypen', ['name' => 'Laptop']);
        $hersteller = $this->anlegen($client, 'hersteller', ['name' => 'Lenovo']);
        $modell = $this->anlegen($client, 'modelle', [
            'name' => 'ThinkPad',
            'herstellerId' => $hersteller,
            'warentypId' => $warentyp,
        ]);
        $version = $this->anlegen($client, 'versionen', ['name' => 'X1 Carbon', 'modellId' => $modell]);
        $farbe = $this->anlegen($client, 'farben', ['name' => 'Schwarz']);
        $zoll = $this->anlegen($client, 'eigenschaften', [
            'name' => 'Bildschirmdiagonale',
            'warentypId' => $warentyp,
            'datentyp' => 'ganzzahl',
            'einheit' => 'Zoll',
            'pflicht' => true,
        ]);
        $prozessor = $this->anlegen($client, 'eigenschaften', [
            'name' => 'Prozessor',
            'warentypId' => $warentyp,
            'datentyp' => 'text',
            'einheit' => null,
            'pflicht' => false,
        ]);

        $body = $this->anfrage($client, 'POST', self::PFAD, [
            'versionId' => $version,
            'farbeId' => $farbe,
            'zustand' => 'gut',
            'preis' => 120000,
            'beschreibung' => 'Business-Laptop',
            'eigenschaftswerte' => [
                ['eigenschaftId' => $prozessor, 'wert' => 'Intel Core i7'],
                ['eigenschaftId' => $zoll, 'wert' => 14],
            ],
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
        self::assertSame(
            [
                ['eigenschaftId' => $zoll, 'name' => 'Bildschirmdiagonale', 'wert' => 14, 'einheit' => 'Zoll'],
                ['eigenschaftId' => $prozessor, 'name' => 'Prozessor', 'wert' => 'Intel Core i7', 'einheit' => null],
            ],
            $body['eigenschaftswerte'],
        );
        self::assertSame(['id' => $warentyp, 'name' => 'Laptop'], $body['warentyp']);
    }

    public function testListeSortiertUndFilterVerkauftWirkt(): void
    {
        $client = self::createClient();
        $alt = WareFactory::createOne(['eingestelltAm' => new \DateTimeImmutable('2026-01-01')]);
        $neu = WareFactory::createOne(['eingestelltAm' => new \DateTimeImmutable('2026-03-01')]);
        $verkauft = WareFactory::new(['eingestelltAm' => new \DateTimeImmutable('2026-02-01')])
            ->verkauft()
            ->create();
        WareFactory::new()->geloescht()->create();

        $alle = $this->anfrage($client, 'GET', self::PFAD);
        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        self::assertSame(
            [$neu->getId()->toRfc4122(), $verkauft->getId()->toRfc4122(), $alt->getId()->toRfc4122()],
            $this->ids($alle),
        );
        self::assertSame(3, $alle['total']);
        self::assertSame(1, $alle['page']);
        self::assertSame(20, $alle['limit']);

        self::assertSame(
            [$verkauft->getId()->toRfc4122()],
            $this->ids($this->anfrage($client, 'GET', self::PFAD . '?verkauft=true')),
        );
        self::assertSame(
            [$neu->getId()->toRfc4122(), $alt->getId()->toRfc4122()],
            $this->ids($this->anfrage($client, 'GET', self::PFAD . '?verkauft=false')),
        );
        self::assertCount(1, $this->ids($this->anfrage($client, 'GET', self::PFAD . '?geloescht=true')));

        $seite = $this->anfrage($client, 'GET', self::PFAD . '?page=2&limit=2');
        self::assertSame([$alt->getId()->toRfc4122()], $this->ids($seite));
        self::assertSame(3, $seite['total']);
    }

    public function testListeMitUngueltigerPaginationLiefert422(): void
    {
        $client = self::createClient();

        $this->anfrage($client, 'GET', self::PFAD . '?limit=101');

        $this->assertValidationProblemForField($client, 'limit');
    }

    public function testVerkaufteWareInListeUndDetailMitBestellungIdOhneCustomerDaten(): void
    {
        $client = self::createClient();
        $customer = CustomerFactory::createOne();
        $bestellung = BestellungFactory::new()->fuer($customer)->bestellt()->create();
        $ware = WareFactory::new()->verkauft($bestellung, new \DateTimeImmutable('2026-05-05 12:00:00'))->create();
        $id = $ware->getId()->toRfc4122();

        $detail = $this->anfrage($client, 'GET', self::PFAD . '/' . $id);
        $roh = (string) $client->getResponse()->getContent();

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        self::assertTrue($detail['verkauft']);
        self::assertSame('2026-05-05T12:00:00+00:00', $detail['verkauftAm']);
        self::assertSame($bestellung->getId()->toRfc4122(), $detail['bestellungId']);
        self::assertArrayNotHasKey('kaeufer', $detail);
        self::assertStringNotContainsString($customer->getEmail(), $roh);
        self::assertStringNotContainsString($customer->getId()->toRfc4122(), $roh);

        $liste = $this->anfrage($client, 'GET', self::PFAD . '?verkauft=true');
        self::assertIsArray($liste['items']);
        $item = $liste['items'][0];
        self::assertIsArray($item);
        self::assertTrue($item['verkauft']);
        self::assertSame($bestellung->getId()->toRfc4122(), $item['bestellungId']);
        self::assertStringNotContainsString($customer->getEmail(), (string) $client->getResponse()->getContent());
    }

    public function testDetailZeigtAktiveSperreMitLockedUntilUndLockedBestellungId(): void
    {
        self::mockTime('2026-06-15 10:00:00');
        $client = self::createClient();
        $bestellung = BestellungFactory::new()->create();
        $ware = WareFactory::new()->gesperrt($bestellung)->create();

        $detail = $this->anfrage($client, 'GET', self::PFAD . '/' . $ware->getId()->toRfc4122());

        self::assertTrue($detail['locked']);
        self::assertSame('2026-06-15T11:00:00+00:00', $detail['lockedUntil']);
        self::assertSame($bestellung->getId()->toRfc4122(), $detail['lockedBestellungId']);
        self::assertNull($detail['bestellungId']);
    }

    public function testAbgelaufeneSperreIstNichtLockedUndOhneSperrdaten(): void
    {
        self::mockTime('2026-06-15 10:00:00');
        $client = self::createClient();
        $ware = WareFactory::new()->gesperrt(null, new \DateTimeImmutable('2026-06-15 09:59:59'))->create();
        $id = $ware->getId()->toRfc4122();

        $detail = $this->anfrage($client, 'GET', self::PFAD . '/' . $id);

        self::assertFalse($detail['locked']);
        self::assertNull($detail['lockedUntil']);
        self::assertNull($detail['lockedBestellungId']);

        $liste = $this->anfrage($client, 'GET', self::PFAD);
        self::assertIsArray($liste['items']);
        self::assertIsArray($liste['items'][0]);
        self::assertFalse($liste['items'][0]['locked']);
        self::assertNull($liste['items'][0]['lockedBestellungId']);
    }

    public function testSperreEndetGenauZumLockedUntilZeitpunkt(): void
    {
        self::mockTime('2026-06-15 10:00:00');
        $client = self::createClient();
        $ware = WareFactory::new()->gesperrt(null, new \DateTimeImmutable('2026-06-15 10:00:00'))->create();

        $detail = $this->anfrage($client, 'GET', self::PFAD . '/' . $ware->getId()->toRfc4122());

        self::assertFalse($detail['locked']);
        self::assertNull($detail['lockedBestellungId']);
    }

    public function testDetailUnbekannteWareLiefert404(): void
    {
        $client = self::createClient();

        $this->anfrage($client, 'GET', self::PFAD . '/' . Uuid::v7()->toRfc4122());

        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

    /**
     * @return iterable<string, array{string, string, string|null}> Fall, Feld mit Fehler, erwartete Meldung
     */
    public static function ungueltigeEingaben(): iterable
    {
        yield 'Version fehlt' => ['versionId fehlt', 'versionId', null];
        yield 'Farbe fehlt' => ['farbeId fehlt', 'farbeId', null];
        yield 'Zustand fehlt' => ['zustand fehlt', 'zustand', null];
        yield 'Preis fehlt' => ['preis fehlt', 'preis', null];
        yield 'Beschreibung leer' => ['beschreibung leer', 'beschreibung', null];
        yield 'Preis negativ' => ['preis negativ', 'preis', null];
        yield 'Preis über Maximum' => ['preis über Maximum', 'preis', null];
        yield 'Zustand ungültig' => ['zustand ungültig', 'zustand', null];
        yield 'Eigenschaft fremder Warentyp' => [
            'eigenschaft fremder warentyp',
            'eigenschaftswerte[1].eigenschaftId',
            null,
        ];
        yield 'Text bei Ganzzahl' => ['text bei ganzzahl', 'eigenschaftswerte[0].wert', null];
        yield 'Pflicht-Eigenschaft fehlt' => ['pflicht fehlt', 'eigenschaftswerte', null];
        yield 'Leerer Text' => ['leerer text', 'eigenschaftswerte[1].wert', null];
        yield 'Wert über Int32' => ['wert über int32', 'eigenschaftswerte[0].wert', null];
        yield 'Wert unter Int32' => ['wert unter int32', 'eigenschaftswerte[0].wert', null];
        yield 'Eigenschaft unbekannt' => [
            'eigenschaft unbekannt',
            'eigenschaftswerte[1].eigenschaftId',
            self::UNBEKANNT_MELDUNG,
        ];
        yield 'Eigenschaft gelöscht' => [
            'eigenschaft gelöscht',
            'eigenschaftswerte[1].eigenschaftId',
            self::UNBEKANNT_MELDUNG,
        ];
        yield 'Eigenschaft doppelt' => ['eigenschaft doppelt', 'eigenschaftswerte[1].eigenschaftId', null];
        yield 'Farbe gelöscht' => ['farbe gelöscht', 'farbeId', self::UNBEKANNT_MELDUNG];
        yield 'Farbe unbekannt' => ['farbe unbekannt', 'farbeId', self::UNBEKANNT_MELDUNG];
        yield 'Version gelöscht' => ['version gelöscht', 'versionId', self::UNBEKANNT_MELDUNG];
        yield 'Modell der Version gelöscht' => ['modell gelöscht', 'versionId', self::UNBEKANNT_MELDUNG];
        yield 'revision beim Anlegen' => ['revision bei post', 'revision', null];
        yield 'unbekanntes Feld' => ['unbekanntes feld', 'foo', null];
    }

    #[DataProvider('ungueltigeEingaben')]
    public function testAnlegenUngueltigeEingabeLiefert422AmFeld(string $fall, string $feld, ?string $meldung): void
    {
        $client = self::createClient();
        $kontext = $this->kontext();

        $this->anfrage($client, 'POST', self::PFAD, $this->payloadFuer($fall, $kontext));

        $meldungen = $this->assertValidationProblemForField($client, $feld);
        if ($meldung !== null) {
            self::assertSame([$meldung], $meldungen[$feld]);
        }
        self::assertSame(0, $this->anzahlWaren());
    }

    /**
     * @return iterable<string, array{string, mixed}>
     */
    public static function verboteneFelder(): iterable
    {
        yield 'locked' => ['locked', true];
        yield 'verkauft' => ['verkauft', true];
        yield 'verkauftAm' => ['verkauftAm', '2026-01-01T00:00:00+00:00'];
        yield 'lockedUntil' => ['lockedUntil', '2030-01-01T00:00:00+00:00'];
        yield 'lockedBestellungId' => ['lockedBestellungId', '0190a0a0-0000-7000-8000-000000000001'];
        yield 'bestellungId' => ['bestellungId', '0190a0a0-0000-7000-8000-000000000001'];
        yield 'kaeufer' => ['kaeufer', '0190a0a0-0000-7000-8000-000000000001'];
    }

    #[DataProvider('verboteneFelder')]
    public function testVerboteneFelderLiefern422UndWareUnveraendert(string $feld, mixed $wert): void
    {
        $client = self::createClient();
        $ware = WareFactory::createOne(['preis' => 1000]);
        $id = $ware->getId()->toRfc4122();
        $payload = $this->putPayload($ware->getVersion(), $ware->getFarbe(), 1);
        $payload['preis'] = 5;
        $payload[$feld] = $wert;
        $vorher = $this->anfrage($client, 'GET', self::PFAD . '/' . $id);

        $this->anfrage($client, 'PUT', self::PFAD . '/' . $id, $payload);

        $meldungen = $this->assertValidationProblemForField($client, $feld);
        self::assertSame(['Dieses Feld ist nicht erlaubt.'], $meldungen[$feld]);
        self::assertSame($vorher, $this->anfrage($client, 'GET', self::PFAD . '/' . $id));
    }

    public function testVerboteneFelderBeimAnlegenLiefern422(): void
    {
        $client = self::createClient();
        $kontext = $this->kontext();
        $payload = $this->payloadFuer('gültig', $kontext);
        $payload['locked'] = true;

        $this->anfrage($client, 'POST', self::PFAD, $payload);

        $this->assertValidationProblemForField($client, 'locked');
        self::assertSame(0, $this->anzahlWaren());
    }

    public function testAendernErsetztFelderUndEigenschaftswerteKomplett(): void
    {
        self::mockTime('2026-06-15 10:00:00');
        $client = self::createClient();
        $kontext = $this->kontext();
        $ware = WareFactory::new([
            'version' => $kontext['version'],
            'farbe' => $kontext['farbe'],
            'preis' => 1000,
            'beschreibung' => 'alt',
            'eingestelltAm' => new \DateTimeImmutable('2026-01-01'),
        ])
            ->mitEigenschaftswert($kontext['speicher'], 128)
            ->mitEigenschaftswert($kontext['code'], 'abc')
            ->create();
        $neueFarbe = FarbeFactory::createOne(['name' => 'Silber']);
        $neueVersion = VersionFactory::createOne([
            'name' => 'Neu',
            'modell' => ModellFactory::createOne([
                'hersteller' => $kontext['version']->getModell()->getHersteller(),
                'warentyp' => $kontext['warentyp'],
            ]),
        ]);
        $id = $ware->getId()->toRfc4122();

        $body = $this->anfrage($client, 'PUT', self::PFAD . '/' . $id, [
            'versionId' => $neueVersion->getId()->toRfc4122(),
            'farbeId' => $neueFarbe->getId()->toRfc4122(),
            'zustand' => 'defekt',
            'preis' => 0,
            'beschreibung' => 'neu beschrieben',
            'eigenschaftswerte' => [['eigenschaftId' => $kontext['speicher']->getId()->toRfc4122(), 'wert' => 512]],
            'revision' => 1,
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        self::assertSame(2, $body['revision']);
        self::assertSame(self::JETZT, $body['geaendertAm']);
        self::assertSame('2026-01-01T00:00:00+00:00', $body['eingestelltAm']);
        self::assertSame('defekt', $body['zustand']);
        self::assertSame(0, $body['preis']);
        self::assertSame('neu beschrieben', $body['beschreibung']);
        self::assertSame('Neu', $this->feld($body['version'], 'name'));
        self::assertSame('Silber', $this->feld($body['farbe'], 'name'));
        self::assertSame(
            [[
                'eigenschaftId' => $kontext['speicher']->getId()->toRfc4122(),
                'name' => 'Speicher',
                'wert' => 512,
                'einheit' => 'GB',
            ]],
            $body['eigenschaftswerte'],
        );
        self::assertSame($body, $this->anfrage($client, 'GET', self::PFAD . '/' . $id));
    }

    public function testAendernMitUnveraendertGeloeschterFarbeUndVersionErlaubt(): void
    {
        $client = self::createClient();
        $kontext = $this->kontext();
        $ware = WareFactory::createOne(['version' => $kontext['version'], 'farbe' => $kontext['farbe']]);
        $kontext['farbe']->loeschen(new \DateTimeImmutable('2026-02-01'));
        $kontext['version']->loeschen(new \DateTimeImmutable('2026-02-01'));
        $this->entityManager()->flush();
        $payload = $this->putPayload($kontext['version'], $kontext['farbe'], 1);
        $payload['eigenschaftswerte'] = [['eigenschaftId' => $kontext['speicher']->getId()->toRfc4122(), 'wert' => 64]];

        $body = $this->anfrage($client, 'PUT', self::PFAD . '/' . $ware->getId()->toRfc4122(), $payload);

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        self::assertSame(2, $body['revision']);
    }

    public function testAendernBehaeltWertEinerGeloeschtenEigenschaft(): void
    {
        $client = self::createClient();
        $kontext = $this->kontext();
        $ware = WareFactory::new(['version' => $kontext['version'], 'farbe' => $kontext['farbe']])
            ->mitEigenschaftswert($kontext['speicher'], 64)
            ->mitEigenschaftswert($kontext['code'], 'abc')
            ->create();
        $kontext['code']->loeschen(new \DateTimeImmutable('2026-02-01'));
        $this->entityManager()->flush();
        $payload = $this->putPayload($kontext['version'], $kontext['farbe'], 1);
        $payload['eigenschaftswerte'] = [
            ['eigenschaftId' => $kontext['speicher']->getId()->toRfc4122(), 'wert' => 64],
            ['eigenschaftId' => $kontext['code']->getId()->toRfc4122(), 'wert' => 'xyz'],
        ];

        $body = $this->anfrage($client, 'PUT', self::PFAD . '/' . $ware->getId()->toRfc4122(), $payload);

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        self::assertIsArray($body['eigenschaftswerte']);
        self::assertCount(2, $body['eigenschaftswerte']);
    }

    public function testAendernOhneRevisionLiefert422(): void
    {
        $client = self::createClient();
        $ware = WareFactory::createOne();
        $payload = $this->putPayload($ware->getVersion(), $ware->getFarbe(), null);

        $this->anfrage($client, 'PUT', self::PFAD . '/' . $ware->getId()->toRfc4122(), $payload);

        $this->assertValidationProblemForField($client, 'revision');
    }

    public function testAendernMitVeralteterRevisionLiefert409(): void
    {
        $client = self::createClient();
        $ware = WareFactory::createOne(['preis' => 1000]);
        $id = $ware->getId()->toRfc4122();
        $payload = $this->putPayload($ware->getVersion(), $ware->getFarbe(), 1);
        $payload['preis'] = 2000;
        $this->anfrage($client, 'PUT', self::PFAD . '/' . $id, $payload);
        self::assertResponseStatusCodeSame(Response::HTTP_OK);

        // Zweiter Schreiber mit der inzwischen veralteten Revision 1.
        $payload['preis'] = 3000;
        $this->anfrage($client, 'PUT', self::PFAD . '/' . $id, $payload);

        $this->assertProblem($client, Response::HTTP_CONFLICT, '/problems/revision-conflict');
        self::assertSame(2000, $this->anfrage($client, 'GET', self::PFAD . '/' . $id)['preis']);
    }

    public function testAendernVerkaufterWareLiefert409(): void
    {
        $client = self::createClient();
        $ware = WareFactory::new(['preis' => 1000])->verkauft()->create();
        $id = $ware->getId()->toRfc4122();
        $payload = $this->putPayload($ware->getVersion(), $ware->getFarbe(), 1);
        $payload['preis'] = 5;

        $this->anfrage($client, 'PUT', self::PFAD . '/' . $id, $payload);

        $this->assertProblem($client, Response::HTTP_CONFLICT, '/problems/ware-verkauft');
        self::assertSame(1000, $this->anfrage($client, 'GET', self::PFAD . '/' . $id)['preis']);
    }

    public function testLoeschenVerkaufterWareLiefert409(): void
    {
        $client = self::createClient();
        $ware = WareFactory::new()->verkauft()->create();
        $id = $ware->getId()->toRfc4122();

        $this->anfrage($client, 'DELETE', self::PFAD . '/' . $id);

        $this->assertProblem($client, Response::HTTP_CONFLICT, '/problems/ware-verkauft');
        self::assertNull($this->anfrage($client, 'GET', self::PFAD . '/' . $id)['geloeschtAm']);
    }

    public function testGesperrteWareMitGeaendertemPreisLiefert409UndBleibtUnveraendert(): void
    {
        self::mockTime('2026-06-15 10:00:00');
        $client = self::createClient();
        $bis = new \DateTimeImmutable('2026-06-15 10:30:00');
        $ware = WareFactory::new(['preis' => 1000])->gesperrt(null, $bis)->create();
        $id = $ware->getId()->toRfc4122();
        $payload = $this->putPayload($ware->getVersion(), $ware->getFarbe(), 1);
        $payload['preis'] = 2000;

        $this->anfrage($client, 'PUT', self::PFAD . '/' . $id, $payload);

        $problem = $this->assertProblem($client, Response::HTTP_CONFLICT, '/problems/ware-gesperrt');
        self::assertIsString($problem['detail'] ?? null);
        self::assertStringContainsString('Preis', $problem['detail']);
        self::assertStringContainsString('2026-06-15T10:30:00+00:00', $problem['detail']);
        self::assertStringNotContainsString('freigeben', $problem['detail']);
        $detail = $this->anfrage($client, 'GET', self::PFAD . '/' . $id);
        self::assertSame(1000, $detail['preis']);
        self::assertSame(1, $detail['revision']);
    }

    public function testGesperrteWareMitGleichemPreisUndAnderenFeldernLiefert200(): void
    {
        self::mockTime('2026-06-15 10:00:00');
        $client = self::createClient();
        $bis = new \DateTimeImmutable('2026-06-15 10:30:00');
        $ware = WareFactory::new(['preis' => 1000])->gesperrt(null, $bis)->create();
        $payload = $this->putPayload($ware->getVersion(), $ware->getFarbe(), 1);
        $payload['beschreibung'] = 'Geänderte Beschreibung';

        $body = $this->anfrage($client, 'PUT', self::PFAD . '/' . $ware->getId()->toRfc4122(), $payload);

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        self::assertTrue($body['locked']);
        self::assertSame('Geänderte Beschreibung', $body['beschreibung']);
    }

    public function testLoeschenGesperrterWareLiefert409UndWareBleibt(): void
    {
        self::mockTime('2026-06-15 10:00:00');
        $client = self::createClient();
        $bis = new \DateTimeImmutable('2026-06-15 10:30:00');
        $ware = WareFactory::new()->gesperrt(null, $bis)->create();
        $id = $ware->getId()->toRfc4122();

        $this->anfrage($client, 'DELETE', self::PFAD . '/' . $id);

        $problem = $this->assertProblem($client, Response::HTTP_CONFLICT, '/problems/ware-gesperrt');
        self::assertIsString($problem['detail'] ?? null);
        self::assertStringContainsString('2026-06-15T10:30:00+00:00', $problem['detail']);
        self::assertStringNotContainsString('freigeben', $problem['detail']);
        self::assertNull($this->anfrage($client, 'GET', self::PFAD . '/' . $id)['geloeschtAm']);
    }

    public function testAbgelaufeneSperreErlaubtPreisaenderungUndLoeschen(): void
    {
        self::mockTime('2026-06-15 10:00:00');
        $client = self::createClient();
        $bis = new \DateTimeImmutable('2026-06-15 10:00:00');
        $ware = WareFactory::new(['preis' => 1000])->gesperrt(null, $bis)->create();
        $id = $ware->getId()->toRfc4122();
        $payload = $this->putPayload($ware->getVersion(), $ware->getFarbe(), 1);
        $payload['preis'] = 2000;

        $body = $this->anfrage($client, 'PUT', self::PFAD . '/' . $id, $payload);
        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        self::assertSame(2000, $body['preis']);

        $this->anfrage($client, 'DELETE', self::PFAD . '/' . $id);
        self::assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);
    }

    public function testLoeschenLiefert204UndDetailZeigtGeloeschtAm(): void
    {
        self::mockTime('2026-06-15 10:00:00');
        $client = self::createClient();
        $ware = WareFactory::createOne();
        $id = $ware->getId()->toRfc4122();

        $this->anfrage($client, 'DELETE', self::PFAD . '/' . $id);

        self::assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);
        $detail = $this->anfrage($client, 'GET', self::PFAD . '/' . $id);
        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        self::assertSame(self::JETZT, $detail['geloeschtAm']);
        self::assertSame([], $this->ids($this->anfrage($client, 'GET', self::PFAD)));
        self::assertSame([$id], $this->ids($this->anfrage($client, 'GET', self::PFAD . '?geloescht=true')));
    }

    public function testPutUndDeleteAufGeloeschteOderUnbekannteWareLiefern404(): void
    {
        $client = self::createClient();
        $geloescht = WareFactory::new()->geloescht()->create();
        $payload = $this->putPayload($geloescht->getVersion(), $geloescht->getFarbe(), 1);

        foreach ([$geloescht->getId()->toRfc4122(), Uuid::v7()->toRfc4122()] as $id) {
            $this->anfrage($client, 'PUT', self::PFAD . '/' . $id, $payload);
            self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);

            $this->anfrage($client, 'DELETE', self::PFAD . '/' . $id);
            self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        }
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function anlegen(KernelBrowser $client, string $ressource, array $payload): string
    {
        $body = $this->anfrage($client, 'POST', '/api/v1/admin/' . $ressource, $payload);
        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
        self::assertIsString($body['id']);

        return $body['id'];
    }

    /**
     * Smartphone-Kontext: Speicher (Ganzzahl, Pflicht), Code (Text), fremder Warentyp mit eigener Eigenschaft.
     *
     * @return array{
     *     warentyp: \App\Entity\Warentyp,
     *     version: Version,
     *     farbe: Farbe,
     *     speicher: Eigenschaft,
     *     code: Eigenschaft,
     *     fremd: Eigenschaft,
     *     geloescht: Eigenschaft,
     *     geloeschteFarbe: Farbe,
     *     geloeschteVersion: Version,
     *     versionGeloeschtesModell: Version
     * }
     */
    private function kontext(): array
    {
        $warentyp = WarentypFactory::createOne(['name' => 'Smartphone']);
        $hersteller = HerstellerFactory::createOne();
        $modell = ModellFactory::createOne(['hersteller' => $hersteller, 'warentyp' => $warentyp]);

        return [
            'warentyp' => $warentyp,
            'version' => VersionFactory::createOne(['name' => '13', 'modell' => $modell]),
            'farbe' => FarbeFactory::createOne(),
            'speicher' => EigenschaftFactory::new(['name' => 'Speicher', 'warentyp' => $warentyp])
                ->ganzzahl('GB')->pflicht()->create(),
            'code' => EigenschaftFactory::createOne(['name' => 'Code', 'warentyp' => $warentyp]),
            'fremd' => EigenschaftFactory::createOne(['name' => 'Fremd']),
            'geloescht' => EigenschaftFactory::new(['name' => 'Alt', 'warentyp' => $warentyp])
                ->geloescht()->create(),
            'geloeschteFarbe' => FarbeFactory::new()->geloescht()->create(),
            'geloeschteVersion' => VersionFactory::new(['modell' => $modell])->geloescht()->create(),
            'versionGeloeschtesModell' => VersionFactory::createOne([
                'modell' => ModellFactory::createOne([
                    'hersteller' => $hersteller,
                    'warentyp' => $warentyp,
                ]),
            ]),
        ];
    }

    /**
     * @param array<string, mixed> $k
     *
     * @return array<string, mixed>
     */
    private function payloadFuer(string $fall, array $k): array
    {
        $speicher = $this->idVon($k['speicher']);
        $code = $this->idVon($k['code']);
        $payload = [
            'versionId' => $this->idVon($k['version']),
            'farbeId' => $this->idVon($k['farbe']),
            'zustand' => 'gut',
            'preis' => 1000,
            'beschreibung' => 'Beschreibung',
            'eigenschaftswerte' => [['eigenschaftId' => $speicher, 'wert' => 64]],
        ];
        $mitZweitem = static fn (array $zweiter): array => [
            ...$payload,
            'eigenschaftswerte' => [['eigenschaftId' => $speicher, 'wert' => 64], $zweiter],
        ];

        return match ($fall) {
            'gültig' => $payload,
            'versionId fehlt' => array_diff_key($payload, ['versionId' => 1]),
            'farbeId fehlt' => array_diff_key($payload, ['farbeId' => 1]),
            'zustand fehlt' => array_diff_key($payload, ['zustand' => 1]),
            'preis fehlt' => array_diff_key($payload, ['preis' => 1]),
            'beschreibung leer' => [...$payload, 'beschreibung' => '   '],
            'preis negativ' => [...$payload, 'preis' => -1],
            'preis über Maximum' => [...$payload, 'preis' => 100_000_001],
            'zustand ungültig' => [...$payload, 'zustand' => 'kaputt'],
            'eigenschaft fremder warentyp' => $mitZweitem(
                ['eigenschaftId' => $this->idVon($k['fremd']), 'wert' => 'x'],
            ),
            'text bei ganzzahl' => [
                ...$payload,
                'eigenschaftswerte' => [['eigenschaftId' => $speicher, 'wert' => '256']],
            ],
            'pflicht fehlt' => [...$payload, 'eigenschaftswerte' => [['eigenschaftId' => $code, 'wert' => 'x']]],
            'leerer text' => $mitZweitem(['eigenschaftId' => $code, 'wert' => '   ']),
            'wert über int32' => [
                ...$payload,
                'eigenschaftswerte' => [['eigenschaftId' => $speicher, 'wert' => 2147483648]],
            ],
            'wert unter int32' => [
                ...$payload,
                'eigenschaftswerte' => [['eigenschaftId' => $speicher, 'wert' => -2147483649]],
            ],
            'eigenschaft unbekannt' => $mitZweitem(['eigenschaftId' => Uuid::v7()->toRfc4122(), 'wert' => 'x']),
            'eigenschaft gelöscht' => $mitZweitem(['eigenschaftId' => $this->idVon($k['geloescht']), 'wert' => 'x']),
            'eigenschaft doppelt' => $mitZweitem(['eigenschaftId' => $speicher, 'wert' => 128]),
            'farbe gelöscht' => [...$payload, 'farbeId' => $this->idVon($k['geloeschteFarbe'])],
            'farbe unbekannt' => [...$payload, 'farbeId' => Uuid::v7()->toRfc4122()],
            'version gelöscht' => [...$payload, 'versionId' => $this->idVon($k['geloeschteVersion'])],
            'modell gelöscht' => $this->mitGeloeschtemModell($payload, $k),
            'revision bei post' => [...$payload, 'revision' => 1],
            'unbekanntes feld' => [...$payload, 'foo' => 'bar'],
            default => throw new \InvalidArgumentException('Unbekannter Fall: ' . $fall),
        };
    }

    /**
     * @param array<string, mixed> $payload
     * @param array<string, mixed> $k
     *
     * @return array<string, mixed>
     */
    private function mitGeloeschtemModell(array $payload, array $k): array
    {
        $version = $k['versionGeloeschtesModell'];
        self::assertInstanceOf(Version::class, $version);
        $version->getModell()->loeschen(new \DateTimeImmutable('2026-02-01'));
        $this->entityManager()->flush();

        return [...$payload, 'versionId' => $version->getId()->toRfc4122()];
    }

    private function idVon(mixed $entity): string
    {
        self::assertIsObject($entity);
        self::assertTrue(method_exists($entity, 'getId'));
        $id = $entity->getId();
        self::assertInstanceOf(Uuid::class, $id);

        return $id->toRfc4122();
    }

    /**
     * @return array<string, mixed>
     */
    private function putPayload(Version $version, Farbe $farbe, ?int $revision): array
    {
        $payload = [
            'versionId' => $version->getId()->toRfc4122(),
            'farbeId' => $farbe->getId()->toRfc4122(),
            'zustand' => 'gut',
            'preis' => 1000,
            'beschreibung' => 'Beschreibung',
            'eigenschaftswerte' => [],
        ];
        if ($revision !== null) {
            $payload['revision'] = $revision;
        }

        return $payload;
    }

    /**
     * @param array<string, mixed> $seite
     *
     * @return list<string>
     */
    private function ids(array $seite): array
    {
        self::assertIsArray($seite['items']);
        $ids = [];
        foreach ($seite['items'] as $item) {
            self::assertIsArray($item);
            self::assertIsString($item['id']);
            $ids[] = $item['id'];
        }

        return $ids;
    }

    private function feld(mixed $objekt, string $name): mixed
    {
        self::assertIsArray($objekt);

        return $objekt[$name];
    }

    private function anzahlWaren(): int
    {
        return $this->entityManager()->getRepository(Ware::class)->count([]);
    }

    private function entityManager(): EntityManagerInterface
    {
        $em = self::getContainer()->get('doctrine.orm.entity_manager');
        self::assertInstanceOf(EntityManagerInterface::class, $em);

        return $em;
    }
}
