<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api\V1\Customer;

use App\Entity\Customer;
use App\Repository\CartRepository;
use App\Tests\Factory\ArticleFactory;
use App\Tests\Factory\CartFactory;
use App\Tests\Factory\CustomerFactory;
use App\Tests\Factory\OrderFactory;
use App\Tests\Support\AdminAuthenticatedClientTrait;
use App\Tests\Support\AuthenticatedClientTrait;
use App\Tests\Support\ProblemDetailsAssertionsTrait;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Uid\Uuid;

final class CartApiTest extends WebTestCase
{
    use AdminAuthenticatedClientTrait;
    use AuthenticatedClientTrait;
    use ProblemDetailsAssertionsTrait;

    private const string URI = '/api/v1/me/warenkoerbe';

    public function testAddingArticleCreatesItemWithSnapshotAndReturns201WithCart(): void
    {
        $client = self::createClient();
        $customer = CustomerFactory::new()->verified()->create();
        $article = ArticleFactory::createOne(['price' => 12345]);

        $this->add($client, $customer, $article->getId()->toRfc4122());

        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
        self::assertFalse($client->getResponse()->headers->has('Location'));
        $body = $this->decodeJsonResponse($client);
        self::assertSame(1, $body['anzahl']);
        self::assertSame(12345, $body['summe']);
        self::assertIsArray($body['positionen']);
        self::assertCount(1, $body['positionen']);
        $cartItem = $body['positionen'][0];
        self::assertIsArray($cartItem);
        self::assertSame($article->getId()->toRfc4122(), $cartItem['wareId']);
        self::assertSame(12345, $cartItem['preisSnapshot']);
        self::assertArrayNotHasKey('waehrung', $body);
        self::assertArrayNotHasKey('waehrung', $cartItem);
    }

    public function testAddingSameArticleAgainReturns200WithoutSecondItem(): void
    {
        $client = self::createClient();
        $customer = CustomerFactory::new()->verified()->create();
        $articleId = ArticleFactory::createOne()->getId()->toRfc4122();
        $this->add($client, $customer, $articleId);

        $this->add($client, $customer, $articleId);

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        $body = $this->decodeJsonResponse($client);
        self::assertSame(1, $body['anzahl']);
        self::assertIsArray($body['positionen']);
        self::assertCount(1, $body['positionen']);
    }

    public function testAddingSoldArticleReturns409ArticleSold(): void
    {
        $client = self::createClient();
        $customer = CustomerFactory::new()->verified()->create();
        $article = ArticleFactory::new()->sold()->create();

        $this->add($client, $customer, $article->getId()->toRfc4122());

        $this->assertProblem($client, Response::HTTP_CONFLICT, '/problems/ware-verkauft');
    }

    public function testAddingDeletedArticleReturns404ArticleNotFound(): void
    {
        $client = self::createClient();
        $customer = CustomerFactory::new()->verified()->create();
        $article = ArticleFactory::new()->deleted()->create();

        $this->add($client, $customer, $article->getId()->toRfc4122());

        $this->assertProblem($client, Response::HTTP_NOT_FOUND, '/problems/ware-nicht-gefunden');
    }

