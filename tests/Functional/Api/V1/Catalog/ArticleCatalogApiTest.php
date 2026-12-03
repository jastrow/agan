<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api\V1\Catalog;

use App\Entity\Article;
use App\Tests\Factory\ArticleFactory;
use App\Tests\Factory\ColorFactory;
use App\Tests\Factory\ManufacturerFactory;
use App\Tests\Factory\ProductAttributeFactory;
use App\Tests\Factory\ProductModelFactory;
use App\Tests\Factory\ProductTypeFactory;
use App\Tests\Factory\ProductVersionFactory;
use App\Tests\Support\AdminAuthenticatedClientTrait;
use App\Tests\Support\ProblemDetailsAssertionsTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Uid\Uuid;

use function Zenstruck\Foundry\Persistence\save;

final class ArticleCatalogApiTest extends WebTestCase
{
    use AdminAuthenticatedClientTrait;
    use ClockSensitiveTrait;
    use ProblemDetailsAssertionsTrait;

    private const array INTERNAL_FIELDS = [
        'kaeufer',
        'orderId',
        'reservedUntil',
        'reservedByOrderId',
        'soldAt',
        'revision',
        'updatedAt',
        'deletedAt',
    ];

    public function testListWithoutTokenReturns200WithPage(): void
    {
        $client = self::createClient();
        ArticleFactory::createOne();

        $client->request('GET', '/api/v1/articles');

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        $body = $this->decodeJsonResponse($client);
        self::assertSame(['items', 'page', 'limit', 'total'], array_keys($body));
        self::assertSame([1, 20, 1], [$body['page'], $body['limit'], $body['total']]);
    }

    public function testListDefaultLimit20(): void
    {
        $client = self::createClient();
        ArticleFactory::createMany(21);

        $client->request('GET', '/api/v1/articles');

        $body = $this->decodeJsonResponse($client);
        self::assertIsArray($body['items']);
        self::assertCount(20, $body['items']);
        self::assertSame(21, $body['total']);
    }

    public function testListWithoutSoldArticles(): void
    {
        $client = self::createClient();
        $free = ArticleFactory::createOne();
        ArticleFactory::new()->sold()->create();

        $client->request('GET', '/api/v1/articles');

        self::assertSame([$this->id($free)], $this->ids($this->decodeJsonResponse($client)));
    }

    public function testListWithoutDeletedArticles(): void
    {
        $client = self::createClient();
        $free = ArticleFactory::createOne();
        ArticleFactory::new()->deleted()->create();

        $client->request('GET', '/api/v1/articles');

        self::assertSame([$this->id($free)], $this->ids($this->decodeJsonResponse($client)));
    }

    public function testListContainsReservedArticleWithLockedTrue(): void
    {
        $client = self::createClient();
        $article = ArticleFactory::new()->reserved()->create();

        $client->request('GET', '/api/v1/articles');

        $body = $this->decodeJsonResponse($client);
        self::assertSame([$this->id($article)], $this->ids($body));
        self::assertIsArray($body['items']);
        self::assertIsArray($body['items'][0]);
        self::assertTrue($body['items'][0]['reserved']);
    }

    public function testExpiredReservationIsNotLockedInCatalog(): void
    {
        self::mockTime('2026-06-15 10:00:00');
        $client = self::createClient();
        ArticleFactory::new()->reserved(null, new \DateTimeImmutable('2026-06-15 10:00:00'))->create();
        $active = ArticleFactory::new()->reserved(null, new \DateTimeImmutable('2026-06-15 10:00:01'))->create();

        $client->request('GET', '/api/v1/articles');

        $body = $this->decodeJsonResponse($client);
        self::assertIsArray($body['items']);
        $locked = [];
        foreach ($body['items'] as $item) {
            self::assertIsArray($item);
            $locked[(string) $item['id']] = $item['reserved'];
        }
        self::assertSame(1, \count(array_filter($locked)));
        self::assertTrue($locked[$this->id($active)]);
    }

    public function testCatalogShowsNoReservationOrOrderIdsForReservedAndSoldArticle(): void
    {
        $client = self::createClient();
        $reserved = ArticleFactory::new()->reserved()->create();
        ArticleFactory::new()->sold()->create();

        $client->request('GET', '/api/v1/articles');
        $listResponse = (string) $client->getResponse()->getContent();
        $client->request('GET', '/api/v1/articles/' . $this->id($reserved));
        $detail = $this->decodeJsonResponse($client);

        foreach (['reservedUntil', 'reservedByOrderId', 'orderId', 'lockedBy', 'bestellung'] as $field) {
            self::assertStringNotContainsString('"' . $field . '"', $listResponse);
            self::assertArrayNotHasKey($field, $detail);
        }
        self::assertTrue($detail['reserved']);
    }

