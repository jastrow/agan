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
        CustomerFactory::new()->verified()->withPendingEmail('reserviert@example.com')->create([
            'email' => 'bestand@example.com',
        ]);

        $repository = $this->repository();

        self::assertFalse($repository->isEmailTaken('reserviert@example.com'));
        self::assertTrue($repository->isEmailTaken('bestand@example.com'));
        self::assertTrue($repository->isEmailTaken('  Bestand@EXAMPLE.com '));
    }

    public function testIsEmailTakenIncludesDeletedCustomers(): void
    {
        CustomerFactory::new()->verified()->deleted()->create(['email' => 'geloescht@example.com']);

        $repository = $this->repository();

        self::assertTrue($repository->isEmailTaken('geloescht@example.com'));
        self::assertFalse($repository->isEmailTaken('unbekannt@example.com'));
    }

    public function testEmailUniqueConstraintRejectsDuplicate(): void
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);

        $entityManager->persist($this->newCustomer('doppelt@example.com'));
        $entityManager->flush();
        $entityManager->persist($this->newCustomer('Doppelt@Example.com'));

        $this->expectException(UniqueConstraintViolationException::class);

        $entityManager->flush();
    }

    public function testLoadUserByIdentifierNormalizesAndIgnoresPendingEmail(): void
    {
        $customer = CustomerFactory::new()->verified()->withPendingEmail('ausstehend@example.com')->create([
            'email' => 'aktuell@example.com',
        ]);

        $repository = $this->repository();

        $loadedCustomer = $repository->loadUserByIdentifier('  Aktuell@EXAMPLE.com ');
        self::assertInstanceOf(Customer::class, $loadedCustomer);
        self::assertTrue($customer->getId()->equals($loadedCustomer->getId()));
        self::assertNull($repository->loadUserByIdentifier('ausstehend@example.com'));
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
            Salutation::Herr,
            'Max',
            'Muster',
            new \DateTimeImmutable('1990-05-17'),
        );
    }
}
