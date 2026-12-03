<?php

declare(strict_types=1);

namespace App\Cart;

use Symfony\Component\Uid\Uuid;

final readonly class Rejection
{
    public function __construct(
        public Uuid $articleId,
        public RejectionReason $reason,
    ) {
    }
}
