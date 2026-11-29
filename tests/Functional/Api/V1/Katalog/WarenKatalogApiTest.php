<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api\V1\Katalog;

use App\Entity\Ware;
use App\Tests\Factory\EigenschaftFactory;
use App\Tests\Factory\FarbeFactory;
use App\Tests\Factory\HerstellerFactory;
use App\Tests\Factory\ModellFactory;
use App\Tests\Factory\VersionFactory;
use App\Tests\Factory\WareFactory;
use App\Tests\Factory\WarentypFactory;
use App\Tests\Support\AdminAuthenticatedClientTrait;
use App\Tests\Support\ProblemDetailsAssertionsTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Uid\Uuid;

use function Zenstruck\Foundry\Persistence\save;

final class WarenKatalogApiTest extends WebTestCase
{
    use AdminAuthenticatedClientTrait;
    use ClockSensitiveTrait;
    use ProblemDetailsAssertionsTrait;

    private const array INTERNE_FELDER = [
        'kaeufer',
        'bestellungId',
        'lockedUntil',
        'lockedBestellungId',
        'verkauftAm',
        'revision',
        'geaendertAm',
        'geloeschtAm',
    ];

    public function testListeOhneTokenLiefert200MitSeite(): void
    {
        $client = self::createClient();
        WareFactory::createOne();

        $client->request('GET', '/api/v1/waren');

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        $body = $this->decodeJsonResponse($client);
        self::assertSame(['items', 'page', 'limit', 'total'], array_keys($body));
        self::assertSame([1, 20, 1], [$body['page'], $body['limit'], $body['total']]);
    }

    public function testListeStandardlimit20(): void
    {
        $client = self::createClient();
        WareFactory::createMany(21);

        $client->request('GET', '/api/v1/waren');

        $body = $this->decodeJsonResponse($client);
        self::assertIsArray($body['items']);
        self::assertCount(20, $body['items']);
        self::assertSame(21, $body['total']);
    }

    public function testListeOhneVerkaufteWare(): void
    {
        $client = self::createClient();
        $frei = WareFactory::createOne();
        WareFactory::new()->verkauft()->create();

        $client->request('GET', '/api/v1/waren');

        self::assertSame([$this->id($frei)], $this->ids($this->decodeJsonResponse($client)));
    }

    public function testListeOhneGeloeschteWare(): void
    {
        $client = self::createClient();
        $frei = WareFactory::createOne();
        WareFactory::new()->geloescht()->create();

        $client->request('GET', '/api/v1/waren');

        self::assertSame([$this->id($frei)], $this->ids($this->decodeJsonResponse($client)));
    }

    public function testListeEnthaeltGesperrteWareMitLockedTrue(): void
    {
        $client = self::createClient();
        $ware = WareFactory::new()->gesperrt()->create();

        $client->request('GET', '/api/v1/waren');

        $body = $this->decodeJsonResponse($client);
        self::assertSame([$this->id($ware)], $this->ids($body));
        self::assertIsArray($body['items']);
        self::assertIsArray($body['items'][0]);
        self::assertTrue($body['items'][0]['locked']);
    }

    public function testAbgelaufeneSperreIstImKatalogNichtLocked(): void
    {
        self::mockTime('2026-06-15 10:00:00');
        $client = self::createClient();
        WareFactory::new()->gesperrt(null, new \DateTimeImmutable('2026-06-15 10:00:00'))->create();
        $aktiv = WareFactory::new()->gesperrt(null, new \DateTimeImmutable('2026-06-15 10:00:01'))->create();

        $client->request('GET', '/api/v1/waren');

        $body = $this->decodeJsonResponse($client);
        self::assertIsArray($body['items']);
        $locked = [];
        foreach ($body['items'] as $item) {
            self::assertIsArray($item);
            $locked[(string) $item['id']] = $item['locked'];
        }
        self::assertSame(1, \count(array_filter($locked)));
        self::assertTrue($locked[$this->id($aktiv)]);
    }

    public function testKatalogZeigtKeineSperrOderBestellIdsBeiGesperrterUndVerkaufterWare(): void
    {
        $client = self::createClient();
        $gesperrt = WareFactory::new()->gesperrt()->create();
        WareFactory::new()->verkauft()->create();

        $client->request('GET', '/api/v1/waren');
        $liste = (string) $client->getResponse()->getContent();
        $client->request('GET', '/api/v1/waren/' . $this->id($gesperrt));
        $detail = $this->decodeJsonResponse($client);

        foreach (['lockedUntil', 'lockedBestellungId', 'bestellungId', 'lockedBy', 'bestellung'] as $feld) {
            self::assertStringNotContainsString('"' . $feld . '"', $liste);
            self::assertArrayNotHasKey($feld, $detail);
        }
        self::assertTrue($detail['locked']);
    }

