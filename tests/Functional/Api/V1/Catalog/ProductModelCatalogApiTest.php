<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api\V1\Catalog;

use App\Tests\Factory\ManufacturerFactory;
use App\Tests\Factory\ProductModelFactory;
use App\Tests\Factory\ProductTypeFactory;
use App\Tests\Support\ProblemDetailsAssertionsTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Uid\Uuid;

use function Zenstruck\Foundry\Persistence\save;

final class ProductModelCatalogApiTest extends WebTestCase
{
    use ProblemDetailsAssertionsTrait;

    public function testListReturnsModelsSortedByNameWithManufacturerAndProductType(): void
    {
        $client = self::createClient();
        $manufacturer = ManufacturerFactory::createOne(['name' => 'Acme']);
        $productType = ProductTypeFactory::createOne(['name' => 'Rad']);
        ProductModelFactory::createOne([
            'name' => 'Zebra',
            'manufacturer' => $manufacturer,
            'productType' => $productType,
        ]);
        $firstModel = ProductModelFactory::createOne([
            'name' => 'Anton',
            'manufacturer' => $manufacturer,
            'productType' => $productType,
        ]);

        $client->request('GET', '/api/v1/product-models');

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        $body = $this->decodeJsonResponse($client);
        self::assertSame(['items', 'page', 'limit', 'total'], array_keys($body));
        self::assertSame([1, 20, 2], [$body['page'], $body['limit'], $body['total']]);
        self::assertSame(['Anton', 'Zebra'], $this->names($body));
        self::assertIsArray($body['items']);
        self::assertSame([
            'id' => $firstModel->getId()->toRfc4122(),
            'name' => 'Anton',
            'manufacturer' => ['id' => $manufacturer->getId()->toRfc4122(), 'name' => 'Acme'],
            'productType' => ['id' => $productType->getId()->toRfc4122(), 'name' => 'Rad'],
        ], $body['items'][0]);
    }

    public function testListFiltersByManufacturer(): void
    {
        $client = self::createClient();
        $manufacturer = ManufacturerFactory::createOne();
        ProductModelFactory::createOne(['name' => 'Treffer', 'manufacturer' => $manufacturer]);
        ProductModelFactory::createOne(['name' => 'Anderer']);

        $client->request('GET', '/api/v1/product-models?manufacturer=' . $manufacturer->getId()->toRfc4122());

        self::assertSame(['Treffer'], $this->names($this->decodeJsonResponse($client)));
    }

    public function testListFiltersByProductType(): void
    {
        $client = self::createClient();
        $productType = ProductTypeFactory::createOne();
        ProductModelFactory::createOne(['name' => 'Treffer', 'productType' => $productType]);
        ProductModelFactory::createOne(['name' => 'Anderer']);

        $client->request('GET', '/api/v1/product-models?productType=' . $productType->getId()->toRfc4122());

        self::assertSame(['Treffer'], $this->names($this->decodeJsonResponse($client)));
    }

