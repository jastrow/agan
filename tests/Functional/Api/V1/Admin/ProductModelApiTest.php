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

    private const string PATH = '/api/v1/admin/modelle';

    public function testCrud(): void
    {
        $client = self::createClient();
        $manufacturer = ManufacturerFactory::createOne(['name' => 'Apple']);
        $productType = ProductTypeFactory::createOne(['name' => 'Smartphone']);
        $manufacturerId = $manufacturer->getId()->toRfc4122();
        $productTypeId = $productType->getId()->toRfc4122();

        $created = $this->adminApiRequest($client, 'POST', self::PATH, [
            'name' => '  iPhone 15 ',
            'herstellerId' => $manufacturerId,
            'warentypId' => $productTypeId,
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $id = $created['id'];
        self::assertIsString($id);
        self::assertResponseHeaderSame('Location', self::PATH . '/' . $id);
        $expected = [
            'id' => $id,
            'name' => 'iPhone 15',
            'hersteller' => ['id' => $manufacturerId, 'name' => 'Apple'],
            'warentyp' => ['id' => $productTypeId, 'name' => 'Smartphone'],
            'geloeschtAm' => null,
        ];
        self::assertSame($expected, $created);

        self::assertSame($expected, $this->adminApiRequest($client, 'GET', self::PATH . '/' . $id));

        $changed = $this->adminApiRequest($client, 'PUT', self::PATH . '/' . $id, [
            'name' => 'iPhone 16',
            'herstellerId' => $manufacturerId,
            'warentypId' => $productTypeId,
        ]);
        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        self::assertSame('iPhone 16', $changed['name']);

        $this->adminApiRequest($client, 'DELETE', self::PATH . '/' . $id);
        self::assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);
        $deleted = $this->adminApiRequest($client, 'GET', self::PATH . '/' . $id);
        self::assertIsString($deleted['geloeschtAm']);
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
        self::assertSame(['id', 'name', 'hersteller', 'warentyp', 'geloeschtAm'], array_keys($item));
        self::assertSame(
            ['id' => $manufacturer->getId()->toRfc4122(), 'name' => 'Apple'],
            $item['hersteller'],
        );
        self::assertSame(
            ['id' => $productType->getId()->toRfc4122(), 'name' => 'Smartphone'],
            $item['warentyp'],
        );
    }

    public function testCreateWithDeletedManufacturerReturns422(): void
    {
        $client = self::createClient();
        $manufacturer = ManufacturerFactory::new()->deleted()->create();
        $productType = ProductTypeFactory::createOne();

        $this->adminApiRequest($client, 'POST', self::PATH, [
            'name' => 'X',
            'herstellerId' => $manufacturer->getId()->toRfc4122(),
            'warentypId' => $productType->getId()->toRfc4122(),
        ]);

        $messages = $this->assertValidationProblemForField($client, 'herstellerId');
        self::assertSame(['Unbekannt oder gelöscht.'], $messages['herstellerId']);
    }

    public function testCreateWithUnknownProductTypeReturns422(): void
    {
        $client = self::createClient();
        $manufacturer = ManufacturerFactory::new()->deleted()->create();

        $this->adminApiRequest($client, 'POST', self::PATH, [
            'name' => 'X',
            'herstellerId' => $manufacturer->getId()->toRfc4122(),
            'warentypId' => Uuid::v7()->toRfc4122(),
        ]);

        $messages = $this->assertValidationProblemForField($client, 'warentypId');
        self::assertSame(['Unbekannt oder gelöscht.'], $messages['warentypId']);
        // Multiple reference errors are reported together.
        self::assertArrayHasKey('herstellerId', $messages);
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
            'herstellerId' => $manufacturer->getId()->toRfc4122(),
            'warentypId' => $productType->getId()->toRfc4122(),
        ];

        $this->adminApiRequest($client, 'POST', self::PATH, $body);
        $messages = $this->assertValidationProblemForField($client, 'name');
        self::assertSame(['Dieser Name ist bereits vergeben.'], $messages['name']);

        // Different context (different manufacturer): the same name is allowed.
        $body['herstellerId'] = ManufacturerFactory::createOne()->getId()->toRfc4122();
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
            'herstellerId' => $otherManufacturer->getId()->toRfc4122(),
            'warentypId' => $productModel->getProductType()->getId()->toRfc4122(),
        ]);

        $messages = $this->assertValidationProblemForField($client, 'herstellerId');
        self::assertSame(['Die Zuordnung kann nicht geändert werden.'], $messages['herstellerId']);

        $otherProductType = ProductTypeFactory::createOne();
        $this->adminApiRequest($client, 'PUT', self::PATH . '/' . $productModel->getId()->toRfc4122(), [
            'name' => 'Alt',
            'herstellerId' => $productModel->getManufacturer()->getId()->toRfc4122(),
            'warentypId' => $otherProductType->getId()->toRfc4122(),
        ]);
        $this->assertValidationProblemForField($client, 'warentypId');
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
