<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\HerstellerRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: HerstellerRepository::class)]
#[ORM\Table(name: 'hersteller')]
#[ORM\UniqueConstraint(name: 'uniq_hersteller_name', columns: ['name'])]
#[UniqueEntity(fields: ['name'], errorPath: 'name', message: 'Dieser Name ist bereits vergeben.')]
final class Hersteller implements Stammdatum
{
    use LoeschbarTrait;

    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    #[ORM\Column(length: 100)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 100)]
    private string $name;

    public function __construct(string $name)
    {
        $this->id = Uuid::v7();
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

    public function umbenennen(string $name): void
    {
        $this->name = trim($name);
    }
}
