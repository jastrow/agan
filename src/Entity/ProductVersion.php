<?php

declare(strict_types=1);

namespace App\Entity;

use App\Article\MasterDataDeleted;
use App\Repository\ProductVersionRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: ProductVersionRepository::class)]
#[ORM\Table(name: 'product_version')]
#[ORM\UniqueConstraint(name: 'uniq_product_version_model_name', columns: ['product_model_id', 'name'])]
#[UniqueEntity(fields: ['productModel', 'name'], errorPath: 'name', message: 'Dieser Name ist bereits vergeben.')]
final class ProductVersion implements MasterDataItem
{
    use SoftDeletableTrait;

    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    #[ORM\Column(length: 100)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 100)]
    private string $name;

    #[ORM\ManyToOne(targetEntity: ProductModel::class)]
    #[ORM\JoinColumn(name: 'product_model_id', nullable: false)]
    private ProductModel $productModel;

    /**
     * @throws MasterDataDeleted
     */
    public function __construct(ProductModel $productModel, string $name)
    {
        MasterDataDeleted::assertNoneDeleted($productModel);

        $this->id = Uuid::v7();
        $this->productModel = $productModel;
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

    public function getProductModel(): ProductModel
    {
        return $this->productModel;
    }

    public function rename(string $name): void
    {
        $this->name = trim($name);
    }
}
