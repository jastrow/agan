<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api\V1\Customer;

use App\Entity\Article;
use App\Entity\Customer;
use App\Tests\Factory\ArticleFactory;
use App\Tests\Factory\CartFactory;
use App\Tests\Factory\CustomerFactory;
use App\Tests\Factory\OrderFactory;
use App\Tests\Support\AdminAuthenticatedClientTrait;
use App\Tests\Support\AuthenticatedClientTrait;
use App\Tests\Support\ProblemDetailsAssertionsTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Uid\Uuid;

final class OrderApiTest extends WebTestCase
{
    use AdminAuthenticatedClientTrait;
    use AuthenticatedClientTrait;
    use ClockSensitiveTrait;
    use ProblemDetailsAssertionsTrait;

    private const string URI = '/api/v1/me/bestellungen';
    private const string CART_URI = '/api/v1/me/warenkoerbe';
    private const string NOW = '2026-06-15 10:00:00';
    private const string UNKNOWN_ID = '0190a5c2-1111-7000-8000-000000000001';

    public function testStartCreatesOrderWithLockItemsAndSumWithoutLocation(): void
    {
        self::mockTime(self::NOW);
        $client = self::createClient();
        $customer = CustomerFactory::new()->verified()->create();
        $a = ArticleFactory::createOne(['price' => 1000]);
        $b = ArticleFactory::createOne(['price' => 2500]);
        CartFactory::new()->forCustomer($customer)->withArticles($a, $b)->create();

        $this->startOrder($client, $customer);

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
            (new \DateTimeImmutable(self::NOW))->getTimestamp(),
            (new \DateTimeImmutable($body['erstelltAm']))->getTimestamp(),
        );
        self::assertSame(
            (new \DateTimeImmutable(self::NOW))->modify('+60 minutes')->getTimestamp(),
            (new \DateTimeImmutable($body['lockedUntil']))->getTimestamp(),
        );
        self::assertIsArray($body['positionen']);
        self::assertCount(2, $body['positionen']);
        $byArticle = [];
        foreach ($body['positionen'] as $item) {
            self::assertIsArray($item);
            self::assertIsString($item['wareId']);
            $byArticle[$item['wareId']] = $item;
        }
        self::assertSame(
            [
                'wareId' => $a->getId()->toRfc4122(),
                'preisSnapshot' => 1000,
                'bestellpreis' => 1000,
                'preisAbweichung' => false,
            ],
            $byArticle[$a->getId()->toRfc4122()],
        );
    }

    public function testStartShowsPriceDeviationBetweenCartAndCurrentPrice(): void
    {
        $client = self::createClient();
        $customer = CustomerFactory::new()->verified()->create();
        $article = ArticleFactory::createOne(['price' => 1500]);
        CartFactory::new()->forCustomer($customer)->withArticles($article)->withSnapshot(1000)->create();

        $this->startOrder($client, $customer);

        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $body = $this->decodeJsonResponse($client);
        self::assertSame(1500, $body['summe']);
        self::assertIsArray($body['positionen']);
        self::assertSame(
            [
                'wareId' => $article->getId()->toRfc4122(),
                'preisSnapshot' => 1000,
                'bestellpreis' => 1500,
                'preisAbweichung' => true,
            ],
            $body['positionen'][0],
        );
    }

    public function testStartWithEmptyCartReturns409CartEmpty(): void
    {
        $client = self::createClient();
        $customer = CustomerFactory::new()->verified()->create();

        $this->startOrder($client, $customer);

        $this->assertProblem($client, Response::HTTP_CONFLICT, '/problems/warenkorb-leer');
    }

    public function testStartWithSoldArticleReturns409WithArticleList(): void
    {
        $client = self::createClient();
        $customer = CustomerFactory::new()->verified()->create();
        $sold = ArticleFactory::new()->sold()->create();
        $free = ArticleFactory::createOne();
        CartFactory::new()->forCustomer($customer)->withArticles($sold, $free)->create();

        $this->startOrder($client, $customer);

        $problem = $this->assertProblem($client, Response::HTTP_CONFLICT, '/problems/waren-nicht-bestellbar');
        self::assertSame(
            [['wareId' => $sold->getId()->toRfc4122(), 'grund' => 'verkauft']],
            $problem['waren'],
        );
    }

    public function testSecondCustomerCannotStartWithLockedArticle(): void
    {
        $client = self::createClient();
        $first = CustomerFactory::new()->verified()->create();
        $second = CustomerFactory::new()->verified()->create();
        $article = ArticleFactory::createOne();
        CartFactory::new()->forCustomer($first)->withArticles($article)->create();
        CartFactory::new()->forCustomer($second)->withArticles($article)->create();
        $this->startOrder($client, $first);
        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);

        $this->startOrder($client, $second);

        $problem = $this->assertProblem($client, Response::HTTP_CONFLICT, '/problems/waren-nicht-bestellbar');
        self::assertSame(
            [['wareId' => $article->getId()->toRfc4122(), 'grund' => 'gesperrt']],
            $problem['waren'],
        );
    }

    public function testCompleteSetsStatusRemovesOrderedItemsAndSendsNoMail(): void
    {
        $client = self::createClient();
        $customer = CustomerFactory::new()->verified()->create();
        $completed = ArticleFactory::createOne();
        $later = ArticleFactory::createOne();
        CartFactory::new()->forCustomer($customer)->withArticles($completed)->create();
        $id = $this->startOrderAndGetId($client, $customer);
        $client->request('POST', self::CART_URI, server: $this->bearerHeaderFor($customer));
        $cartId = $this->decodeJsonResponse($client)['id'];
        self::assertIsString($cartId);
        $client->jsonRequest(
            'POST',
            self::CART_URI . '/' . $cartId . '/positionen',
            ['wareId' => $later->getId()->toRfc4122()],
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
        $client->request('GET', self::CART_URI . '/' . $cartId, server: $this->bearerHeaderFor($customer));
        $cart = $this->decodeJsonResponse($client);
        self::assertSame(1, $cart['anzahl']);
        self::assertIsArray($cart['positionen']);
        self::assertIsArray($cart['positionen'][0]);
        self::assertSame($later->getId()->toRfc4122(), $cart['positionen'][0]['wareId']);
    }

    public function testCompleteAfterExpiryReturns409OrderExpired(): void
    {
        self::mockTime(self::NOW);
        $client = self::createClient();
        $customer = CustomerFactory::new()->verified()->create();
        CartFactory::new()->forCustomer($customer)->withArticles(ArticleFactory::createOne())->create();
        $id = $this->startOrderAndGetId($client, $customer);
        self::mockTime('2026-06-15 11:00:00');

        $client->request('POST', self::URI . '/' . $id . '/abschliessen', server: $this->bearerHeaderFor($customer));

        $this->assertProblem($client, Response::HTTP_CONFLICT, '/problems/bestellung-abgelaufen');
    }

    public function testCancelReturns204AndIsIdempotent(): void
    {
        $client = self::createClient();
        $customer = CustomerFactory::new()->verified()->create();
        $article = ArticleFactory::createOne();
        CartFactory::new()->forCustomer($customer)->withArticles($article)->create();
        $id = $this->startOrderAndGetId($client, $customer);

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
        CartFactory::new()->forCustomer($customer)->withArticles(ArticleFactory::createOne())->create();
        $id = $this->startOrderAndGetId($client, $customer);
        $client->request('POST', self::URI . '/' . $id . '/abschliessen', server: $this->bearerHeaderFor($customer));
        self::assertResponseStatusCodeSame(Response::HTTP_OK);

        $client->request('DELETE', self::URI . '/' . $id, server: $this->bearerHeaderFor($customer));

        $this->assertProblem($client, Response::HTTP_CONFLICT, '/problems/bestellung-abgeschlossen');
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function orderOperations(): iterable
    {
        yield 'Complete' => ['POST', '/%s/abschliessen'];
        yield 'Cancel' => ['DELETE', '/%s'];
    }

    #[DataProvider('orderOperations')]
    public function testForeignOrderReturns404OrderNotFound(string $method, string $path): void
    {
        $client = self::createClient();
        $customer = CustomerFactory::new()->verified()->create();
        $otherOrder = OrderFactory::new()->forCustomer(CustomerFactory::new()->verified()->create())->create();

        $uri = self::URI . sprintf($path, $otherOrder->getId()->toRfc4122());
        $client->request($method, $uri, server: $this->bearerHeaderFor($customer));

        $this->assertProblem($client, Response::HTTP_NOT_FOUND, '/problems/bestellung-nicht-gefunden');
    }

    #[DataProvider('orderOperations')]
    public function testUnknownOrderReturns404OrderNotFound(string $method, string $path): void
    {
        $client = self::createClient();
        $customer = CustomerFactory::new()->verified()->create();

        $uri = self::URI . sprintf($path, self::UNKNOWN_ID);
        $client->request($method, $uri, server: $this->bearerHeaderFor($customer));

        $this->assertProblem($client, Response::HTTP_NOT_FOUND, '/problems/bestellung-nicht-gefunden');
    }

    #[DataProvider('orderOperations')]
    public function testNonUuidIdReturns404(string $method, string $path): void
    {
        $client = self::createClient();
        $customer = CustomerFactory::new()->verified()->create();

        $client->request($method, self::URI . sprintf($path, 'abc'), server: $this->bearerHeaderFor($customer));

        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function operations(): iterable
    {
        yield 'Start' => ['POST', self::URI];
        yield 'Complete' => ['POST', self::URI . '/' . self::UNKNOWN_ID . '/abschliessen'];
        yield 'Cancel' => ['DELETE', self::URI . '/' . self::UNKNOWN_ID];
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

        $this->startOrder($client, $customer);

        $this->assertProblem($client, Response::HTTP_UNAUTHORIZED, '/problems/authentication-required');
    }

    public function testDeletedCustomerGets401(): void
    {
        $client = self::createClient();
        $customer = CustomerFactory::new()->verified()->deleted()->create();

        $this->startOrder($client, $customer);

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
            $this->startOrder($client, $customer);
            self::assertResponseStatusCodeSame(Response::HTTP_CONFLICT);
        }

        $this->startOrder($client, $customer);

        $this->assertProblem($client, Response::HTTP_TOO_MANY_REQUESTS, '/problems/too-many-requests');
        $this->assertRetryAfterSeconds($client, 3600);
    }

    public function testSixthCompletionWithinAnHourReturns429(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        $customer = CustomerFactory::new()->verified()->create();
        for ($i = 0; $i < 5; ++$i) {
            $this->completeUnknown($client, $customer);
            self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        }

        $this->completeUnknown($client, $customer);

        $this->assertProblem($client, Response::HTTP_TOO_MANY_REQUESTS, '/problems/too-many-requests');
        $this->assertRetryAfterSeconds($client, 3600);
    }

    public function testLimitsAreIndependentPerCustomerAndAction(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        $customer = CustomerFactory::new()->verified()->create();
        $otherProductType = CustomerFactory::new()->verified()->create();
        for ($i = 0; $i < 6; ++$i) {
            $this->startOrder($client, $customer);
        }
        self::assertResponseStatusCodeSame(Response::HTTP_TOO_MANY_REQUESTS);

        $this->completeUnknown($client, $customer);
        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        $this->startOrder($client, $otherProductType);
        self::assertResponseStatusCodeSame(Response::HTTP_CONFLICT);
    }

    public function testOrderRoutesSetNoSessionCookie(): void
    {
        $client = self::createClient();
        $customer = CustomerFactory::new()->verified()->create();
        CartFactory::new()->forCustomer($customer)->withArticles(ArticleFactory::createOne())->create();

        $this->startOrder($client, $customer);

        self::assertResponseNotHasCookie('PHPSESSID');
        self::assertSame([], $client->getResponse()->headers->getCookies());
    }

    private function completeUnknown(KernelBrowser $client, Customer $customer): void
    {
        $uri = self::URI . '/' . self::UNKNOWN_ID . '/abschliessen';
        $client->request('POST', $uri, server: $this->bearerHeaderFor($customer));
    }

    private function startOrder(KernelBrowser $client, Customer $customer): void
    {
        $client->request('POST', self::URI, server: $this->bearerHeaderFor($customer));
    }

    private function startOrderAndGetId(KernelBrowser $client, Customer $customer): string
    {
        $this->startOrder($client, $customer);
        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $id = $this->decodeJsonResponse($client)['id'];
        self::assertIsString($id);

        return $id;
    }
}
