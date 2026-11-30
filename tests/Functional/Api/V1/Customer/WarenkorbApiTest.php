<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api\V1\Customer;

use App\Entity\Customer;
use App\Repository\WarenkorbRepository;
use App\Tests\Factory\BestellungFactory;
use App\Tests\Factory\CustomerFactory;
use App\Tests\Factory\WareFactory;
use App\Tests\Factory\WarenkorbFactory;
use App\Tests\Support\AdminAuthenticatedClientTrait;
use App\Tests\Support\AuthenticatedClientTrait;
use App\Tests\Support\ProblemDetailsAssertionsTrait;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Uid\Uuid;

final class WarenkorbApiTest extends WebTestCase
{
    use AdminAuthenticatedClientTrait;
    use AuthenticatedClientTrait;
    use ProblemDetailsAssertionsTrait;

    private const string URI = '/api/v1/me/warenkoerbe';
    private const string POSITIONEN_URI = '/api/v1/me/warenkoerbe/positionen';

    public function testAddingWareCreatesPositionWithSnapshotAndReturns201WithCart(): void
    {
        $client = self::createClient();
        $customer = CustomerFactory::new()->verified()->create();
        $ware = WareFactory::createOne(['preis' => 12345]);

        $this->hinzufuegen($client, $customer, $ware->getId()->toRfc4122());

        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
        self::assertFalse($client->getResponse()->headers->has('Location'));
        $body = $this->decodeJsonResponse($client);
        self::assertSame(1, $body['anzahl']);
        self::assertSame(12345, $body['summe']);
        self::assertIsArray($body['positionen']);
        self::assertCount(1, $body['positionen']);
        $position = $body['positionen'][0];
        self::assertIsArray($position);
        self::assertSame($ware->getId()->toRfc4122(), $position['wareId']);
        self::assertSame(12345, $position['preisSnapshot']);
        self::assertArrayNotHasKey('waehrung', $body);
        self::assertArrayNotHasKey('waehrung', $position);
    }

    public function testAddingSameWareAgainReturns200WithoutSecondPosition(): void
    {
        $client = self::createClient();
        $customer = CustomerFactory::new()->verified()->create();
        $wareId = WareFactory::createOne()->getId()->toRfc4122();
        $this->hinzufuegen($client, $customer, $wareId);

        $this->hinzufuegen($client, $customer, $wareId);

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        $body = $this->decodeJsonResponse($client);
        self::assertSame(1, $body['anzahl']);
        self::assertIsArray($body['positionen']);
        self::assertCount(1, $body['positionen']);
    }

    public function testAddingSoldWareReturns409WareVerkauft(): void
    {
        $client = self::createClient();
        $customer = CustomerFactory::new()->verified()->create();
        $ware = WareFactory::new()->verkauft()->create();

        $this->hinzufuegen($client, $customer, $ware->getId()->toRfc4122());

        $this->assertProblem($client, Response::HTTP_CONFLICT, '/problems/ware-verkauft');
    }

    public function testAddingDeletedWareReturns404WareNichtGefunden(): void
    {
        $client = self::createClient();
        $customer = CustomerFactory::new()->verified()->create();
        $ware = WareFactory::new()->geloescht()->create();

        $this->hinzufuegen($client, $customer, $ware->getId()->toRfc4122());

        $this->assertProblem($client, Response::HTTP_NOT_FOUND, '/problems/ware-nicht-gefunden');
    }

    public function testAddingUnknownWareReturns404WareNichtGefunden(): void
    {
        $client = self::createClient();
        $customer = CustomerFactory::new()->verified()->create();

        $this->hinzufuegen($client, $customer, Uuid::v7()->toRfc4122());

        $this->assertProblem($client, Response::HTTP_NOT_FOUND, '/problems/ware-nicht-gefunden');
    }

