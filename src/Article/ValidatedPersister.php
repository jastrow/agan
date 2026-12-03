<?php

declare(strict_types=1);

namespace App\Article;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use Symfony\Component\Validator\Exception\ValidationFailedException;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/** Saves master data only after successful validation (including uniqueness in context). */
#[Autoconfigure(public: true)]
final readonly class ValidatedPersister
{
    public function __construct(
        private ValidatorInterface $validator,
        private EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * @throws ValidationFailedException
     */
    public function persist(object $entity): void
    {
        $violations = $this->validator->validate($entity);
        if (\count($violations) > 0) {
            throw new ValidationFailedException(value: $entity, violations: $violations);
        }

        $this->entityManager->persist($entity);
        $this->entityManager->flush();
    }
}
