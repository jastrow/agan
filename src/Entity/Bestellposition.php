<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity]
#[ORM\Table(name: 'bestellposition')]
#[ORM\UniqueConstraint(name: 'uniq_bestellposition_bestellung_ware', columns: ['bestellung_id', 'ware_id'])]
#[ORM\Index(name: 'idx_bestellposition_ware', columns: ['ware_id'])]
final class Bestellposition
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    #[ORM\ManyToOne(targetEntity: Bestellung::class, inversedBy: 'positionen')]
    #[ORM\JoinColumn(name: 'bestellung_id', nullable: false, onDelete: 'CASCADE')]
    private Bestellung $bestellung;

    #[ORM\ManyToOne(targetEntity: Ware::class)]
    #[ORM\JoinColumn(name: 'ware_id', nullable: false)]
    private Ware $ware;

    /** Bestellpreis in Cent (aktueller Warenpreis zum Bestellstart). */
    #[ORM\Column]
    private int $preis;

    /** Preis-Snapshot aus dem Warenkorb in Cent, nur zur Anzeige von Abweichungen. */
    #[ORM\Column]
    private int $warenkorbPreis;

    public function __construct(Bestellung $bestellung, Ware $ware, int $preis, int $warenkorbPreis)
    {
        $this->id = Uuid::v7();
        $this->bestellung = $bestellung;
        $this->ware = $ware;
        $this->preis = $preis;
        $this->warenkorbPreis = $warenkorbPreis;
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getBestellung(): Bestellung
    {
        return $this->bestellung;
    }

    public function getWare(): Ware
    {
        return $this->ware;
    }

    public function getPreis(): int
    {
        return $this->preis;
    }

    public function getWarenkorbPreis(): int
    {
        return $this->warenkorbPreis;
    }
}