    public function testListeEnthaeltWareMitGeloeschtemStammdatum(): void
    {
        $client = self::createClient();
        $farbe = FarbeFactory::createOne(['name' => 'Weg']);
        $ware = WareFactory::createOne(['farbe' => $farbe]);
        $farbe->loeschen(new \DateTimeImmutable('2026-01-01'));
        save($farbe);

        $client->request('GET', '/api/v1/waren');

        $body = $this->decodeJsonResponse($client);
        self::assertSame([$this->id($ware)], $this->ids($body));
        self::assertIsArray($body['items']);
        self::assertIsArray($body['items'][0]);
        self::assertSame('Weg', $body['items'][0]['farbe']['name'] ?? null);
    }

    public function testDetailLiefertAlleFelderInklEigenschaften(): void
    {
        $client = self::createClient();
        $warentyp = WarentypFactory::createOne(['name' => 'Handy']);
        $hersteller = HerstellerFactory::createOne(['name' => 'Acme']);
        $modell = ModellFactory::createOne(['name' => 'X1', 'hersteller' => $hersteller, 'warentyp' => $warentyp]);
        $version = VersionFactory::createOne(['name' => 'Pro', 'modell' => $modell]);
        $farbe = FarbeFactory::createOne(['name' => 'Rot']);
        $speicher = EigenschaftFactory::new()->ganzzahl('GB')->create(['name' => 'Speicher', 'warentyp' => $warentyp]);
        $marke = EigenschaftFactory::createOne(['name' => 'Anschluss', 'warentyp' => $warentyp]);
        $ware = WareFactory::new()
            ->mitEigenschaftswert($speicher, 128)
            ->mitEigenschaftswert($marke, 'USB-C')
            ->create(['version' => $version, 'farbe' => $farbe, 'preis' => 4999, 'beschreibung' => 'Gut erhalten']);

        $client->request('GET', '/api/v1/waren/' . $this->id($ware));

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        $body = $this->decodeJsonResponse($client);
        self::assertEqualsCanonicalizing(
            ['id', 'warentyp', 'hersteller', 'modell', 'version', 'farbe', 'zustand', 'preis', 'beschreibung',
                'eingestelltAm', 'locked', 'verkauft', 'eigenschaftswerte'],
            array_keys($body),
        );
        self::assertSame($this->id($ware), $body['id']);
        self::assertSame(['id' => $warentyp->getId()->toRfc4122(), 'name' => 'Handy'], $body['warentyp']);
        self::assertSame(['id' => $hersteller->getId()->toRfc4122(), 'name' => 'Acme'], $body['hersteller']);
        self::assertSame(['id' => $modell->getId()->toRfc4122(), 'name' => 'X1'], $body['modell']);
        self::assertSame(['id' => $version->getId()->toRfc4122(), 'name' => 'Pro'], $body['version']);
        self::assertSame(['id' => $farbe->getId()->toRfc4122(), 'name' => 'Rot'], $body['farbe']);
        self::assertSame($ware->getZustand()->value, $body['zustand']);
        self::assertSame(4999, $body['preis']);
        self::assertSame('Gut erhalten', $body['beschreibung']);
        self::assertSame($ware->getEingestelltAm()->format(\DATE_ATOM), $body['eingestelltAm']);
        self::assertFalse($body['locked']);
        self::assertFalse($body['verkauft']);
        self::assertSame([
            [
                'eigenschaftId' => $marke->getId()->toRfc4122(),
                'name' => 'Anschluss',
                'wert' => 'USB-C',
                'einheit' => null,
            ],
            [
                'eigenschaftId' => $speicher->getId()->toRfc4122(),
                'name' => 'Speicher',
                'wert' => 128,
                'einheit' => 'GB',
            ],
        ], $body['eigenschaftswerte']);
    }

    public function testDetailEnthaeltWertGeloeschterEigenschaft(): void
    {
        $client = self::createClient();
        $eigenschaft = EigenschaftFactory::createOne(['name' => 'Alt']);
        $ware = WareFactory::new()->mitEigenschaftswert($eigenschaft, 'bleibt')->create();
        $eigenschaft->loeschen(new \DateTimeImmutable('2026-01-01'));
        save($eigenschaft);

        $client->request('GET', '/api/v1/waren/' . $this->id($ware));

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        $body = $this->decodeJsonResponse($client);
        self::assertIsArray($body['eigenschaftswerte']);
        self::assertIsArray($body['eigenschaftswerte'][0]);
        self::assertSame('bleibt', $body['eigenschaftswerte'][0]['wert']);
        self::assertSame('Alt', $body['eigenschaftswerte'][0]['name']);
    }