    public function testListContainsArticleWithDeletedMasterData(): void
    {
        $client = self::createClient();
        $color = ColorFactory::createOne(['name' => 'Weg']);
        $article = ArticleFactory::createOne(['color' => $color]);
        $color->markDeleted(new \DateTimeImmutable('2026-01-01'));
        save($color);

        $client->request('GET', '/api/v1/articles');

        $body = $this->decodeJsonResponse($client);
        self::assertSame([$this->id($article)], $this->ids($body));
        self::assertIsArray($body['items']);
        self::assertIsArray($body['items'][0]);
        self::assertSame('Weg', $body['items'][0]['color']['name'] ?? null);
    }

    public function testDetailReturnsAllFieldsIncludingAttributes(): void
    {
        $client = self::createClient();
        $productType = ProductTypeFactory::createOne(['name' => 'Handy']);
        $manufacturer = ManufacturerFactory::createOne(['name' => 'Acme']);
        $productModel = ProductModelFactory::createOne([
            'name' => 'X1',
            'manufacturer' => $manufacturer,
            'productType' => $productType,
        ]);
        $productVersion = ProductVersionFactory::createOne(['name' => 'Pro', 'productModel' => $productModel]);
        $color = ColorFactory::createOne(['name' => 'Rot']);
        $storage = ProductAttributeFactory::new()->integer('GB')->create([
            'name' => 'Speicher',
            'productType' => $productType,
        ]);
        $brand = ProductAttributeFactory::createOne(['name' => 'Anschluss', 'productType' => $productType]);
        $article = ArticleFactory::new()
            ->withAttributeValue($storage, 128)
            ->withAttributeValue($brand, 'USB-C')
            ->create([
                'productVersion' => $productVersion,
                'color' => $color,
                'price' => 4999,
                'description' => 'Gut erhalten',
            ]);

        $client->request('GET', '/api/v1/articles/' . $this->id($article));

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        $body = $this->decodeJsonResponse($client);
        self::assertEqualsCanonicalizing(
            [
                'id', 'productType', 'manufacturer', 'productModel', 'productVersion', 'color', 'condition', 'price',
                'description', 'listedAt', 'reserved', 'sold', 'attributeValues',
            ],
            array_keys($body),
        );
        self::assertSame($this->id($article), $body['id']);
        self::assertSame(['id' => $productType->getId()->toRfc4122(), 'name' => 'Handy'], $body['productType']);
        self::assertSame(['id' => $manufacturer->getId()->toRfc4122(), 'name' => 'Acme'], $body['manufacturer']);
        self::assertSame(['id' => $productModel->getId()->toRfc4122(), 'name' => 'X1'], $body['productModel']);
        self::assertSame(['id' => $productVersion->getId()->toRfc4122(), 'name' => 'Pro'], $body['productVersion']);
        self::assertSame(['id' => $color->getId()->toRfc4122(), 'name' => 'Rot'], $body['color']);
        self::assertSame($article->getCondition()->value, $body['condition']);
        self::assertSame(4999, $body['price']);
        self::assertSame('Gut erhalten', $body['description']);
        self::assertSame($article->getListedAt()->format(\DATE_ATOM), $body['listedAt']);
        self::assertFalse($body['reserved']);
        self::assertFalse($body['sold']);
        self::assertSame([
            [
                'productAttributeId' => $brand->getId()->toRfc4122(),
                'name' => 'Anschluss',
                'value' => 'USB-C',
                'unit' => null,
            ],
            [
                'productAttributeId' => $storage->getId()->toRfc4122(),
                'name' => 'Speicher',
                'value' => 128,
                'unit' => 'GB',
            ],
        ], $body['attributeValues']);
    }

    public function testDetailContainsValueOfDeletedAttribute(): void
    {
        $client = self::createClient();
        $productAttribute = ProductAttributeFactory::createOne(['name' => 'Alt']);
        $article = ArticleFactory::new()->withAttributeValue($productAttribute, 'bleibt')->create();
        $productAttribute->markDeleted(new \DateTimeImmutable('2026-01-01'));
        save($productAttribute);

        $client->request('GET', '/api/v1/articles/' . $this->id($article));

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        $body = $this->decodeJsonResponse($client);
        self::assertIsArray($body['attributeValues']);
        self::assertIsArray($body['attributeValues'][0]);
        self::assertSame('bleibt', $body['attributeValues'][0]['value']);
        self::assertSame('Alt', $body['attributeValues'][0]['name']);
    }

