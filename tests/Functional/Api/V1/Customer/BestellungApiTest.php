<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api\V1\Customer;

use App\Entity\Customer;
use App\Entity\Ware;
use App\Tests\Factory\BestellungFactory;
use App\Tests\Factory\CustomerFactory;
use App\Tests\Factory\WareFactory;
use App\Tests\Factory\WarenkorbFactory;
use App\Tests\Support\AdminAuthenticatedClientTrait;
use App\Tests\Support\AuthenticatedClientTrait;
use App\Tests\Support\ProblemDetailsAssertionsTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Uid\Uuid;

final class BestellungApiTest extends WebTestCase
{
    use AdminAuthenticatedClientTrait;
    use AuthenticatedClientTrait;
    use ClockSensitiveTrait;
    use ProblemDetailsAssertionsTrait;

    private const string URI = '/api/v1/me/bestellungen';
    private const string WARENKORB_URI = '/api/v1/me/warenkoerbe';
    private const string JETZT = '2026-06-15 10:00:00';
    private const string UNBEKANNTE_ID = '0190a5c2-1111-7000-8000-000000000001';

    public function testStartCreatesOrderWithLockPositionsAndSumWithoutLocation(): void
    {
        self::mockTime(self::JETZT);
        $client = self::createClient();
        $customer = CustomerFactory::new()->verified()->create();
        $a = WareFactory::createOne(['preis' => 1000]);
        $b = WareFactory::createOne(['preis' => 2500]);
        WarenkorbFactory::new()->fuer($customer)->mitWaren($a, $b)->create();

        $this->starten($client, $customer);

        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
        self::assertFalse($client->getResponse()->headers->has('Location'));
        $body = $this->decodeJsonResponse($client);
        self::assertIsString($body['id']);
        self::assertTrue(Uuid::isValid($body['id']));
        self::assertSame('in_bestellung', $body['status']);
        self::assertSame(3500, $body['summe']);
        self::assertArrayHasKey('abgeschlossenAm', $body);
        self::assertNull($body['abgeschlossenAm']);
        self::assertIsString($body['erstelltAm']);
        self::assertIsString($body['lockedUntil']);
        self::assertSame(
            (new \DateTimeImmutable(self::JETZT))->getTimestamp(),
            (new \DateTimeImmutable($body['erstelltAm']))->getTimestamp(),
        );
        self::assertSame(
            (new \DateTimeImmutable(self::JETZT))->modify('+60 minutes')->getTimestamp(),
            (new \DateTimeImmutable($body['lockedUntil']))->getTimestamp(),
        );
        self::assertIsArray($body['positionen']);
        self::assertCount(2, $body['positionen']);
        $nachWare = [];
        foreach ($body['positionen'] as $position) {
            self::assertIsArray($position);
            self::assertIsString($position['wareId']);
            $nachWare[$position['wareId']] = $position;
        }
        self::assertSame(
            [
                'wareId' => $a->getId()->toRfc4122(),
                'preisSnapshot' => 1000,
                'bestellpreis' => 1000,
                'preisAbweichung' => false,
            ],
            $nachWare[$a->getId()->toRfc4122()],
        );
    }

    public function testStartShowsPriceDeviationBetweenCartAndCurrentPrice(): void
    {
        $client = self::createClient();
        $customer = CustomerFactory::new()->verified()->create();
        $ware = WareFactory::createOne(['preis' => 1500]);
        WarenkorbFactory::new()->fuer($customer)->mitWaren($ware)->mitSnapshot(1000)->create();

        $this->starten($client, $customer);

        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $body = $this->decodeJsonResponse($client);
        self::assertSame(1500, $body['summe']);
        self::assertIsArray($body['positionen']);
        self::assertSame(
            [
                'wareId' => $ware->getId()->toRfc4122(),
                'preisSnapshot' => 1000,
                'bestellpreis' => 1500,
                'preisAbweichung' => true,
            ],
            $body['positionen'][0],
        );
    }

    public function testStartWithEmptyCartReturns409WarenkorbLeer(): void
    {
        $client = self::createClient();
        $customer = CustomerFactory::new()->verified()->create();

        $this->starten($client, $customer);

        $this->assertProblem($client, Response::HTTP_CONFLICT, '/problems/warenkorb-leer');
    }

    public function testStartWithSoldWareReturns409WithWarenList(): void
    {
        $client = self::createClient();
        $customer = CustomerFactory::new()->verified()->create();
        $verkauft = WareFactory::new()->verkauft()->create();
        $frei = WareFactory::createOne();
        WarenkorbFactory::new()->fuer($customer)->mitWaren($verkauft, $frei)->create();

        $this->starten($client, $customer);

        $problem = $this->assertProblem($client, Response::HTTP_CONFLICT, '/problems/waren-nicht-bestellbar');
        self::assertSame(
            [['wareId' => $verkauft->getId()->toRfc4122(), 'grund' => 'verkauft']],
            $problem['waren'],
        );
    }

