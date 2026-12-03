<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api\V1\Admin;

use App\Entity\Article;
use App\Entity\Color;
use App\Entity\ProductAttribute;
use App\Entity\ProductVersion;
use App\Tests\Factory\ArticleFactory;
use App\Tests\Factory\ColorFactory;
use App\Tests\Factory\CustomerFactory;
use App\Tests\Factory\ManufacturerFactory;
use App\Tests\Factory\OrderFactory;
use App\Tests\Factory\ProductAttributeFactory;
use App\Tests\Factory\ProductModelFactory;
use App\Tests\Factory\ProductTypeFactory;
use App\Tests\Factory\ProductVersionFactory;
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

final class ArticleApiTest extends WebTestCase
{
    use AdminApiRequestTrait;
    use AdminAuthenticatedClientTrait;
    use AuthenticatedClientTrait;
    use ClockSensitiveTrait;
    use ProblemDetailsAssertionsTrait;

    private const string PATH = '/api/v1/admin/articles';
    private const string NOW = '2026-06-15T10:00:00+00:00';
    private const string UNKNOWN_MESSAGE = 'Unbekannt oder gelöscht.';

    /** @var list<string> */
    private const array DETAIL_KEYS = [
        'id',
        'productVersion',
        'productModel',
        'manufacturer',
        'productType',
        'color',
        'condition',
        'price',
        'description',
        'attributeValues',
        'listedAt',
        'updatedAt',
        'revision',
        'reserved',
        'reservedUntil',
        'reservedByOrderId',
        'sold',
        'soldAt',
        'orderId',
        'deletedAt',
    ];

