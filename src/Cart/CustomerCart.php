<?php

declare(strict_types=1);

namespace App\Cart;

use App\Cart\View\CartView;
use App\Cart\View\CartViewBuilder;
use App\Cart\View\OwnCart;
use App\Entity\Cart;
use App\Entity\Customer;
use App\Repository\ArticleRepository;
use App\Repository\CartRepository;
use App\Repository\OrderRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Uid\Uuid;

/** Cart of a logged-in customer (database). */
final readonly class CustomerCart
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private CartRepository $cartRepository,
        private ArticleRepository $articleRepository,
        private AddToCartRule $rule,
        private ClockInterface $clock,
        private CartViewBuilder $viewBuilder,
        private OrderRepository $orderRepository,
    ) {
    }

    /**
     * @throws Exception\ArticleNotFound
     * @throws \App\Article\ArticleSold
     * @throws Exception\CartFull
     */
    public function add(Customer $customer, Uuid $articleId): AddToCartResult
    {
        // Throw the rejection only after the transaction: an exception in the closure closes the EntityManager.
        $result = $this->entityManager->wrapInTransaction(
            function () use ($customer, $articleId): AddToCartVerdict {
                $cart = $this->cartRepository->findOrCreateLocked($customer);
                $article = $this->articleRepository->findByIds([$articleId])[$articleId->toRfc4122()] ?? null;

                $verdict = $this->rule->evaluate(
                    article: $article,
                    alreadyContained: $cart->contains($articleId),
                    count: $cart->itemCount(),
                );
                if ($verdict === AddToCartVerdict::Add) {
                    \assert($article !== null);
                    $cart->add(
                        article: $article,
                        priceSnapshot: $article->getPrice(),
                        addedAt: \DateTimeImmutable::createFromInterface($this->clock->now()),
                    );
                }

                return $verdict;
            },
        );

        $result->throwIfRejected();

        return $result === AddToCartVerdict::AlreadyPresent
            ? AddToCartResult::AlreadyPresent
            : AddToCartResult::Added;
    }

    /** @return bool false if the item does not belong to the customer's cart */
    public function remove(Customer $customer, Uuid $itemId): bool
    {
        $cart = $this->cartRepository->findForCustomer($customer);
        if ($cart === null || !$cart->remove($itemId)) {
            return false;
        }

        $this->entityManager->flush();

        return true;
    }

    /** Number of items; does not create a cart. */
    public function count(Customer $customer): int
    {
        return $this->cartRepository->countForCustomer($customer);
    }

    /**
     * Article IDs in the order they were added; does not create a cart.
     *
     * @return list<Uuid>
     */
    public function articleIds(Customer $customer): array
    {
        $ids = [];
        foreach ($this->cartRepository->findForCustomer($customer)?->getItems() ?? [] as $item) {
            $ids[] = $item->getArticle()->getId();
        }

        return $ids;
    }

    /** @return bool false if the article is not in the customer's cart */
    public function removeArticle(Customer $customer, Uuid $articleId): bool
    {
        $cart = $this->cartRepository->findForCustomer($customer);
        if ($cart === null || !$cart->contains($articleId)) {
            return false;
        }

        $cart->removeArticles([$articleId]);
        $this->entityManager->flush();

        return true;
    }

    public function clear(Customer $customer): void
    {
        $this->cartRepository->clearForCustomer($customer);
    }

    public function show(Customer $customer): CartView
    {
        return $this->buildView(
            customer: $customer,
            cart: $this->cartRepository->findForCustomer($customer),
        );
    }

    /** Read-only: does not create a cart; null if none exists. */
    public function findOwn(Customer $customer): ?OwnCart
    {
        $cart = $this->cartRepository->findForCustomer($customer);

        return $cart === null ? null : $this->buildOwn(customer: $customer, cart: $cart);
    }

    /** null for a foreign or unknown ID. */
    public function findOwnById(Customer $customer, Uuid $cartId): ?OwnCart
    {
        $cart = $this->cartRepository->findForCustomer($customer);
        if ($cart === null || !$cart->getId()->equals($cartId)) {
            return null;
        }

        return $this->buildOwn(customer: $customer, cart: $cart);
    }

    /** @return bool true if the cart was newly created */
    public function create(Customer $customer): bool
    {
        return $this->cartRepository->createIfMissing($customer);
    }

    public function belongsToCustomer(Customer $customer, Uuid $cartId): bool
    {
        return $this->cartRepository->belongsToCustomer(cartId: $cartId, customer: $customer);
    }

    private function buildOwn(Customer $customer, Cart $cart): OwnCart
    {
        return new OwnCart(
            id: $cart->getId(),
            view: $this->buildView(customer: $customer, cart: $cart),
        );
    }

    private function buildView(Customer $customer, ?Cart $cart): CartView
    {
        $entries = [];
        foreach ($cart?->getItems() ?? [] as $item) {
            $entries[] = [
                'itemId' => $item->getId(),
                'articleId' => $item->getArticle()->getId(),
                'snapshot' => $item->getPriceSnapshot(),
                'addedAt' => $item->getAddedAt(),
                'article' => $item->getArticle(),
            ];
        }

        return $this->viewBuilder->build(
            entries: $entries,
            now: \DateTimeImmutable::createFromInterface($this->clock->now()),
            ownOrderId: $this->orderRepository->findInProgressIdForCustomer($customer),
        );
    }
}
