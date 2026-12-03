<?php

declare(strict_types=1);

namespace App\Article\Maintenance;

use App\Article\ArticleReserved;
use App\Article\ArticleSold;
use App\Article\FieldErrors;
use App\Article\MasterDataDeleted;
use App\Article\ValidatedPersister;
use App\Entity\Article;
use App\Entity\Color;
use App\Entity\ProductAttribute;
use App\Entity\ProductVersion;
use App\Repository\ColorRepository;
use App\Repository\ProductAttributeRepository;
use App\Repository\ProductVersionRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Exception\ValidationFailedException;

/** Create, change and soft-delete articles. Reference errors are collected with the request index on the field. */
final readonly class ArticleMaintenance
{
    public function __construct(
        private ReferenceResolver $referenceResolver,
        private ProductVersionRepository $productVersionRepository,
        private ColorRepository $colorRepository,
        private ProductAttributeRepository $productAttributeRepository,
        private ValidatedPersister $persister,
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @throws ValidationFailedException
     */
    public function create(ArticleInput $input): Article
    {
        $errors = new FieldErrors();
        $productVersion = $this->resolveVersion(id: $input->productVersionId, errors: $errors);
        $color = $this->referenceResolver->resolve(
            repository: $this->colorRepository,
            id: $input->colorId,
            field: 'colorId',
            errors: $errors,
        );
        $values = $this->resolveValues(input: $input, productVersion: $productVersion, article: null, errors: $errors);
        $errors->throwIfAny();
        \assert($productVersion !== null && $color !== null);

        $now = \DateTimeImmutable::createFromInterface($this->clock->now());
        $article = new Article(
            productVersion: $productVersion,
            color: $color,
            condition: $input->condition,
            price: $input->price,
            description: $input->description,
            listedAt: $now,
        );
        foreach ($values as [$productAttribute, $value]) {
            $article->setAttributeValue(productAttribute: $productAttribute, value: $value, now: $now);
        }
        $this->persister->persist($article);

        return $article;
    }

    /**
     * @throws ValidationFailedException
     * @throws ArticleSold
     * @throws ArticleReserved
     * @throws \Doctrine\ORM\OptimisticLockException
     */
    public function update(Article $article, ArticleInput $input, int $revision): void
    {
        $this->entityManager->lock(entity: $article, lockMode: LockMode::OPTIMISTIC, lockVersion: $revision);
        if ($article->isSold()) {
            throw new ArticleSold();
        }

        $now = \DateTimeImmutable::createFromInterface($this->clock->now());
        // Compare against the current price before changes are applied.
        if ($input->price !== $article->getPrice() && $article->isReserved($now)) {
            throw ArticleReserved::forPriceChange($this->reservedUntil($article));
        }

        $errors = new FieldErrors();
        $productVersion = $this->isUnchanged(
            id: $input->productVersionId,
            current: $article->getProductVersion()->getId(),
        )
            ? $article->getProductVersion()
            : $this->resolveVersion(id: $input->productVersionId, errors: $errors);
        $color = $this->isUnchanged(id: $input->colorId, current: $article->getColor()->getId())
            ? $article->getColor()
            : $this->referenceResolver->resolve(
                repository: $this->colorRepository,
                id: $input->colorId,
                field: 'colorId',
                errors: $errors,
            );
        $values = $this->resolveValues(
            input: $input,
            productVersion: $productVersion,
            article: $article,
            errors: $errors,
        );
        $errors->throwIfAny();
        \assert($productVersion !== null && $color !== null);

        $article->update(
            productVersion: $productVersion,
            color: $color,
            condition: $input->condition,
            price: $input->price,
            description: $input->description,
            now: $now,
        );
        $article->replaceAttributeValues(values: $values, now: $now);
        $this->persister->persist($article);
    }

    /**
     * @throws ArticleSold
     * @throws ArticleReserved
     */
    public function delete(Article $article): void
    {
        if ($article->isSold()) {
            throw new ArticleSold();
        }

        $now = \DateTimeImmutable::createFromInterface($this->clock->now());
        if ($article->isReserved($now)) {
            throw ArticleReserved::forDeletion($this->reservedUntil($article));
        }

        $article->markDeleted($now);
        $this->entityManager->flush();
    }

    private function reservedUntil(Article $article): \DateTimeImmutable
    {
        $until = $article->getReservedUntil();
        \assert($until !== null);

        return $until;
    }

    /** A newly assigned version including its chain (model, manufacturer, product type) must be active. */
    private function resolveVersion(string $id, FieldErrors $errors): ?ProductVersion
    {
        $productVersion = $this->referenceResolver->resolve(
            repository: $this->productVersionRepository,
            id: $id,
            field: 'productVersionId',
            errors: $errors,
        );
        if ($productVersion === null) {
            return null;
        }

        $productModel = $productVersion->getProductModel();
        $chain = [$productModel, $productModel->getManufacturer(), $productModel->getProductType()];
        if (array_any(array: $chain, callback: static fn ($masterDataItem): bool => $masterDataItem->isDeleted())) {
            $errors->add(field: 'productVersionId', message: MasterDataDeleted::MESSAGE);

            return null;
        }

        return $productVersion;
    }

    /**
     * @return list<array{ProductAttribute, int|string}>
     */
    private function resolveValues(
        ArticleInput $input,
        ?ProductVersion $productVersion,
        ?Article $article,
        FieldErrors $errors,
    ): array {
        $values = [];
        foreach ($input->attributeValues as $index => $entry) {
            $field = \sprintf('attributeValues[%d]', $index);
            $attributeField = $field . '.productAttributeId';
            $productAttribute = $this->resolveAttribute(
                id: $entry->productAttributeId,
                article: $article,
                field: $attributeField,
                errors: $errors,
            );
            if ($productAttribute === null) {
                continue;
            }

            $value = $entry->value;
            $versionTypeId = $productVersion?->getProductModel()->getProductType()->getId();
            $foreignProductType = $versionTypeId !== null
                && !$productAttribute->getProductType()->getId()->equals($versionTypeId);
            if ($foreignProductType) {
                $errors->add(
                    field: $attributeField,
                    message: 'Die Eigenschaft gehört nicht zum Warentyp der Ware.',
                );
            } elseif (!$productAttribute->getDataType()->matches($value)) {
                $errors->add(
                    field: $field . '.value',
                    message: 'Der Wert passt nicht zum Datentyp der Eigenschaft.',
                );
            } else {
                $values[] = [$productAttribute, $value];
            }
        }

        return $values;
    }

    /** If the article already has a value for the attribute, it stays allowed even if the attribute is deleted. */
    private function resolveAttribute(
        string $id,
        ?Article $article,
        string $field,
        FieldErrors $errors,
    ): ?ProductAttribute {
        if ($article !== null && Uuid::isValid($id)) {
            foreach ($article->getAttributeValues() as $existing) {
                if ($existing->getProductAttribute()->getId()->equals(Uuid::fromString($id))) {
                    return $existing->getProductAttribute();
                }
            }
        }

        return $this->referenceResolver->resolve(
            repository: $this->productAttributeRepository,
            id: $id,
            field: $field,
            errors: $errors,
        );
    }

    private function isUnchanged(string $id, Uuid $current): bool
    {
        return Uuid::isValid($id) && Uuid::fromString($id)->equals($current);
    }
}
