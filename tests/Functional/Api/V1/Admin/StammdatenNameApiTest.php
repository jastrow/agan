<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api\V1\Admin;

use App\Entity\Stammdatum;
use App\Tests\Factory\FarbeFactory;
use App\Tests\Factory\HerstellerFactory;
use App\Tests\Factory\WarentypFactory;
use App\Tests\Support\AdminAuthenticatedClientTrait;
use App\Tests\Support\AuthenticatedClientTrait;
use App\Tests\Support\ProblemDetailsAssertionsTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Uid\Uuid;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * CRUD der Stammdaten, die nur aus einem Namen bestehen (Hersteller, Warentyp, Farbe).
 */
final class StammdatenNameApiTest extends WebTestCase
{
    use AdminAuthenticatedClientTrait;
    use AuthenticatedClientTrait;
    use ProblemDetailsAssertionsTrait;

    /**
     * @return iterable<string, array{string, class-string<PersistentObjectFactory<covariant object>>}>
     */
    public static function ressourcen(): iterable
    {
        yield 'hersteller' => ['/api/v1/admin/hersteller', HerstellerFactory::class];
        yield 'warentypen' => ['/api/v1/admin/warentypen', WarentypFactory::class];
        yield 'farben' => ['/api/v1/admin/farben', FarbeFactory::class];
    }

    /**
     * @param class-string<PersistentObjectFactory<covariant object>> $factory
     */
    #[DataProvider('ressourcen')]
    public function testListeLiefertDefaultLimit20UndTotal(string $pfad, string $factory): void
    {
        $client = self::createClient();
        for ($i = 1; $i <= 25; ++$i) {
            $factory::createOne(['name' => \sprintf('Name %02d', $i)]);
        }

        $body = $this->anfrage($client, 'GET', $pfad);

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        self::assertSame(['items', 'page', 'limit', 'total'], array_keys($body));
        self::assertSame(1, $body['page']);
        self::assertSame(20, $body['limit']);
        self::assertSame(25, $body['total']);
        self::assertIsArray($body['items']);
        self::assertCount(20, $body['items']);
        $erster = $body['items'][0];
        self::assertIsArray($erster);
        self::assertSame(['id', 'name', 'geloeschtAm'], array_keys($erster));
        self::assertSame('Name 01', $erster['name']);
        self::assertNull($erster['geloeschtAm']);
    }

    /**
     * @param class-string<PersistentObjectFactory<covariant object>> $factory
     */
    #[DataProvider('ressourcen')]
    public function testListeOhneGeloeschteUndGeloeschtTrueNurGeloeschte(string $pfad, string $factory): void
    {
        $client = self::createClient();
        $factory::createOne(['name' => 'Aktiv']);
        $factory::new()->with(['geloeschtAm' => new \DateTimeImmutable('2026-01-01')])->create(['name' => 'Weg']);

        $aktive = $this->anfrage($client, 'GET', $pfad);
        self::assertSame(['Aktiv'], $this->namen($aktive));

        $geloeschte = $this->anfrage($client, 'GET', $pfad . '?geloescht=true');
        self::assertSame(['Weg'], $this->namen($geloeschte));
        self::assertSame(1, $geloeschte['total']);
    }

    /**
     * @param class-string<PersistentObjectFactory<covariant object>> $factory
     */
    #[DataProvider('ressourcen')]
    public function testDetailGeloeschtLiefert200MitGeloeschtAm(string $pfad, string $factory): void
    {
        $client = self::createClient();
        $entity = $factory::new()
            ->with(['geloeschtAm' => new \DateTimeImmutable('2026-01-02 03:04:05')])
            ->create(['name' => 'Weg']);

        $body = $this->anfrage($client, 'GET', $pfad . '/' . self::idVon($entity));

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        self::assertSame('Weg', $body['name']);
        self::assertIsString($body['geloeschtAm']);
        self::assertStringStartsWith('2026-01-02T03:04:05', $body['geloeschtAm']);
    }

    #[DataProvider('ressourcen')]
    public function testDetailUnbekanntLiefert404(string $pfad, string $factory): void
    {
        $client = self::createClient();

        $this->anfrage($client, 'GET', $pfad . '/' . Uuid::v7()->toRfc4122());

        $this->assertProblem($client, Response::HTTP_NOT_FOUND, 'about:blank');
    }

    #[DataProvider('ressourcen')]
    public function testAnlegenLiefert201MitLocation(string $pfad, string $factory): void
    {
        $client = self::createClient();

        $body = $this->anfrage($client, 'POST', $pfad, ['name' => '  Neu  ']);

        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
        self::assertSame('Neu', $body['name']);
        self::assertNull($body['geloeschtAm']);
        self::assertIsString($body['id']);
        self::assertResponseHeaderSame('Location', $pfad . '/' . $body['id']);
    }

