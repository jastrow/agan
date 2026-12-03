<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api\V1\Catalog;

use App\Tests\Factory\ProductModelFactory;
use App\Tests\Factory\ProductVersionFactory;
use App\Tests\Support\ProblemDetailsAssertionsTrait;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Uid\Uuid;

use function Zenstruck\Foundry\Persistence\save;

final class ProductVersionCatalogApiTest extends WebTestCase
{
    use ProblemDetailsAssertionsTrait;

    public function testListReturnsVersionsSortedByNameWithModel(): void
    {
        $client = self::createClient();
        $productModel = ProductModelFactory::createOne(['name' => 'Rennrad']);
        ProductVersionFactory::createOne(['name' => 'Zwei', 'productModel' => $productModel]);
        $versionOne = ProductVersionFactory::createOne(['name' => 'Eins', 'productModel' => $productModel]);

        $client->request('GET', '/api/v1/product-versions');

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        $body = $this->decodeJsonResponse($client);
        self::assertSame(['items', 'page', 'limit', 'total'], array_keys($body));
        self::assertSame([1, 20, 2], [$body['page'], $body['limit'], $body['total']]);
        self::assertSame(['Eins', 'Zwei'], $this->names($body));
        self::assertIsArray($body['items']);
        self::assertSame([
            'id' => $versionOne->getId()->toRfc4122(),
            'name' => 'Eins',
            'productModel' => ['id' => $productModel->getId()->toRfc4122(), 'name' => 'Rennrad'],
        ], $body['items'][0]);
    }

    public function testListFiltersByModel(): void
    {
        $client = self::createClient();
        $productModel = ProductModelFactory::createOne();
        ProductVersionFactory::createOne(['name' => 'Treffer', 'productModel' => $productModel]);
        ProductVersionFactory::createOne(['name' => 'Anderer']);

        $client->request('GET', '/api/v1/product-versions?productModel=' . $productModel->getId()->toRfc4122());

        self::assertSame(['Treffer'], $this->names($this->decodeJsonResponse($client)));
    }

    public function testListReturns422ProblemForInvalidUuidFilter(): void
    {
        $client = self::createClient();

        $client->request('GET', '/api/v1/product-versions?productModel=keine-uuid');

        $this->assertValidationProblemForField($client, 'productModel');
    }

    public function testListReturnsEmptyListForUnknownUuid(): void
    {
        $client = self::createClient();
        ProductVersionFactory::createOne();

        $client->request('GET', '/api/v1/product-versions?productModel=' . Uuid::v7()->toRfc4122());

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        $body = $this->decodeJsonResponse($client);
        self::assertSame([], $body['items']);
        self::assertSame(0, $body['total']);
    }

    public function testListOmitsDeletedVersion(): void
    {
        $client = self::createClient();
        ProductVersionFactory::createOne(['name' => 'Aktiv']);
        ProductVersionFactory::new()->deleted()->create(['name' => 'Weg']);

        $client->request('GET', '/api/v1/product-versions');

        $body = $this->decodeJsonResponse($client);
        self::assertSame(['Aktiv'], $this->names($body));
        self::assertSame(1, $body['total']);
    }

    public function testListContainsActiveVersionOfDeletedModel(): void
    {
        $client = self::createClient();
        $productModel = ProductModelFactory::createOne(['name' => 'Weg']);
        ProductVersionFactory::createOne(['name' => 'Aktiv', 'productModel' => $productModel]);
        $productModel->markDeleted(new \DateTimeImmutable('2026-01-01'));
        save($productModel);

        $client->request('GET', '/api/v1/product-versions');

        self::assertSame(['Aktiv'], $this->names($this->decodeJsonResponse($client)));
    }

    public function testShowReturnsVersion(): void
    {
        $client = self::createClient();
        $productVersion = ProductVersionFactory::createOne(['name' => 'Aktiv']);

        $client->request('GET', '/api/v1/product-versions/' . $productVersion->getId()->toRfc4122());

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        $body = $this->decodeJsonResponse($client);
        self::assertSame(['id', 'name', 'productModel'], array_keys($body));
        self::assertSame('Aktiv', $body['name']);
    }

    public function testShowReturns404ForDeletedVersion(): void
    {
        $client = self::createClient();
        $productVersion = ProductVersionFactory::new()->deleted()->create();

        $client->request('GET', '/api/v1/product-versions/' . $productVersion->getId()->toRfc4122());

        $this->assertProblem($client, Response::HTTP_NOT_FOUND, 'about:blank');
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
