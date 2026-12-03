<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api\V1\Catalog;

use App\Entity\MasterDataItem;
use App\Tests\Factory\ColorFactory;
use App\Tests\Factory\ManufacturerFactory;
use App\Tests\Factory\ProductTypeFactory;
use App\Tests\Support\ProblemDetailsAssertionsTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Uid\Uuid;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/** Public read catalog of the master data (product types, manufacturers, colors). */
final class MasterDataCatalogApiTest extends WebTestCase
{
    use ProblemDetailsAssertionsTrait;

    /**
     * @return iterable<string, array{string, class-string<PersistentObjectFactory<covariant object>>}>
     */
    public static function resources(): iterable
    {
        yield 'product-types' => ['/api/v1/product-types', ProductTypeFactory::class];
        yield 'manufacturer' => ['/api/v1/manufacturers', ManufacturerFactory::class];
        yield 'colors' => ['/api/v1/colors', ColorFactory::class];
    }

    /**
     * @param class-string<PersistentObjectFactory<covariant object>> $factory
     */
    #[DataProvider('resources')]
    public function testListReturnsActiveEntriesSortedByNameWithoutToken(string $path, string $factory): void
    {
        $client = self::createClient();
        $factory::createOne(['name' => 'Zebra']);
        $factory::createOne(['name' => 'Anton']);

        $client->request('GET', $path);

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        $body = $this->decodeJsonResponse($client);
        self::assertSame(['items', 'page', 'limit', 'total'], array_keys($body));
        self::assertSame([1, 20, 2], [$body['page'], $body['limit'], $body['total']]);
        self::assertSame(['Anton', 'Zebra'], $this->names($body));
        self::assertIsArray($body['items']);
        self::assertIsArray($body['items'][0]);
        self::assertSame(['id', 'name'], array_keys($body['items'][0]));
    }

    /**
     * @param class-string<PersistentObjectFactory<covariant object>> $factory
     */
    #[DataProvider('resources')]
    public function testListOmitsSoftDeletedEntries(string $path, string $factory): void
    {
        $client = self::createClient();
        $factory::createOne(['name' => 'Aktiv']);
        $factory::new()->with(['deletedAt' => new \DateTimeImmutable('2026-01-01')])->create(['name' => 'Weg']);

        $client->request('GET', $path);

        $body = $this->decodeJsonResponse($client);
        self::assertSame(['Aktiv'], $this->names($body));
        self::assertSame(1, $body['total']);
    }

    /**
     * @param class-string<PersistentObjectFactory<covariant object>> $factory
     */
    #[DataProvider('resources')]
    public function testListPaginatesWithPageAndLimit(string $path, string $factory): void
    {
        $client = self::createClient();
        for ($i = 1; $i <= 5; ++$i) {
            $factory::createOne(['name' => \sprintf('Name %d', $i)]);
        }

        $client->request('GET', $path . '?page=2&limit=2');

        $body = $this->decodeJsonResponse($client);
        self::assertSame(['Name 3', 'Name 4'], $this->names($body));
        self::assertSame([2, 2, 5], [$body['page'], $body['limit'], $body['total']]);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function invalidPagination(): iterable
    {
        foreach (['/api/v1/product-types', '/api/v1/manufacturers', '/api/v1/colors'] as $path) {
            yield $path . ' page=0' => [$path, 'page=0'];
            yield $path . ' limit=101' => [$path, 'limit=101'];
            yield $path . ' limit=0' => [$path, 'limit=0'];
            yield $path . ' page=abc' => [$path, 'page=abc'];
        }
    }

    #[DataProvider('invalidPagination')]
    public function testListRejectsInvalidPaginationWith422(string $path, string $query): void
    {
        $client = self::createClient();

        $client->request('GET', $path . '?' . $query);

        $this->assertProblem($client, Response::HTTP_UNPROCESSABLE_ENTITY, '/problems/validation-failed');
    }

    /**
     * @param class-string<PersistentObjectFactory<covariant object>> $factory
     */
    #[DataProvider('resources')]
    public function testListIgnoresUnknownQueryParameter(string $path, string $factory): void
    {
        $client = self::createClient();
        $factory::createOne(['name' => 'Aktiv']);
        $factory::new()->with(['deletedAt' => new \DateTimeImmutable('2026-01-01')])->create(['name' => 'Weg']);

        $client->request('GET', $path . '?deleted=true&name=Weg&foo=bar');

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        self::assertSame(['Aktiv'], $this->names($this->decodeJsonResponse($client)));
    }

    /**
     * @param class-string<PersistentObjectFactory<covariant object>> $factory
     */
    #[DataProvider('resources')]
    public function testShowReturnsEntryWithoutToken(string $path, string $factory): void
    {
        $client = self::createClient();
        $entry = $factory::createOne(['name' => 'Aktiv']);
        self::assertInstanceOf(MasterDataItem::class, $entry);
        $id = $entry->getId()->toRfc4122();

        $client->request('GET', $path . '/' . $id);

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        self::assertSame(['id' => $id, 'name' => 'Aktiv'], $this->decodeJsonResponse($client));
    }

    /**
     * @param class-string<PersistentObjectFactory<covariant object>> $factory
     */
    #[DataProvider('resources')]
    public function testShowReturns404ProblemForSoftDeletedEntry(string $path, string $factory): void
    {
        $client = self::createClient();
        $entry = $factory::new()->with(['deletedAt' => new \DateTimeImmutable('2026-01-01')])
            ->create(['name' => 'Weg']);
        self::assertInstanceOf(MasterDataItem::class, $entry);

        $client->request('GET', $path . '/' . $entry->getId()->toRfc4122());

        $this->assertProblem($client, Response::HTTP_NOT_FOUND, 'about:blank');
    }

    /**
     * @param class-string<PersistentObjectFactory<covariant object>> $factory
     */
    #[DataProvider('resources')]
    public function testShowReturns404ProblemForUnknownId(string $path, string $factory): void
    {
        $client = self::createClient();

        $client->request('GET', $path . '/' . Uuid::v7()->toRfc4122());

        $this->assertProblem($client, Response::HTTP_NOT_FOUND, 'about:blank');
    }

    /**
     * @param class-string<PersistentObjectFactory<covariant object>> $factory
     */
    #[DataProvider('resources')]
    public function testHeadReturns200WithoutBody(string $path, string $factory): void
    {
        $client = self::createClient();
        $factory::createOne(['name' => 'Aktiv']);

        $client->request('HEAD', $path);

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        self::assertSame('', (string) $client->getResponse()->getContent());
    }

    /**
     * @param array<string, mixed> $body
     *
     * @return list<mixed>
     */
    private function names(array $body): array
    {
        self::assertIsArray($body['items']);

        return array_column($body['items'], 'name');
    }
}
