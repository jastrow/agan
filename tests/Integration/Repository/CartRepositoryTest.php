<?php

declare(strict_types=1);

namespace App\Tests\Integration\Repository;

use App\Entity\Cart;
use App\Repository\CartRepository;
use App\Tests\Factory\ArticleFactory;
use App\Tests\Factory\CartFactory;
use App\Tests\Factory\CustomerFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\Uuid;

final class CartRepositoryTest extends KernelTestCase
{
    public function testFindOrCreateLockedCreatesExactlyOneCart(): void
    {
        $customer = CustomerFactory::createOne();
        $em = $this->em();

        $first = $em->wrapInTransaction(fn (): Cart => $this->repository()->findOrCreateLocked($customer));
        $em->clear();
        $second = $em->wrapInTransaction(fn (): Cart => $this->repository()->findOrCreateLocked($customer));

        self::assertTrue($first->getId()->equals($second->getId()));
        self::assertSame(
            1,
            (int) $em->getConnection()->fetchOne(
                'SELECT COUNT(*) FROM cart WHERE customer_id = ?',
                [$customer->getId()->toRfc4122()],
            ),
        );
    }

    public function testFindForCustomerReturnsNullWithoutCart(): void
    {
        self::assertNull($this->repository()->findForCustomer(CustomerFactory::createOne()));
    }

    public function testFindForCustomerLoadsItemsWithArticle(): void
    {
        $customer = CustomerFactory::createOne();
        $article = ArticleFactory::createOne();
        CartFactory::new()->forCustomer($customer)->withArticles($article)->create();
        $this->em()->clear();

        $cart = $this->repository()->findForCustomer($customer);

        self::assertNotNull($cart);
        self::assertSame(1, $cart->itemCount());
    }

    public function testClearForCustomerLeavesOtherCartsUntouched(): void
    {
        $ownCustomer = CustomerFactory::createOne();
        $otherCustomer = CustomerFactory::createOne();
        $ownSession = CartFactory::new()->forCustomer($ownCustomer)
            ->withArticles(ArticleFactory::createOne(), ArticleFactory::createOne())
            ->create();
        CartFactory::new()->forCustomer($otherCustomer)->withArticles(ArticleFactory::createOne())->create();

        $this->repository()->clearForCustomer($ownCustomer);

        $connection = $this->em()->getConnection();
        self::assertSame(0, (int) $connection->fetchOne(
            'SELECT COUNT(*) FROM cart_item WHERE cart_id = ?',
            [$ownSession->getId()->toRfc4122()],
        ));
        self::assertSame(1, (int) $connection->fetchOne(
            'SELECT COUNT(*) FROM cart WHERE customer_id = ?',
            [$ownCustomer->getId()->toRfc4122()],
        ));
        self::assertSame(1, (int) $connection->fetchOne('SELECT COUNT(*) FROM cart_item'));
    }

    public function testCreateIfMissingReturnsTrueOnlyTheFirstTime(): void
    {
        $customer = CustomerFactory::createOne();

        self::assertTrue($this->repository()->createIfMissing($customer));
        self::assertFalse($this->repository()->createIfMissing($customer));
        self::assertSame(
            1,
            (int) $this->em()->getConnection()->fetchOne(
                'SELECT COUNT(*) FROM cart WHERE customer_id = ?',
                [$customer->getId()->toRfc4122()],
            ),
        );
    }

    public function testBelongsToCustomerTrueForOwn(): void
    {
        $customer = CustomerFactory::createOne();
        $cart = CartFactory::new()->forCustomer($customer)->create();

        self::assertTrue($this->repository()->belongsToCustomer($cart->getId(), $customer));
    }

    public function testBelongsToCustomerFalseForOtherAndUnknown(): void
    {
        $ownCustomer = CustomerFactory::createOne();
        $otherCustomer = CustomerFactory::createOne();
        $otherCart = CartFactory::new()->forCustomer($otherCustomer)->create();

        self::assertFalse($this->repository()->belongsToCustomer($otherCart->getId(), $ownCustomer));
        self::assertFalse($this->repository()->belongsToCustomer(Uuid::v7(), $ownCustomer));
    }

    public function testCountForCustomerCountsOnlyOwnItems(): void
    {
        $ownCustomer = CustomerFactory::createOne();
        $otherCustomer = CustomerFactory::createOne();
        CartFactory::new()->forCustomer($ownCustomer)->withArticles(
            ArticleFactory::createOne(),
            ArticleFactory::createOne(),
        )->create();
        CartFactory::new()->forCustomer($otherCustomer)->withArticles(ArticleFactory::createOne())->create();

        self::assertSame(2, $this->repository()->countForCustomer($ownCustomer));
        self::assertSame(1, $this->repository()->countForCustomer($otherCustomer));
        self::assertSame(0, $this->repository()->countForCustomer(CustomerFactory::createOne()));
    }

    private function repository(): CartRepository
    {
        $repository = self::getContainer()->get(CartRepository::class);
        self::assertInstanceOf(CartRepository::class, $repository);

        return $repository;
    }

    private function em(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }
}