    public function testAddingUnknownArticleReturns404ArticleNotFound(): void
    {
        $client = self::createClient();
        $customer = CustomerFactory::new()->verified()->create();

        $this->add($client, $customer, Uuid::v7()->toRfc4122());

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

        $cartId = $this->cartId($client, $customer);

        $client->jsonRequest(
            'POST',
            self::URI . '/' . $cartId . '/positionen',
            $payload,
            $this->bearerHeaderFor($customer),
        );

        $this->assertValidationProblemForField($client, $field);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function invalidPayloads(): iterable
    {
        yield 'not a UUID' => [['wareId' => 'abc'], 'wareId'];
        yield 'Field missing' => [[], 'wareId'];
        yield 'Extra field' => [['wareId' => '0190a5c2-1111-7000-8000-000000000001', 'preis' => 1], 'preis'];
    }

    public function testFiftyFirstItemReturns409CartFullAndLeavesCartUnchanged(): void
    {
        $client = self::createClient();
        $customer = CustomerFactory::new()->verified()->create();
        CartFactory::new()->forCustomer($customer)->withArticles(...ArticleFactory::createMany(50))->create();
        $newArticle = ArticleFactory::createOne();

        $this->add($client, $customer, $newArticle->getId()->toRfc4122());

        $this->assertProblem($client, Response::HTTP_CONFLICT, '/problems/warenkorb-voll');
        $this->show($client, $customer);
        self::assertSame(50, $this->decodeJsonResponse($client)['anzahl']);
    }

    public function testShowReturnsItemsWithFlagsCurrentPriceAndShortInfo(): void
    {
        $client = self::createClient();
        $customer = CustomerFactory::new()->verified()->create();
        $active = ArticleFactory::createOne(['price' => 1000]);
        $sold = ArticleFactory::new()->sold()->create(['price' => 500]);
        CartFactory::new()->forCustomer($customer)->withArticles($active, $sold)->create();
        $active->update(
            $active->getProductVersion(),
            $active->getColor(),
            $active->getCondition(),
            1500,
            $active->getDescription(),
            new \DateTimeImmutable('2026-06-01 10:00:00'),
        );
        self::getContainer()->get(EntityManagerInterface::class)->flush();

        $this->show($client, $customer);

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        $body = $this->decodeJsonResponse($client);
        self::assertSame(2, $body['anzahl']);
        self::assertSame(1000, $body['summe'], 'Nur verfügbare Positionen, Snapshot-Preis.');
        self::assertIsArray($body['positionen']);
        $byArticle = [];
        foreach ($body['positionen'] as $cartItem) {
            self::assertIsArray($cartItem);
            $byArticle[$cartItem['wareId']] = $cartItem;
        }
        $a = $byArticle[$active->getId()->toRfc4122()];
        self::assertSame(1000, $a['preisSnapshot']);
        self::assertSame(1500, $a['aktuellerPreis']);
        self::assertTrue($a['preisAbweichung']);
        self::assertTrue($a['verfuegbar']);
        self::assertIsString($a['id']);
        self::assertIsString($a['hinzugefuegtAm']);
        self::assertSame($active->getManufacturer()->getName(), $a['ware']['hersteller']['name']);
        self::assertSame($active->getProductModel()->getName(), $a['ware']['modell']['name']);
        self::assertSame($active->getProductVersion()->getName(), $a['ware']['version']['name']);
        self::assertSame($active->getColor()->getName(), $a['ware']['farbe']['name']);
        self::assertSame($active->getCondition()->value, $a['ware']['zustand']);
        $v = $byArticle[$sold->getId()->toRfc4122()];
        self::assertFalse($v['verfuegbar']);
        self::assertFalse($v['preisAbweichung']);
    }

    public function testLockedArticleCountsInSum(): void
    {
        $client = self::createClient();
        $customer = CustomerFactory::new()->verified()->create();
        $article = ArticleFactory::new()->reserved()->create(['price' => 700]);
        CartFactory::new()->forCustomer($customer)->withArticles($article)->create();

        $this->show($client, $customer);

        $body = $this->decodeJsonResponse($client);
        self::assertSame(700, $body['summe']);
        self::assertIsArray($body['positionen']);
        self::assertIsArray($body['positionen'][0]);
        self::assertTrue($body['positionen'][0]['verfuegbar']);
        self::assertTrue($body['positionen'][0]['gesperrt']);
    }

    public function testShowMarksForeignLockedArticle(): void
    {
        $client = self::createClient();
        $customer = CustomerFactory::new()->verified()->create();
        $reserved = ArticleFactory::new()->reserved()->create();
        $free = ArticleFactory::createOne();
        CartFactory::new()->forCustomer($customer)->withArticles($reserved, $free)->create();

        $this->show($client, $customer);

        $byArticle = $this->itemsByArticle($this->decodeJsonResponse($client));
        self::assertTrue($byArticle[$reserved->getId()->toRfc4122()]['gesperrt']);
        self::assertFalse($byArticle[$reserved->getId()->toRfc4122()]['inEigenerBestellung']);
        self::assertFalse($byArticle[$free->getId()->toRfc4122()]['gesperrt']);
        self::assertFalse($byArticle[$free->getId()->toRfc4122()]['inEigenerBestellung']);
    }

    public function testShowMarksArticleInOwnRunningOrder(): void
    {
        $client = self::createClient();
        $customer = CustomerFactory::new()->verified()->create();
        $order = OrderFactory::new()->forCustomer($customer)->inProgress()->create();
        $article = ArticleFactory::new()->reserved($order)->create();
        CartFactory::new()->forCustomer($customer)->withArticles($article)->create();

        $this->show($client, $customer);

        $cartItem = $this->itemsByArticle($this->decodeJsonResponse($client))[$article->getId()->toRfc4122()];
        self::assertTrue($cartItem['inEigenerBestellung']);
        self::assertFalse($cartItem['gesperrt']);
    }

    public function testRemovingItemReturns204(): void
    {
        $client = self::createClient();
        $customer = CustomerFactory::new()->verified()->create();
        CartFactory::new()->forCustomer($customer)->withArticles(ArticleFactory::createOne())->create();
        $cartId = $this->cartId($client, $customer);
        $itemId = $this->firstItemId($client, $customer);

        $client->request(
            'DELETE',
            self::URI . '/' . $cartId . '/positionen/' . $itemId,
            server: $this->bearerHeaderFor($customer),
        );

        self::assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);
        $this->show($client, $customer);
        self::assertSame(0, $this->decodeJsonResponse($client)['anzahl']);
    }

