<?php

declare(strict_types=1);

namespace App\Tests\Integration\Repository;

use App\Customer\Salutation;
use App\Entity\Customer;
use App\Repository\CustomerRepository;
use App\Tests\Factory\CustomerFactory;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class CustomerRepositoryTest extends KernelTestCase
{
    public function testIsEmailTakenIgnoresPendingEmailOfOtherCustomers(): void
    {
        CustomerFactory::new()->verified()->withPendingEmail('reserved@example.com')->create([
            'email' => 'existing@example.com',
        ]);

        $repository = $this->repository();

        self::assertFalse($repository->isEmailTaken('reserved@example.com'));
        self::assertTrue($repository->isEmailTaken('existing@example.com'));
        self::assertTrue($repository->isEmailTaken('  Existing@EXAMPLE.com '));
    }

    public function testIsEmailTakenIncludesDeletedCustomers(): void
    {
        CustomerFactory::new()->verified()->deleted()->create(['email' => 'deleted@example.com']);

        $repository = $this->repository();

        self::assertTrue($repository->isEmailTaken('deleted@example.com'));
        self::assertFalse($repository->isEmailTaken('unknown@example.com'));
    }

    public function testEmailUniqueConstraintRejectsDuplicate(): void
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);

        $entityManager->persist($this->newCustomer('duplicate@example.com'));
        $entityManager->flush();
        $entityManager->persist($this->newCustomer('Duplicate@Example.com'));

        $this->expectException(UniqueConstraintViolationException::class);

        $entityManager->flush();
    }

    public function testLoadUserByIdentifierNormalizesAndIgnoresPendingEmail(): void
    {
        $customer = CustomerFactory::new()->verified()->withPendingEmail('pending@example.com')->create([
            'email' => 'current@example.com',
        ]);

        $repository = $this->repository();

        $loadedCustomer = $repository->loadUserByIdentifier('  Current@EXAMPLE.com ');
        self::assertInstanceOf(Customer::class, $loadedCustomer);
        self::assertTrue($customer->getId()->equals($loadedCustomer->getId()));
        self::assertNull($repository->loadUserByIdentifier('pending@example.com'));
    }

    private function repository(): CustomerRepository
    {
        $repository = self::getContainer()->get(CustomerRepository::class);
        self::assertInstanceOf(CustomerRepository::class, $repository);

        return $repository;
    }

    private function newCustomer(string $email): Customer
    {
        return new Customer(
            $email,
            '$argon2id$hash',
            Salutation::Mr,
            'Max',
            'Muster',
            new \DateTimeImmutable('1990-05-17'),
        );
    }
}