    /**
     * @param array<string, mixed> $payload
     */
    #[DataProvider('invalidPayloads')]
    public function testAddingWithInvalidPayloadReturns422(array $payload, string $field): void
    {
        $client = self::createClient();
        $customer = CustomerFactory::new()->verified()->create();

        $client->jsonRequest('POST', self::POSITIONEN_URI, $payload, $this->bearerHeaderFor($customer));

        $this->assertValidationProblemForField($client, $field);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function invalidPayloads(): iterable
    {
        yield 'keine UUID' => [['wareId' => 'abc'], 'wareId'];
        yield 'Feld fehlt' => [[], 'wareId'];
        yield 'Zusatzfeld' => [['wareId' => '0190a5c2-1111-7000-8000-000000000001', 'preis' => 1], 'preis'];
    }

    public function testFiftyFirstPositionReturns409WarenkorbVollAndLeavesCartUnchanged(): void
    {
        $client = self::createClient();
        $customer = CustomerFactory::new()->verified()->create();
        WarenkorbFactory::new()->fuer($customer)->mitWaren(...WareFactory::createMany(50))->create();
        $neu = WareFactory::createOne();

        $this->hinzufuegen($client, $customer, $neu->getId()->toRfc4122());

        $this->assertProblem($client, Response::HTTP_CONFLICT, '/problems/warenkorb-voll');
        $client->request('GET', self::URI, server: $this->bearerHeaderFor($customer));
        self::assertSame(50, $this->decodeJsonResponse($client)['anzahl']);
    }

    public function testShowReturnsPositionsWithFlagsCurrentPriceAndShortInfo(): void
    {
        $client = self::createClient();
        $customer = CustomerFactory::new()->verified()->create();
        $aktiv = WareFactory::createOne(['preis' => 1000]);
        $verkauft = WareFactory::new()->verkauft()->create(['preis' => 500]);
        WarenkorbFactory::new()->fuer($customer)->mitWaren($aktiv, $verkauft)->create();
        $aktiv->aendern(
            $aktiv->getVersion(),
            $aktiv->getFarbe(),
            $aktiv->getZustand(),
            1500,
            $aktiv->getBeschreibung(),
            new \DateTimeImmutable('2026-06-01 10:00:00'),
        );
        self::getContainer()->get(EntityManagerInterface::class)->flush();

        $client->request('GET', self::URI, server: $this->bearerHeaderFor($customer));

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        $body = $this->decodeJsonResponse($client);
        self::assertSame(2, $body['anzahl']);
        self::assertSame(1000, $body['summe'], 'Nur verfügbare Positionen, Snapshot-Preis.');
        self::assertIsArray($body['positionen']);
        $nachWare = [];
        foreach ($body['positionen'] as $position) {
            self::assertIsArray($position);
            $nachWare[$position['wareId']] = $position;
        }
        $a = $nachWare[$aktiv->getId()->toRfc4122()];
        self::assertSame(1000, $a['preisSnapshot']);
        self::assertSame(1500, $a['aktuellerPreis']);
        self::assertTrue($a['preisAbweichung']);
        self::assertTrue($a['verfuegbar']);
        self::assertIsString($a['id']);
        self::assertIsString($a['hinzugefuegtAm']);
        self::assertSame($aktiv->getHersteller()->getName(), $a['ware']['hersteller']['name']);
        self::assertSame($aktiv->getModell()->getName(), $a['ware']['modell']['name']);
        self::assertSame($aktiv->getVersion()->getName(), $a['ware']['version']['name']);
        self::assertSame($aktiv->getFarbe()->getName(), $a['ware']['farbe']['name']);
        self::assertSame($aktiv->getZustand()->value, $a['ware']['zustand']);
        $v = $nachWare[$verkauft->getId()->toRfc4122()];
        self::assertFalse($v['verfuegbar']);
        self::assertFalse($v['preisAbweichung']);
    }

    public function testLockedWareCountsInSum(): void
    {
        $client = self::createClient();
        $customer = CustomerFactory::new()->verified()->create();
        $ware = WareFactory::new()->gesperrt()->create(['preis' => 700]);
        WarenkorbFactory::new()->fuer($customer)->mitWaren($ware)->create();

        $client->request('GET', self::URI, server: $this->bearerHeaderFor($customer));

        $body = $this->decodeJsonResponse($client);
        self::assertSame(700, $body['summe']);
        self::assertIsArray($body['positionen']);
        self::assertIsArray($body['positionen'][0]);
        self::assertTrue($body['positionen'][0]['verfuegbar']);
        self::assertTrue($body['positionen'][0]['gesperrt']);
    }

    public function testShowMarksForeignLockedWare(): void
    {
        $client = self::createClient();
        $customer = CustomerFactory::new()->verified()->create();
        $gesperrt = WareFactory::new()->gesperrt()->create();
        $frei = WareFactory::createOne();
        WarenkorbFactory::new()->fuer($customer)->mitWaren($gesperrt, $frei)->create();

        $client->request('GET', self::URI, server: $this->bearerHeaderFor($customer));

        $nachWare = $this->positionenNachWare($this->decodeJsonResponse($client));
        self::assertTrue($nachWare[$gesperrt->getId()->toRfc4122()]['gesperrt']);
        self::assertFalse($nachWare[$gesperrt->getId()->toRfc4122()]['inEigenerBestellung']);
        self::assertFalse($nachWare[$frei->getId()->toRfc4122()]['gesperrt']);
        self::assertFalse($nachWare[$frei->getId()->toRfc4122()]['inEigenerBestellung']);
    }

    public function testShowMarksWareInOwnRunningOrder(): void
    {
        $client = self::createClient();
        $customer = CustomerFactory::new()->verified()->create();
        $bestellung = BestellungFactory::new()->fuer($customer)->laufend()->create();
        $ware = WareFactory::new()->gesperrt($bestellung)->create();
        WarenkorbFactory::new()->fuer($customer)->mitWaren($ware)->create();

        $client->request('GET', self::URI, server: $this->bearerHeaderFor($customer));

        $position = $this->positionenNachWare($this->decodeJsonResponse($client))[$ware->getId()->toRfc4122()];
        self::assertTrue($position['inEigenerBestellung']);
        self::assertFalse($position['gesperrt']);
    }

    public function testRemovingPositionReturns204(): void
    {
        $client = self::createClient();
        $customer = CustomerFactory::new()->verified()->create();
        WarenkorbFactory::new()->fuer($customer)->mitWaren(WareFactory::createOne())->create();
        $positionId = $this->erstePositionId($client, $customer);

        $client->request('DELETE', self::POSITIONEN_URI . '/' . $positionId, server: $this->bearerHeaderFor($customer));

        self::assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);
        $client->request('GET', self::URI, server: $this->bearerHeaderFor($customer));
        self::assertSame(0, $this->decodeJsonResponse($client)['anzahl']);
    }

