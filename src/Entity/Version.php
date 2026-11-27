<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\VersionRepository;
use App\Ware\GeloeschtesStammdatum;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: VersionRepository::class)]
#[ORM\Table(name: 'version')]
#[ORM\UniqueConstraint(name: 'uniq_version_modell_name', columns: ['modell_id', 'name'])]
#[UniqueEntity(fields: ['modell', 'name'], errorPath: 'name', message: 'Dieser Name ist bereits vergeben.')]
final class Version implements Stammdatum
{
    use LoeschbarTrait;

    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    #[ORM\Column(length: 100)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 100)]
    private string $name;

    #[ORM\ManyToOne(targetEntity: Modell::class)]
    #[ORM\JoinColumn(name: 'modell_id', nullable: false)]
    private Modell $modell;

    /**
     * @throws GeloeschtesStammdatum
     */
    public function __construct(Modell $modell, string $name)
    {
        GeloeschtesStammdatum::ausschliessen($modell);

        $this->id = Uuid::v7();
        $this->modell = $modell;
        $this->name = trim($name);
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getModell(): Modell
    {
        return $this->modell;
    }

    public function umbenennen(string $name): void
    {
        $this->name = trim($name);
    }
}
