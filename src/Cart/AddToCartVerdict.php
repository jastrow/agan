<?php

declare(strict_types=1);

namespace App\Cart;

use App\Article\ArticleSold;
use App\Cart\Exception\ArticleNotFound;
use App\Cart\Exception\CartFull;

enum AddToCartVerdict
{
    case Add;
    case AlreadyPresent;
    case NotFound;
    case Sold;
    case LimitReached;

    /**
     * @throws ArticleNotFound
     * @throws ArticleSold
     * @throws CartFull
     */
    public function throwIfRejected(): void
    {
        match ($this) {
            self::Add, self::AlreadyPresent => null,
            self::NotFound => throw new ArticleNotFound(),
            self::Sold => throw new ArticleSold(),
            self::LimitReached => throw new CartFull(),
        };
    }

    public function toRejectionReason(): ?RejectionReason
    {
        return match ($this) {
            self::Add, self::AlreadyPresent => null,
            self::NotFound => RejectionReason::NotFound,
            self::Sold => RejectionReason::Sold,
            self::LimitReached => RejectionReason::LimitReached,
        };
    }
}
