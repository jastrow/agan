<?php

declare(strict_types=1);

namespace App\Entity;

use App\Article\MasterDataDeleted;
use App\Article\ProductAttributeDataType;
use App\Repository\ProductAttributeRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: ProductAttributeRepository::class)]
#[ORM\Table(name: 'product_attribute')]
#[ORM\UniqueConstraint(name: 'uniq_product_attribute_product_type_name', columns: ['product_type_id', 'name'])]
#[UniqueEntity(fields: ['productType', 'name'], errorPath: 'name', message: 'Dieser Name ist bereits vergeben.')]
final class ProductAttribute implements MasterDataItem
{
    use SoftDeletableTrait;

    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    #[ORM\Column(length: 100)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 100)]
    private string $name;

    #[ORM\Column(length: 20, enumType: ProductAttributeDataType::class)]
    private ProductAttributeDataType $dataType;

    #[ORM\Column(length: 20, nullable: true)]
    #[Assert\Length(max: 20)]
    private ?string $unit;

    #[ORM\Column(options: ['default' => false])]
    private bool $required;

    #[ORM\ManyToOne(targetEntity: ProductType::class, inversedBy: 'attributes')]
    #[ORM\JoinColumn(name: 'product_type_id', nullable: false)]
    private ProductType $productType;

    /**
     * @throws MasterDataDeleted
     */
    public function __construct(
        ProductType $productType,
        string $name,
        ProductAttributeDataType $dataType,
        ?string $unit = null,
        bool $required = false,
    ) {
        MasterDataDeleted::assertNoneDeleted($productType);

        $this->id = Uuid::v7();
        $this->productType = $productType;
        $this->name = trim($name);
        $this->dataType = $dataType;
        $this->unit = $unit;
        $this->required = $required;
        $productType->addAttribute($this);
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getDataType(): ProductAttributeDataType
    {
        return $this->dataType;
    }

    public function getUnit(): ?string
    {
        return $this->unit;
    }

    public function isRequired(): bool
    {
        return $this->required;
    }

    public function getProductType(): ProductType
    {
        return $this->productType;
    }

    public function rename(string $name): void
    {
        $this->name = trim($name);
    }

    /** Change name, unit (trimmed, empty becomes null) and required flag; the data type stays untouched. */
    public function update(string $name, ?string $unit, bool $required): void
    {
        $this->name = trim($name);
        $unit = $unit === null ? null : trim($unit);
        $this->unit = $unit === '' ? null : $unit;
        $this->required = $required;
    }

    /** The caller ensures that no attribute values exist. */
    public function changeDataType(ProductAttributeDataType $dataType): void
    {
        $this->dataType = $dataType;
    }
}