    public function testRemovingForeignItemReturns404AndKeepsIt(): void
    {
        $client = self::createClient();
        $owner = CustomerFactory::new()->verified()->create();
        $otherCustomer = CustomerFactory::new()->verified()->create();
        CartFactory::new()->forCustomer($owner)->withArticles(ArticleFactory::createOne())->create();
        $itemId = $this->firstItemId($client, $owner);
        $ownCart = CartFactory::new()->forCustomer($otherCustomer)->create()->getId()->toRfc4122();

        $client->request(
            'DELETE',
            self::URI . '/' . $ownCart . '/positionen/' . $itemId,
            server: $this->bearerHeaderFor($otherCustomer),
        );

        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        $this->show($client, $owner);
        self::assertSame(1, $this->decodeJsonResponse($client)['anzahl']);
    }

    public function testRemovingOwnItemViaForeignCartIdReturns404AndKeepsIt(): void
    {
        $client = self::createClient();
        $customer = CustomerFactory::new()->verified()->create();
        $otherCustomer = CustomerFactory::new()->verified()->create();
        CartFactory::new()->forCustomer($customer)->withArticles(ArticleFactory::createOne())->create();
        $itemId = $this->firstItemId($client, $customer);
        $otherCart = CartFactory::new()->forCustomer($otherCustomer)->create()->getId()->toRfc4122();

        $client->request(
            'DELETE',
            self::URI . '/' . $otherCart . '/positionen/' . $itemId,
            server: $this->bearerHeaderFor($customer),
        );

        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        $this->show($client, $customer);
        self::assertSame(1, $this->decodeJsonResponse($client)['anzahl']);
    }

