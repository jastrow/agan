<?php

declare(strict_types=1);

namespace App\Ware\Pflege;

use App\Entity\Stammdatum;
use App\Ware\ValidierteSpeicherung;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Validator\Exception\ValidationFailedException;

/**
 * Gemeinsame Schreibvorgänge der Stammdaten: anlegen, umbenennen, soft löschen.
 */
final readonly class StammdatenPflege
{
    public function __construct(
        private ValidierteSpeicherung $speicherung,
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @throws ValidationFailedException
     */
    public function anlegen(Stammdatum $stammdatum): void
    {
        $this->speicherung->speichern($stammdatum);
    }

    /**
     * @throws ValidationFailedException
     */
    public function umbenennen(Stammdatum $stammdatum, string $name): void
    {
        $stammdatum->umbenennen($name);
        $this->speicherung->speichern($stammdatum);
    }

    public function loeschen(Stammdatum $stammdatum): void
    {
        $stammdatum->loeschen($this->clock->now());
        $this->entityManager->flush();
    }
}
