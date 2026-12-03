<?php

declare(strict_types=1);

namespace App\Cart;

use App\Entity\Customer;
use App\Repository\ArticleRepository;
use App\Repository\CartRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;

/**
 * Takes over items of a session cart (snapshot and time are kept) into the customer cart.
 * Knows neither HTTP nor session.
 */
#[AsAlias(CartMergerInterface::class)]
final readonly class CartMerger implements CartMergerInterface
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private CartRepository $cartRepository,
        private ArticleRepository $articleRepository,
        private AddToCartRule $rule,
    ) {
    }

    public function merge(Customer $customer, array $items): CartMergeResult
    {
        $unique = [];
        foreach ($items as $item) {
            $unique[$item->articleId->toRfc4122()] ??= $item;
        }
        if ($unique === []) {
            return new CartMergeResult(merged: [], rejected: []);
        }

        return $this->entityManager->wrapInTransaction(function () use ($customer, $unique): CartMergeResult {
            $cart = $this->cartRepository->findOrCreateLocked($customer);
            $articles = $this->articleRepository->findByIds(array_map(
                callback: static fn (SessionCartItem $p) => $p->articleId,
                array: array_values($unique),
            ));

            $merged = [];
            $rejected = [];
            foreach ($unique as $key => $item) {
                $article = $articles[$key] ?? null;
                $verdict = $this->rule->evaluate(
                    article: $article,
                    alreadyContained: $cart->contains($item->articleId),
                    count: $cart->itemCount(),
                );

                $reason = $verdict->toRejectionReason();
                if ($reason !== null) {
                    $rejected[] = new Rejection(articleId: $item->articleId, reason: $reason);
                    continue;
                }

                if ($verdict === AddToCartVerdict::Add) {
                    \assert($article !== null);
                    $cart->add(
                        article: $article,
                        priceSnapshot: $item->priceSnapshot,
                        addedAt: $item->addedAt,
                    );
                }
                $merged[] = $item->articleId;
            }

            $this->entityManager->flush();

            return new CartMergeResult(merged: $merged, rejected: $rejected);
        });
    }
}
