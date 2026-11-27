<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\EigenschaftswertRepository;
use App\Ware\EigenschaftDatentyp;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

#[ORM\Entity(repositoryClass: EigenschaftswertRepository::class)]
#[ORM\Table(name: 'eigenschaftswert')]
#[ORM\UniqueConstraint(name: 'uniq_eigenschaftswert_ware_eigenschaft', columns: ['ware_id', 'eigenschaft_id'])]
final class Eigenschaftswert
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    #[ORM\ManyToOne(targetEntity: Ware::class, inversedBy: 'eigenschaftswerte')]
    #[ORM\JoinColumn(name: 'ware_id', nullable: false, onDelete: 'CASCADE')]
    private Ware $ware;

    #[ORM\ManyToOne(targetEntity: Eigenschaft::class)]
    #[ORM\JoinColumn(name: 'eigenschaft_id', nullable: false)]
    private Eigenschaft $eigenschaft;

    #[ORM\Column(length: 255, nullable: true)]
    #[Assert\Length(max: 255)]
    #[Assert\NotBlank(normalizer: 'trim', allowNull: true)]
    private ?string $wertText = null;

    #[ORM\Column(nullable: true)]
    #[Assert\Range(min: EigenschaftDatentyp::GANZZAHL_MIN, max: EigenschaftDatentyp::GANZZAHL_MAX)]
    private ?int $wertGanzzahl = null;

    /**
     * Nur für Ware::setzeEigenschaftswert.
     *
     * @internal
     */
    public function __construct(Ware $ware, Eigenschaft $eigenschaft, int|string $wert)
    {
        $this->id = Uuid::v7();
        $this->ware = $ware;
        $this->eigenschaft = $eigenschaft;
        $this->setzeWert($wert);
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getWare(): Ware
    {
        return $this->ware;
    }

    public function getEigenschaft(): Eigenschaft
    {
        return $this->eigenschaft;
    }

    public function getWertText(): ?string
    {
        return $this->wertText;
    }

    public function getWertGanzzahl(): ?int
    {
        return $this->wertGanzzahl;
    }

    public function getWert(): int|string
    {
        return $this->wertGanzzahl ?? $this->wertText ?? '';
    }

    /**
     * Nur für Ware::setzeEigenschaftswert.
     *
     * @internal
     */
    public function setzeWert(int|string $wert): void
    {
        $this->wertGanzzahl = \is_int($wert) ? $wert : null;
        $this->wertText = \is_int($wert) ? null : $wert;
    }

    #[Assert\Callback]
    public function validiereDatentyp(ExecutionContextInterface $context): void
    {
        $passt = $this->eigenschaft->getDatentyp()->passt($this->getWert());

        if (!$passt) {
            $context->buildViolation('Der Wert passt nicht zum Datentyp der Eigenschaft.')
                ->atPath('wert')
                ->addViolation();
        }
    }
}
