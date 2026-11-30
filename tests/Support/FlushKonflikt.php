<?php

declare(strict_types=1);

namespace App\Tests\Support;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Events;
use Doctrine\ORM\OptimisticLockException;

/**
 * Lässt den nächsten Flush mit einer OptimisticLockException scheitern und simuliert so eine parallele Änderung.
 */
final class FlushKonflikt
{
    private bool $scharf = false;

    public static function registrieren(EntityManagerInterface $entityManager): self
    {
        $listener = new self();
        $entityManager->getEventManager()->addEventListener([Events::onFlush], $listener);

        return $listener;
    }

    public function scharfSchalten(): void
    {
        $this->scharf = true;
    }

    public function onFlush(OnFlushEventArgs $args): void
    {
        if (!$this->scharf) {
            return;
        }
        $this->scharf = false;

        throw OptimisticLockException::lockFailedVersionMismatch(new \stdClass(), 1, 2);
    }
}
