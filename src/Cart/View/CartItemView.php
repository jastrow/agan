<?php

declare(strict_types=1);

namespace App\Cart\View;

use App\Entity\Article;
use Symfony\Component\Uid\Uuid;

/** An item, transport-independent (database cart or, later, session). `itemId` is null without a database. */
final readonly class CartItemView
{
    /** @param ?Article $article short info (manufacturer, model, version, color, condition); null if unknown */
    public function __construct(
        public ?Uuid $itemId,
        public Uuid $articleId,
        public int $priceSnapshot,
        public ?int $currentPrice,
        public bool $priceChanged,
        public bool $available,
        public bool $reservedByOther,
        public bool $inOwnOrder,
        public \DateTimeImmutable $addedAt,
        public ?Article $article,
    ) {
    }
}
