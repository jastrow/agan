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

    private const string PATH = '/api/v1/admin/eigenschaften';

    public function testCrud(): void
    {
        $client = self::createClient();
        $productType = ProductTypeFactory::createOne(['name' => 'Smartphone']);
        $productTypeId = $productType->getId()->toRfc4122();

        $created = $this->adminApiRequest($client, 'POST', self::PATH, [
            'name' => ' Speicher ',
            'warentypId' => $productTypeId,
            'datentyp' => 'ganzzahl',
            'einheit' => 'GB',
            'pflicht' => true,
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $id = $created['id'];
        self::assertIsString($id);
        self::assertResponseHeaderSame('Location', self::PATH . '/' . $id);
        $expected = [
            'id' => $id,
            'name' => 'Speicher',
            'warentyp' => ['id' => $productTypeId, 'name' => 'Smartphone'],
            'datentyp' => 'ganzzahl',
            'einheit' => 'GB',
            'pflicht' => true,
            'geloeschtAm' => null,
        ];
        self::assertSame($expected, $created);
        self::assertSame($expected, $this->adminApiRequest($client, 'GET', self::PATH . '/' . $id));
        self::assertSame([$expected], $this->adminApiRequest($client, 'GET', self::PATH)['items']);

        $this->adminApiRequest($client, 'DELETE', self::PATH . '/' . $id);
        self::assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);
        $deleted = $this->adminApiRequest($client, 'GET', self::PATH . '/' . $id);
        self::assertIsString($deleted['geloeschtAm']);
    }

    public function testInvalidDataTypeReturns422(): void
    {
        $client = self::createClient();
        $productType = ProductTypeFactory::createOne();

        $this->adminApiRequest($client, 'POST', self::PATH, [
            'name' => 'X',
            'warentypId' => $productType->getId()->toRfc4122(),
            'datentyp' => 'dezimal',
            'einheit' => null,
            'pflicht' => false,
        ]);

        $this->assertValidationProblemForField($client, 'datentyp');
    }

    public function testUnitAndRequiredAreChangeable(): void
    {
        $client = self::createClient();
        $productAttribute = ProductAttributeFactory::createOne(['name' => 'Speicher', 'unit' => 'GB']);
        $url = self::PATH . '/' . $productAttribute->getId()->toRfc4122();

        $body = $this->adminApiRequest($client, 'PUT', $url, [
            'name' => 'Arbeitsspeicher',
            'warentypId' => $productAttribute->getProductType()->getId()->toRfc4122(),
            'datentyp' => 'text',
            'einheit' => '  ',
            'pflicht' => true,
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        self::assertSame('Arbeitsspeicher', $body['name']);
        self::assertNull($body['einheit']);
        self::assertTrue($body['pflicht']);
    }

    public function testChangeDataTypeWithoutValuesReturns200(): void
    {
        $client = self::createClient();
        $productAttribute = ProductAttributeFactory::createOne(['name' => 'Speicher']);

        $body = $this->adminApiRequest($client, 'PUT', self::PATH . '/' . $productAttribute->getId()->toRfc4122(), [
            'name' => 'Speicher',
            'warentypId' => $productAttribute->getProductType()->getId()->toRfc4122(),
            'datentyp' => 'ganzzahl',
            'einheit' => null,
            'pflicht' => false,
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        self::assertSame('ganzzahl', $body['datentyp']);
    }

    public function testChangeDataTypeWithValuesReturns409(): void
    {
        $client = self::createClient();
        $productAttribute = ProductAttributeFactory::createOne(['name' => 'Speicher']);
        // A value on a deleted article also locks the data type.
        ArticleFactory::new()->deleted()->withAttributeValue($productAttribute, 'abc')->create();

        $this->adminApiRequest($client, 'PUT', self::PATH . '/' . $productAttribute->getId()->toRfc4122(), [
            'name' => 'Speicher',
            'warentypId' => $productAttribute->getProductType()->getId()->toRfc4122(),
            'datentyp' => 'ganzzahl',
            'einheit' => null,
            'pflicht' => false,
        ]);

        $this->assertProblem($client, Response::HTTP_CONFLICT, '/problems/eigenschaft-datentyp-gesperrt');
    }

    public function testProductTypeChangeReturns422(): void
    {
        $client = self::createClient();
        $productAttribute = ProductAttributeFactory::createOne(['name' => 'Speicher']);
        $otherProductType = ProductTypeFactory::createOne();

        $this->adminApiRequest($client, 'PUT', self::PATH . '/' . $productAttribute->getId()->toRfc4122(), [
            'name' => 'Speicher',
            'warentypId' => $otherProductType->getId()->toRfc4122(),
            'datentyp' => 'text',
            'einheit' => null,
            'pflicht' => false,
        ]);

        $messages = $this->assertValidationProblemForField($client, 'warentypId');
        self::assertSame(['Die Zuordnung kann nicht geändert werden.'], $messages['warentypId']);
    }
}