    public function testListCombinesFiltersAsAnd(): void
    {
        $client = self::createClient();
        $manufacturer = ManufacturerFactory::createOne();
        $productType = ProductTypeFactory::createOne();
        ProductModelFactory::createOne([
            'name' => 'Treffer',
            'manufacturer' => $manufacturer,
            'productType' => $productType,
        ]);
        ProductModelFactory::createOne(['name' => 'ManufacturerOnly', 'manufacturer' => $manufacturer]);
        ProductModelFactory::createOne(['name' => 'ProductTypeOnly', 'productType' => $productType]);

        $client->request(
            'GET',
            '/api/v1/product-models?manufacturer=' . $manufacturer->getId()->toRfc4122()
            . '&productType=' . $productType->getId()->toRfc4122(),
        );

        $body = $this->decodeJsonResponse($client);
        self::assertSame(['Treffer'], $this->names($body));
        self::assertSame(1, $body['total']);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function filter(): iterable
    {
        yield 'manufacturer' => ['manufacturer'];
        yield 'productType' => ['productType'];
    }

    #[DataProvider('filter')]
    public function testListReturns422ProblemForInvalidUuidFilter(string $field): void
    {
        $client = self::createClient();

        $client->request('GET', '/api/v1/product-models?' . $field . '=keine-uuid');

        $this->assertValidationProblemForField($client, $field);
    }

    #[DataProvider('filter')]
    public function testListReturnsEmptyListForUnknownUuid(string $field): void
    {
        $client = self::createClient();
        ProductModelFactory::createOne();

        $client->request('GET', '/api/v1/product-models?' . $field . '=' . Uuid::v7()->toRfc4122());

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        $body = $this->decodeJsonResponse($client);
        self::assertSame([], $body['items']);
        self::assertSame(0, $body['total']);
    }

    public function testListContainsActiveModelOfDeletedManufacturer(): void
    {
        $client = self::createClient();
        $manufacturer = ManufacturerFactory::createOne(['name' => 'Weg']);
        ProductModelFactory::createOne(['name' => 'Aktiv', 'manufacturer' => $manufacturer]);
        $manufacturer->markDeleted(new \DateTimeImmutable('2026-01-01'));
        save($manufacturer);

        $client->request('GET', '/api/v1/product-models');

        $body = $this->decodeJsonResponse($client);
        self::assertSame(['Aktiv'], $this->names($body));
        self::assertIsArray($body['items']);
        self::assertIsArray($body['items'][0]);
        self::assertSame('Weg', $body['items'][0]['manufacturer']['name'] ?? null);
    }

    public function testShowReturnsActiveModelOfDeletedManufacturer(): void
    {
        $client = self::createClient();
        $manufacturer = ManufacturerFactory::createOne(['name' => 'Weg']);
        $productModel = ProductModelFactory::createOne(['name' => 'Aktiv', 'manufacturer' => $manufacturer]);
        $manufacturer->markDeleted(new \DateTimeImmutable('2026-01-01'));
        save($manufacturer);

        $client->request('GET', '/api/v1/product-models/' . $productModel->getId()->toRfc4122());

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        $body = $this->decodeJsonResponse($client);
        self::assertSame(['id', 'name', 'manufacturer', 'productType'], array_keys($body));
        self::assertSame('Aktiv', $body['name']);
    }

    public function testShowReturns404ForDeletedModel(): void
    {
        $client = self::createClient();
        $productModel = ProductModelFactory::new()->deleted()->create();

        $client->request('GET', '/api/v1/product-models/' . $productModel->getId()->toRfc4122());

        $this->assertProblem($client, Response::HTTP_NOT_FOUND, 'about:blank');
    }

    public function testShowReturns404ForUnknownId(): void
    {
        $client = self::createClient();

        $client->request('GET', '/api/v1/product-models/' . Uuid::v7()->toRfc4122());

        $this->assertProblem($client, Response::HTTP_NOT_FOUND, 'about:blank');
    }

    public function testListIgnoresUnknownQueryParameter(): void
    {
        $client = self::createClient();
        ProductModelFactory::createOne(['name' => 'Aktiv']);
        ProductModelFactory::new()->deleted()->create(['name' => 'Weg']);

        $client->request('GET', '/api/v1/product-models?deleted=true&foo=bar');

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        self::assertSame(['Aktiv'], $this->names($this->decodeJsonResponse($client)));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidPagination(): iterable
    {
        yield 'page=0' => ['page=0'];
        yield 'limit=101' => ['limit=101'];
        yield 'limit=0' => ['limit=0'];
        yield 'page=abc' => ['page=abc'];
    }

    #[DataProvider('invalidPagination')]
    public function testListRejectsInvalidPaginationWith422(string $query): void
    {
        $client = self::createClient();

        $client->request('GET', '/api/v1/product-models?' . $query);

        $this->assertProblem($client, Response::HTTP_UNPROCESSABLE_ENTITY, '/problems/validation-failed');
    }

    /**
     * @param array<string, mixed> $body
     *
     * @return list<mixed>
     */
    private function names(array $body): array
    {
        self::assertIsArray($body['items']);

        return array_values(array_map(
            static fn (mixed $item): mixed => \is_array($item) ? $item['name'] : null,
            $body['items'],
        ));
    }
}
