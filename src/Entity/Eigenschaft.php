<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\EigenschaftRepository;
use App\Ware\EigenschaftDatentyp;
use App\Ware\GeloeschtesStammdatum;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: EigenschaftRepository::class)]
#[ORM\Table(name: 'eigenschaft')]
#[ORM\UniqueConstraint(name: 'uniq_eigenschaft_warentyp_name', columns: ['warentyp_id', 'name'])]
#[UniqueEntity(fields: ['warentyp', 'name'], errorPath: 'name', message: 'Dieser Name ist bereits vergeben.')]
final class Eigenschaft implements Loeschbar
{
    use LoeschbarTrait;

    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    #[ORM\Column(length: 100)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 100)]
    private string $name;

    #[ORM\Column(length: 20, enumType: EigenschaftDatentyp::class)]
    private EigenschaftDatentyp $datentyp;

    #[ORM\Column(length: 20, nullable: true)]
    #[Assert\Length(max: 20)]
    private ?string $einheit;

    #[ORM\Column(options: ['default' => false])]
    private bool $pflicht;

    #[ORM\ManyToOne(targetEntity: Warentyp::class, inversedBy: 'eigenschaften')]
    #[ORM\JoinColumn(name: 'warentyp_id', nullable: false)]
    private Warentyp $warentyp;

    /**
     * @throws GeloeschtesStammdatum
     */
    public function __construct(
        Warentyp $warentyp,
        string $name,
        EigenschaftDatentyp $datentyp,
        ?string $einheit = null,
        bool $pflicht = false,
    ) {
        GeloeschtesStammdatum::ausschliessen($warentyp);

        $this->id = Uuid::v7();
        $this->warentyp = $warentyp;
        $this->name = trim($name);
        $this->datentyp = $datentyp;
        $this->einheit = $einheit;
        $this->pflicht = $pflicht;
        $warentyp->eigenschaftHinzufuegen($this);
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getDatentyp(): EigenschaftDatentyp
    {
        return $this->datentyp;
    }

    public function getEinheit(): ?string
    {
        return $this->einheit;
    }

    public function isPflicht(): bool
    {
        return $this->pflicht;
    }

    public function getWarentyp(): Warentyp
    {
        return $this->warentyp;
    }

    public function umbenennen(string $name): void
    {
        $this->name = trim($name);
    }
}
