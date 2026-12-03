<?php

declare(strict_types=1);

namespace App\Entity;

use App\Article\ArticleCondition;
use App\Article\MasterDataDeleted;
use App\Repository\ArticleRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

#[ORM\Entity(repositoryClass: ArticleRepository::class)]
#[ORM\Table(name: 'article')]
#[ORM\Index(name: 'idx_article_listed_at', columns: ['listed_at'])]
#[ORM\Index(name: 'idx_article_price', columns: ['price'])]
final class Article implements SoftDeletable
{
    use SoftDeletableTrait;

    /** Maximum price in cents (1 million €). */
    public const int PRICE_MAX = 100_000_000;

    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    #[ORM\ManyToOne(targetEntity: ProductVersion::class)]
    #[ORM\JoinColumn(name: 'product_version_id', nullable: false)]
    private ProductVersion $productVersion;

    #[ORM\ManyToOne(targetEntity: Color::class)]
    #[ORM\JoinColumn(name: 'color_id', nullable: false)]
    private Color $color;

    #[ORM\Column(length: 20, enumType: ArticleCondition::class)]
    private ArticleCondition $condition;

    /** Price in cents. */
    #[ORM\Column]
    #[Assert\PositiveOrZero]
    #[Assert\LessThanOrEqual(self::PRICE_MAX)]
    private int $price;

    #[ORM\Column(type: Types::TEXT)]
    #[Assert\NotBlank(normalizer: 'trim')]
    #[Assert\Length(max: 5000)]
    private string $description;

    #[ORM\Column]
    private \DateTimeImmutable $listedAt;

    #[ORM\Column]
    private \DateTimeImmutable $updatedAt;

    /** End of the reservation by `reservedBy`; expired reservations count as free and are not actively removed. */
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $reservedUntil = null;

    #[ORM\ManyToOne(targetEntity: Order::class)]
    #[ORM\JoinColumn(name: 'reserved_by_id', nullable: true, onDelete: 'SET NULL')]
    private ?Order $reservedBy = null;

    #[ORM\Column(options: ['default' => false])]
    private bool $sold = false;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $soldAt = null;

    #[ORM\ManyToOne(targetEntity: Order::class)]
    #[ORM\JoinColumn(name: 'order_id', nullable: true)]
    private ?Order $order = null;

    /** Optimistic locking. */
    #[ORM\Version]
    #[ORM\Column(type: Types::INTEGER, options: ['default' => 1])]
    private int $revision = 1;

