<?php

declare(strict_types=1);

namespace App\Warenkorb;

use Symfony\Component\Uid\Uuid;

/**
 * Eine Position des Session-Warenkorbs, die in den Customer-Warenkorb übernommen werden soll.
 */
final readonly class UebernahmePosition
{
    public function __construct(
        public Uuid $wareId,
        public int $preisSnapshot,
        public \DateTimeImmutable $hinzugefuegtAm,
    ) {
    }
}