    public function testDetailSoldArticleReturns200WithSoldTrue(): void
    {
        $client = self::createClient();
        $article = ArticleFactory::new()->sold()->create();

        $client->request('GET', '/api/v1/articles/' . $this->id($article));

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        self::assertTrue($this->decodeJsonResponse($client)['sold']);
    }

    public function testDetailDeletedArticleReturns404Problem(): void
    {
        $client = self::createClient();
        $article = ArticleFactory::new()->deleted()->create();

        $client->request('GET', '/api/v1/articles/' . $this->id($article));

        $this->assertProblem($client, Response::HTTP_NOT_FOUND, 'about:blank');
    }

    public function testDetailUnknownIdReturns404Problem(): void
    {
        $client = self::createClient();

        $client->request('GET', '/api/v1/articles/' . Uuid::v7()->toRfc4122());

        $this->assertProblem($client, Response::HTTP_NOT_FOUND, 'about:blank');
    }

    public function testDetailWithDeletedMasterDataReturns200WithMasterData(): void
    {
        $client = self::createClient();
        $article = ArticleFactory::createOne();
        $manufacturer = $article->getManufacturer();
        $name = $manufacturer->getName();
        $manufacturer->markDeleted(new \DateTimeImmutable('2026-01-01'));
        save($manufacturer);

        $client->request('GET', '/api/v1/articles/' . $this->id($article));

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        $body = $this->decodeJsonResponse($client);
        self::assertIsArray($body['manufacturer']);
        self::assertSame($name, $body['manufacturer']['name']);
    }

    public function testResponseNeverContainsInternalFields(): void
    {
        $client = self::createClient();
        $sold = ArticleFactory::new()->sold()->create();
        $free = ArticleFactory::createOne();

        $client->request('GET', '/api/v1/articles');
        $listResponse = $this->decodeJsonResponse($client);
        self::assertIsArray($listResponse['items']);
        self::assertCount(1, $listResponse['items']);
        self::assertIsArray($listResponse['items'][0]);
        $this->assertWithoutInternalFields($listResponse['items'][0]);

        foreach ([$free, $sold] as $article) {
            $client->request('GET', '/api/v1/articles/' . $this->id($article));
            $this->assertWithoutInternalFields($this->decodeJsonResponse($client));
        }
    }

    public function testFilterReturnsOnlyMatchingArticles(): void
    {
        $client = self::createClient();
        $hit = ArticleFactory::createOne();
        ArticleFactory::createOne();

        foreach (
            [
            'productType' => $hit->getProductType()->getId(),
            'manufacturer' => $hit->getManufacturer()->getId(),
            'productModel' => $hit->getProductModel()->getId(),
            'productVersion' => $hit->getProductVersion()->getId(),
            ] as $field => $id
        ) {
            $client->request('GET', '/api/v1/articles?' . $field . '=' . $id->toRfc4122());

            self::assertSame([$this->id($hit)], $this->ids($this->decodeJsonResponse($client)), $field);
        }
    }

    public function testFilterCombinationActsAsAnd(): void
    {
        $client = self::createClient();
        $hit = ArticleFactory::createOne();
        $otherArticle = ArticleFactory::createOne();

        $client->request('GET', \sprintf(
            '/api/v1/articles?productType=%s&manufacturer=%s',
            $hit->getProductType()->getId()->toRfc4122(),
            $otherArticle->getManufacturer()->getId()->toRfc4122(),
        ));

        self::assertSame([], $this->ids($this->decodeJsonResponse($client)));

        $client->request('GET', \sprintf(
            '/api/v1/articles?productType=%s&manufacturer=%s&productModel=%s',
            $hit->getProductType()->getId()->toRfc4122(),
            $hit->getManufacturer()->getId()->toRfc4122(),
            $hit->getProductModel()->getId()->toRfc4122(),
        ));

        self::assertSame([$this->id($hit)], $this->ids($this->decodeJsonResponse($client)));
    }

