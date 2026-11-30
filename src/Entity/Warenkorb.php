<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\WarenkorbRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity(repositoryClass: WarenkorbRepository::class)]
#[ORM\Table(name: 'warenkorb')]
#[ORM\UniqueConstraint(name: 'uniq_warenkorb_customer', columns: ['customer_id'])]
final class Warenkorb
{
    public const int MAX_POSITIONEN = 50;

    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    #[ORM\OneToOne(targetEntity: Customer::class)]
    #[ORM\JoinColumn(name: 'customer_id', nullable: false, onDelete: 'CASCADE')]
    private Customer $customer;

    #[ORM\Column]
    private \DateTimeImmutable $angelegtAm;

    /** @var Collection<int, Warenkorbposition> */
    #[ORM\OneToMany(
        targetEntity: Warenkorbposition::class,
        mappedBy: 'warenkorb',
        cascade: ['persist'],
        orphanRemoval: true,
    )]
    #[ORM\OrderBy(['hinzugefuegtAm' => 'ASC', 'id' => 'ASC'])]
    private Collection $positionen;

    public function __construct(Customer $customer, \DateTimeImmutable $angelegtAm)
    {
        $this->id = Uuid::v7();
        $this->customer = $customer;
        $this->angelegtAm = $angelegtAm;
        $this->positionen = new ArrayCollection();
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getCustomer(): Customer
    {
        return $this->customer;
    }

    /**
     * @return Collection<int, Warenkorbposition>
     */
    public function getPositionen(): Collection
    {
        return $this->positionen;
    }

    public function enthaelt(Uuid $wareId): bool
    {
        foreach ($this->positionen as $position) {
            if ($position->getWare()->getId()->equals($wareId)) {
                return true;
            }
        }

        return false;
    }

    public function anzahlPositionen(): int
    {
        return $this->positionen->count();
    }

    /**
     * Die fachliche Prüfung (verkauft, gelöscht, ...) liegt bei der HinzufuegenRegel; hier nur die Invarianten.
     *
     * @throws \LogicException bei Duplikat oder erreichtem Limit
     */
    public function hinzufuegen(Ware $ware, int $preisSnapshot, \DateTimeImmutable $am): Warenkorbposition
    {
        if ($this->enthaelt($ware->getId())) {
            throw new \LogicException('Die Ware ist bereits im Warenkorb.');
        }
        if ($this->anzahlPositionen() >= self::MAX_POSITIONEN) {
            throw new \LogicException('Der Warenkorb enthält bereits die maximale Anzahl an Positionen.');
        }

        $position = new Warenkorbposition(
            warenkorb: $this,
            ware: $ware,
            preisSnapshot: $preisSnapshot,
            hinzugefuegtAm: $am,
        );
        $this->positionen->add($position);

        return $position;
    }

    /**
     * @return bool false, wenn die Position nicht zu diesem Warenkorb gehört
     */
    public function entferne(Uuid $positionId): bool
    {
        foreach ($this->positionen as $position) {
            if ($position->getId()->equals($positionId)) {
                $this->positionen->removeElement($position);

                return true;
            }
        }

        return false;
    }

    /**
     * Entfernt die Positionen der genannten Waren (orphanRemoval); unbekannte Waren werden ignoriert.
     *
     * @param list<Uuid> $wareIds
     */
    public function entferneWaren(array $wareIds): void
    {
        foreach ($this->positionen as $position) {
            foreach ($wareIds as $wareId) {
                if ($position->getWare()->getId()->equals($wareId)) {
                    $this->positionen->removeElement($position);
                    break;
                }
            }
        }
    }
}
