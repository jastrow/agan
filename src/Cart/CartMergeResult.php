<?php

declare(strict_types=1);

namespace App\Cart;

use Symfony\Component\Uid\Uuid;

final readonly class CartMergeResult
{
    /**
     * @param list<Uuid> $merged including articles that were already present
     * @param list<Rejection> $rejected
     */
    public function __construct(
        public array $merged,
        public array $rejected,
    ) {
    }

    public function hasRejections(): bool
    {
        return $this->rejected !== [];
    }

    /**
     * Scalar representation of the rejections (e.g. for flash messages in the session).
     *
     * @return list<array{articleId: string, reason: string}>
     */
    public function toArray(): array
    {
        return array_map(
            callback: static fn (Rejection $a): array => [
                'articleId' => $a->articleId->toRfc4122(),
                'reason' => $a->reason->value,
            ],
            array: $this->rejected,
        );
    }
}
