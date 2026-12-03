<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api\V1\Admin;

use App\Tests\Factory\ArticleFactory;
use App\Tests\Factory\ProductAttributeFactory;
use App\Tests\Factory\ProductTypeFactory;
use App\Tests\Support\AdminApiRequestTrait;
use App\Tests\Support\AdminAuthenticatedClientTrait;
use App\Tests\Support\AuthenticatedClientTrait;
use App\Tests\Support\ProblemDetailsAssertionsTrait;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

final class ProductAttributeApiTest extends WebTestCase
{
    use AdminApiRequestTrait;
    use AdminAuthenticatedClientTrait;
    use AuthenticatedClientTrait;
    use ProblemDetailsAssertionsTrait;

    private const string PATH = '/api/v1/admin/product-attributes';

    public function testCrud(): void
    {
        $client = self::createClient();
        $productType = ProductTypeFactory::createOne(['name' => 'Smartphone']);
        $productTypeId = $productType->getId()->toRfc4122();

        $created = $this->adminApiRequest($client, 'POST', self::PATH, [
            'name' => ' Speicher ',
            'productTypeId' => $productTypeId,
            'dataType' => 'integer',
            'unit' => 'GB',
            'required' => true,
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $id = $created['id'];
        self::assertIsString($id);
        self::assertResponseHeaderSame('Location', self::PATH . '/' . $id);
        $expected = [
            'id' => $id,
            'name' => 'Speicher',
            'productType' => ['id' => $productTypeId, 'name' => 'Smartphone'],
            'dataType' => 'integer',
            'unit' => 'GB',
            'required' => true,
            'deletedAt' => null,
        ];
        self::assertSame($expected, $created);
        self::assertSame($expected, $this->adminApiRequest($client, 'GET', self::PATH . '/' . $id));
        self::assertSame([$expected], $this->adminApiRequest($client, 'GET', self::PATH)['items']);

        $this->adminApiRequest($client, 'DELETE', self::PATH . '/' . $id);
        self::assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);
        $deleted = $this->adminApiRequest($client, 'GET', self::PATH . '/' . $id);
        self::assertIsString($deleted['deletedAt']);
    }

    public function testInvalidDataTypeReturns422(): void
    {
        $client = self::createClient();
        $productType = ProductTypeFactory::createOne();

        $this->adminApiRequest($client, 'POST', self::PATH, [
            'name' => 'X',
            'productTypeId' => $productType->getId()->toRfc4122(),
            'dataType' => 'dezimal',
            'unit' => null,
            'required' => false,
        ]);

        $this->assertValidationProblemForField($client, 'dataType');
    }

    public function testUnitAndRequiredAreChangeable(): void
    {
        $client = self::createClient();
        $productAttribute = ProductAttributeFactory::createOne(['name' => 'Speicher', 'unit' => 'GB']);
        $url = self::PATH . '/' . $productAttribute->getId()->toRfc4122();

        $body = $this->adminApiRequest($client, 'PUT', $url, [
            'name' => 'Arbeitsspeicher',
            'productTypeId' => $productAttribute->getProductType()->getId()->toRfc4122(),
            'dataType' => 'text',
            'unit' => '  ',
            'required' => true,
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        self::assertSame('Arbeitsspeicher', $body['name']);
        self::assertNull($body['unit']);
        self::assertTrue($body['required']);
    }

    public function testChangeDataTypeWithoutValuesReturns200(): void
    {
        $client = self::createClient();
        $productAttribute = ProductAttributeFactory::createOne(['name' => 'Speicher']);

        $body = $this->adminApiRequest($client, 'PUT', self::PATH . '/' . $productAttribute->getId()->toRfc4122(), [
            'name' => 'Speicher',
            'productTypeId' => $productAttribute->getProductType()->getId()->toRfc4122(),
            'dataType' => 'integer',
            'unit' => null,
            'required' => false,
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        self::assertSame('integer', $body['dataType']);
    }

    public function testChangeDataTypeWithValuesReturns409(): void
    {
        $client = self::createClient();
        $productAttribute = ProductAttributeFactory::createOne(['name' => 'Speicher']);
        // A value on a deleted article also locks the data type.
        ArticleFactory::new()->deleted()->withAttributeValue($productAttribute, 'abc')->create();

        $this->adminApiRequest($client, 'PUT', self::PATH . '/' . $productAttribute->getId()->toRfc4122(), [
            'name' => 'Speicher',
            'productTypeId' => $productAttribute->getProductType()->getId()->toRfc4122(),
            'dataType' => 'integer',
            'unit' => null,
            'required' => false,
        ]);

        $this->assertProblem($client, Response::HTTP_CONFLICT, '/problems/product-attribute-data-type-locked');
    }

    public function testProductTypeChangeReturns422(): void
    {
        $client = self::createClient();
        $productAttribute = ProductAttributeFactory::createOne(['name' => 'Speicher']);
        $otherProductType = ProductTypeFactory::createOne();

        $this->adminApiRequest($client, 'PUT', self::PATH . '/' . $productAttribute->getId()->toRfc4122(), [
            'name' => 'Speicher',
            'productTypeId' => $otherProductType->getId()->toRfc4122(),
            'dataType' => 'text',
            'unit' => null,
            'required' => false,
        ]);

        $messages = $this->assertValidationProblemForField($client, 'productTypeId');
        self::assertSame(['Die Zuordnung kann nicht geändert werden.'], $messages['productTypeId']);
    }
}