    public function testRemovingUnknownItemReturns404(): void
    {
        $client = self::createClient();
        $customer = CustomerFactory::new()->verified()->create();
        $cartId = CartFactory::new()->forCustomer($customer)->create()->getId()->toRfc4122();

        $client->request(
            'DELETE',
            self::URI . '/' . $cartId . '/positionen/' . Uuid::v7()->toRfc4122(),
            server: $this->bearerHeaderFor($customer),
        );

        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

    public function testRemovingItemWithNonUuidIdReturns404(): void
    {
        $client = self::createClient();
        $customer = CustomerFactory::new()->verified()->create();
        $cartId = CartFactory::new()->forCustomer($customer)->create()->getId()->toRfc4122();

        $client->request(
            'DELETE',
            self::URI . '/' . $cartId . '/positionen/abc',
            server: $this->bearerHeaderFor($customer),
        );

        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

    public function testEmptyingCartReturns204AndCartHasNoItems(): void
    {
        $client = self::createClient();
        $customer = CustomerFactory::new()->verified()->create();
        CartFactory::new()->forCustomer($customer)->withArticles(...ArticleFactory::createMany(3))->create();

        $cartId = $this->cartId($client, $customer);

        $client->request('DELETE', self::URI . '/' . $cartId, server: $this->bearerHeaderFor($customer));

        self::assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);
        $this->show($client, $customer);
        self::assertSame(
            ['id' => $cartId, 'positionen' => [], 'summe' => 0, 'anzahl' => 0],
            $this->decodeJsonResponse($client),
        );
    }

    public function testListWithoutCartReturnsEmptyPage(): void
    {
        $client = self::createClient();
        $customer = CustomerFactory::new()->verified()->create();

        $client->request('GET', self::URI, server: $this->bearerHeaderFor($customer));

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        self::assertSame(
            ['items' => [], 'page' => 1, 'limit' => 20, 'total' => 0],
            $this->decodeJsonResponse($client),
        );
    }

    public function testListWithCartReturnsExactlyOneItemWithId(): void
    {
        $client = self::createClient();
        $customer = CustomerFactory::new()->verified()->create();
        $article = ArticleFactory::createOne(['price' => 900]);
        $cart = CartFactory::new()->forCustomer($customer)->withArticles($article)->create();
        CartFactory::new()->forCustomer(CustomerFactory::new()->verified()->create())->create();

        $client->request('GET', self::URI, server: $this->bearerHeaderFor($customer));

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        $body = $this->decodeJsonResponse($client);
        self::assertSame(1, $body['page']);
        self::assertSame(20, $body['limit']);
        self::assertSame(1, $body['total']);
        self::assertIsArray($body['items']);
        self::assertCount(1, $body['items']);
        $item = $body['items'][0];
        self::assertIsArray($item);
        self::assertSame($cart->getId()->toRfc4122(), $item['id']);
        self::assertSame(1, $item['anzahl']);
        self::assertSame(900, $item['summe']);
        self::assertIsArray($item['positionen']);
        self::assertCount(1, $item['positionen']);
    }

    public function testListIgnoresQueryParameters(): void
    {
        $client = self::createClient();
        $customer = CustomerFactory::new()->verified()->create();
        CartFactory::new()->forCustomer($customer)->create();

        $client->request('GET', self::URI . '?page=5&limit=1', server: $this->bearerHeaderFor($customer));

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        $body = $this->decodeJsonResponse($client);
        self::assertSame(1, $body['page']);
        self::assertSame(20, $body['limit']);
        self::assertSame(1, $body['total']);
        self::assertIsArray($body['items']);
        self::assertCount(1, $body['items']);
    }

    public function testShowOwnCartReturns200WithId(): void
    {
        $client = self::createClient();
        $customer = CustomerFactory::new()->verified()->create();
        $cart = CartFactory::new()->forCustomer($customer)->withArticles(ArticleFactory::createOne())->create();

        $client->request(
            'GET',
            self::URI . '/' . $cart->getId()->toRfc4122(),
            server: $this->bearerHeaderFor($customer),
        );

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        $body = $this->decodeJsonResponse($client);
        self::assertSame($cart->getId()->toRfc4122(), $body['id']);
        self::assertSame(1, $body['anzahl']);
        self::assertArrayHasKey('summe', $body);
        self::assertArrayHasKey('positionen', $body);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function inaccessibleIds(): iterable
    {
        yield 'foreign' => ['fremd'];
        yield 'unknown' => [Uuid::v7()->toRfc4122()];
        yield 'not a UUID' => ['abc'];
    }

    #[DataProvider('inaccessibleIds')]
    public function testShowForeignUnknownOrInvalidIdReturns404(string $id): void
    {
        $client = self::createClient();
        $customer = CustomerFactory::new()->verified()->create();
        CartFactory::new()->forCustomer($customer)->create();
        $otherCustomer = CartFactory::new()->forCustomer(CustomerFactory::new()->verified()->create())->create();
        $id = $id === 'fremd' ? $otherCustomer->getId()->toRfc4122() : $id;

        $client->request('GET', self::URI . '/' . $id, server: $this->bearerHeaderFor($customer));

        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

    public function testCreateReturns201WithLocationAndThen200WithSameId(): void
    {
        $client = self::createClient();
        $customer = CustomerFactory::new()->verified()->create();

        $client->request('POST', self::URI, server: $this->bearerHeaderFor($customer));

        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $body = $this->decodeJsonResponse($client);
        self::assertIsString($body['id']);
        self::assertSame(self::URI . '/' . $body['id'], $client->getResponse()->headers->get('Location'));
        self::assertSame(0, $body['anzahl']);
        self::assertSame(0, $body['summe']);
        self::assertSame([], $body['positionen']);

        $client->request('POST', self::URI, server: $this->bearerHeaderFor($customer));

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        self::assertSame($body['id'], $this->decodeJsonResponse($client)['id']);
    }

    public function testAddingToForeignCartReturns404AndLeavesItUnchanged(): void
    {
        $client = self::createClient();
        $owner = CustomerFactory::new()->verified()->create();
        $otherCustomer = CustomerFactory::new()->verified()->create();
        $ownerCart = CartFactory::new()->forCustomer($owner)->create();
        $article = ArticleFactory::createOne();

        $client->jsonRequest(
            'POST',
            self::URI . '/' . $ownerCart->getId()->toRfc4122() . '/positionen',
            ['wareId' => $article->getId()->toRfc4122()],
            $this->bearerHeaderFor($otherCustomer),
        );

        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        $this->show($client, $owner);
        self::assertSame(0, $this->decodeJsonResponse($client)['anzahl']);
    }

    public function testEmptyingForeignCartReturns404AndLeavesItFilled(): void
    {
        $client = self::createClient();
        $owner = CustomerFactory::new()->verified()->create();
        $otherCustomer = CustomerFactory::new()->verified()->create();
        $ownerCart = CartFactory::new()->forCustomer($owner)->withArticles(ArticleFactory::createOne())->create();

        $client->request(
            'DELETE',
            self::URI . '/' . $ownerCart->getId()->toRfc4122(),
            server: $this->bearerHeaderFor($otherCustomer),
        );

        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        $this->show($client, $owner);
        self::assertSame(1, $this->decodeJsonResponse($client)['anzahl']);
    }

    public function testEmptyingUnknownCartReturns404(): void
    {
        $client = self::createClient();
        $customer = CustomerFactory::new()->verified()->create();

        $client->request(
            'DELETE',
            self::URI . '/' . Uuid::v7()->toRfc4122(),
            server: $this->bearerHeaderFor($customer),
        );

        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function removedRoutes(): iterable
    {
        yield 'DELETE collection' => ['DELETE', self::URI];
        yield 'POST /positionen' => ['POST', self::URI . '/positionen'];
        yield 'DELETE /positionen/{id}' => ['DELETE', self::URI . '/positionen/0190a5c2-1111-7000-8000-000000000001'];
    }

    #[DataProvider('removedRoutes')]
    public function testRemovedOldRoutesAreNotAvailable(string $method, string $uri): void
    {
        $client = self::createClient();
        $customer = CustomerFactory::new()->verified()->create();

        $client->request($method, $uri, server: $this->bearerHeaderFor($customer));

        self::assertContains(
            $client->getResponse()->getStatusCode(),
            [Response::HTTP_NOT_FOUND, Response::HTTP_METHOD_NOT_ALLOWED],
        );
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function operations(): iterable
    {
        $id = '0190a5c2-1111-7000-8000-000000000001';
        yield 'GET list' => ['GET', self::URI];
        yield 'GET single' => ['GET', self::URI . '/' . $id];
        yield 'POST create' => ['POST', self::URI];
        yield 'POST item' => ['POST', self::URI . '/' . $id . '/positionen'];
        yield 'DELETE item' => ['DELETE', self::URI . '/' . $id . '/positionen/' . $id];
        yield 'DELETE cart' => ['DELETE', self::URI . '/' . $id];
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

    public function testCartRoutesSetNoSessionCookie(): void
    {
        $client = self::createClient();
        $customer = CustomerFactory::new()->verified()->create();
        $articleId = ArticleFactory::createOne()->getId()->toRfc4122();

        $this->add($client, $customer, $articleId);
        $client->request('GET', self::URI, server: $this->bearerHeaderFor($customer));

        self::assertResponseNotHasCookie('PHPSESSID');
        self::assertSame([], $client->getResponse()->headers->getCookies());
    }

    /**
     * @param array<array-key, mixed> $body
     *
     * @return array<string, array<array-key, mixed>>
     */
    private function itemsByArticle(array $body): array
    {
        self::assertIsArray($body['positionen']);
        $byArticle = [];
        foreach ($body['positionen'] as $cartItem) {
            self::assertIsArray($cartItem);
            self::assertIsString($cartItem['wareId']);
            $byArticle[$cartItem['wareId']] = $cartItem;
        }

        return $byArticle;
    }

    /** Creates the cart idempotently and returns its ID. */
    private function cartId(KernelBrowser $client, Customer $customer): string
    {
        $client->request('POST', self::URI, server: $this->bearerHeaderFor($customer));
        $id = $this->decodeJsonResponse($client)['id'];
        self::assertIsString($id);

        return $id;
    }

    private function show(KernelBrowser $client, Customer $customer): void
    {
        $id = $this->cartId($client, $customer);
        $client->request('GET', self::URI . '/' . $id, server: $this->bearerHeaderFor($customer));
    }

    private function add(KernelBrowser $client, Customer $customer, string $articleId): void
    {
        $cartId = $this->cartId($client, $customer);
        $client->jsonRequest(
            'POST',
            self::URI . '/' . $cartId . '/positionen',
            ['wareId' => $articleId],
            $this->bearerHeaderFor($customer),
        );
    }

    private function firstItemId(KernelBrowser $client, Customer $customer): string
    {
        $this->show($client, $customer);
        $body = $this->decodeJsonResponse($client);
        self::assertIsArray($body['positionen']);
        self::assertIsArray($body['positionen'][0]);
        self::assertIsString($body['positionen'][0]['id']);

        return $body['positionen'][0]['id'];
    }
}