    #[DataProvider('ressourcen')]
    public function testAnlegenOhneNameLiefert422(string $pfad, string $factory): void
    {
        $client = self::createClient();

        $this->anfrage($client, 'POST', $pfad, []);

        $this->assertValidationProblemForField($client, 'name');
    }

    /**
     * @param class-string<PersistentObjectFactory<covariant object>> $factory
     */
    #[DataProvider('ressourcen')]
    public function testAnlegenDoppelterNameLiefert422(string $pfad, string $factory): void
    {
        $client = self::createClient();
        $factory::new()->with(['geloeschtAm' => new \DateTimeImmutable('2026-01-01')])->create(['name' => 'Doppelt']);

        $this->anfrage($client, 'POST', $pfad, ['name' => 'Doppelt']);

        $meldungen = $this->assertValidationProblemForField($client, 'name');
        self::assertSame(['Dieser Name ist bereits vergeben.'], $meldungen['name']);
    }

    #[DataProvider('ressourcen')]
    public function testUnbekanntesFeldLiefert422MitFeldfehler(string $pfad, string $factory): void
    {
        $client = self::createClient();

        $this->anfrage($client, 'POST', $pfad, ['name' => 'Neu', 'locked' => true]);

        $meldungen = $this->assertValidationProblemForField($client, 'locked');
        self::assertSame(['Dieses Feld ist nicht erlaubt.'], $meldungen['locked']);
    }

    /**
     * @param class-string<PersistentObjectFactory<covariant object>> $factory
     */
    #[DataProvider('ressourcen')]
    public function testAendernLiefert200(string $pfad, string $factory): void
    {
        $client = self::createClient();
        $entity = $factory::createOne(['name' => 'Alt']);
        $id = self::idVon($entity);

        $body = $this->anfrage($client, 'PUT', $pfad . '/' . $id, ['name' => 'Neu']);

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        self::assertSame(['id' => $id, 'name' => 'Neu', 'geloeschtAm' => null], $body);
    }

    /**
     * @param class-string<PersistentObjectFactory<covariant object>> $factory
     */
    #[DataProvider('ressourcen')]
    public function testLoeschenLiefert204(string $pfad, string $factory): void
    {
        $client = self::createClient();
        $entity = $factory::createOne(['name' => 'Weg']);
        $url = $pfad . '/' . self::idVon($entity);

        $client->request('DELETE', $url, server: $this->bearerHeader($this->adminAccessToken()));

        self::assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);
        self::assertSame('', (string) $client->getResponse()->getContent());
        $body = $this->anfrage($client, 'GET', $url);
        self::assertIsString($body['geloeschtAm']);
    }

    /**
     * @param class-string<PersistentObjectFactory<covariant object>> $factory
     */
    #[DataProvider('ressourcen')]
    public function testPutUndDeleteAufGeloeschteOderUnbekannteIdLiefern404(string $pfad, string $factory): void
    {
        $client = self::createClient();
        $geloescht = $factory::new()
            ->with(['geloeschtAm' => new \DateTimeImmutable('2026-01-01')])
            ->create(['name' => 'Weg']);

        foreach ([self::idVon($geloescht), Uuid::v7()->toRfc4122()] as $id) {
            $this->anfrage($client, 'PUT', $pfad . '/' . $id, ['name' => 'Neu']);
            $this->assertProblem($client, Response::HTTP_NOT_FOUND, 'about:blank');

            $this->anfrage($client, 'DELETE', $pfad . '/' . $id);
            $this->assertProblem($client, Response::HTTP_NOT_FOUND, 'about:blank');
        }
    }

    private static function idVon(object $entity): string
    {
        self::assertInstanceOf(Stammdatum::class, $entity);

        return $entity->getId()->toRfc4122();
    }

    /**
     * @param array<string, mixed>|null $payload
     *
     * @return array<string, mixed>
     */
    private function anfrage(KernelBrowser $client, string $methode, string $uri, ?array $payload = null): array
    {
        $server = $this->bearerHeader($this->adminAccessToken());
        if ($payload === null) {
            $client->request($methode, $uri, server: $server);
        } else {
            $client->jsonRequest($methode, $uri, $payload, $server);
        }

        $inhalt = (string) $client->getResponse()->getContent();
        if ($inhalt === '') {
            return [];
        }

        return $this->decodeJsonResponse($client);
    }

    /**
     * @param array<string, mixed> $seite
     *
     * @return list<mixed>
     */
    private function namen(array $seite): array
    {
        self::assertIsArray($seite['items']);

        return array_values(array_map(
            static fn (mixed $item): mixed => \is_array($item) ? $item['name'] : null,
            $seite['items'],
        ));
    }
}
