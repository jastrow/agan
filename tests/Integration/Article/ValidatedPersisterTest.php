<?php

declare(strict_types=1);

namespace App\Tests\Integration\Article;

use App\Article\ValidatedPersister;
use App\Entity\ProductType;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Validator\Exception\ValidationFailedException;

final class ValidatedPersisterTest extends KernelTestCase
{
    public function testInvalidEntityThrowsValidationFailedExceptionAndIsNotPersisted(): void
    {
        self::bootKernel();
        $persister = self::getContainer()->get(ValidatedPersister::class);
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $invalid = new ProductType('   ');

        try {
            $persister->persist($invalid);
            self::fail('ValidationFailedException erwartet.');
        } catch (ValidationFailedException $exception) {
            self::assertSame($invalid, $exception->getValue());
            self::assertCount(1, $exception->getViolations());
        }

        $entityManager->clear();
        self::assertNull($entityManager->find(ProductType::class, $invalid->getId()));
    }

    public function testValidEntityIsPersisted(): void
    {
        self::bootKernel();
        $persister = self::getContainer()->get(ValidatedPersister::class);
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $valid = new ProductType('Smartphone');

        $persister->persist($valid);

        $entityManager->clear();
        $loaded = $entityManager->find(ProductType::class, $valid->getId());
        self::assertInstanceOf(ProductType::class, $loaded);
        self::assertSame('Smartphone', $loaded->getName());
    }
}
