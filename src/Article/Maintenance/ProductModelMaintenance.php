<?php

declare(strict_types=1);

namespace App\Article\Maintenance;

use App\Api\V1\Request\Admin\ProductModelRequest;
use App\Article\FieldErrors;
use App\Article\ValidatedPersister;
use App\Entity\ProductModel;
use App\Repository\ManufacturerRepository;
use App\Repository\ProductTypeRepository;
use Symfony\Component\Validator\Exception\ValidationFailedException;

final readonly class ProductModelMaintenance
{
    public function __construct(
        private ReferenceResolver $referenceResolver,
        private ManufacturerRepository $manufacturerRepository,
        private ProductTypeRepository $productTypeRepository,
        private ValidatedPersister $persister,
    ) {
    }

    /**
     * @throws ValidationFailedException
     */
    public function create(ProductModelRequest $request): ProductModel
    {
        $errors = new FieldErrors();
        $manufacturer = $this->referenceResolver->resolve(
            repository: $this->manufacturerRepository,
            id: $request->manufacturerId,
            field: 'manufacturerId',
            errors: $errors,
        );
        $productType = $this->referenceResolver->resolve(
            repository: $this->productTypeRepository,
            id: $request->productTypeId,
            field: 'productTypeId',
            errors: $errors,
        );
        $errors->throwIfAny();
        \assert($manufacturer !== null && $productType !== null);

        $productModel = new ProductModel(manufacturer: $manufacturer, productType: $productType, name: $request->name);
        $this->persister->persist($productModel);

        return $productModel;
    }

    /**
     * @throws ValidationFailedException
     */
    public function update(ProductModel $productModel, ProductModelRequest $request): void
    {
        $errors = new FieldErrors();
        $this->referenceResolver->assertAssignmentUnchanged(
            id: $request->manufacturerId,
            expected: $productModel->getManufacturer()->getId(),
            field: 'manufacturerId',
            errors: $errors,
        );
        $this->referenceResolver->assertAssignmentUnchanged(
            id: $request->productTypeId,
            expected: $productModel->getProductType()->getId(),
            field: 'productTypeId',
            errors: $errors,
        );
        $errors->throwIfAny();

        $productModel->rename($request->name);
        $this->persister->persist($productModel);
    }
}
