<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api\V1\Katalog;

use App\Tests\Factory\HerstellerFactory;
use App\Tests\Factory\ModellFactory;
use App\Tests\Factory\WarentypFactory;
use App\Tests\Support\ProblemDetailsAssertionsTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Uid\Uuid;

use function Zenstruck\Foundry\Persistence\save;

final class ModellKatalogApiTest extends WebTestCase
{
    use ProblemDetailsAssertionsTrait;

    public function testListReturnsModelleSortedByNameWithHerstellerAndWarentyp(): void
    {
        $client = self::createClient();
        $hersteller = HerstellerFactory::createOne(['name' => 'Acme']);
        $warentyp = WarentypFactory::createOne(['name' => 'Rad']);
        ModellFactory::createOne(['name' => 'Zebra', 'hersteller' => $hersteller, 'warentyp' => $warentyp]);
        $anton = ModellFactory::createOne(['name' => 'Anton', 'hersteller' => $hersteller, 'warentyp' => $warentyp]);

        $client->request('GET', '/api/v1/modelle');

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        $body = $this->decodeJsonResponse($client);
        self::assertSame(['items', 'page', 'limit', 'total'], array_keys($body));
        self::assertSame([1, 20, 2], [$body['page'], $body['limit'], $body['total']]);
        self::assertSame(['Anton', 'Zebra'], $this->namen($body));
        self::assertIsArray($body['items']);
        self::assertSame([
            'id' => $anton->getId()->toRfc4122(),
            'name' => 'Anton',
            'hersteller' => ['id' => $hersteller->getId()->toRfc4122(), 'name' => 'Acme'],
            'warentyp' => ['id' => $warentyp->getId()->toRfc4122(), 'name' => 'Rad'],
        ], $body['items'][0]);
    }

    public function testListFiltersByHersteller(): void
    {
        $client = self::createClient();
        $hersteller = HerstellerFactory::createOne();
        ModellFactory::createOne(['name' => 'Treffer', 'hersteller' => $hersteller]);
        ModellFactory::createOne(['name' => 'Anderer']);

        $client->request('GET', '/api/v1/modelle?hersteller=' . $hersteller->getId()->toRfc4122());

        self::assertSame(['Treffer'], $this->namen($this->decodeJsonResponse($client)));
    }

    public function testListFiltersByWarentyp(): void
    {
        $client = self::createClient();
        $warentyp = WarentypFactory::createOne();
        ModellFactory::createOne(['name' => 'Treffer', 'warentyp' => $warentyp]);
        ModellFactory::createOne(['name' => 'Anderer']);

        $client->request('GET', '/api/v1/modelle?warentyp=' . $warentyp->getId()->toRfc4122());

        self::assertSame(['Treffer'], $this->namen($this->decodeJsonResponse($client)));
    }