    public function testDetailVerkaufteWareLiefert200MitVerkauftTrue(): void
    {
        $client = self::createClient();
        $ware = WareFactory::new()->verkauft()->create();

        $client->request('GET', '/api/v1/waren/' . $this->id($ware));

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        self::assertTrue($this->decodeJsonResponse($client)['verkauft']);
    }

    public function testDetailGeloeschteWareLiefert404Problem(): void
    {
        $client = self::createClient();
        $ware = WareFactory::new()->geloescht()->create();

        $client->request('GET', '/api/v1/waren/' . $this->id($ware));

        $this->assertProblem($client, Response::HTTP_NOT_FOUND, 'about:blank');
    }

    public function testDetailUnbekannteIdLiefert404Problem(): void
    {
        $client = self::createClient();

        $client->request('GET', '/api/v1/waren/' . Uuid::v7()->toRfc4122());

        $this->assertProblem($client, Response::HTTP_NOT_FOUND, 'about:blank');
    }

    public function testDetailMitGeloeschtemStammdatumLiefert200MitStammdatum(): void
    {
        $client = self::createClient();
        $ware = WareFactory::createOne();
        $hersteller = $ware->getHersteller();
        $name = $hersteller->getName();
        $hersteller->loeschen(new \DateTimeImmutable('2026-01-01'));
        save($hersteller);

        $client->request('GET', '/api/v1/waren/' . $this->id($ware));

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        $body = $this->decodeJsonResponse($client);
        self::assertIsArray($body['hersteller']);
        self::assertSame($name, $body['hersteller']['name']);
    }

    public function testAntwortEnthaeltNieInterneFelder(): void
    {
        $client = self::createClient();
        $verkauft = WareFactory::new()->verkauft()->create();
        $frei = WareFactory::createOne();

        $client->request('GET', '/api/v1/waren');
        $liste = $this->decodeJsonResponse($client);
        self::assertIsArray($liste['items']);
        self::assertCount(1, $liste['items']);
        self::assertIsArray($liste['items'][0]);
        $this->assertOhneInterneFelder($liste['items'][0]);

        foreach ([$frei, $verkauft] as $ware) {
            $client->request('GET', '/api/v1/waren/' . $this->id($ware));
            $this->assertOhneInterneFelder($this->decodeJsonResponse($client));
        }
    }

    public function testFilterLiefertNurPassendeWaren(): void
    {
        $client = self::createClient();
        $treffer = WareFactory::createOne();
        WareFactory::createOne();

        foreach (
            [
            'warentyp' => $treffer->getWarentyp()->getId(),
            'hersteller' => $treffer->getHersteller()->getId(),
            'modell' => $treffer->getModell()->getId(),
            'version' => $treffer->getVersion()->getId(),
            ] as $feld => $id
        ) {
            $client->request('GET', '/api/v1/waren?' . $feld . '=' . $id->toRfc4122());

            self::assertSame([$this->id($treffer)], $this->ids($this->decodeJsonResponse($client)), $feld);
        }
    }

    public function testFilterKombinationWirktAlsUnd(): void
    {
        $client = self::createClient();
        $treffer = WareFactory::createOne();
        $andere = WareFactory::createOne();

        $client->request('GET', \sprintf(
            '/api/v1/waren?warentyp=%s&hersteller=%s',
            $treffer->getWarentyp()->getId()->toRfc4122(),
            $andere->getHersteller()->getId()->toRfc4122(),
        ));

        self::assertSame([], $this->ids($this->decodeJsonResponse($client)));

        $client->request('GET', \sprintf(
            '/api/v1/waren?warentyp=%s&hersteller=%s&modell=%s',
            $treffer->getWarentyp()->getId()->toRfc4122(),
            $treffer->getHersteller()->getId()->toRfc4122(),
            $treffer->getModell()->getId()->toRfc4122(),
        ));

        self::assertSame([$this->id($treffer)], $this->ids($this->decodeJsonResponse($client)));
    }

