<?php

declare(strict_types=1);

namespace App\Repository;

use Symfony\Component\Uid\Uuid;

/**
 * @template T of object
 */
interface AktivFindbar
{
    /**
     * Nur nicht gelöschte Datensätze.
     *
     * @return T|null
     */
    public function findAktiv(Uuid $id): ?object;
}
