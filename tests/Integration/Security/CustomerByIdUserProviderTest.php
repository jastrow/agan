<?php

declare(strict_types=1);

namespace App\Tests\Integration\Security;

use App\Entity\Customer;
use App\Repository\CustomerRepository;
use App\Security\CustomerByIdUserProvider;
use App\Tests\Factory\CustomerFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;
use Symfony\Component\Uid\Uuid;

final class CustomerByIdUserProviderTest extends KernelTestCase
{
    public function testLoadsCustomerByUuid(): void
    {
        self::bootKernel();
        $customer = CustomerFactory::new()->verified()->create();

        $loaded = $this->provider()->loadUserByIdentifier($customer->getId()->toRfc4122());

        self::assertSame($customer->getId()->toRfc4122(), $loaded->getId()->toRfc4122());
    }

    public function testNonUuidIdentifierThrowsUserNotFound(): void
    {
        self::bootKernel();

        $this->expectException(UserNotFoundException::class);

        $this->provider()->loadUserByIdentifier('admin');
    }

    public function testUnknownUuidThrowsUserNotFound(): void
    {
        self::bootKernel();

        $this->expectException(UserNotFoundException::class);

        $this->provider()->loadUserByIdentifier(Uuid::v4()->toRfc4122());
    }

    public function testRefreshUserWirftFuerGeloeschtenCustomer(): void
    {
        self::bootKernel();
        $customer = CustomerFactory::new()->verified()->create();
        $customer->markDeleted(new \DateTimeImmutable());

        $this->expectException(UserNotFoundException::class);

        $this->provider()->refreshUser($customer);
    }

    public function testRefreshUserLiefertAktivenCustomer(): void
    {
        self::bootKernel();
        $customer = CustomerFactory::new()->verified()->create();

        $refreshed = $this->provider()->refreshUser($customer);

        self::assertSame($customer->getId()->toRfc4122(), $refreshed->getId()->toRfc4122());
    }

    public function testLoadUserByIdentifierLiefertGeloeschtenCustomerWeiterhin(): void
    {
        self::bootKernel();
        $customer = CustomerFactory::new()->verified()->create();
        $customer->markDeleted(new \DateTimeImmutable());

        $loaded = $this->provider()->loadUserByIdentifier($customer->getId()->toRfc4122());

        self::assertTrue($loaded->isDeleted());
    }

    private function provider(): CustomerByIdUserProvider
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);
        $repository = $entityManager->getRepository(Customer::class);
        self::assertInstanceOf(CustomerRepository::class, $repository);

        return new CustomerByIdUserProvider($repository);
    }
}
