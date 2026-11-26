<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * Soft Delete: gelöschte Datensätze bleiben bestehen und blockieren ihren Namen weiterhin.
 */
trait LoeschbarTrait
{
    #[ORM\Column(name: 'geloescht_am', nullable: true)]
    private ?\DateTimeImmutable $geloeschtAm = null;

    public function isGeloescht(): bool
    {
        return $this->geloeschtAm !== null;
    }

    public function getGeloeschtAm(): ?\DateTimeImmutable
    {
        return $this->geloeschtAm;
    }

    public function loeschen(\DateTimeImmutable $jetzt): void
    {
        $this->geloeschtAm = $jetzt;
    }
}
