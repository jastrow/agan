<?php

declare(strict_types=1);

namespace App\Cart\View;

use Symfony\Component\Uid\Uuid;

final readonly class OwnCart
{
    public function __construct(
        public Uuid $id,
        public CartView $view,
    ) {
    }
}