    public function testVersionFilterLiefertAlleVariantenDerVersion(): void
    {
        $client = self::createClient();
        $modell = ModellFactory::createOne();
        $version = VersionFactory::createOne(['modell' => $modell]);
        $andereVersion = VersionFactory::createOne(['modell' => $modell]);
        $januar = new \DateTimeImmutable('2026-01-01');
        $februar = new \DateTimeImmutable('2026-02-01');
        $a = WareFactory::createOne(['version' => $version, 'eingestelltAm' => $januar]);
        $b = WareFactory::createOne(['version' => $version, 'eingestelltAm' => $februar]);
        WareFactory::createOne(['version' => $andereVersion]);

        $client->request('GET', '/api/v1/waren?version=' . $version->getId()->toRfc4122());

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        self::assertSame([$this->id($b), $this->id($a)], $this->ids($this->decodeJsonResponse($client)));
    }

    public function testVersionFilterOhneVerkaufteUndGeloeschteMitGesperrterLockedTrue(): void
    {
        $client = self::createClient();
        $version = VersionFactory::createOne();
        $januar = new \DateTimeImmutable('2026-01-01');
        $februar = new \DateTimeImmutable('2026-02-01');
        $aktiv = WareFactory::createOne(['version' => $version, 'eingestelltAm' => $januar]);
        $gesperrt = WareFactory::new()->gesperrt()->create(['version' => $version, 'eingestelltAm' => $februar]);
        WareFactory::new()->verkauft()->create(['version' => $version]);
        WareFactory::new()->geloescht()->create(['version' => $version]);

        $client->request('GET', '/api/v1/waren?version=' . $version->getId()->toRfc4122());

        $body = $this->decodeJsonResponse($client);
        self::assertSame([$this->id($gesperrt), $this->id($aktiv)], $this->ids($body));
        self::assertIsArray($body['items']);
        self::assertIsArray($body['items'][0]);
        self::assertIsArray($body['items'][1]);
        self::assertTrue($body['items'][0]['locked']);
        self::assertFalse($body['items'][1]['locked']);
    }

    public function testVersionUndModellWirkenAlsSchnittmenge(): void
    {
        $client = self::createClient();
        $treffer = WareFactory::createOne();
        $fremd = WareFactory::createOne();
        $versionId = $treffer->getVersion()->getId()->toRfc4122();

        $client->request('GET', \sprintf(
            '/api/v1/waren?version=%s&modell=%s',
            $versionId,
            $treffer->getModell()->getId()->toRfc4122(),
        ));
        self::assertSame([$this->id($treffer)], $this->ids($this->decodeJsonResponse($client)));

        $client->request('GET', \sprintf(
            '/api/v1/waren?version=%s&modell=%s',
            $versionId,
            $fremd->getModell()->getId()->toRfc4122(),
        ));
        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        self::assertSame([], $this->ids($this->decodeJsonResponse($client)));
    }

