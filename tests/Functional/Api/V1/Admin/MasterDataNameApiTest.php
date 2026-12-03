<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api\V1\Admin;

use App\Entity\MasterDataItem;
use App\Tests\Factory\ColorFactory;
use App\Tests\Factory\ManufacturerFactory;
use App\Tests\Factory\ProductTypeFactory;
use App\Tests\Support\AdminAuthenticatedClientTrait;
use App\Tests\Support\AuthenticatedClientTrait;
use App\Tests\Support\ProblemDetailsAssertionsTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Uid\Uuid;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/** CRUD of the master data that consists of a name only (manufacturer, product type, color). */
final class MasterDataNameApiTest extends WebTestCase
{
    use AdminAuthenticatedClientTrait;
    use AuthenticatedClientTrait;
    use ProblemDetailsAssertionsTrait;

    /**
     * @return iterable<string, array{string, class-string<PersistentObjectFactory<covariant object>>}>
     */
    public static function resources(): iterable
    {
        yield 'manufacturer' => ['/api/v1/admin/manufacturers', ManufacturerFactory::class];
        yield 'product-types' => ['/api/v1/admin/product-types', ProductTypeFactory::class];
        yield 'colors' => ['/api/v1/admin/colors', ColorFactory::class];
    }

    /**
     * @param class-string<PersistentObjectFactory<covariant object>> $factory
     */
    #[DataProvider('resources')]
    public function testListReturnsDefaultLimit20AndTotal(string $path, string $factory): void
    {
        $client = self::createClient();
        for ($i = 1; $i <= 25; ++$i) {
            $factory::createOne(['name' => \sprintf('Name %02d', $i)]);
        }

        $body = $this->adminApiRequest($client, 'GET', $path);

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        self::assertSame(['items', 'page', 'limit', 'total'], array_keys($body));
        self::assertSame(1, $body['page']);
        self::assertSame(20, $body['limit']);
        self::assertSame(25, $body['total']);
        self::assertIsArray($body['items']);
        self::assertCount(20, $body['items']);
        $first = $body['items'][0];
        self::assertIsArray($first);
        self::assertSame(['id', 'name', 'deletedAt'], array_keys($first));
        self::assertSame('Name 01', $first['name']);
        self::assertNull($first['deletedAt']);
    }

    /**
     * @param class-string<PersistentObjectFactory<covariant object>> $factory
     */
    #[DataProvider('resources')]
    public function testListWithoutDeletedAndDeletedTrueOnlyDeleted(string $path, string $factory): void
    {
        $client = self::createClient();
        $factory::createOne(['name' => 'Aktiv']);
        $factory::new()->with(['deletedAt' => new \DateTimeImmutable('2026-01-01')])->create(['name' => 'Weg']);

        $activeList = $this->adminApiRequest($client, 'GET', $path);
        self::assertSame(['Aktiv'], $this->names($activeList));

        $deletedList = $this->adminApiRequest($client, 'GET', $path . '?deleted=true');
        self::assertSame(['Weg'], $this->names($deletedList));
        self::assertSame(1, $deletedList['total']);
    }

    /**
     * @param class-string<PersistentObjectFactory<covariant object>> $factory
     */
    #[DataProvider('resources')]
    public function testDetailDeletedReturns200WithDeletedAt(string $path, string $factory): void
    {
        $client = self::createClient();
        $entity = $factory::new()
            ->with(['deletedAt' => new \DateTimeImmutable('2026-01-02 03:04:05')])
            ->create(['name' => 'Weg']);

        $body = $this->adminApiRequest($client, 'GET', $path . '/' . self::idOf($entity));

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        self::assertSame('Weg', $body['name']);
        self::assertIsString($body['deletedAt']);
        self::assertStringStartsWith('2026-01-02T03:04:05', $body['deletedAt']);
    }

    #[DataProvider('resources')]
    public function testDetailUnknownReturns404(string $path, string $factory): void
    {
        $client = self::createClient();

        $this->adminApiRequest($client, 'GET', $path . '/' . Uuid::v7()->toRfc4122());

        $this->assertProblem($client, Response::HTTP_NOT_FOUND, 'about:blank');
    }

    #[DataProvider('resources')]
    public function testCreateReturns201WithLocation(string $path, string $factory): void
    {
        $client = self::createClient();

        $body = $this->adminApiRequest($client, 'POST', $path, ['name' => '  Neu  ']);

        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
        self::assertSame('Neu', $body['name']);
        self::assertNull($body['deletedAt']);
        self::assertIsString($body['id']);
        self::assertResponseHeaderSame('Location', $path . '/' . $body['id']);
    }

