<?php

declare(strict_types=1);

namespace App\Entity;

use App\Article\MasterDataDeleted;
use App\Repository\ProductModelRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: ProductModelRepository::class)]
#[ORM\Table(name: 'product_model')]
#[ORM\UniqueConstraint(
    name: 'uniq_product_model_manufacturer_product_type_name',
    columns: ['manufacturer_id', 'product_type_id', 'name'],
)]
#[UniqueEntity(
    fields: ['manufacturer', 'productType', 'name'],
    errorPath: 'name',
    message: 'Dieser Name ist bereits vergeben.',
)]
final class ProductModel implements MasterDataItem
{
    use SoftDeletableTrait;

    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    #[ORM\Column(length: 100)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 100)]
    private string $name;

    #[ORM\ManyToOne(targetEntity: Manufacturer::class)]
    #[ORM\JoinColumn(name: 'manufacturer_id', nullable: false)]
    private Manufacturer $manufacturer;

    #[ORM\ManyToOne(targetEntity: ProductType::class)]
    #[ORM\JoinColumn(name: 'product_type_id', nullable: false)]
    private ProductType $productType;

    /**
     * @throws MasterDataDeleted
     */
    public function __construct(Manufacturer $manufacturer, ProductType $productType, string $name)
    {
        MasterDataDeleted::assertNoneDeleted($manufacturer, $productType);

        $this->id = Uuid::v7();
        $this->manufacturer = $manufacturer;
        $this->productType = $productType;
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

    public function getManufacturer(): Manufacturer
    {
        return $this->manufacturer;
    }

    public function getProductType(): ProductType
    {
        return $this->productType;
    }

    public function rename(string $name): void
    {
        $this->name = trim($name);
    }
}
