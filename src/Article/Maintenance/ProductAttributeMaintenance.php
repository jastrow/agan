<?php

declare(strict_types=1);

namespace App\Article\Maintenance;

use App\Api\V1\Request\Admin\ProductAttributeRequest;
use App\Article\FieldErrors;
use App\Article\ProductAttributeDataType;
use App\Article\ValidatedPersister;
use App\Entity\ProductAttribute;
use App\Repository\ProductAttributeValueRepository;
use App\Repository\ProductTypeRepository;
use Symfony\Component\Validator\Exception\ValidationFailedException;

final readonly class ProductAttributeMaintenance
{
    public function __construct(
        private ReferenceResolver $referenceResolver,
        private ProductTypeRepository $productTypeRepository,
        private ProductAttributeValueRepository $productAttributeValueRepository,
        private ValidatedPersister $persister,
    ) {
    }

    /**
     * @throws ValidationFailedException
     */
    public function create(ProductAttributeRequest $request): ProductAttribute
    {
        $errors = new FieldErrors();
        $productType = $this->referenceResolver->resolve(
            repository: $this->productTypeRepository,
            id: $request->productTypeId,
            field: 'productTypeId',
            errors: $errors,
        );
        $errors->throwIfAny();
        \assert($productType !== null);

        $productAttribute = new ProductAttribute(
            productType: $productType,
            name: $request->name,
            dataType: ProductAttributeDataType::from($request->dataType),
        );
        $productAttribute->update(name: $request->name, unit: $request->unit, required: $request->required);
        $this->persister->persist($productAttribute);

        return $productAttribute;
    }

    /**
     * @throws ValidationFailedException
     * @throws ProductAttributeDataTypeLocked
     */
    public function update(ProductAttribute $productAttribute, ProductAttributeRequest $request): void
    {
        $errors = new FieldErrors();
        $this->referenceResolver->assertAssignmentUnchanged(
            id: $request->productTypeId,
            expected: $productAttribute->getProductType()->getId(),
            field: 'productTypeId',
            errors: $errors,
        );
        $errors->throwIfAny();

        $dataType = ProductAttributeDataType::from($request->dataType);
        if ($dataType !== $productAttribute->getDataType()) {
            if ($this->productAttributeValueRepository->existsFor($productAttribute)) {
                throw new ProductAttributeDataTypeLocked();
            }
            $productAttribute->changeDataType($dataType);
        }

        $productAttribute->update(name: $request->name, unit: $request->unit, required: $request->required);
        $this->persister->persist($productAttribute);
    }
}
