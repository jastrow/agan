<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity]
#[ORM\Table(name: 'warenkorbposition')]
#[ORM\UniqueConstraint(name: 'uniq_warenkorbposition_warenkorb_ware', columns: ['warenkorb_id', 'ware_id'])]
#[ORM\Index(name: 'idx_warenkorbposition_ware', columns: ['ware_id'])]
final class Warenkorbposition
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    #[ORM\ManyToOne(targetEntity: Warenkorb::class, inversedBy: 'positionen')]
    #[ORM\JoinColumn(name: 'warenkorb_id', nullable: false, onDelete: 'CASCADE')]
    private Warenkorb $warenkorb;

    #[ORM\ManyToOne(targetEntity: Ware::class)]
    #[ORM\JoinColumn(name: 'ware_id', nullable: false)]
    private Ware $ware;

    /** Preis der Ware in Cent zum Zeitpunkt des Hinzufügens. */
    #[ORM\Column]
    private int $preisSnapshot;

    #[ORM\Column]
    private \DateTimeImmutable $hinzugefuegtAm;

    /**
     * Nur über Warenkorb::hinzufuegen() erzeugen, damit die Invarianten des Warenkorbs gelten.
     */
    public function __construct(
        Warenkorb $warenkorb,
        Ware $ware,
        int $preisSnapshot,
        \DateTimeImmutable $hinzugefuegtAm,
    ) {
        $this->id = Uuid::v7();
        $this->warenkorb = $warenkorb;
        $this->ware = $ware;
        $this->preisSnapshot = $preisSnapshot;
        $this->hinzugefuegtAm = $hinzugefuegtAm;
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getWare(): Ware
    {
        return $this->ware;
    }

    public function getPreisSnapshot(): int
    {
        return $this->preisSnapshot;
    }

    public function getHinzugefuegtAm(): \DateTimeImmutable
    {
        return $this->hinzugefuegtAm;
    }
}