    public function testVersionFilterMitSortierungUndPagination(): void
    {
        $client = self::createClient();
        $version = VersionFactory::createOne();
        $teuer = WareFactory::createOne(['version' => $version, 'preis' => 300]);
        WareFactory::createOne(['version' => $version, 'preis' => 100]);
        WareFactory::createOne(['version' => $version, 'preis' => 200]);
        WareFactory::createOne(['preis' => 50]);

        $versionId = $version->getId()->toRfc4122();

        $client->request('GET', '/api/v1/waren?sort=preis_asc&limit=2&page=2&version=' . $versionId);

        $body = $this->decodeJsonResponse($client);
        self::assertSame([$this->id($teuer)], $this->ids($body));
        self::assertSame([3, 2, 2], [$body['total'], $body['page'], $body['limit']]);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function filterFelder(): iterable
    {
        yield 'warentyp' => ['warentyp'];
        yield 'hersteller' => ['hersteller'];
        yield 'modell' => ['modell'];
        yield 'version' => ['version'];
    }

    #[DataProvider('filterFelder')]
    public function testUnbekannteFilterUuidLiefertLeereListe(string $feld): void
    {
        $client = self::createClient();
        WareFactory::createOne();

        $client->request('GET', '/api/v1/waren?' . $feld . '=' . Uuid::v7()->toRfc4122());

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        $body = $this->decodeJsonResponse($client);
        self::assertSame([], $body['items']);
        self::assertSame(0, $body['total']);
    }

    public function testUnbekannterParameterWirdIgnoriert(): void
    {
        $client = self::createClient();
        $ware = WareFactory::createOne();

        $client->request('GET', '/api/v1/waren?foo=bar&verkauft=true');

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        self::assertSame([$this->id($ware)], $this->ids($this->decodeJsonResponse($client)));
    }

    public function testSortierungPreisAsc(): void
    {
        $client = self::createClient();
        [$a, $b, $c] = [
            WareFactory::createOne(['preis' => 300]),
            WareFactory::createOne(['preis' => 100]),
            WareFactory::createOne(['preis' => 200]),
        ];

        $client->request('GET', '/api/v1/waren?sort=preis_asc');

        self::assertSame([$this->id($b), $this->id($c), $this->id($a)], $this->ids($this->decodeJsonResponse($client)));
    }

    public function testSortierungPreisDesc(): void
    {
        $client = self::createClient();
        [$a, $b, $c] = [
            WareFactory::createOne(['preis' => 300]),
            WareFactory::createOne(['preis' => 100]),
            WareFactory::createOne(['preis' => 200]),
        ];

        $client->request('GET', '/api/v1/waren?sort=preis_desc');

        self::assertSame([$this->id($a), $this->id($c), $this->id($b)], $this->ids($this->decodeJsonResponse($client)));
    }

    public function testStandardsortierungNeuesteZuerst(): void
    {
        $client = self::createClient();
        $alt = WareFactory::createOne(['eingestelltAm' => new \DateTimeImmutable('2026-01-01')]);
        $neu = WareFactory::createOne(['eingestelltAm' => new \DateTimeImmutable('2026-02-01')]);

        $client->request('GET', '/api/v1/waren');

        self::assertSame([$this->id($neu), $this->id($alt)], $this->ids($this->decodeJsonResponse($client)));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function ungueltigeAbfragen(): iterable
    {
        yield 'warentyp' => ['warentyp=abc', 'warentyp'];
        yield 'hersteller' => ['hersteller=1', 'hersteller'];
        yield 'modell' => ['modell=x', 'modell'];
        yield 'version' => ['version=abc', 'version'];
        yield 'sort' => ['sort=name_asc', 'sort'];
    }

    #[DataProvider('ungueltigeAbfragen')]
    public function testUngueltigeAbfrageLiefert422(string $query, string $feld): void
    {
        $client = self::createClient();

        $client->request('GET', '/api/v1/waren?' . $query);

        $this->assertValidationProblemForField($client, $feld);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function ungueltigePagination(): iterable
    {
        yield 'page=0' => ['page=0'];
        yield 'limit=101' => ['limit=101'];
        yield 'limit=0' => ['limit=0'];
        yield 'page=abc' => ['page=abc'];
        yield 'page=1001' => ['page=1001'];
        yield 'page=PHP_INT_MAX' => ['page=9223372036854775807'];
        yield 'page ueber PHP_INT_MAX' => ['page=99999999999999999999'];
    }

    public function testSeiteMaximum1000Liefert200(): void
    {
        $client = self::createClient();

        $client->request('GET', '/api/v1/waren?page=1000');

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        $body = $this->decodeJsonResponse($client);
        self::assertSame([], $body['items']);
    }

    #[DataProvider('ungueltigePagination')]
    public function testUngueltigePaginationLiefert422(string $query): void
    {
        $client = self::createClient();

        $client->request('GET', '/api/v1/waren?' . $query);

        $this->assertProblem($client, Response::HTTP_UNPROCESSABLE_ENTITY, '/problems/validation-failed');
    }

    public function testTokenWirdIgnoriert(): void
    {
        $client = self::createClient();
        $ware = WareFactory::createOne();
        $uris = ['/api/v1/waren', '/api/v1/waren/' . $this->id($ware)];
        $erwartet = [];
        foreach ($uris as $uri) {
            $client->request('GET', $uri);
            self::assertResponseStatusCodeSame(Response::HTTP_OK);
            $erwartet[$uri] = (string) $client->getResponse()->getContent();
        }

        foreach ([$this->adminAccessToken(), 'kein.gueltiges.token'] as $token) {
            foreach ($uris as $uri) {
                $client->request('GET', $uri, server: ['HTTP_AUTHORIZATION' => 'Bearer ' . $token]);

                self::assertResponseStatusCodeSame(Response::HTTP_OK);
                self::assertSame($erwartet[$uri], (string) $client->getResponse()->getContent());
            }
        }
    }

    /**
     * @param array<mixed> $objekt
     */
    private function assertOhneInterneFelder(array $objekt): void
    {
        foreach (self::INTERNE_FELDER as $feld) {
            self::assertArrayNotHasKey($feld, $objekt);
        }
    }

    private function id(Ware $ware): string
    {
        return $ware->getId()->toRfc4122();
    }

    /**
     * @param array<string, mixed> $body
     *
     * @return list<mixed>
     */
    private function ids(array $body): array
    {
        self::assertIsArray($body['items']);

        return array_values(array_map(
            static fn (mixed $item): mixed => \is_array($item) ? $item['id'] : null,
            $body['items'],
        ));
    }
}
