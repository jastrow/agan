<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\WarentypRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: WarentypRepository::class)]
#[ORM\Table(name: 'warentyp')]
#[ORM\UniqueConstraint(name: 'uniq_warentyp_name', columns: ['name'])]
#[UniqueEntity(fields: ['name'], errorPath: 'name', message: 'Dieser Name ist bereits vergeben.')]
final class Warentyp implements Stammdatum
{
    use LoeschbarTrait;

    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    #[ORM\Column(length: 100)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 100)]
    private string $name;

    /** @var Collection<int, Eigenschaft> */
    #[ORM\OneToMany(targetEntity: Eigenschaft::class, mappedBy: 'warentyp')]
    private Collection $eigenschaften;

    public function __construct(string $name)
    {
        $this->id = Uuid::v7();
        $this->name = trim($name);
        $this->eigenschaften = new ArrayCollection();
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->name;
    }

    /**
     * @return Collection<int, Eigenschaft>
     */
    public function getEigenschaften(): Collection
    {
        return $this->eigenschaften;
    }

    /**
     * Nur für Eigenschaft::__construct; hält die Gegenseite der Beziehung konsistent.
     *
     * @internal
     */
    public function eigenschaftHinzufuegen(Eigenschaft $eigenschaft): void
    {
        $this->eigenschaften->add($eigenschaft);
    }

    public function umbenennen(string $name): void
    {
        $this->name = trim($name);
    }
}
