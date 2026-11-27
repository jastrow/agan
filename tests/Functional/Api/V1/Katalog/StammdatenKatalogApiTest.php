<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api\V1\Katalog;

use App\Entity\Stammdatum;
use App\Tests\Factory\FarbeFactory;
use App\Tests\Factory\HerstellerFactory;
use App\Tests\Factory\WarentypFactory;
use App\Tests\Support\ProblemDetailsAssertionsTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Uid\Uuid;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * Öffentlicher Lesekatalog der Stammdaten (Warentypen, Hersteller, Farben).
 */
final class StammdatenKatalogApiTest extends WebTestCase
{
    use ProblemDetailsAssertionsTrait;

    /**
     * @return iterable<string, array{string, class-string<PersistentObjectFactory<covariant object>>}>
     */
    public static function ressourcen(): iterable
    {
        yield 'warentypen' => ['/api/v1/warentypen', WarentypFactory::class];
        yield 'hersteller' => ['/api/v1/hersteller', HerstellerFactory::class];
        yield 'farben' => ['/api/v1/farben', FarbeFactory::class];
    }

    /**
     * @param class-string<PersistentObjectFactory<covariant object>> $factory
     */
    #[DataProvider('ressourcen')]
    public function testListReturnsActiveEntriesSortedByNameWithoutToken(string $pfad, string $factory): void
    {
        $client = self::createClient();
        $factory::createOne(['name' => 'Zebra']);
        $factory::createOne(['name' => 'Anton']);

        $client->request('GET', $pfad);

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        $body = $this->decodeJsonResponse($client);
        self::assertSame(['items', 'page', 'limit', 'total'], array_keys($body));
        self::assertSame([1, 20, 2], [$body['page'], $body['limit'], $body['total']]);
        self::assertSame(['Anton', 'Zebra'], $this->namen($body));
        self::assertIsArray($body['items']);
        self::assertIsArray($body['items'][0]);
        self::assertSame(['id', 'name'], array_keys($body['items'][0]));
    }

    /**
     * @param class-string<PersistentObjectFactory<covariant object>> $factory
     */
    #[DataProvider('ressourcen')]
    public function testListOmitsSoftDeletedEntries(string $pfad, string $factory): void
    {
        $client = self::createClient();
        $factory::createOne(['name' => 'Aktiv']);
        $factory::new()->with(['geloeschtAm' => new \DateTimeImmutable('2026-01-01')])->create(['name' => 'Weg']);

        $client->request('GET', $pfad);

        $body = $this->decodeJsonResponse($client);
        self::assertSame(['Aktiv'], $this->namen($body));
        self::assertSame(1, $body['total']);
    }

    /**
     * @param class-string<PersistentObjectFactory<covariant object>> $factory
     */
    #[DataProvider('ressourcen')]
    public function testListPaginatesWithPageAndLimit(string $pfad, string $factory): void
    {
        $client = self::createClient();
        for ($i = 1; $i <= 5; ++$i) {
            $factory::createOne(['name' => \sprintf('Name %d', $i)]);
        }

        $client->request('GET', $pfad . '?page=2&limit=2');

        $body = $this->decodeJsonResponse($client);
        self::assertSame(['Name 3', 'Name 4'], $this->namen($body));
        self::assertSame([2, 2, 5], [$body['page'], $body['limit'], $body['total']]);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function ungueltigePagination(): iterable
    {
        foreach (['/api/v1/warentypen', '/api/v1/hersteller', '/api/v1/farben'] as $pfad) {
            yield $pfad . ' page=0' => [$pfad, 'page=0'];
            yield $pfad . ' limit=101' => [$pfad, 'limit=101'];
            yield $pfad . ' limit=0' => [$pfad, 'limit=0'];
            yield $pfad . ' page=abc' => [$pfad, 'page=abc'];
        }
    }

    #[DataProvider('ungueltigePagination')]
    public function testListRejectsInvalidPaginationWith422(string $pfad, string $query): void
    {
        $client = self::createClient();

        $client->request('GET', $pfad . '?' . $query);

        $this->assertProblem($client, Response::HTTP_UNPROCESSABLE_ENTITY, '/problems/validation-failed');
    }

    /**
     * @param class-string<PersistentObjectFactory<covariant object>> $factory
     */
    #[DataProvider('ressourcen')]
    public function testListIgnoresUnknownQueryParameter(string $pfad, string $factory): void
    {
        $client = self::createClient();
        $factory::createOne(['name' => 'Aktiv']);
        $factory::new()->with(['geloeschtAm' => new \DateTimeImmutable('2026-01-01')])->create(['name' => 'Weg']);

        $client->request('GET', $pfad . '?geloescht=true&name=Weg&foo=bar');

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        self::assertSame(['Aktiv'], $this->namen($this->decodeJsonResponse($client)));
    }

    /**
     * @param class-string<PersistentObjectFactory<covariant object>> $factory
     */
    #[DataProvider('ressourcen')]
    public function testShowReturnsEntryWithoutToken(string $pfad, string $factory): void
    {
        $client = self::createClient();
        $entry = $factory::createOne(['name' => 'Aktiv']);
        self::assertInstanceOf(Stammdatum::class, $entry);
        $id = $entry->getId()->toRfc4122();

        $client->request('GET', $pfad . '/' . $id);

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        self::assertSame(['id' => $id, 'name' => 'Aktiv'], $this->decodeJsonResponse($client));
    }

    /**
     * @param class-string<PersistentObjectFactory<covariant object>> $factory
     */
    #[DataProvider('ressourcen')]
    public function testShowReturns404ProblemForSoftDeletedEntry(string $pfad, string $factory): void
    {
        $client = self::createClient();
        $entry = $factory::new()->with(['geloeschtAm' => new \DateTimeImmutable('2026-01-01')])
            ->create(['name' => 'Weg']);
        self::assertInstanceOf(Stammdatum::class, $entry);

        $client->request('GET', $pfad . '/' . $entry->getId()->toRfc4122());

        $this->assertProblem($client, Response::HTTP_NOT_FOUND, 'about:blank');
    }

    /**
     * @param class-string<PersistentObjectFactory<covariant object>> $factory
     */
    #[DataProvider('ressourcen')]
    public function testShowReturns404ProblemForUnknownId(string $pfad, string $factory): void
    {
        $client = self::createClient();

        $client->request('GET', $pfad . '/' . Uuid::v7()->toRfc4122());

        $this->assertProblem($client, Response::HTTP_NOT_FOUND, 'about:blank');
    }

    /**
     * @param class-string<PersistentObjectFactory<covariant object>> $factory
     */
    #[DataProvider('ressourcen')]
    public function testHeadReturns200WithoutBody(string $pfad, string $factory): void
    {
        $client = self::createClient();
        $factory::createOne(['name' => 'Aktiv']);

        $client->request('HEAD', $pfad);

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        self::assertSame('', (string) $client->getResponse()->getContent());
    }

    /**
     * @param array<string, mixed> $body
     *
     * @return list<mixed>
     */
    private function namen(array $body): array
    {
        self::assertIsArray($body['items']);

        return array_column($body['items'], 'name');
    }
}
