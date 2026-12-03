<?php

declare(strict_types=1);

namespace App\Tests\Functional\Web\Customer;

use App\Tests\Factory\ArticleFactory;
use App\Tests\Factory\CustomerFactory;
use App\Tests\Support\CustomerWebLoginTrait;
use App\Tests\Support\GuestCartTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

final class CartMergeLoginTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use CustomerWebLoginTrait;
    use GuestCartTrait;

    protected function setUp(): void
    {
        self::mockTime('2026-06-15 10:00:00');
    }

    public function testLoginMergesGuestCartIntoDatabaseCart(): void
    {
        $client = self::createClient();
        $customer = CustomerFactory::new()->verified()->create(['email' => 'max@example.com']);
        $article = ArticleFactory::createOne();
        $this->fillGuestCart($client, [$article]);

        $this->customerLogin($client, 'max@example.com');

        self::assertSame([], $this->guestCartArticleIds($client));
        $count = self::getContainer()->get(EntityManagerInterface::class)
            ->createQuery(
                'SELECT COUNT(p) FROM App\Entity\CartItem p JOIN p.cart k WHERE k.customer = :c',
            )
            ->setParameter('c', $customer->getId())
            ->getSingleScalarResult();
        self::assertSame(1, (int) $count);
        $client->followRedirect();
        self::assertSelectorNotExists('.alert-warning');
    }

    public function testRejectedArticleAppearsAsNoticeAfterLogin(): void
    {
        $client = self::createClient();
        CustomerFactory::new()->verified()->create(['email' => 'max@example.com']);
        $ok = ArticleFactory::createOne();
        $deleted = ArticleFactory::new()->deleted()->create();
        $this->fillGuestCart($client, [$ok, $deleted]);

        $this->customerLogin($client, 'max@example.com');
        $client->followRedirect();

        self::assertSelectorCount(1, '#flash-meldungen .alert-warning');
        self::assertSelectorTextContains('#flash-meldungen .alert-warning', 'nicht mehr verfügbar');
        self::assertSelectorTextNotContains('#flash-meldungen', 'nicht_gefunden');
        self::assertSelectorTextNotContains('#flash-meldungen', 'wareId');
    }

    public function testRejectedArticleIsNamedWithDescription(): void
    {
        $client = self::createClient();
        CustomerFactory::new()->verified()->create(['email' => 'max@example.com']);
        $deleted = ArticleFactory::new()->deleted()->create();
        $this->fillGuestCart($client, [$deleted]);

        $this->customerLogin($client, 'max@example.com');
        $client->followRedirect();

        $label = $deleted->getManufacturer()->getName() . ' ' . $deleted->getProductModel()->getName()
            . ' ' . $deleted->getProductVersion()->getName();
        self::assertSelectorTextContains('#flash-meldungen .alert-warning', $label);
        self::assertSelectorTextNotContains('#flash-meldungen .alert-warning', 'Eine Ware');
    }

    public function testAfterLoginCartPageShowsMergedArticle(): void
    {
        $client = self::createClient();
        CustomerFactory::new()->verified()->create(['email' => 'max@example.com']);
        $article = ArticleFactory::createOne();
        $this->fillGuestCart($client, [$article]);

        $this->customerLogin($client, 'max@example.com');
        $client->request('GET', '/warenkorb');

        self::assertSelectorCount(1, '#position-' . $article->getId()->toRfc4122());
    }

    public function testAfterLoginBadgeCountsDatabaseItems(): void
    {
        $client = self::createClient();
        CustomerFactory::new()->verified()->create(['email' => 'max@example.com']);
        $this->fillGuestCart($client, [ArticleFactory::createOne(), ArticleFactory::createOne()]);

        $this->customerLogin($client, 'max@example.com');
        $client->request('GET', '/');

        self::assertSelectorTextSame('#warenkorb-badge .badge', '2');
    }

    public function testAfterLogoutCartIsEmptyGuestCartAgain(): void
    {
        $client = self::createClient();
        CustomerFactory::new()->verified()->create(['email' => 'max@example.com']);
        $this->fillGuestCart($client, [ArticleFactory::createOne()]);
        $this->customerLogin($client, 'max@example.com');

        $crawler = $client->request('GET', '/');
        $client->submit($crawler->selectButton('Abmelden')->form());
        $client->request('GET', '/');

        self::assertSelectorTextSame('#warenkorb-badge .badge', '0');
    }
}