    /** @var Collection<int, ProductAttributeValue> */
    #[ORM\OneToMany(
        targetEntity: ProductAttributeValue::class,
        mappedBy: 'article',
        cascade: ['persist'],
        orphanRemoval: true,
    )]
    #[Assert\Valid]
    private Collection $attributeValues;

    /**
     * @throws MasterDataDeleted
     */
    public function __construct(
        ProductVersion $productVersion,
        Color $color,
        ArticleCondition $condition,
        int $price,
        string $description,
        \DateTimeImmutable $listedAt,
    ) {
        self::assertVersionNotDeleted($productVersion);
        MasterDataDeleted::assertNoneDeleted($color);

        $this->id = Uuid::v7();
        $this->productVersion = $productVersion;
        $this->color = $color;
        $this->condition = $condition;
        $this->price = $price;
        $this->description = $description;
        $this->listedAt = $listedAt;
        $this->updatedAt = $listedAt;
        $this->attributeValues = new ArrayCollection();
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getProductVersion(): ProductVersion
    {
        return $this->productVersion;
    }

    public function getProductModel(): ProductModel
    {
        return $this->productVersion->getProductModel();
    }

    public function getManufacturer(): Manufacturer
    {
        return $this->getProductModel()->getManufacturer();
    }

    public function getProductType(): ProductType
    {
        return $this->getProductModel()->getProductType();
    }

    public function getColor(): Color
    {
        return $this->color;
    }

    public function getCondition(): ArticleCondition
    {
        return $this->condition;
    }

    public function getPrice(): int
    {
        return $this->price;
    }

    public function getDescription(): string
    {
        return $this->description;
    }

    public function getListedAt(): \DateTimeImmutable
    {
        return $this->listedAt;
    }

    public function getUpdatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function getReservedUntil(): ?\DateTimeImmutable
    {
        return $this->reservedUntil;
    }

    public function getReservedBy(): ?Order
    {
        return $this->reservedBy;
    }

    /** The article is reserved only until (exclusive) `reservedUntil`; at the expiry time it is free. */
    public function isReserved(\DateTimeImmutable $now): bool
    {
        return $this->reservedUntil !== null && $this->reservedUntil > $now;
    }

    public function getActiveReservationOrder(\DateTimeImmutable $now): ?Order
    {
        return $this->isReserved($now) ? $this->reservedBy : null;
    }

    public function isSold(): bool
    {
        return $this->sold;
    }

    public function getSoldAt(): ?\DateTimeImmutable
    {
        return $this->soldAt;
    }

    public function getOrder(): ?Order
    {
        return $this->order;
    }

    public function getOrderId(): ?Uuid
    {
        return $this->order?->getId();
    }

    public function getRevision(): int
    {
        return $this->revision;
    }

    /**
     * @return Collection<int, ProductAttributeValue>
     */
    public function getAttributeValues(): Collection
    {
        return $this->attributeValues;
    }

    /**
     * By attribute name, ties broken by attribute ID.
     *
     * @return list<ProductAttributeValue>
     */
    public function attributeValuesByName(): array
    {
        $values = $this->attributeValues->toArray();
        usort(
            array: $values,
            callback: static fn (ProductAttributeValue $a, ProductAttributeValue $b): int => [
                $a->getProductAttribute()->getName(),
                $a->getProductAttribute()->getId()->toRfc4122(),
            ] <=> [$b->getProductAttribute()->getName(), $b->getProductAttribute()->getId()->toRfc4122()],
        );

        return $values;
    }

    /**
     * Only newly assigned references must not be deleted; unchanged ones stay allowed.
     *
     * @throws MasterDataDeleted
     */
    public function update(
        ProductVersion $productVersion,
        Color $color,
        ArticleCondition $condition,
        int $price,
        string $description,
        \DateTimeImmutable $now,
    ): void {
        if ($productVersion !== $this->productVersion) {
            self::assertVersionNotDeleted($productVersion);
        }
        if ($color !== $this->color) {
            MasterDataDeleted::assertNoneDeleted($color);
        }

        $this->productVersion = $productVersion;
        $this->color = $color;
        $this->condition = $condition;
        $this->price = $price;
        $this->description = $description;
        $this->updatedAt = $now;
    }

    /**
     * An existing value is updated (not replaced), otherwise Doctrine would run INSERT before the
     * orphan DELETE and violate the unique index (article, product attribute).
     *
     * @throws MasterDataDeleted
     */
    public function setAttributeValue(
        ProductAttribute $productAttribute,
        int|string $value,
        \DateTimeImmutable $now,
    ): void {
        $existing = $this->findAttributeValue($productAttribute);
        if ($existing !== null) {
            $existing->setValue($value);
        } else {
            MasterDataDeleted::assertNoneDeleted($productAttribute);
            $this->attributeValues->add(new ProductAttributeValue(
                article: $this,
                productAttribute: $productAttribute,
                value: $value,
            ));
        }

        $this->updatedAt = $now;
    }

    /**
     * Reconciles the values with the target: remove missing, update existing, add new ones.
     *
     * @param list<array{ProductAttribute, int|string}> $values
     *
     * @throws MasterDataDeleted
     */
    public function replaceAttributeValues(array $values, \DateTimeImmutable $now): void
    {
        $kept = [];
        foreach ($values as [$productAttribute, $value]) {
            $kept[$productAttribute->getId()->toRfc4122()] = true;
            $this->setAttributeValue(productAttribute: $productAttribute, value: $value, now: $now);
        }

        foreach ($this->attributeValues->toArray() as $existing) {
            if (!isset($kept[$existing->getProductAttribute()->getId()->toRfc4122()])) {
                $this->attributeValues->removeElement($existing);
            }
        }

        $this->updatedAt = $now;
    }

    public function removeAttributeValue(ProductAttribute $productAttribute, \DateTimeImmutable $now): void
    {
        $existing = $this->findAttributeValue($productAttribute);
        if ($existing !== null) {
            $this->attributeValues->removeElement($existing);
            $this->updatedAt = $now;
        }
    }

    /** @throws \LogicException if the article is already sold */
    public function markSold(Order $order, \DateTimeImmutable $at): void
    {
        if ($this->sold) {
            throw new \LogicException('Die Ware ist bereits verkauft.');
        }

        $this->sold = true;
        $this->soldAt = $at;
        $this->order = $order;
        $this->reservedUntil = null;
        $this->reservedBy = null;
    }

    /**
     * Does not check whether a foreign reservation is still active; the caller decides that (order start).
     *
     * @throws \LogicException if the article is sold
     */
    public function reserve(Order $order, \DateTimeImmutable $until): void
    {
        if ($this->sold) {
            throw new \LogicException('Eine verkaufte Ware kann nicht gesperrt werden.');
        }

        // The column is TIMESTAMP(0); truncate the time to seconds so that entity and DB match.
        $this->reservedUntil = $until->setTimestamp($until->getTimestamp());
        $this->reservedBy = $order;
    }

    /** Takes effect only if the reservation comes from this order. */
    public function release(Order $order): void
    {
        if ($this->reservedBy !== null && $this->reservedBy->getId()->equals($order->getId())) {
            $this->reservedUntil = null;
            $this->reservedBy = null;
        }
    }

    public function markDeleted(\DateTimeImmutable $now): void
    {
        $this->deletedAt = $now;
        $this->updatedAt = $now;
    }

    #[Assert\Callback]
    public function validateAttributeValues(ExecutionContextInterface $context): void
    {
        $productType = $this->getProductType();

        foreach ($this->attributeValues as $value) {
            if ($value->getProductAttribute()->getProductType() !== $productType) {
                $context->buildViolation('Die Eigenschaft gehört nicht zum Warentyp der Ware.')
                    ->atPath('eigenschaftswerte')
                    ->addViolation();
            }
        }

        foreach ($productType->getAttributes() as $productAttribute) {
            $isRequired = $productAttribute->isRequired() && !$productAttribute->isDeleted();
            if ($isRequired && $this->findAttributeValue($productAttribute) === null) {
                $context->buildViolation('Die Pflicht-Eigenschaft "{{ name }}" benötigt einen Wert.')
                    ->setParameter(key: '{{ name }}', value: $productAttribute->getName())
                    ->atPath('eigenschaftswerte')
                    ->addViolation();
            }
        }
    }

    /** Catches inconsistent states, e.g. loaded from the DB. */
    #[Assert\Callback]
    public function validateSale(ExecutionContextInterface $context): void
    {
        if ($this->sold) {
            if ($this->soldAt === null) {
                $context->buildViolation('Eine verkaufte Ware benötigt ein Verkaufsdatum.')
                    ->atPath('soldAt')
                    ->addViolation();
            }
            if ($this->order === null) {
                $context->buildViolation('Eine verkaufte Ware benötigt eine Bestellung.')
                    ->atPath('order')
                    ->addViolation();
            }

            return;
        }

        if ($this->soldAt !== null) {
            $context->buildViolation('Eine unverkaufte Ware darf kein Verkaufsdatum haben.')
                ->atPath('soldAt')
                ->addViolation();
        }
        if ($this->order !== null) {
            $context->buildViolation('Eine unverkaufte Ware darf keine Bestellung haben.')
                ->atPath('order')
                ->addViolation();
        }
    }

    private function findAttributeValue(ProductAttribute $productAttribute): ?ProductAttributeValue
    {
        foreach ($this->attributeValues as $value) {
            if ($value->getProductAttribute()->getId()->equals($productAttribute->getId())) {
                return $value;
            }
        }

        return null;
    }

    private static function assertVersionNotDeleted(ProductVersion $productVersion): void
    {
        $productModel = $productVersion->getProductModel();
        MasterDataDeleted::assertNoneDeleted(
            $productVersion,
            $productModel,
            $productModel->getManufacturer(),
            $productModel->getProductType(),
        );
    }
}
