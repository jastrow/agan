<?php

declare(strict_types=1);

namespace App\Tests\Integration\Repository;

use App\Entity\Warenkorb;
use App\Repository\WarenkorbRepository;
use App\Tests\Factory\CustomerFactory;
use App\Tests\Factory\WareFactory;
use App\Tests\Factory\WarenkorbFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\Uuid;

final class WarenkorbRepositoryTest extends KernelTestCase
{
    public function testFindOderLegeAnGesperrtLegtGenauEinenWarenkorbAn(): void
    {
        $customer = CustomerFactory::createOne();
        $em = $this->em();

        $erster = $em->wrapInTransaction(fn (): Warenkorb => $this->repository()->findOderLegeAnGesperrt($customer));
        $em->clear();
        $zweiter = $em->wrapInTransaction(fn (): Warenkorb => $this->repository()->findOderLegeAnGesperrt($customer));

        self::assertTrue($erster->getId()->equals($zweiter->getId()));
        self::assertSame(
            1,
            (int) $em->getConnection()->fetchOne(
                'SELECT COUNT(*) FROM warenkorb WHERE customer_id = ?',
                [$customer->getId()->toRfc4122()],
            ),
        );
    }

    public function testFindFuerCustomerLiefertNullOhneWarenkorb(): void
    {
        self::assertNull($this->repository()->findFuerCustomer(CustomerFactory::createOne()));
    }

    public function testFindFuerCustomerLaedtPositionenMitWare(): void
    {
        $customer = CustomerFactory::createOne();
        $ware = WareFactory::createOne();
        WarenkorbFactory::new()->fuer($customer)->mitWaren($ware)->create();
        $this->em()->clear();

        $korb = $this->repository()->findFuerCustomer($customer);

        self::assertNotNull($korb);
        self::assertSame(1, $korb->anzahlPositionen());
    }

    public function testLeereFuerCustomerLaesstAndereWarenkoerbeUnberuehrt(): void
    {
        $meiner = CustomerFactory::createOne();
        $fremder = CustomerFactory::createOne();
        $eigene = WarenkorbFactory::new()->fuer($meiner)
            ->mitWaren(WareFactory::createOne(), WareFactory::createOne())
            ->create();
        WarenkorbFactory::new()->fuer($fremder)->mitWaren(WareFactory::createOne())->create();

        $this->repository()->leereFuerCustomer($meiner);

        $connection = $this->em()->getConnection();
        self::assertSame(0, (int) $connection->fetchOne(
            'SELECT COUNT(*) FROM warenkorbposition WHERE warenkorb_id = ?',
            [$eigene->getId()->toRfc4122()],
        ));
        self::assertSame(1, (int) $connection->fetchOne(
            'SELECT COUNT(*) FROM warenkorb WHERE customer_id = ?',
            [$meiner->getId()->toRfc4122()],
        ));
        self::assertSame(1, (int) $connection->fetchOne('SELECT COUNT(*) FROM warenkorbposition'));
    }

    public function testLegeAnFallsFehltLiefertTrueNurBeimErstenMal(): void
    {
        $customer = CustomerFactory::createOne();

        self::assertTrue($this->repository()->legeAnFallsFehlt($customer));
        self::assertFalse($this->repository()->legeAnFallsFehlt($customer));
        self::assertSame(
            1,
            (int) $this->em()->getConnection()->fetchOne(
                'SELECT COUNT(*) FROM warenkorb WHERE customer_id = ?',
                [$customer->getId()->toRfc4122()],
            ),
        );
    }

    public function testGehoertCustomerTrueFuerEigenen(): void
    {
        $customer = CustomerFactory::createOne();
        $korb = WarenkorbFactory::new()->fuer($customer)->create();

        self::assertTrue($this->repository()->gehoertCustomer($korb->getId(), $customer));
    }

    public function testGehoertCustomerFalseFuerFremdenUndUnbekannten(): void
    {
        $meiner = CustomerFactory::createOne();
        $fremder = CustomerFactory::createOne();
        $fremderKorb = WarenkorbFactory::new()->fuer($fremder)->create();

        self::assertFalse($this->repository()->gehoertCustomer($fremderKorb->getId(), $meiner));
        self::assertFalse($this->repository()->gehoertCustomer(Uuid::v7(), $meiner));
    }

    public function testZaehleFuerCustomerZaehltNurEigenePositionen(): void
    {
        $meiner = CustomerFactory::createOne();
        $fremder = CustomerFactory::createOne();
        WarenkorbFactory::new()->fuer($meiner)->mitWaren(WareFactory::createOne(), WareFactory::createOne())->create();
        WarenkorbFactory::new()->fuer($fremder)->mitWaren(WareFactory::createOne())->create();

        self::assertSame(2, $this->repository()->zaehleFuerCustomer($meiner));
        self::assertSame(1, $this->repository()->zaehleFuerCustomer($fremder));
        self::assertSame(0, $this->repository()->zaehleFuerCustomer(CustomerFactory::createOne()));
    }

    private function repository(): WarenkorbRepository
    {
        $repository = self::getContainer()->get(WarenkorbRepository::class);
        self::assertInstanceOf(WarenkorbRepository::class, $repository);

        return $repository;
    }

    private function em(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }
}
