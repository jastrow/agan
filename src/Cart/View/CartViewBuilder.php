<?php

declare(strict_types=1);

namespace App\Cart\View;

use App\Entity\Article;
use Symfony\Component\Uid\Uuid;

final readonly class CartViewBuilder
{
    /**
     * @param list<array{
     *     itemId: ?Uuid, articleId: Uuid, snapshot: int, addedAt: \DateTimeImmutable, article: ?Article
     * }> $entries
     * @param ?Uuid $ownOrderId visitor's running order; distinguishes own from foreign reservation
     */
    public function build(array $entries, \DateTimeImmutable $now, ?Uuid $ownOrderId): CartView
    {
        $items = [];
        $total = 0;

        foreach ($entries as $entry) {
            $article = $entry['article'];
            $available = $article !== null && !$article->isDeleted() && !$article->isSold();
            $currentPrice = $article?->getPrice();

            $reserver = $article?->getActiveReservationOrder($now);
            $own = $reserver !== null
                && $ownOrderId !== null
                && $reserver->getId()->equals($ownOrderId);

            if ($available) {
                $total += $entry['snapshot'];
            }

            $items[] = new CartItemView(
                itemId: $entry['itemId'],
                articleId: $entry['articleId'],
                priceSnapshot: $entry['snapshot'],
                currentPrice: $currentPrice,
                priceChanged: $currentPrice !== null && $currentPrice !== $entry['snapshot'],
                available: $available,
                reservedByOther: $reserver !== null && !$own,
                inOwnOrder: $own,
                addedAt: $entry['addedAt'],
                article: $article,
            );
        }

        return new CartView(items: $items, total: $total, count: \count($items));
    }
}
