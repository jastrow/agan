<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\ProductTypeRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: ProductTypeRepository::class)]
#[ORM\Table(name: 'product_type')]
#[ORM\UniqueConstraint(name: 'uniq_product_type_name', columns: ['name'])]
#[UniqueEntity(fields: ['name'], errorPath: 'name', message: 'Dieser Name ist bereits vergeben.')]
final class ProductType implements MasterDataItem
{
    use SoftDeletableTrait;

    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    #[ORM\Column(length: 100)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 100)]
    private string $name;

    /** @var Collection<int, ProductAttribute> */
    #[ORM\OneToMany(targetEntity: ProductAttribute::class, mappedBy: 'productType')]
    private Collection $attributes;

    public function __construct(string $name)
    {
        $this->id = Uuid::v7();
        $this->name = trim($name);
        $this->attributes = new ArrayCollection();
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
     * @return Collection<int, ProductAttribute>
     */
    public function getAttributes(): Collection
    {
        return $this->attributes;
    }

    /**
     * Only for ProductAttribute::__construct; keeps the other side of the relation consistent.
     *
     * @internal
     */
    public function addAttribute(ProductAttribute $productAttribute): void
    {
        $this->attributes->add($productAttribute);
    }

    public function rename(string $name): void
    {
        $this->name = trim($name);
    }
}
