<?php

declare(strict_types=1);

namespace App\Entity;

use Symfony\Component\Uid\Uuid;

/** Deletable master data with a name (product type, manufacturer, model, version, color, attribute). */
interface MasterDataItem extends SoftDeletable
{
    public function getId(): Uuid;

    public function getName(): string;

    public function rename(string $name): void;
}
