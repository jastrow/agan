<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\ModellRepository;
use App\Ware\GeloeschtesStammdatum;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: ModellRepository::class)]
#[ORM\Table(name: 'modell')]
#[ORM\UniqueConstraint(
    name: 'uniq_modell_hersteller_warentyp_name',
    columns: ['hersteller_id', 'warentyp_id', 'name'],
)]
#[UniqueEntity(
    fields: ['hersteller', 'warentyp', 'name'],
    errorPath: 'name',
    message: 'Dieser Name ist bereits vergeben.',
)]
final class Modell implements Stammdatum
{
    use LoeschbarTrait;

    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    #[ORM\Column(length: 100)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 100)]
    private string $name;

    #[ORM\ManyToOne(targetEntity: Hersteller::class)]
    #[ORM\JoinColumn(name: 'hersteller_id', nullable: false)]
    private Hersteller $hersteller;

    #[ORM\ManyToOne(targetEntity: Warentyp::class)]
    #[ORM\JoinColumn(name: 'warentyp_id', nullable: false)]
    private Warentyp $warentyp;

    /**
     * @throws GeloeschtesStammdatum
     */
    public function __construct(Hersteller $hersteller, Warentyp $warentyp, string $name)
    {
        GeloeschtesStammdatum::ausschliessen($hersteller, $warentyp);

        $this->id = Uuid::v7();
        $this->hersteller = $hersteller;
        $this->warentyp = $warentyp;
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

    public function getHersteller(): Hersteller
    {
        return $this->hersteller;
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