    public function testListCombinesFiltersAsAnd(): void
    {
        $client = self::createClient();
        $hersteller = HerstellerFactory::createOne();
        $warentyp = WarentypFactory::createOne();
        ModellFactory::createOne(['name' => 'Treffer', 'hersteller' => $hersteller, 'warentyp' => $warentyp]);
        ModellFactory::createOne(['name' => 'NurHersteller', 'hersteller' => $hersteller]);
        ModellFactory::createOne(['name' => 'NurWarentyp', 'warentyp' => $warentyp]);

        $client->request(
            'GET',
            '/api/v1/modelle?hersteller=' . $hersteller->getId()->toRfc4122()
            . '&warentyp=' . $warentyp->getId()->toRfc4122(),
        );

        $body = $this->decodeJsonResponse($client);
        self::assertSame(['Treffer'], $this->namen($body));
        self::assertSame(1, $body['total']);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function filter(): iterable
    {
        yield 'hersteller' => ['hersteller'];
        yield 'warentyp' => ['warentyp'];
    }

    #[DataProvider('filter')]
    public function testListReturns422ProblemForInvalidUuidFilter(string $feld): void
    {
        $client = self::createClient();

        $client->request('GET', '/api/v1/modelle?' . $feld . '=keine-uuid');

        $this->assertValidationProblemForField($client, $feld);
    }

    #[DataProvider('filter')]
    public function testListReturnsEmptyListForUnknownUuid(string $feld): void
    {
        $client = self::createClient();
        ModellFactory::createOne();

        $client->request('GET', '/api/v1/modelle?' . $feld . '=' . Uuid::v7()->toRfc4122());

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        $body = $this->decodeJsonResponse($client);
        self::assertSame([], $body['items']);
        self::assertSame(0, $body['total']);
    }

    public function testListContainsActiveModellOfDeletedHersteller(): void
    {
        $client = self::createClient();
        $hersteller = HerstellerFactory::createOne(['name' => 'Weg']);
        ModellFactory::createOne(['name' => 'Aktiv', 'hersteller' => $hersteller]);
        $hersteller->loeschen(new \DateTimeImmutable('2026-01-01'));
        save($hersteller);

        $client->request('GET', '/api/v1/modelle');

        $body = $this->decodeJsonResponse($client);
        self::assertSame(['Aktiv'], $this->namen($body));
        self::assertIsArray($body['items']);
        self::assertIsArray($body['items'][0]);
        self::assertSame('Weg', $body['items'][0]['hersteller']['name'] ?? null);
    }

    public function testShowReturnsActiveModellOfDeletedHersteller(): void
    {
        $client = self::createClient();
        $hersteller = HerstellerFactory::createOne(['name' => 'Weg']);
        $modell = ModellFactory::createOne(['name' => 'Aktiv', 'hersteller' => $hersteller]);
        $hersteller->loeschen(new \DateTimeImmutable('2026-01-01'));
        save($hersteller);

        $client->request('GET', '/api/v1/modelle/' . $modell->getId()->toRfc4122());

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        $body = $this->decodeJsonResponse($client);
        self::assertSame(['id', 'name', 'hersteller', 'warentyp'], array_keys($body));
        self::assertSame('Aktiv', $body['name']);
    }

    public function testShowReturns404ForDeletedModell(): void
    {
        $client = self::createClient();
        $modell = ModellFactory::new()->geloescht()->create();

        $client->request('GET', '/api/v1/modelle/' . $modell->getId()->toRfc4122());

        $this->assertProblem($client, Response::HTTP_NOT_FOUND, 'about:blank');
    }

    public function testShowReturns404ForUnknownId(): void
    {
        $client = self::createClient();

        $client->request('GET', '/api/v1/modelle/' . Uuid::v7()->toRfc4122());

        $this->assertProblem($client, Response::HTTP_NOT_FOUND, 'about:blank');
    }

    public function testListIgnoresUnknownQueryParameter(): void
    {
        $client = self::createClient();
        ModellFactory::createOne(['name' => 'Aktiv']);
        ModellFactory::new()->geloescht()->create(['name' => 'Weg']);

        $client->request('GET', '/api/v1/modelle?geloescht=true&foo=bar');

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        self::assertSame(['Aktiv'], $this->namen($this->decodeJsonResponse($client)));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function ungueltigePagination(): iterable
    {
        yield 'page=0' => ['page=0'];
        yield 'limit=101' => ['limit=101'];
        yield 'limit=0' => ['limit=0'];
        yield 'page=abc' => ['page=abc'];
    }

    #[DataProvider('ungueltigePagination')]
    public function testListRejectsInvalidPaginationWith422(string $query): void
    {
        $client = self::createClient();

        $client->request('GET', '/api/v1/modelle?' . $query);

        $this->assertProblem($client, Response::HTTP_UNPROCESSABLE_ENTITY, '/problems/validation-failed');
    }

    /**
     * @param array<string, mixed> $body
     *
     * @return list<mixed>
     */
    private function namen(array $body): array
    {
        self::assertIsArray($body['items']);

        return array_values(array_map(
            static fn (mixed $item): mixed => \is_array($item) ? $item['name'] : null,
            $body['items'],
        ));
    }
}
