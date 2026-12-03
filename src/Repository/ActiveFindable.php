<?php

declare(strict_types=1);

namespace App\Repository;

use Symfony\Component\Uid\Uuid;

/**
 * @template T of object
 */
interface ActiveFindable
{
    /**
     * Only non-deleted records.
     *
     * @return T|null
     */
    public function findActive(Uuid $id): ?object;
}