    public function testVersionFilterReturnsAllVariantsOfTheVersion(): void
    {
        $client = self::createClient();
        $productModel = ProductModelFactory::createOne();
        $productVersion = ProductVersionFactory::createOne(['productModel' => $productModel]);
        $otherVersion = ProductVersionFactory::createOne(['productModel' => $productModel]);
        $january = new \DateTimeImmutable('2026-01-01');
        $february = new \DateTimeImmutable('2026-02-01');
        $a = ArticleFactory::createOne(['productVersion' => $productVersion, 'listedAt' => $january]);
        $b = ArticleFactory::createOne(['productVersion' => $productVersion, 'listedAt' => $february]);
        ArticleFactory::createOne(['productVersion' => $otherVersion]);

        $client->request('GET', '/api/v1/articles?productVersion=' . $productVersion->getId()->toRfc4122());

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        self::assertSame([$this->id($b), $this->id($a)], $this->ids($this->decodeJsonResponse($client)));
    }

    public function testVersionFilterWithoutSoldAndDeletedWithReservedLockedTrue(): void
    {
        $client = self::createClient();
        $productVersion = ProductVersionFactory::createOne();
        $january = new \DateTimeImmutable('2026-01-01');
        $february = new \DateTimeImmutable('2026-02-01');
        $active = ArticleFactory::createOne(['productVersion' => $productVersion, 'listedAt' => $january]);
        $reserved = ArticleFactory::new()->reserved()->create([
            'productVersion' => $productVersion,
            'listedAt' => $february,
        ]);
        ArticleFactory::new()->sold()->create(['productVersion' => $productVersion]);
        ArticleFactory::new()->deleted()->create(['productVersion' => $productVersion]);

        $client->request('GET', '/api/v1/articles?productVersion=' . $productVersion->getId()->toRfc4122());

        $body = $this->decodeJsonResponse($client);
        self::assertSame([$this->id($reserved), $this->id($active)], $this->ids($body));
        self::assertIsArray($body['items']);
        self::assertIsArray($body['items'][0]);
        self::assertIsArray($body['items'][1]);
        self::assertTrue($body['items'][0]['reserved']);
        self::assertFalse($body['items'][1]['reserved']);
    }

    public function testVersionAndModelActAsIntersection(): void
    {
        $client = self::createClient();
        $hit = ArticleFactory::createOne();
        $articleOfOtherModel = ArticleFactory::createOne();
        $versionId = $hit->getProductVersion()->getId()->toRfc4122();

        $client->request('GET', \sprintf(
            '/api/v1/articles?productVersion=%s&productModel=%s',
            $versionId,
            $hit->getProductModel()->getId()->toRfc4122(),
        ));
        self::assertSame([$this->id($hit)], $this->ids($this->decodeJsonResponse($client)));

        $client->request('GET', \sprintf(
            '/api/v1/articles?productVersion=%s&productModel=%s',
            $versionId,
            $articleOfOtherModel->getProductModel()->getId()->toRfc4122(),
        ));
        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        self::assertSame([], $this->ids($this->decodeJsonResponse($client)));
    }

