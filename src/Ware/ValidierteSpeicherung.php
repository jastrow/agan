<?php

declare(strict_types=1);

namespace App\Ware;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use Symfony\Component\Validator\Exception\ValidationFailedException;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * Speichert Stammdaten erst nach erfolgreicher Validierung (u. a. Eindeutigkeit im Kontext).
 */
#[Autoconfigure(public: true)]
final readonly class ValidierteSpeicherung
{
    public function __construct(
        private ValidatorInterface $validator,
        private EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * @throws ValidationFailedException
     */
    public function speichern(object $entity): void
    {
        $violations = $this->validator->validate($entity);
        if (\count($violations) > 0) {
            throw new ValidationFailedException(value: $entity, violations: $violations);
        }

        $this->entityManager->persist($entity);
        $this->entityManager->flush();
    }
}
