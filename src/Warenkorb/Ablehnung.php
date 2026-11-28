<?php

declare(strict_types=1);

namespace App\Warenkorb;

use Symfony\Component\Uid\Uuid;

final readonly class Ablehnung
{
    public function __construct(
        public Uuid $wareId,
        public Ablehnungsgrund $grund,
    ) {
    }
}
