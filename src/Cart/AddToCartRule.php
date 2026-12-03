<?php

declare(strict_types=1);

namespace App\Cart;

use App\Entity\Article;
use App\Entity\Cart;

/**
 * Business decision whether an article is put into the cart.
 * A reserved article (`reservedUntil` in the future) is allowed.
 */
final readonly class AddToCartRule
{
    public function evaluate(?Article $article, bool $alreadyContained, int $count): AddToCartVerdict
    {
        return match (true) {
            $alreadyContained => AddToCartVerdict::AlreadyPresent,
            $article === null || $article->isDeleted() => AddToCartVerdict::NotFound,
            $article->isSold() => AddToCartVerdict::Sold,
            $count >= Cart::MAX_ITEMS => AddToCartVerdict::LimitReached,
            default => AddToCartVerdict::Add,
        };
    }
}
