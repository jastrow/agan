<?php

declare(strict_types=1);

namespace App\Article\Maintenance;

use App\Api\V1\Request\Admin\ProductVersionRequest;
use App\Article\FieldErrors;
use App\Article\ValidatedPersister;
use App\Entity\ProductVersion;
use App\Repository\ProductModelRepository;
use Symfony\Component\Validator\Exception\ValidationFailedException;

final readonly class ProductVersionMaintenance
{
    public function __construct(
        private ReferenceResolver $referenceResolver,
        private ProductModelRepository $productModelRepository,
        private ValidatedPersister $persister,
    ) {
    }

    /**
     * @throws ValidationFailedException
     */
    public function create(ProductVersionRequest $request): ProductVersion
    {
        $errors = new FieldErrors();
        $productModel = $this->referenceResolver->resolve(
            repository: $this->productModelRepository,
            id: $request->productModelId,
            field: 'productModelId',
            errors: $errors,
        );
        $errors->throwIfAny();
        \assert($productModel !== null);

        $productVersion = new ProductVersion(productModel: $productModel, name: $request->name);
        $this->persister->persist($productVersion);

        return $productVersion;
    }

    /**
     * @throws ValidationFailedException
     */
    public function update(ProductVersion $productVersion, ProductVersionRequest $request): void
    {
        $errors = new FieldErrors();
        $this->referenceResolver->assertAssignmentUnchanged(
            id: $request->productModelId,
            expected: $productVersion->getProductModel()->getId(),
            field: 'productModelId',
            errors: $errors,
        );
        $errors->throwIfAny();

        $productVersion->rename($request->name);
        $this->persister->persist($productVersion);
    }
}
