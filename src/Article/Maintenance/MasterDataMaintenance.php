<?php

declare(strict_types=1);

namespace App\Article\Maintenance;

use App\Article\ValidatedPersister;
use App\Entity\MasterDataItem;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Validator\Exception\ValidationFailedException;

/** Shared write operations of the master data: create, rename, soft delete. */
final readonly class MasterDataMaintenance
{
    public function __construct(
        private ValidatedPersister $persister,
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @throws ValidationFailedException
     */
    public function create(MasterDataItem $masterDataItem): void
    {
        $this->persister->persist($masterDataItem);
    }

    /**
     * @throws ValidationFailedException
     */
    public function rename(MasterDataItem $masterDataItem, string $name): void
    {
        $masterDataItem->rename($name);
        $this->persister->persist($masterDataItem);
    }

    public function delete(MasterDataItem $masterDataItem): void
    {
        $masterDataItem->markDeleted($this->clock->now());
        $this->entityManager->flush();
    }
}