    public function testSecondCustomerCannotStartWithLockedWare(): void
    {
        $client = self::createClient();
        $erster = CustomerFactory::new()->verified()->create();
        $zweiter = CustomerFactory::new()->verified()->create();
        $ware = WareFactory::createOne();
        WarenkorbFactory::new()->fuer($erster)->mitWaren($ware)->create();
        WarenkorbFactory::new()->fuer($zweiter)->mitWaren($ware)->create();
        $this->starten($client, $erster);
        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);

        $this->starten($client, $zweiter);

        $problem = $this->assertProblem($client, Response::HTTP_CONFLICT, '/problems/waren-nicht-bestellbar');
        self::assertSame(
            [['wareId' => $ware->getId()->toRfc4122(), 'grund' => 'gesperrt']],
            $problem['waren'],
        );
    }

    public function testCompleteSetsStatusRemovesOrderedPositionsAndSendsNoMail(): void
    {
        $client = self::createClient();
        $customer = CustomerFactory::new()->verified()->create();
        $bestellt = WareFactory::createOne();
        $spaeter = WareFactory::createOne();
        WarenkorbFactory::new()->fuer($customer)->mitWaren($bestellt)->create();
        $id = $this->startenUndId($client, $customer);
        $client->request('POST', self::WARENKORB_URI, server: $this->bearerHeaderFor($customer));
        $warenkorbId = $this->decodeJsonResponse($client)['id'];
        self::assertIsString($warenkorbId);
        $client->jsonRequest(
            'POST',
            self::WARENKORB_URI . '/' . $warenkorbId . '/positionen',
            ['wareId' => $spaeter->getId()->toRfc4122()],
            $this->bearerHeaderFor($customer),
        );
        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);

        $client->request('POST', self::URI . '/' . $id . '/abschliessen', server: $this->bearerHeaderFor($customer));

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        $body = $this->decodeJsonResponse($client);
        self::assertSame($id, $body['id']);
        self::assertSame('bestellt', $body['status']);
        self::assertIsString($body['abgeschlossenAm']);
        self::assertEmailCount(0);
        $client->request('GET', self::WARENKORB_URI . '/' . $warenkorbId, server: $this->bearerHeaderFor($customer));
        $korb = $this->decodeJsonResponse($client);
        self::assertSame(1, $korb['anzahl']);
        self::assertIsArray($korb['positionen']);
        self::assertIsArray($korb['positionen'][0]);
        self::assertSame($spaeter->getId()->toRfc4122(), $korb['positionen'][0]['wareId']);
    }

    public function testCompleteAfterExpiryReturns409BestellungAbgelaufen(): void
    {
        self::mockTime(self::JETZT);
        $client = self::createClient();
        $customer = CustomerFactory::new()->verified()->create();
        WarenkorbFactory::new()->fuer($customer)->mitWaren(WareFactory::createOne())->create();
        $id = $this->startenUndId($client, $customer);
        self::mockTime('2026-06-15 11:00:00');

        $client->request('POST', self::URI . '/' . $id . '/abschliessen', server: $this->bearerHeaderFor($customer));

        $this->assertProblem($client, Response::HTTP_CONFLICT, '/problems/bestellung-abgelaufen');
    }

    public function testCancelReturns204AndIsIdempotent(): void
    {
        $client = self::createClient();
        $customer = CustomerFactory::new()->verified()->create();
        $ware = WareFactory::createOne();
        WarenkorbFactory::new()->fuer($customer)->mitWaren($ware)->create();
        $id = $this->startenUndId($client, $customer);

        $client->request('DELETE', self::URI . '/' . $id, server: $this->bearerHeaderFor($customer));
        self::assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);
        $client->request('DELETE', self::URI . '/' . $id, server: $this->bearerHeaderFor($customer));
        self::assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);

        $client->request('POST', self::URI . '/' . $id . '/abschliessen', server: $this->bearerHeaderFor($customer));
        $this->assertProblem($client, Response::HTTP_CONFLICT, '/problems/bestellung-abgebrochen');
    }

    public function testCancelCompletedOrderReturns409(): void
    {
        $client = self::createClient();
        $customer = CustomerFactory::new()->verified()->create();
        WarenkorbFactory::new()->fuer($customer)->mitWaren(WareFactory::createOne())->create();
        $id = $this->startenUndId($client, $customer);
        $client->request('POST', self::URI . '/' . $id . '/abschliessen', server: $this->bearerHeaderFor($customer));
        self::assertResponseStatusCodeSame(Response::HTTP_OK);

        $client->request('DELETE', self::URI . '/' . $id, server: $this->bearerHeaderFor($customer));

        $this->assertProblem($client, Response::HTTP_CONFLICT, '/problems/bestellung-abgeschlossen');
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function bestellungOperationen(): iterable
    {
        yield 'Abschließen' => ['POST', '/%s/abschliessen'];
        yield 'Abbrechen' => ['DELETE', '/%s'];
    }

    #[DataProvider('bestellungOperationen')]
    public function testForeignOrderReturns404BestellungNichtGefunden(string $method, string $pfad): void
    {
        $client = self::createClient();
        $customer = CustomerFactory::new()->verified()->create();
        $fremde = BestellungFactory::new()->fuer(CustomerFactory::new()->verified()->create())->create();

        $uri = self::URI . sprintf($pfad, $fremde->getId()->toRfc4122());
        $client->request($method, $uri, server: $this->bearerHeaderFor($customer));

        $this->assertProblem($client, Response::HTTP_NOT_FOUND, '/problems/bestellung-nicht-gefunden');
    }

    #[DataProvider('bestellungOperationen')]
    public function testUnknownOrderReturns404BestellungNichtGefunden(string $method, string $pfad): void
    {
        $client = self::createClient();
        $customer = CustomerFactory::new()->verified()->create();

        $uri = self::URI . sprintf($pfad, self::UNBEKANNTE_ID);
        $client->request($method, $uri, server: $this->bearerHeaderFor($customer));

        $this->assertProblem($client, Response::HTTP_NOT_FOUND, '/problems/bestellung-nicht-gefunden');
    }

    #[DataProvider('bestellungOperationen')]
    public function testNonUuidIdReturns404(string $method, string $pfad): void
    {
        $client = self::createClient();
        $customer = CustomerFactory::new()->verified()->create();

        $client->request($method, self::URI . sprintf($pfad, 'abc'), server: $this->bearerHeaderFor($customer));

        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function operations(): iterable
    {
        yield 'Start' => ['POST', self::URI];
        yield 'Abschließen' => ['POST', self::URI . '/' . self::UNBEKANNTE_ID . '/abschliessen'];
        yield 'Abbrechen' => ['DELETE', self::URI . '/' . self::UNBEKANNTE_ID];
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

        $this->starten($client, $customer);

        $this->assertProblem($client, Response::HTTP_UNAUTHORIZED, '/problems/authentication-required');
    }

    public function testDeletedCustomerGets401(): void
    {
        $client = self::createClient();
        $customer = CustomerFactory::new()->verified()->deleted()->create();

        $this->starten($client, $customer);

        $this->assertProblem($client, Response::HTTP_UNAUTHORIZED, '/problems/authentication-required');
    }

    public function testAdminTokenGets401(): void
    {
        $client = self::createClient();

        $client->request('POST', self::URI, server: $this->bearerHeader($this->adminAccessToken()));

        $this->assertProblem($client, Response::HTTP_UNAUTHORIZED, '/problems/authentication-required');
    }

    public function testSixthStartWithinAnHourReturns429EvenIfEarlierOnesWereRejected(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        $customer = CustomerFactory::new()->verified()->create();
        for ($i = 0; $i < 5; ++$i) {
            $this->starten($client, $customer);
            self::assertResponseStatusCodeSame(Response::HTTP_CONFLICT);
        }

        $this->starten($client, $customer);

        $this->assertProblem($client, Response::HTTP_TOO_MANY_REQUESTS, '/problems/too-many-requests');
        $this->assertRetryAfterSeconds($client, 3600);
    }

    public function testSixthCompletionWithinAnHourReturns429(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        $customer = CustomerFactory::new()->verified()->create();
        for ($i = 0; $i < 5; ++$i) {
            $this->abschliessenUnbekannt($client, $customer);
            self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        }

        $this->abschliessenUnbekannt($client, $customer);

        $this->assertProblem($client, Response::HTTP_TOO_MANY_REQUESTS, '/problems/too-many-requests');
        $this->assertRetryAfterSeconds($client, 3600);
    }

    public function testLimitsAreIndependentPerCustomerAndAction(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        $customer = CustomerFactory::new()->verified()->create();
        $anderer = CustomerFactory::new()->verified()->create();
        for ($i = 0; $i < 6; ++$i) {
            $this->starten($client, $customer);
        }
        self::assertResponseStatusCodeSame(Response::HTTP_TOO_MANY_REQUESTS);

        $this->abschliessenUnbekannt($client, $customer);
        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        $this->starten($client, $anderer);
        self::assertResponseStatusCodeSame(Response::HTTP_CONFLICT);
    }

    public function testBestellungRoutesSetNoSessionCookie(): void
    {
        $client = self::createClient();
        $customer = CustomerFactory::new()->verified()->create();
        WarenkorbFactory::new()->fuer($customer)->mitWaren(WareFactory::createOne())->create();

        $this->starten($client, $customer);

        self::assertResponseNotHasCookie('PHPSESSID');
        self::assertSame([], $client->getResponse()->headers->getCookies());
    }

    private function abschliessenUnbekannt(KernelBrowser $client, Customer $customer): void
    {
        $uri = self::URI . '/' . self::UNBEKANNTE_ID . '/abschliessen';
        $client->request('POST', $uri, server: $this->bearerHeaderFor($customer));
    }

    private function starten(KernelBrowser $client, Customer $customer): void
    {
        $client->request('POST', self::URI, server: $this->bearerHeaderFor($customer));
    }

    private function startenUndId(KernelBrowser $client, Customer $customer): string
    {
        $this->starten($client, $customer);
        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $id = $this->decodeJsonResponse($client)['id'];
        self::assertIsString($id);

        return $id;
    }
}
