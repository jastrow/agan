<?php

declare(strict_types=1);

namespace App\Tests\Functional\Web\Customer;

use App\Cart\CustomerCart;
use App\Entity\Article;
use App\Entity\Customer;
use App\Tests\Factory\ArticleFactory;
use App\Tests\Factory\CustomerFactory;
use App\Tests\Factory\ProductVersionFactory;
use App\Tests\Support\CustomerWebLoginTrait;
use App\Tests\Support\GuestCartTrait;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

final class CustomerCartWebTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use CustomerWebLoginTrait;
    use GuestCartTrait;

    private const string TURBO = 'text/vnd.turbo-stream.html, text/html';

    protected function setUp(): void
    {
        self::mockTime('2026-06-15 10:00:00');
    }

    public function testCustomerAddsArticleToDatabaseCartAndBadgeShowsOne(): void
    {
        [$client, $customer] = $this->loggedIn();
        $article = ArticleFactory::createOne();

        $crawler = $client->request('GET', '/');
        $selector = 'form[action$="/warenkorb/hinzufuegen/' . $article->getId()->toRfc4122() . '"]';
        $client->submit($crawler->filter($selector)->form());

        self::assertResponseRedirects('http://localhost/', 303);
        $client->followRedirect();
        self::assertSelectorTextContains('#flash-meldungen .alert-success', 'Die Ware liegt jetzt im Warenkorb.');
        self::assertSelectorTextSame('#warenkorb-badge .badge', '1');
        self::assertSame([$article->getId()->toRfc4122()], $this->dbIds($customer));
        self::assertSame([], $this->guestCartArticleIds($client));
    }

    public function testCustomerSeesExactlyOneCartWithoutListUi(): void
    {
        [$client, $customer] = $this->loggedIn();
        $article = ArticleFactory::createOne();
        $this->fillDbCart($customer, [$article]);

        $client->request('GET', '/warenkorb');

        self::assertResponseIsSuccessful();
        self::assertSelectorCount(1, '#position-' . $article->getId()->toRfc4122());
        self::assertSelectorCount(1, '[id^="position-"]');
        self::assertSelectorNotExists('select[name="warenkorb"]');
        self::assertSelectorNotExists('a[href*="/warenkoerbe"]');
    }

    public function testCustomerRemovesArticleFromDatabaseCart(): void
    {
        [$client, $customer] = $this->loggedIn();
        $a = ArticleFactory::createOne();
        $b = ArticleFactory::createOne();
        $this->fillDbCart($customer, [$a, $b]);
        $crawler = $client->request('GET', '/warenkorb');

        $client->submit($crawler->filter('#position-' . $a->getId()->toRfc4122() . ' form.entfernen')->form());

        self::assertResponseRedirects('http://localhost/warenkorb', 303);
        $client->followRedirect();
        self::assertSelectorTextContains(
            '#flash-meldungen .alert-success',
            'Die Ware wurde aus dem Warenkorb entfernt.',
        );
        self::assertSame([$b->getId()->toRfc4122()], $this->dbIds($customer));
    }

    public function testCustomerRemovingForeignArticleGetsNoticeNotInCart(): void
    {
        [$client, $customer] = $this->loggedIn();
        $a = ArticleFactory::createOne();
        $otherArticle = ArticleFactory::createOne();
        $this->fillDbCart($customer, [$a]);
        $crawler = $client->request('GET', '/warenkorb');
        $token = (string) $crawler->filter('input[name="_csrf_token"]')->first()->attr('value');

        $client->request(
            'POST',
            '/warenkorb/entfernen/' . $otherArticle->getId()->toRfc4122(),
            ['_csrf_token' => $token],
        );

        $client->followRedirect();
        self::assertSelectorTextContains('#flash-meldungen .alert-warning', 'Die Ware liegt nicht im Warenkorb.');
        self::assertSame([$a->getId()->toRfc4122()], $this->dbIds($customer));
    }

    public function testCustomerClearsDatabaseCart(): void
    {
        [$client, $customer] = $this->loggedIn();
        $this->fillDbCart($customer, [ArticleFactory::createOne(), ArticleFactory::createOne()]);
        $crawler = $client->request('GET', '/warenkorb');

        $client->submit($crawler->filter('form[action$="/warenkorb/leeren"]')->form());

        self::assertResponseRedirects('http://localhost/warenkorb', 303);
        self::assertSame([], $this->dbIds($customer));
    }

    public function testCustomerSwapsArticleForVariantOfSameVersion(): void
    {
        [$client, $customer] = $this->loggedIn();
        $productVersion = ProductVersionFactory::createOne();
        $oldArticle = ArticleFactory::createOne(['productVersion' => $productVersion]);
        $newArticle = ArticleFactory::createOne(['productVersion' => $productVersion]);
        $this->fillDbCart($customer, [$oldArticle]);

        $this->swap($client, $oldArticle, $newArticle);

        self::assertResponseRedirects('http://localhost/warenkorb', 303);
        $client->followRedirect();
        self::assertSelectorTextContains('#flash-meldungen .alert-success', 'Die Ware wurde getauscht.');
        self::assertSame([$newArticle->getId()->toRfc4122()], $this->dbIds($customer));
    }

    public function testCustomerSwapForForeignVersionRejected(): void
    {
        [$client, $customer] = $this->loggedIn();
        $oldArticle = ArticleFactory::createOne();
        $newArticle = ArticleFactory::createOne();
        $this->fillDbCart($customer, [$oldArticle]);

        $this->swap($client, $oldArticle, $newArticle);

        $client->followRedirect();
        self::assertSelectorTextContains('#flash-meldungen .alert-danger', 'derselben Version');
        self::assertSame([$oldArticle->getId()->toRfc4122()], $this->dbIds($customer));
    }

    public function testCustomerAlternativesShowOnlyVariantsNotInCart(): void
    {
        [$client, $customer] = $this->loggedIn();
        $productVersion = ProductVersionFactory::createOne();
        $oldArticle = ArticleFactory::createOne(['productVersion' => $productVersion]);
        $inCart = ArticleFactory::createOne(['productVersion' => $productVersion]);
        $free = ArticleFactory::createOne(['productVersion' => $productVersion]);
        $this->fillDbCart($customer, [$oldArticle, $inCart]);

        $client->request('GET', '/warenkorb/alternativen/' . $oldArticle->getId()->toRfc4122());

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('#alternative-' . $free->getId()->toRfc4122());
        self::assertSelectorNotExists('#alternative-' . $inCart->getId()->toRfc4122());
    }

    public function testTurboStreamResponseUpdatesBadgeWithDatabaseCount(): void
    {
        [$client, $customer] = $this->loggedIn();
        $a = ArticleFactory::createOne();
        $b = ArticleFactory::createOne();
        $this->fillDbCart($customer, [$a, $b]);
        $crawler = $client->request('GET', '/warenkorb');

        $client->submit(
            $crawler->filter('#position-' . $a->getId()->toRfc4122() . ' form.entfernen')->form(),
            [],
            ['HTTP_ACCEPT' => self::TURBO],
        );

        self::assertResponseStatusCodeSame(200);
        $content = (string) $client->getResponse()->getContent();
        self::assertStringContainsString('<turbo-stream action="replace" target="warenkorb-badge">', $content);
        self::assertMatchesRegularExpression('/id="warenkorb-badge".*?badge[^>]*>\s*1\s*</s', $content);
    }

    public function testAddWithFullCartReportsFull(): void
    {
        [$client, $customer] = $this->loggedIn();
        $this->fillDbCart($customer, ArticleFactory::createMany(50));
        $addedArticle = ArticleFactory::createOne();
        $crawler = $client->request('GET', '/');
        $token = (string) $crawler->filter('input[name="_csrf_token"]')->first()->attr('value');

        $client->request(
            'POST',
            '/warenkorb/hinzufuegen/' . $addedArticle->getId()->toRfc4122(),
            ['_csrf_token' => $token],
            server: ['HTTP_ORIGIN' => 'http://localhost'],
        );

        $client->followRedirect();
        self::assertSelectorTextContains('#flash-meldungen .alert-warning', 'Der Warenkorb ist voll');
        self::assertSelectorTextSame('#warenkorb-badge .badge', '50');
        self::assertCount(50, $this->dbIds($customer));
    }

    /** @return array{0: KernelBrowser, 1: Customer} */
    private function loggedIn(): array
    {
        $client = self::createClient();
        $customer = CustomerFactory::new()->verified()->create(['email' => 'max@example.com']);
        $this->customerLogin($client, 'max@example.com');

        return [$client, $customer];
    }

    /** @param list<Article> $articles */
    private function fillDbCart(Customer $customer, array $articles): void
    {
        $service = self::getContainer()->get(CustomerCart::class);
        foreach ($articles as $article) {
            $service->add($customer, $article->getId());
        }
    }

    /** @return list<string> */
    private function dbIds(Customer $customer): array
    {
        $service = self::getContainer()->get(CustomerCart::class);

        return array_map(static fn ($id): string => $id->toRfc4122(), $service->articleIds($customer));
    }

    private function swap(KernelBrowser $client, Article $oldArticle, Article $newArticle): void
    {
        $crawler = $client->request('GET', '/warenkorb');
        $token = (string) $crawler->filter('input[name="_csrf_token"]')->first()->attr('value');
        $client->request(
            'POST',
            '/warenkorb/tauschen/' . $oldArticle->getId()->toRfc4122() . '/' . $newArticle->getId()->toRfc4122(),
            ['_csrf_token' => $token],
        );
    }
}