    public function testSampleArticleCanBeCreatedCompletelyViaApiAndDetailContainsAllFields(): void
    {
        self::mockTime('2026-06-15 10:00:00');
        $client = self::createClient();

        $productType = $this->create($client, 'product-types', ['name' => 'Smartphone']);
        $manufacturer = $this->create($client, 'manufacturers', ['name' => 'Apple']);
        $productModel = $this->create($client, 'product-models', [
            'name' => 'iPhone',
            'manufacturerId' => $manufacturer,
            'productTypeId' => $productType,
        ]);
        $productVersion = $this->create(
            $client,
            'product-versions',
            ['name' => '13 pro max', 'productModelId' => $productModel],
        );
        $color = $this->create($client, 'colors', ['name' => 'Obsidian']);
        $storage = $this->create($client, 'product-attributes', [
            'name' => 'Speicher',
            'productTypeId' => $productType,
            'dataType' => 'integer',
            'unit' => 'GB',
            'required' => true,
        ]);

        $created = $this->adminApiRequest($client, 'POST', self::PATH, [
            'productVersionId' => $productVersion,
            'colorId' => $color,
            'condition' => 'very_good',
            'price' => 79900,
            'description' => 'Kaum benutzt, mit Originalverpackung.',
            'attributeValues' => [['productAttributeId' => $storage, 'value' => 256]],
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $id = $created['id'];
        self::assertIsString($id);
        self::assertResponseHeaderSame('Location', self::PATH . '/' . $id);

        $detail = $this->adminApiRequest($client, 'GET', self::PATH . '/' . $id);

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        self::assertSame(self::DETAIL_KEYS, array_keys($detail));
        self::assertSame($detail, $created);
        self::assertSame([
            'id' => $id,
            'productVersion' => ['id' => $productVersion, 'name' => '13 pro max'],
            'productModel' => ['id' => $productModel, 'name' => 'iPhone'],
            'manufacturer' => ['id' => $manufacturer, 'name' => 'Apple'],
            'productType' => ['id' => $productType, 'name' => 'Smartphone'],
            'color' => ['id' => $color, 'name' => 'Obsidian'],
            'condition' => 'very_good',
            'price' => 79900,
            'description' => 'Kaum benutzt, mit Originalverpackung.',
            'attributeValues' => [
                ['productAttributeId' => $storage, 'name' => 'Speicher', 'value' => 256, 'unit' => 'GB'],
            ],
            'listedAt' => self::NOW,
            'updatedAt' => self::NOW,
            'revision' => 1,
            'reserved' => false,
            'reservedUntil' => null,
            'reservedByOrderId' => null,
            'sold' => false,
            'soldAt' => null,
            'orderId' => null,
            'deletedAt' => null,
        ], $detail);
    }

    public function testSecondProductTypeWithOwnAttributesCanBeCreated(): void
    {
        $client = self::createClient();

        $productType = $this->create($client, 'product-types', ['name' => 'Laptop']);
        $manufacturer = $this->create($client, 'manufacturers', ['name' => 'Lenovo']);
        $productModel = $this->create($client, 'product-models', [
            'name' => 'ThinkPad',
            'manufacturerId' => $manufacturer,
            'productTypeId' => $productType,
        ]);
        $productVersion = $this->create(
            $client,
            'product-versions',
            ['name' => 'X1 Carbon', 'productModelId' => $productModel],
        );
        $color = $this->create($client, 'colors', ['name' => 'Schwarz']);
        $inch = $this->create($client, 'product-attributes', [
            'name' => 'Bildschirmdiagonale',
            'productTypeId' => $productType,
            'dataType' => 'integer',
            'unit' => 'Zoll',
            'required' => true,
        ]);
        $processor = $this->create($client, 'product-attributes', [
            'name' => 'Prozessor',
            'productTypeId' => $productType,
            'dataType' => 'text',
            'unit' => null,
            'required' => false,
        ]);

        $body = $this->adminApiRequest($client, 'POST', self::PATH, [
            'productVersionId' => $productVersion,
            'colorId' => $color,
            'condition' => 'good',
            'price' => 120000,
            'description' => 'Business-Laptop',
            'attributeValues' => [
                ['productAttributeId' => $processor, 'value' => 'Intel Core i7'],
                ['productAttributeId' => $inch, 'value' => 14],
            ],
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
        self::assertSame(
            [
                ['productAttributeId' => $inch, 'name' => 'Bildschirmdiagonale', 'value' => 14, 'unit' => 'Zoll'],
                ['productAttributeId' => $processor, 'name' => 'Prozessor', 'value' => 'Intel Core i7', 'unit' => null],
            ],
            $body['attributeValues'],
        );
        self::assertSame(['id' => $productType, 'name' => 'Laptop'], $body['productType']);
    }

    public function testListSortsAndSoldFilterWorks(): void
    {
        $client = self::createClient();
        $oldArticle = ArticleFactory::createOne(['listedAt' => new \DateTimeImmutable('2026-01-01')]);
        $newArticle = ArticleFactory::createOne(['listedAt' => new \DateTimeImmutable('2026-03-01')]);
        $sold = ArticleFactory::new(['listedAt' => new \DateTimeImmutable('2026-02-01')])
            ->sold()
            ->create();
        ArticleFactory::new()->deleted()->create();

        $all = $this->adminApiRequest($client, 'GET', self::PATH);
        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        self::assertSame(
            [$newArticle->getId()->toRfc4122(), $sold->getId()->toRfc4122(), $oldArticle->getId()->toRfc4122()],
            $this->ids($all),
        );
        self::assertSame(3, $all['total']);
        self::assertSame(1, $all['page']);
        self::assertSame(20, $all['limit']);

        self::assertSame(
            [$sold->getId()->toRfc4122()],
            $this->ids($this->adminApiRequest($client, 'GET', self::PATH . '?sold=true')),
        );
        self::assertSame(
            [$newArticle->getId()->toRfc4122(), $oldArticle->getId()->toRfc4122()],
            $this->ids($this->adminApiRequest($client, 'GET', self::PATH . '?sold=false')),
        );
        self::assertCount(1, $this->ids($this->adminApiRequest($client, 'GET', self::PATH . '?deleted=true')));

        $page = $this->adminApiRequest($client, 'GET', self::PATH . '?page=2&limit=2');
        self::assertSame([$oldArticle->getId()->toRfc4122()], $this->ids($page));
        self::assertSame(3, $page['total']);
    }

    public function testListWithInvalidPaginationReturns422(): void
    {
        $client = self::createClient();

        $this->adminApiRequest($client, 'GET', self::PATH . '?limit=101');

        $this->assertValidationProblemForField($client, 'limit');
    }

    public function testSoldArticleInListAndDetailWithOrderIdWithoutCustomerData(): void
    {
        $client = self::createClient();
        $customer = CustomerFactory::createOne();
        $order = OrderFactory::new()->forCustomer($customer)->completed()->create();
        $article = ArticleFactory::new()->sold($order, new \DateTimeImmutable('2026-05-05 12:00:00'))->create();
        $id = $article->getId()->toRfc4122();

        $detail = $this->adminApiRequest($client, 'GET', self::PATH . '/' . $id);
        $raw = (string) $client->getResponse()->getContent();

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        self::assertTrue($detail['sold']);
        self::assertSame('2026-05-05T12:00:00+00:00', $detail['soldAt']);
        self::assertSame($order->getId()->toRfc4122(), $detail['orderId']);
        self::assertArrayNotHasKey('kaeufer', $detail);
        self::assertStringNotContainsString($customer->getEmail(), $raw);
        self::assertStringNotContainsString($customer->getId()->toRfc4122(), $raw);

        $listResponse = $this->adminApiRequest($client, 'GET', self::PATH . '?sold=true');
        self::assertIsArray($listResponse['items']);
        $item = $listResponse['items'][0];
        self::assertIsArray($item);
        self::assertTrue($item['sold']);
        self::assertSame($order->getId()->toRfc4122(), $item['orderId']);
        self::assertStringNotContainsString($customer->getEmail(), (string) $client->getResponse()->getContent());
    }

    public function testDetailShowsActiveReservationWithLockedUntilAndLockedOrderId(): void
    {
        self::mockTime('2026-06-15 10:00:00');
        $client = self::createClient();
        $order = OrderFactory::new()->create();
        $article = ArticleFactory::new()->reserved($order)->create();

        $detail = $this->adminApiRequest($client, 'GET', self::PATH . '/' . $article->getId()->toRfc4122());

        self::assertTrue($detail['reserved']);
        self::assertSame('2026-06-15T11:00:00+00:00', $detail['reservedUntil']);
        self::assertSame($order->getId()->toRfc4122(), $detail['reservedByOrderId']);
        self::assertNull($detail['orderId']);
    }

    public function testExpiredReservationIsNotLockedAndHasNoReservationData(): void
    {
        self::mockTime('2026-06-15 10:00:00');
        $client = self::createClient();
        $article = ArticleFactory::new()->reserved(null, new \DateTimeImmutable('2026-06-15 09:59:59'))->create();
        $id = $article->getId()->toRfc4122();

        $detail = $this->adminApiRequest($client, 'GET', self::PATH . '/' . $id);

        self::assertFalse($detail['reserved']);
        self::assertNull($detail['reservedUntil']);
        self::assertNull($detail['reservedByOrderId']);

        $listResponse = $this->adminApiRequest($client, 'GET', self::PATH);
        self::assertIsArray($listResponse['items']);
        self::assertIsArray($listResponse['items'][0]);
        self::assertFalse($listResponse['items'][0]['reserved']);
        self::assertNull($listResponse['items'][0]['reservedByOrderId']);
    }

    public function testReservationEndsExactlyAtLockedUntilTime(): void
    {
        self::mockTime('2026-06-15 10:00:00');
        $client = self::createClient();
        $article = ArticleFactory::new()->reserved(null, new \DateTimeImmutable('2026-06-15 10:00:00'))->create();

        $detail = $this->adminApiRequest($client, 'GET', self::PATH . '/' . $article->getId()->toRfc4122());

        self::assertFalse($detail['reserved']);
        self::assertNull($detail['reservedByOrderId']);
    }

    public function testDetailUnknownArticleReturns404(): void
    {
        $client = self::createClient();

        $this->adminApiRequest($client, 'GET', self::PATH . '/' . Uuid::v7()->toRfc4122());

        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

    /** @return iterable<string, array{string, string, string|null}> case, field with error, expected message */
    public static function invalidInputs(): iterable
    {
        yield 'Version missing' => ['versionId fehlt', 'productVersionId', null];
        yield 'Color missing' => ['farbeId fehlt', 'colorId', null];
        yield 'Condition missing' => ['zustand fehlt', 'condition', null];
        yield 'Price missing' => ['preis fehlt', 'price', null];
        yield 'Description empty' => ['beschreibung leer', 'description', null];
        yield 'Price negative' => ['preis negativ', 'price', null];
        yield 'Price above maximum' => ['preis über Maximum', 'price', null];
        yield 'Condition invalid' => ['zustand ungültig', 'condition', null];
        yield 'Attribute of other product type' => [
            'eigenschaft fremder warentyp',
            'attributeValues[1].productAttributeId',
            null,
        ];
        yield 'Text for integer' => ['text bei ganzzahl', 'attributeValues[0].value', null];
        yield 'Required attribute missing' => ['pflicht fehlt', 'attributeValues', null];
        yield 'Empty text' => ['leerer text', 'attributeValues[1].value', null];
        yield 'Value above Int32' => ['wert über int32', 'attributeValues[0].value', null];
        yield 'Value below Int32' => ['wert unter int32', 'attributeValues[0].value', null];
        yield 'Attribute unknown' => [
            'eigenschaft unbekannt',
            'attributeValues[1].productAttributeId',
            self::UNKNOWN_MESSAGE,
        ];
        yield 'Attribute deleted' => [
            'eigenschaft gelöscht',
            'attributeValues[1].productAttributeId',
            self::UNKNOWN_MESSAGE,
        ];
        yield 'Attribute duplicate' => ['eigenschaft doppelt', 'attributeValues[1].productAttributeId', null];
        yield 'Color deleted' => ['farbe gelöscht', 'colorId', self::UNKNOWN_MESSAGE];
        yield 'Color unknown' => ['farbe unbekannt', 'colorId', self::UNKNOWN_MESSAGE];
        yield 'Version deleted' => ['version gelöscht', 'productVersionId', self::UNKNOWN_MESSAGE];
        yield 'Model of version deleted' => ['modell gelöscht', 'productVersionId', self::UNKNOWN_MESSAGE];
        yield 'revision on create' => ['revision bei post', 'revision', null];
        yield 'unknown field' => ['unbekanntes feld', 'foo', null];
    }

    #[DataProvider('invalidInputs')]
    public function testCreateInvalidInputReturns422AtField(string $scenario, string $field, ?string $message): void
    {
        $client = self::createClient();
        $context = $this->context();

        $this->adminApiRequest($client, 'POST', self::PATH, $this->payloadFor($scenario, $context));

        $messages = $this->assertValidationProblemForField($client, $field);
        if ($message !== null) {
            self::assertSame([$message], $messages[$field]);
        }
        self::assertSame(0, $this->articleCount());
    }

    /**
     * @return iterable<string, array{string, mixed}>
     */
    public static function forbiddenFields(): iterable
    {
        yield 'reserved' => ['reserved', true];
        yield 'sold' => ['sold', true];
        yield 'soldAt' => ['soldAt', '2026-01-01T00:00:00+00:00'];
        yield 'reservedUntil' => ['reservedUntil', '2030-01-01T00:00:00+00:00'];
        yield 'reservedByOrderId' => ['reservedByOrderId', '0190a0a0-0000-7000-8000-000000000001'];
        yield 'orderId' => ['orderId', '0190a0a0-0000-7000-8000-000000000001'];
        yield 'kaeufer' => ['kaeufer', '0190a0a0-0000-7000-8000-000000000001'];
    }

    #[DataProvider('forbiddenFields')]
    public function testForbiddenFieldsReturn422AndArticleUnchanged(string $field, mixed $value): void
    {
        $client = self::createClient();
        $article = ArticleFactory::createOne(['price' => 1000]);
        $id = $article->getId()->toRfc4122();
        $payload = $this->putPayload($article->getProductVersion(), $article->getColor(), 1);
        $payload['price'] = 5;
        $payload[$field] = $value;
        $before = $this->adminApiRequest($client, 'GET', self::PATH . '/' . $id);

        $this->adminApiRequest($client, 'PUT', self::PATH . '/' . $id, $payload);

        $messages = $this->assertValidationProblemForField($client, $field);
        self::assertSame(['Dieses Feld ist nicht erlaubt.'], $messages[$field]);
        self::assertSame($before, $this->adminApiRequest($client, 'GET', self::PATH . '/' . $id));
    }

    public function testForbiddenFieldsOnCreateReturn422(): void
    {
        $client = self::createClient();
        $context = $this->context();
        $payload = $this->payloadFor('gültig', $context);
        $payload['reserved'] = true;

        $this->adminApiRequest($client, 'POST', self::PATH, $payload);

        $this->assertValidationProblemForField($client, 'reserved');
        self::assertSame(0, $this->articleCount());
    }

    public function testUnknownFieldInNestedAttributeValueOnCreateReturns422WithWireFieldPath(): void
    {
        $client = self::createClient();
        $context = $this->context();
        $payload = $this->payloadFor('gültig', $context);
        $payload['attributeValues'] = [
            ['productAttributeId' => $this->idOf($context['storage']), 'value' => '1', 'bogus' => 1],
        ];

        $this->adminApiRequest($client, 'POST', self::PATH, $payload);

        $messages = $this->assertValidationProblemForField($client, 'attributeValues[0].bogus');
        self::assertSame(['Dieses Feld ist nicht erlaubt.'], $messages['attributeValues[0].bogus']);
        self::assertSame(0, $this->articleCount());
    }

    public function testUnknownFieldInNestedAttributeValueOnUpdateReturns422WithWireFieldPath(): void
    {
        $client = self::createClient();
        $article = ArticleFactory::createOne(['price' => 1000]);
        $payload = $this->putPayload($article->getProductVersion(), $article->getColor(), 1);
        $payload['attributeValues'] = [['productAttributeId' => Uuid::v7()->toRfc4122(), 'value' => '1', 'bogus' => 1]];

        $this->adminApiRequest($client, 'PUT', self::PATH . '/' . $article->getId()->toRfc4122(), $payload);

        $this->assertValidationProblemForField($client, 'attributeValues[0].bogus');
    }

    public function testUpdateReplacesFieldsAndAttributeValuesCompletely(): void
    {
        self::mockTime('2026-06-15 10:00:00');
        $client = self::createClient();
        $context = $this->context();
        $article = ArticleFactory::new([
            'productVersion' => $context['productVersion'],
            'color' => $context['color'],
            'price' => 1000,
            'description' => 'alt',
            'listedAt' => new \DateTimeImmutable('2026-01-01'),
        ])
            ->withAttributeValue($context['storage'], 128)
            ->withAttributeValue($context['code'], 'abc')
            ->create();
        $newColor = ColorFactory::createOne(['name' => 'Silber']);
        $newVersion = ProductVersionFactory::createOne([
            'name' => 'Neu',
            'productModel' => ProductModelFactory::createOne([
                'manufacturer' => $context['productVersion']->getProductModel()->getManufacturer(),
                'productType' => $context['productType'],
            ]),
        ]);
        $id = $article->getId()->toRfc4122();

        $body = $this->adminApiRequest($client, 'PUT', self::PATH . '/' . $id, [
            'productVersionId' => $newVersion->getId()->toRfc4122(),
            'colorId' => $newColor->getId()->toRfc4122(),
            'condition' => 'defective',
            'price' => 0,
            'description' => 'neu beschrieben',
            'attributeValues' => [['productAttributeId' => $context['storage']->getId()->toRfc4122(), 'value' => 512]],
            'revision' => 1,
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        self::assertSame(2, $body['revision']);
        self::assertSame(self::NOW, $body['updatedAt']);
        self::assertSame('2026-01-01T00:00:00+00:00', $body['listedAt']);
        self::assertSame('defective', $body['condition']);
        self::assertSame(0, $body['price']);
        self::assertSame('neu beschrieben', $body['description']);
        self::assertSame('Neu', $this->field($body['productVersion'], 'name'));
        self::assertSame('Silber', $this->field($body['color'], 'name'));
        self::assertSame(
            [[
                'productAttributeId' => $context['storage']->getId()->toRfc4122(),
                'name' => 'Speicher',
                'value' => 512,
                'unit' => 'GB',
            ]],
            $body['attributeValues'],
        );
        self::assertSame($body, $this->adminApiRequest($client, 'GET', self::PATH . '/' . $id));
    }

    public function testUpdateWithUnchangedDeletedColorAndVersionIsAllowed(): void
    {
        $client = self::createClient();
        $context = $this->context();
        $article = ArticleFactory::createOne([
            'productVersion' => $context['productVersion'],
            'color' => $context['color'],
        ]);
        $context['color']->markDeleted(new \DateTimeImmutable('2026-02-01'));
        $context['productVersion']->markDeleted(new \DateTimeImmutable('2026-02-01'));
        $this->entityManager()->flush();
        $payload = $this->putPayload($context['productVersion'], $context['color'], 1);
        $payload['attributeValues'] = [
            ['productAttributeId' => $context['storage']->getId()->toRfc4122(), 'value' => 64],
        ];

        $body = $this->adminApiRequest($client, 'PUT', self::PATH . '/' . $article->getId()->toRfc4122(), $payload);

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        self::assertSame(2, $body['revision']);
    }

    public function testUpdateKeepsValueOfDeletedAttribute(): void
    {
        $client = self::createClient();
        $context = $this->context();
        $article = ArticleFactory::new(['productVersion' => $context['productVersion'], 'color' => $context['color']])
            ->withAttributeValue($context['storage'], 64)
            ->withAttributeValue($context['code'], 'abc')
            ->create();
        $context['code']->markDeleted(new \DateTimeImmutable('2026-02-01'));
        $this->entityManager()->flush();
        $payload = $this->putPayload($context['productVersion'], $context['color'], 1);
        $payload['attributeValues'] = [
            ['productAttributeId' => $context['storage']->getId()->toRfc4122(), 'value' => 64],
            ['productAttributeId' => $context['code']->getId()->toRfc4122(), 'value' => 'xyz'],
        ];

        $body = $this->adminApiRequest($client, 'PUT', self::PATH . '/' . $article->getId()->toRfc4122(), $payload);

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        self::assertIsArray($body['attributeValues']);
        self::assertCount(2, $body['attributeValues']);
    }

    public function testUpdateWithoutRevisionReturns422(): void
    {
        $client = self::createClient();
        $article = ArticleFactory::createOne();
        $payload = $this->putPayload($article->getProductVersion(), $article->getColor(), null);

        $this->adminApiRequest($client, 'PUT', self::PATH . '/' . $article->getId()->toRfc4122(), $payload);

        $this->assertValidationProblemForField($client, 'revision');
    }

    public function testUpdateWithOutdatedRevisionReturns409(): void
    {
        $client = self::createClient();
        $article = ArticleFactory::createOne(['price' => 1000]);
        $id = $article->getId()->toRfc4122();
        $payload = $this->putPayload($article->getProductVersion(), $article->getColor(), 1);
        $payload['price'] = 2000;
        $this->adminApiRequest($client, 'PUT', self::PATH . '/' . $id, $payload);
        self::assertResponseStatusCodeSame(Response::HTTP_OK);

        // Second writer with the meanwhile stale revision 1.
        $payload['price'] = 3000;
        $this->adminApiRequest($client, 'PUT', self::PATH . '/' . $id, $payload);

        $this->assertProblem($client, Response::HTTP_CONFLICT, '/problems/revision-conflict');
        self::assertSame(2000, $this->adminApiRequest($client, 'GET', self::PATH . '/' . $id)['price']);
    }

    public function testUpdateSoldArticleReturns409(): void
    {
        $client = self::createClient();
        $article = ArticleFactory::new(['price' => 1000])->sold()->create();
        $id = $article->getId()->toRfc4122();
        $payload = $this->putPayload($article->getProductVersion(), $article->getColor(), 1);
        $payload['price'] = 5;

        $this->adminApiRequest($client, 'PUT', self::PATH . '/' . $id, $payload);

        $this->assertProblem($client, Response::HTTP_CONFLICT, '/problems/article-sold');
        self::assertSame(1000, $this->adminApiRequest($client, 'GET', self::PATH . '/' . $id)['price']);
    }

    public function testDeletingSoldArticleReturns409(): void
    {
        $client = self::createClient();
        $article = ArticleFactory::new()->sold()->create();
        $id = $article->getId()->toRfc4122();

        $this->adminApiRequest($client, 'DELETE', self::PATH . '/' . $id);

        $this->assertProblem($client, Response::HTTP_CONFLICT, '/problems/article-sold');
        self::assertNull($this->adminApiRequest($client, 'GET', self::PATH . '/' . $id)['deletedAt']);
    }

    public function testReservedArticleWithChangedPriceReturns409AndRemainsUnchanged(): void
    {
        self::mockTime('2026-06-15 10:00:00');
        $client = self::createClient();
        $until = new \DateTimeImmutable('2026-06-15 10:30:00');
        $article = ArticleFactory::new(['price' => 1000])->reserved(null, $until)->create();
        $id = $article->getId()->toRfc4122();
        $payload = $this->putPayload($article->getProductVersion(), $article->getColor(), 1);
        $payload['price'] = 2000;

        $this->adminApiRequest($client, 'PUT', self::PATH . '/' . $id, $payload);

        $problem = $this->assertProblem($client, Response::HTTP_CONFLICT, '/problems/article-reserved');
        self::assertIsString($problem['detail'] ?? null);
        self::assertStringContainsString('Preis', $problem['detail']);
        self::assertStringContainsString('2026-06-15T10:30:00+00:00', $problem['detail']);
        self::assertStringNotContainsString('freigeben', $problem['detail']);
        $detail = $this->adminApiRequest($client, 'GET', self::PATH . '/' . $id);
        self::assertSame(1000, $detail['price']);
        self::assertSame(1, $detail['revision']);
    }

    public function testReservedArticleWithSamePriceAndOtherFieldsReturns200(): void
    {
        self::mockTime('2026-06-15 10:00:00');
        $client = self::createClient();
        $until = new \DateTimeImmutable('2026-06-15 10:30:00');
        $article = ArticleFactory::new(['price' => 1000])->reserved(null, $until)->create();
        $payload = $this->putPayload($article->getProductVersion(), $article->getColor(), 1);
        $payload['description'] = 'Geänderte Beschreibung';

        $body = $this->adminApiRequest($client, 'PUT', self::PATH . '/' . $article->getId()->toRfc4122(), $payload);

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        self::assertTrue($body['reserved']);
        self::assertSame('Geänderte Beschreibung', $body['description']);
    }

    public function testDeletingReservedArticleReturns409AndArticleRemains(): void
    {
        self::mockTime('2026-06-15 10:00:00');
        $client = self::createClient();
        $until = new \DateTimeImmutable('2026-06-15 10:30:00');
        $article = ArticleFactory::new()->reserved(null, $until)->create();
        $id = $article->getId()->toRfc4122();

        $this->adminApiRequest($client, 'DELETE', self::PATH . '/' . $id);

        $problem = $this->assertProblem($client, Response::HTTP_CONFLICT, '/problems/article-reserved');
        self::assertIsString($problem['detail'] ?? null);
        self::assertStringContainsString('2026-06-15T10:30:00+00:00', $problem['detail']);
        self::assertStringNotContainsString('freigeben', $problem['detail']);
        self::assertNull($this->adminApiRequest($client, 'GET', self::PATH . '/' . $id)['deletedAt']);
    }

    public function testExpiredReservationAllowsPriceChangeAndDeletion(): void
    {
        self::mockTime('2026-06-15 10:00:00');
        $client = self::createClient();
        $until = new \DateTimeImmutable('2026-06-15 10:00:00');
        $article = ArticleFactory::new(['price' => 1000])->reserved(null, $until)->create();
        $id = $article->getId()->toRfc4122();
        $payload = $this->putPayload($article->getProductVersion(), $article->getColor(), 1);
        $payload['price'] = 2000;

        $body = $this->adminApiRequest($client, 'PUT', self::PATH . '/' . $id, $payload);
        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        self::assertSame(2000, $body['price']);

        $this->adminApiRequest($client, 'DELETE', self::PATH . '/' . $id);
        self::assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);
    }

    public function testDeleteReturns204AndDetailShowsDeletedAt(): void
    {
        self::mockTime('2026-06-15 10:00:00');
        $client = self::createClient();
        $article = ArticleFactory::createOne();
        $id = $article->getId()->toRfc4122();

        $this->adminApiRequest($client, 'DELETE', self::PATH . '/' . $id);

        self::assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);
        $detail = $this->adminApiRequest($client, 'GET', self::PATH . '/' . $id);
        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        self::assertSame(self::NOW, $detail['deletedAt']);
        self::assertSame([], $this->ids($this->adminApiRequest($client, 'GET', self::PATH)));
        self::assertSame([$id], $this->ids($this->adminApiRequest($client, 'GET', self::PATH . '?deleted=true')));
    }

    public function testPutAndDeleteOnDeletedOrUnknownArticleReturn404(): void
    {
        $client = self::createClient();
        $deleted = ArticleFactory::new()->deleted()->create();
        $payload = $this->putPayload($deleted->getProductVersion(), $deleted->getColor(), 1);

        foreach ([$deleted->getId()->toRfc4122(), Uuid::v7()->toRfc4122()] as $id) {
            $this->adminApiRequest($client, 'PUT', self::PATH . '/' . $id, $payload);
            self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);

            $this->adminApiRequest($client, 'DELETE', self::PATH . '/' . $id);
            self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        }
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function create(KernelBrowser $client, string $resource, array $payload): string
    {
        $body = $this->adminApiRequest($client, 'POST', '/api/v1/admin/' . $resource, $payload);
        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
        self::assertIsString($body['id']);

        return $body['id'];
    }

    /**
     * Smartphone context: storage (integer, required), code (text), foreign product type with its own attribute.
     *
     * @return array{
     *     productType: \App\Entity\ProductType,
     *     productVersion: ProductVersion,
     *     color: Color,
     *     storage: ProductAttribute,
     *     code: ProductAttribute,
     *     other: ProductAttribute,
     *     deleted: ProductAttribute,
     *     deletedColor: Color,
     *     deletedVersion: ProductVersion,
     *     versionOfDeletedModel: ProductVersion
     * }
     */
    private function context(): array
    {
        $productType = ProductTypeFactory::createOne(['name' => 'Smartphone']);
        $manufacturer = ManufacturerFactory::createOne();
        $productModel = ProductModelFactory::createOne([
            'manufacturer' => $manufacturer,
            'productType' => $productType,
        ]);

        return [
            'productType' => $productType,
            'productVersion' => ProductVersionFactory::createOne(['name' => '13', 'productModel' => $productModel]),
            'color' => ColorFactory::createOne(),
            'storage' => ProductAttributeFactory::new(['name' => 'Speicher', 'productType' => $productType])
                ->integer('GB')->required()->create(),
            'code' => ProductAttributeFactory::createOne(['name' => 'Code', 'productType' => $productType]),
            'other' => ProductAttributeFactory::createOne(['name' => 'Fremd']),
            'deleted' => ProductAttributeFactory::new(['name' => 'Alt', 'productType' => $productType])
                ->deleted()->create(),
            'deletedColor' => ColorFactory::new()->deleted()->create(),
            'deletedVersion' => ProductVersionFactory::new(['productModel' => $productModel])->deleted()->create(),
            'versionOfDeletedModel' => ProductVersionFactory::createOne([
                'productModel' => ProductModelFactory::createOne([
                    'manufacturer' => $manufacturer,
                    'productType' => $productType,
                ]),
            ]),
        ];
    }

    /**
     * @param array<string, mixed> $k
     *
     * @return array<string, mixed>
     */
    private function payloadFor(string $scenario, array $k): array
    {
        $storage = $this->idOf($k['storage']);
        $code = $this->idOf($k['code']);
        $payload = [
            'productVersionId' => $this->idOf($k['productVersion']),
            'colorId' => $this->idOf($k['color']),
            'condition' => 'good',
            'price' => 1000,
            'description' => 'Beschreibung',
            'attributeValues' => [['productAttributeId' => $storage, 'value' => 64]],
        ];
        $withSecond = static fn (array $second): array => [
            ...$payload,
            'attributeValues' => [['productAttributeId' => $storage, 'value' => 64], $second],
        ];

        return match ($scenario) {
            'gültig' => $payload,
            'versionId fehlt' => array_diff_key($payload, ['productVersionId' => 1]),
            'farbeId fehlt' => array_diff_key($payload, ['colorId' => 1]),
            'zustand fehlt' => array_diff_key($payload, ['condition' => 1]),
            'preis fehlt' => array_diff_key($payload, ['price' => 1]),
            'beschreibung leer' => [...$payload, 'description' => '   '],
            'preis negativ' => [...$payload, 'price' => -1],
            'preis über Maximum' => [...$payload, 'price' => 100_000_001],
            'zustand ungültig' => [...$payload, 'condition' => 'kaputt'],
            'eigenschaft fremder warentyp' => $withSecond(
                ['productAttributeId' => $this->idOf($k['other']), 'value' => 'x'],
            ),
            'text bei ganzzahl' => [
                ...$payload,
                'attributeValues' => [['productAttributeId' => $storage, 'value' => '256']],
            ],
            'pflicht fehlt' => [...$payload, 'attributeValues' => [['productAttributeId' => $code, 'value' => 'x']]],
            'leerer text' => $withSecond(['productAttributeId' => $code, 'value' => '   ']),
            'wert über int32' => [
                ...$payload,
                'attributeValues' => [['productAttributeId' => $storage, 'value' => 2147483648]],
            ],
            'wert unter int32' => [
                ...$payload,
                'attributeValues' => [['productAttributeId' => $storage, 'value' => -2147483649]],
            ],
            'eigenschaft unbekannt' => $withSecond(['productAttributeId' => Uuid::v7()->toRfc4122(), 'value' => 'x']),
            'eigenschaft gelöscht' => $withSecond(['productAttributeId' => $this->idOf($k['deleted']), 'value' => 'x']),
            'eigenschaft doppelt' => $withSecond(['productAttributeId' => $storage, 'value' => 128]),
            'farbe gelöscht' => [...$payload, 'colorId' => $this->idOf($k['deletedColor'])],
            'farbe unbekannt' => [...$payload, 'colorId' => Uuid::v7()->toRfc4122()],
            'version gelöscht' => [...$payload, 'productVersionId' => $this->idOf($k['deletedVersion'])],
            'modell gelöscht' => $this->withDeletedModel($payload, $k),
            'revision bei post' => [...$payload, 'revision' => 1],
            'unbekanntes feld' => [...$payload, 'foo' => 'bar'],
            default => throw new \InvalidArgumentException('Unbekannter Fall: ' . $scenario),
        };
    }

    /**
     * @param array<string, mixed> $payload
     * @param array<string, mixed> $k
     *
     * @return array<string, mixed>
     */
    private function withDeletedModel(array $payload, array $k): array
    {
        $productVersion = $k['versionOfDeletedModel'];
        self::assertInstanceOf(ProductVersion::class, $productVersion);
        $productVersion->getProductModel()->markDeleted(new \DateTimeImmutable('2026-02-01'));
        $this->entityManager()->flush();

        return [...$payload, 'productVersionId' => $productVersion->getId()->toRfc4122()];
    }

    private function idOf(mixed $entity): string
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
    private function putPayload(ProductVersion $productVersion, Color $color, ?int $revision): array
    {
        $payload = [
            'productVersionId' => $productVersion->getId()->toRfc4122(),
            'colorId' => $color->getId()->toRfc4122(),
            'condition' => 'good',
            'price' => 1000,
            'description' => 'Beschreibung',
            'attributeValues' => [],
        ];
        if ($revision !== null) {
            $payload['revision'] = $revision;
        }

        return $payload;
    }

    /**
     * @param array<string, mixed> $page
     *
     * @return list<string>
     */
    private function ids(array $page): array
    {
        self::assertIsArray($page['items']);
        $ids = [];
        foreach ($page['items'] as $item) {
            self::assertIsArray($item);
            self::assertIsString($item['id']);
            $ids[] = $item['id'];
        }

        return $ids;
    }

    private function field(mixed $object, string $name): mixed
    {
        self::assertIsArray($object);

        return $object[$name];
    }

    private function articleCount(): int
    {
        return $this->entityManager()->getRepository(Article::class)->count([]);
    }

    private function entityManager(): EntityManagerInterface
    {
        $em = self::getContainer()->get('doctrine.orm.entity_manager');
        self::assertInstanceOf(EntityManagerInterface::class, $em);

        return $em;
    }
}
