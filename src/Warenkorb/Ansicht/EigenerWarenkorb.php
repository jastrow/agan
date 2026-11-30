<?php

declare(strict_types=1);

namespace App\Warenkorb\Ansicht;

use Symfony\Component\Uid\Uuid;

final readonly class EigenerWarenkorb
{
    public function __construct(
        public Uuid $id,
        public WarenkorbAnsicht $ansicht,
    ) {
    }
}
