<?php

declare(strict_types=1);

namespace App\Tests\Support;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Events;
use Doctrine\ORM\OptimisticLockException;

/** Makes the next flush fail with an OptimisticLockException and thereby simulates a parallel change. */
final class FlushConflict
{
    private bool $armed = false;

    public static function register(EntityManagerInterface $entityManager): self
    {
        $listener = new self();
        $entityManager->getEventManager()->addEventListener([Events::onFlush], $listener);

        return $listener;
    }

    public function arm(): void
    {
        $this->armed = true;
    }

    public function onFlush(OnFlushEventArgs $args): void
    {
        if (!$this->armed) {
            return;
        }
        $this->armed = false;

        throw OptimisticLockException::lockFailedVersionMismatch(new \stdClass(), 1, 2);
    }
}