    public function testRemovingForeignPositionReturns404AndKeepsIt(): void
    {
        $client = self::createClient();
        $besitzer = CustomerFactory::new()->verified()->create();
        $fremder = CustomerFactory::new()->verified()->create();
        WarenkorbFactory::new()->fuer($besitzer)->mitWaren(WareFactory::createOne())->create();
        $positionId = $this->erstePositionId($client, $besitzer);

        $client->request('DELETE', self::POSITIONEN_URI . '/' . $positionId, server: $this->bearerHeaderFor($fremder));

        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        $client->request('GET', self::URI, server: $this->bearerHeaderFor($besitzer));
        self::assertSame(1, $this->decodeJsonResponse($client)['anzahl']);
    }

    public function testRemovingUnknownPositionReturns404(): void
    {
        $client = self::createClient();
        $customer = CustomerFactory::new()->verified()->create();

        $client->request(
            'DELETE',
            self::POSITIONEN_URI . '/' . Uuid::v7()->toRfc4122(),
            server: $this->bearerHeaderFor($customer),
        );

        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

    public function testRemovingPositionWithNonUuidIdReturns404(): void
    {
        $client = self::createClient();
        $customer = CustomerFactory::new()->verified()->create();

        $client->request('DELETE', self::POSITIONEN_URI . '/abc', server: $this->bearerHeaderFor($customer));

        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

    public function testEmptyingCartReturns204AndCartHasNoPositions(): void
    {
        $client = self::createClient();
        $customer = CustomerFactory::new()->verified()->create();
        WarenkorbFactory::new()->fuer($customer)->mitWaren(...WareFactory::createMany(3))->create();

        $client->request('DELETE', self::URI, server: $this->bearerHeaderFor($customer));

        self::assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);
        $client->request('GET', self::URI, server: $this->bearerHeaderFor($customer));
        self::assertSame(
            ['positionen' => [], 'summe' => 0, 'anzahl' => 0],
            $this->decodeJsonResponse($client),
        );
    }

    public function testOtherCustomerSeesEmptyCart(): void
    {
        $client = self::createClient();
        $besitzer = CustomerFactory::new()->verified()->create();
        $fremder = CustomerFactory::new()->verified()->create();
        WarenkorbFactory::new()->fuer($besitzer)->mitWaren(WareFactory::createOne())->create();

        $client->request('GET', self::URI, server: $this->bearerHeaderFor($fremder));

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        self::assertSame(0, $this->decodeJsonResponse($client)['anzahl']);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function operations(): iterable
    {
        yield 'GET' => ['GET', self::URI];
        yield 'POST' => ['POST', self::POSITIONEN_URI];
        yield 'DELETE Position' => ['DELETE', self::POSITIONEN_URI . '/0190a5c2-1111-7000-8000-000000000001'];
        yield 'DELETE Warenkorb' => ['DELETE', self::URI];
    }

    #[DataProvider('operations')]
    public function testWithoutTokenReturns401Problem(string $method, string $uri): void
    {
        $client = self::createClient();

        $client->request($method, $uri);

        $this->assertProblem($client, Response::HTTP_UNAUTHORIZED, '/problems/authentication-required');
    }

    public function testUnverifiedCustomerGets401(): void
    {
        $client = self::createClient();
        $customer = CustomerFactory::createOne();

        $client->request('GET', self::URI, server: $this->bearerHeaderFor($customer));

        $this->assertProblem($client, Response::HTTP_UNAUTHORIZED, '/problems/authentication-required');
    }

    public function testDeletedCustomerGets401(): void
    {
        $client = self::createClient();
        $customer = CustomerFactory::new()->verified()->deleted()->create();

        $client->request('GET', self::URI, server: $this->bearerHeaderFor($customer));

        $this->assertProblem($client, Response::HTTP_UNAUTHORIZED, '/problems/authentication-required');
    }

    public function testAdminTokenGets401(): void
    {
        $client = self::createClient();

        $client->request('GET', self::URI, server: $this->bearerHeader($this->adminAccessToken()));

        $this->assertProblem($client, Response::HTTP_UNAUTHORIZED, '/problems/authentication-required');
    }

    public function testWarenkorbRoutesSetNoSessionCookie(): void
    {
        $client = self::createClient();
        $customer = CustomerFactory::new()->verified()->create();
        $wareId = WareFactory::createOne()->getId()->toRfc4122();

        $this->hinzufuegen($client, $customer, $wareId);
        $client->request('GET', self::URI, server: $this->bearerHeaderFor($customer));

        self::assertResponseNotHasCookie('PHPSESSID');
        self::assertSame([], $client->getResponse()->headers->getCookies());
    }

    /**
     * @param array<array-key, mixed> $body
     *
     * @return array<string, array<array-key, mixed>>
     */
    private function positionenNachWare(array $body): array
    {
        self::assertIsArray($body['positionen']);
        $nachWare = [];
        foreach ($body['positionen'] as $position) {
            self::assertIsArray($position);
            self::assertIsString($position['wareId']);
            $nachWare[$position['wareId']] = $position;
        }

        return $nachWare;
    }

    private function hinzufuegen(KernelBrowser $client, Customer $customer, string $wareId): void
    {
        $client->jsonRequest('POST', self::POSITIONEN_URI, ['wareId' => $wareId], $this->bearerHeaderFor($customer));
    }

    private function erstePositionId(KernelBrowser $client, Customer $customer): string
    {
        $client->request('GET', self::URI, server: $this->bearerHeaderFor($customer));
        $body = $this->decodeJsonResponse($client);
        self::assertIsArray($body['positionen']);
        self::assertIsArray($body['positionen'][0]);
        self::assertIsString($body['positionen'][0]['id']);

        return $body['positionen'][0]['id'];
    }
}
