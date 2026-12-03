<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api\V1\Admin;

use App\Tests\Factory\ProductModelFactory;
use App\Tests\Factory\ProductVersionFactory;
use App\Tests\Support\AdminApiRequestTrait;
use App\Tests\Support\AdminAuthenticatedClientTrait;
use App\Tests\Support\AuthenticatedClientTrait;
use App\Tests\Support\ProblemDetailsAssertionsTrait;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

final class ProductVersionApiTest extends WebTestCase
{
    use AdminApiRequestTrait;
    use AdminAuthenticatedClientTrait;
    use AuthenticatedClientTrait;
    use ProblemDetailsAssertionsTrait;

    private const string PATH = '/api/v1/admin/product-versions';

    public function testCrud(): void
    {
        $client = self::createClient();
        $productModel = ProductModelFactory::createOne(['name' => 'iPhone 15']);
        $productModelId = $productModel->getId()->toRfc4122();

        $created = $this->adminApiRequest(
            $client,
            'POST',
            self::PATH,
            ['name' => ' 128 GB ', 'productModelId' => $productModelId],
        );

        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $id = $created['id'];
        self::assertIsString($id);
        self::assertResponseHeaderSame('Location', self::PATH . '/' . $id);
        $expected = [
            'id' => $id,
            'name' => '128 GB',
            'productModel' => ['id' => $productModelId, 'name' => 'iPhone 15'],
            'deletedAt' => null,
        ];
        self::assertSame($expected, $created);
        self::assertSame($expected, $this->adminApiRequest($client, 'GET', self::PATH . '/' . $id));

        $listResponse = $this->adminApiRequest($client, 'GET', self::PATH);
        self::assertSame(1, $listResponse['total']);
        self::assertSame([$expected], $listResponse['items']);

        $changed = $this->adminApiRequest(
            $client,
            'PUT',
            self::PATH . '/' . $id,
            ['name' => '256 GB', 'productModelId' => $productModelId],
        );
        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        self::assertSame('256 GB', $changed['name']);

        $this->adminApiRequest($client, 'DELETE', self::PATH . '/' . $id);
        self::assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);
    }

    public function testCreateWithDeletedModelReturns422(): void
    {
        $client = self::createClient();
        $productModel = ProductModelFactory::new()->deleted()->create();

        $this->adminApiRequest(
            $client,
            'POST',
            self::PATH,
            ['name' => 'X', 'productModelId' => $productModel->getId()->toRfc4122()],
        );

        $messages = $this->assertValidationProblemForField($client, 'productModelId');
        self::assertSame(['Unbekannt oder gelöscht.'], $messages['productModelId']);
    }

    public function testUpdateModelChangeReturns422(): void
    {
        $client = self::createClient();
        $productVersion = ProductVersionFactory::createOne(['name' => '128 GB']);
        $otherProductModel = ProductModelFactory::createOne();

        $this->adminApiRequest($client, 'PUT', self::PATH . '/' . $productVersion->getId()->toRfc4122(), [
            'name' => '128 GB',
            'productModelId' => $otherProductModel->getId()->toRfc4122(),
        ]);

        $messages = $this->assertValidationProblemForField($client, 'productModelId');
        self::assertSame(['Die Zuordnung kann nicht geändert werden.'], $messages['productModelId']);
    }
}