    public function testVersionFilterWithSortingAndPagination(): void
    {
        $client = self::createClient();
        $productVersion = ProductVersionFactory::createOne();
        $expensive = ArticleFactory::createOne(['productVersion' => $productVersion, 'price' => 300]);
        ArticleFactory::createOne(['productVersion' => $productVersion, 'price' => 100]);
        ArticleFactory::createOne(['productVersion' => $productVersion, 'price' => 200]);
        ArticleFactory::createOne(['price' => 50]);

        $versionId = $productVersion->getId()->toRfc4122();

        $client->request('GET', '/api/v1/articles?sort=price_asc&limit=2&page=2&productVersion=' . $versionId);

        $body = $this->decodeJsonResponse($client);
        self::assertSame([$this->id($expensive)], $this->ids($body));
        self::assertSame([3, 2, 2], [$body['total'], $body['page'], $body['limit']]);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function filterFields(): iterable
    {
        yield 'productType' => ['productType'];
        yield 'manufacturer' => ['manufacturer'];
        yield 'productModel' => ['productModel'];
        yield 'productVersion' => ['productVersion'];
    }

    #[DataProvider('filterFields')]
    public function testUnknownFilterUuidReturnsEmptyList(string $field): void
    {
        $client = self::createClient();
        ArticleFactory::createOne();

        $client->request('GET', '/api/v1/articles?' . $field . '=' . Uuid::v7()->toRfc4122());

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        $body = $this->decodeJsonResponse($client);
        self::assertSame([], $body['items']);
        self::assertSame(0, $body['total']);
    }

    public function testUnknownParameterIsIgnored(): void
    {
        $client = self::createClient();
        $article = ArticleFactory::createOne();

        $client->request('GET', '/api/v1/articles?foo=bar&sold=true');

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        self::assertSame([$this->id($article)], $this->ids($this->decodeJsonResponse($client)));
    }

    public function testSortingPriceAsc(): void
    {
        $client = self::createClient();
        [$a, $b, $c] = [
            ArticleFactory::createOne(['price' => 300]),
            ArticleFactory::createOne(['price' => 100]),
            ArticleFactory::createOne(['price' => 200]),
        ];

        $client->request('GET', '/api/v1/articles?sort=price_asc');

        self::assertSame([$this->id($b), $this->id($c), $this->id($a)], $this->ids($this->decodeJsonResponse($client)));
    }

    public function testSortingPriceDesc(): void
    {
        $client = self::createClient();
        [$a, $b, $c] = [
            ArticleFactory::createOne(['price' => 300]),
            ArticleFactory::createOne(['price' => 100]),
            ArticleFactory::createOne(['price' => 200]),
        ];

        $client->request('GET', '/api/v1/articles?sort=price_desc');

        self::assertSame([$this->id($a), $this->id($c), $this->id($b)], $this->ids($this->decodeJsonResponse($client)));
    }

    public function testDefaultSortingNewestFirst(): void
    {
        $client = self::createClient();
        $oldArticle = ArticleFactory::createOne(['listedAt' => new \DateTimeImmutable('2026-01-01')]);
        $newArticle = ArticleFactory::createOne(['listedAt' => new \DateTimeImmutable('2026-02-01')]);

        $client->request('GET', '/api/v1/articles');

        self::assertSame(
            [$this->id($newArticle), $this->id($oldArticle)],
            $this->ids($this->decodeJsonResponse($client)),
        );
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function invalidQueries(): iterable
    {
        yield 'productType' => ['productType=abc', 'productType'];
        yield 'manufacturer' => ['manufacturer=1', 'manufacturer'];
        yield 'productModel' => ['productModel=x', 'productModel'];
        yield 'productVersion' => ['productVersion=abc', 'productVersion'];
        yield 'sort' => ['sort=name_asc', 'sort'];
    }

    #[DataProvider('invalidQueries')]
    public function testInvalidQueryReturns422(string $query, string $field): void
    {
        $client = self::createClient();

        $client->request('GET', '/api/v1/articles?' . $query);

        $this->assertValidationProblemForField($client, $field);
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
        yield 'page=1001' => ['page=1001'];
        yield 'page=PHP_INT_MAX' => ['page=9223372036854775807'];
        yield 'page above PHP_INT_MAX' => ['page=99999999999999999999'];
    }

    public function testPageMaximum1000Returns200(): void
    {
        $client = self::createClient();

        $client->request('GET', '/api/v1/articles?page=1000');

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        $body = $this->decodeJsonResponse($client);
        self::assertSame([], $body['items']);
    }

    #[DataProvider('invalidPagination')]
    public function testInvalidPaginationReturns422(string $query): void
    {
        $client = self::createClient();

        $client->request('GET', '/api/v1/articles?' . $query);

        $this->assertProblem($client, Response::HTTP_UNPROCESSABLE_ENTITY, '/problems/validation-failed');
    }

    public function testTokenIsIgnored(): void
    {
        $client = self::createClient();
        $article = ArticleFactory::createOne();
        $uris = ['/api/v1/articles', '/api/v1/articles/' . $this->id($article)];
        $expected = [];
        foreach ($uris as $uri) {
            $client->request('GET', $uri);
            self::assertResponseStatusCodeSame(Response::HTTP_OK);
            $expected[$uri] = (string) $client->getResponse()->getContent();
        }

        foreach ([$this->adminAccessToken(), 'kein.gueltiges.token'] as $token) {
            foreach ($uris as $uri) {
                $client->request('GET', $uri, server: ['HTTP_AUTHORIZATION' => 'Bearer ' . $token]);

                self::assertResponseStatusCodeSame(Response::HTTP_OK);
                self::assertSame($expected[$uri], (string) $client->getResponse()->getContent());
            }
        }
    }

    /**
     * @param array<mixed> $object
     */
    private function assertWithoutInternalFields(array $object): void
    {
        foreach (self::INTERNAL_FIELDS as $field) {
            self::assertArrayNotHasKey($field, $object);
        }
    }

    private function id(Article $article): string
    {
        return $article->getId()->toRfc4122();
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