    #[DataProvider('resources')]
    public function testCreateWithoutNameReturns422(string $path, string $factory): void
    {
        $client = self::createClient();

        $this->adminApiRequest($client, 'POST', $path, []);

        $this->assertValidationProblemForField($client, 'name');
    }

    /**
     * @param class-string<PersistentObjectFactory<covariant object>> $factory
     */
    #[DataProvider('resources')]
    public function testCreateDuplicateNameReturns422(string $path, string $factory): void
    {
        $client = self::createClient();
        $factory::new()->with(['deletedAt' => new \DateTimeImmutable('2026-01-01')])->create(['name' => 'Doppelt']);

        $this->adminApiRequest($client, 'POST', $path, ['name' => 'Doppelt']);

        $messages = $this->assertValidationProblemForField($client, 'name');
        self::assertSame(['Dieser Name ist bereits vergeben.'], $messages['name']);
    }

    #[DataProvider('resources')]
    public function testUnknownFieldReturns422WithFieldError(string $path, string $factory): void
    {
        $client = self::createClient();

        $this->adminApiRequest($client, 'POST', $path, ['name' => 'Neu', 'reserved' => true]);

        $messages = $this->assertValidationProblemForField($client, 'reserved');
        self::assertSame(['Dieses Feld ist nicht erlaubt.'], $messages['reserved']);
    }

    /**
     * @param class-string<PersistentObjectFactory<covariant object>> $factory
     */
    #[DataProvider('resources')]
    public function testUpdateReturns200(string $path, string $factory): void
    {
        $client = self::createClient();
        $entity = $factory::createOne(['name' => 'Alt']);
        $id = self::idOf($entity);

        $body = $this->adminApiRequest($client, 'PUT', $path . '/' . $id, ['name' => 'Neu']);

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        self::assertSame(['id' => $id, 'name' => 'Neu', 'deletedAt' => null], $body);
    }

    /**
     * @param class-string<PersistentObjectFactory<covariant object>> $factory
     */
    #[DataProvider('resources')]
    public function testDeleteReturns204(string $path, string $factory): void
    {
        $client = self::createClient();
        $entity = $factory::createOne(['name' => 'Weg']);
        $url = $path . '/' . self::idOf($entity);

        $client->request('DELETE', $url, server: $this->bearerHeader($this->adminAccessToken()));

        self::assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);
        self::assertSame('', (string) $client->getResponse()->getContent());
        $body = $this->adminApiRequest($client, 'GET', $url);
        self::assertIsString($body['deletedAt']);
    }

    /**
     * @param class-string<PersistentObjectFactory<covariant object>> $factory
     */
    #[DataProvider('resources')]
    public function testPutAndDeleteOnDeletedOrUnknownIdReturn404(string $path, string $factory): void
    {
        $client = self::createClient();
        $deleted = $factory::new()
            ->with(['deletedAt' => new \DateTimeImmutable('2026-01-01')])
            ->create(['name' => 'Weg']);

        foreach ([self::idOf($deleted), Uuid::v7()->toRfc4122()] as $id) {
            $this->adminApiRequest($client, 'PUT', $path . '/' . $id, ['name' => 'Neu']);
            $this->assertProblem($client, Response::HTTP_NOT_FOUND, 'about:blank');

            $this->adminApiRequest($client, 'DELETE', $path . '/' . $id);
            $this->assertProblem($client, Response::HTTP_NOT_FOUND, 'about:blank');
        }
    }

    private static function idOf(object $entity): string
    {
        self::assertInstanceOf(MasterDataItem::class, $entity);

        return $entity->getId()->toRfc4122();
    }

    /**
     * @param array<string, mixed>|null $payload
     *
     * @return array<string, mixed>
     */
    private function adminApiRequest(KernelBrowser $client, string $method, string $uri, ?array $payload = null): array
    {
        $server = $this->bearerHeader($this->adminAccessToken());
        if ($payload === null) {
            $client->request($method, $uri, server: $server);
        } else {
            $client->jsonRequest($method, $uri, $payload, $server);
        }

        $content = (string) $client->getResponse()->getContent();
        if ($content === '') {
            return [];
        }

        return $this->decodeJsonResponse($client);
    }

    /**
     * @param array<string, mixed> $page
     *
     * @return list<mixed>
     */
    private function names(array $page): array
    {
        self::assertIsArray($page['items']);

        return array_values(array_map(
            static fn (mixed $item): mixed => \is_array($item) ? $item['name'] : null,
            $page['items'],
        ));
    }
}
