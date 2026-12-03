<?php

declare(strict_types=1);

namespace App\Entity;

use App\Article\ProductAttributeDataType;
use App\Repository\ProductAttributeValueRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

#[ORM\Entity(repositoryClass: ProductAttributeValueRepository::class)]
#[ORM\Table(name: 'product_attribute_value')]
#[ORM\UniqueConstraint(
    name: 'uniq_product_attribute_value_article_attribute',
    columns: ['article_id', 'product_attribute_id'],
)]
final class ProductAttributeValue
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    #[ORM\ManyToOne(targetEntity: Article::class, inversedBy: 'attributeValues')]
    #[ORM\JoinColumn(name: 'article_id', nullable: false, onDelete: 'CASCADE')]
    private Article $article;

    #[ORM\ManyToOne(targetEntity: ProductAttribute::class)]
    #[ORM\JoinColumn(name: 'product_attribute_id', nullable: false)]
    private ProductAttribute $productAttribute;

    #[ORM\Column(length: 255, nullable: true)]
    #[Assert\Length(max: 255)]
    #[Assert\NotBlank(normalizer: 'trim', allowNull: true)]
    private ?string $valueText = null;

    #[ORM\Column(nullable: true)]
    #[Assert\Range(min: ProductAttributeDataType::INTEGER_MIN, max: ProductAttributeDataType::INTEGER_MAX)]
    private ?int $valueInteger = null;

    /**
     * Only for Article::setAttributeValue.
     *
     * @internal
     */
    public function __construct(Article $article, ProductAttribute $productAttribute, int|string $value)
    {
        $this->id = Uuid::v7();
        $this->article = $article;
        $this->productAttribute = $productAttribute;
        $this->setValue($value);
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getArticle(): Article
    {
        return $this->article;
    }

    public function getProductAttribute(): ProductAttribute
    {
        return $this->productAttribute;
    }

    public function getValueText(): ?string
    {
        return $this->valueText;
    }

    public function getValueInteger(): ?int
    {
        return $this->valueInteger;
    }

    public function getValue(): int|string
    {
        return $this->valueInteger ?? $this->valueText ?? '';
    }

    /**
     * Only for Article::setAttributeValue.
     *
     * @internal
     */
    public function setValue(int|string $value): void
    {
        $this->valueInteger = \is_int($value) ? $value : null;
        $this->valueText = \is_int($value) ? null : $value;
    }

    #[Assert\Callback]
    public function validateDataType(ExecutionContextInterface $context): void
    {
        $matches = $this->productAttribute->getDataType()->matches($this->getValue());

        if (!$matches) {
            $context->buildViolation('Der Wert passt nicht zum Datentyp der Eigenschaft.')
                ->atPath('value')
                ->addViolation();
        }
    }
}
