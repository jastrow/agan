<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api\V1\Admin;

use App\Entity\Article;
use App\Tests\Factory\ArticleFactory;
use App\Tests\Factory\ManufacturerFactory;
use App\Tests\Factory\ProductModelFactory;
use App\Tests\Factory\ProductTypeFactory;
use App\Tests\Factory\ProductVersionFactory;
use App\Tests\Support\AdminApiRequestTrait;
use App\Tests\Support\AdminAuthenticatedClientTrait;
use App\Tests\Support\AuthenticatedClientTrait;
use App\Tests\Support\ProblemDetailsAssertionsTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Uid\Uuid;

final class ProductModelApiTest extends WebTestCase
{
    use AdminApiRequestTrait;
    use AdminAuthenticatedClientTrait;
    use AuthenticatedClientTrait;
    use ProblemDetailsAssertionsTrait;

    private const string PATH = '/api/v1/admin/product-models';

    public function testCrud(): void
    {
        $client = self::createClient();
        $manufacturer = ManufacturerFactory::createOne(['name' => 'Apple']);
        $productType = ProductTypeFactory::createOne(['name' => 'Smartphone']);
        $manufacturerId = $manufacturer->getId()->toRfc4122();
        $productTypeId = $productType->getId()->toRfc4122();

        $created = $this->adminApiRequest($client, 'POST', self::PATH, [
            'name' => '  iPhone 15 ',
            'manufacturerId' => $manufacturerId,
            'productTypeId' => $productTypeId,
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $id = $created['id'];
        self::assertIsString($id);
        self::assertResponseHeaderSame('Location', self::PATH . '/' . $id);
        $expected = [
            'id' => $id,
            'name' => 'iPhone 15',
            'manufacturer' => ['id' => $manufacturerId, 'name' => 'Apple'],
            'productType' => ['id' => $productTypeId, 'name' => 'Smartphone'],
            'deletedAt' => null,
        ];
        self::assertSame($expected, $created);

        self::assertSame($expected, $this->adminApiRequest($client, 'GET', self::PATH . '/' . $id));

        $changed = $this->adminApiRequest($client, 'PUT', self::PATH . '/' . $id, [
            'name' => 'iPhone 16',
            'manufacturerId' => $manufacturerId,
            'productTypeId' => $productTypeId,
        ]);
        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        self::assertSame('iPhone 16', $changed['name']);

        $this->adminApiRequest($client, 'DELETE', self::PATH . '/' . $id);
        self::assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);
        $deleted = $this->adminApiRequest($client, 'GET', self::PATH . '/' . $id);
        self::assertIsString($deleted['deletedAt']);
    }

    public function testListContainsManufacturerAndProductTypeIdAndName(): void
    {
        $client = self::createClient();
        $manufacturer = ManufacturerFactory::createOne(['name' => 'Apple']);
        $productType = ProductTypeFactory::createOne(['name' => 'Smartphone']);
        ProductModelFactory::createOne([
            'name' => 'iPhone',
            'manufacturer' => $manufacturer,
            'productType' => $productType,
        ]);

        $body = $this->adminApiRequest($client, 'GET', self::PATH);

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        self::assertSame(1, $body['total']);
        self::assertIsArray($body['items']);
        $item = $body['items'][0];
        self::assertIsArray($item);
        self::assertSame(['id', 'name', 'manufacturer', 'productType', 'deletedAt'], array_keys($item));
        self::assertSame(
            ['id' => $manufacturer->getId()->toRfc4122(), 'name' => 'Apple'],
            $item['manufacturer'],
        );
        self::assertSame(
            ['id' => $productType->getId()->toRfc4122(), 'name' => 'Smartphone'],
            $item['productType'],
        );
    }

    public function testCreateWithDeletedManufacturerReturns422(): void
    {
        $client = self::createClient();
        $manufacturer = ManufacturerFactory::new()->deleted()->create();
        $productType = ProductTypeFactory::createOne();

        $this->adminApiRequest($client, 'POST', self::PATH, [
            'name' => 'X',
            'manufacturerId' => $manufacturer->getId()->toRfc4122(),
            'productTypeId' => $productType->getId()->toRfc4122(),
        ]);

        $messages = $this->assertValidationProblemForField($client, 'manufacturerId');
        self::assertSame(['Unbekannt oder gelöscht.'], $messages['manufacturerId']);
    }

    public function testCreateWithUnknownProductTypeReturns422(): void
    {
        $client = self::createClient();
        $manufacturer = ManufacturerFactory::new()->deleted()->create();

        $this->adminApiRequest($client, 'POST', self::PATH, [
            'name' => 'X',
            'manufacturerId' => $manufacturer->getId()->toRfc4122(),
            'productTypeId' => Uuid::v7()->toRfc4122(),
        ]);

        $messages = $this->assertValidationProblemForField($client, 'productTypeId');
        self::assertSame(['Unbekannt oder gelöscht.'], $messages['productTypeId']);
        // Multiple reference errors are reported together.
        self::assertArrayHasKey('manufacturerId', $messages);
    }

    public function testDuplicateNameInContextReturns422(): void
    {
        $client = self::createClient();
        $manufacturer = ManufacturerFactory::createOne();
        $productType = ProductTypeFactory::createOne();
        ProductModelFactory::createOne([
            'name' => 'Doppelt',
            'manufacturer' => $manufacturer,
            'productType' => $productType,
        ]);
        $body = [
            'name' => 'Doppelt',
            'manufacturerId' => $manufacturer->getId()->toRfc4122(),
            'productTypeId' => $productType->getId()->toRfc4122(),
        ];

        $this->adminApiRequest($client, 'POST', self::PATH, $body);
        $messages = $this->assertValidationProblemForField($client, 'name');
        self::assertSame(['Dieser Name ist bereits vergeben.'], $messages['name']);

        // Different context (different manufacturer): the same name is allowed.
        $body['manufacturerId'] = ManufacturerFactory::createOne()->getId()->toRfc4122();
        $this->adminApiRequest($client, 'POST', self::PATH, $body);
        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
    }

    public function testUpdateManufacturerChangeReturns422(): void
    {
        $client = self::createClient();
        $productModel = ProductModelFactory::createOne(['name' => 'Alt']);
        $otherManufacturer = ManufacturerFactory::createOne();

        $this->adminApiRequest($client, 'PUT', self::PATH . '/' . $productModel->getId()->toRfc4122(), [
            'name' => 'Alt',
            'manufacturerId' => $otherManufacturer->getId()->toRfc4122(),
            'productTypeId' => $productModel->getProductType()->getId()->toRfc4122(),
        ]);

        $messages = $this->assertValidationProblemForField($client, 'manufacturerId');
        self::assertSame(['Die Zuordnung kann nicht geändert werden.'], $messages['manufacturerId']);

        $otherProductType = ProductTypeFactory::createOne();
        $this->adminApiRequest($client, 'PUT', self::PATH . '/' . $productModel->getId()->toRfc4122(), [
            'name' => 'Alt',
            'manufacturerId' => $productModel->getManufacturer()->getId()->toRfc4122(),
            'productTypeId' => $otherProductType->getId()->toRfc4122(),
        ]);
        $this->assertValidationProblemForField($client, 'productTypeId');
    }

    public function testDeleteWithExistingArticleIsAllowedArticleRemainsReadable(): void
    {
        $client = self::createClient();
        $productModel = ProductModelFactory::createOne(['name' => 'iPhone']);
        $productVersion = ProductVersionFactory::createOne(['productModel' => $productModel]);
        $article = ArticleFactory::createOne(['productVersion' => $productVersion]);

        $this->adminApiRequest($client, 'DELETE', self::PATH . '/' . $productModel->getId()->toRfc4122());

        self::assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);
        $this->adminApiRequest($client, 'GET', self::PATH . '/' . $productModel->getId()->toRfc4122());
        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        $em = self::getContainer()->get('doctrine.orm.entity_manager');
        self::assertInstanceOf(EntityManagerInterface::class, $em);
        $em->clear();
        $loaded = $em->find(Article::class, $article->getId());
        self::assertInstanceOf(Article::class, $loaded);
        self::assertSame('iPhone', $loaded->getProductModel()->getName());
        self::assertTrue($loaded->getProductModel()->isDeleted());
    }
}
