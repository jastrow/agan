<?php

declare(strict_types=1);

namespace App\Tests\Integration\Entity;

use App\Entity\Warenkorb;
use App\Entity\Warenkorbposition;
use App\Tests\Factory\CustomerFactory;
use App\Tests\Factory\WareFactory;
use App\Tests\Factory\WarenkorbFactory;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class WarenkorbPersistenzTest extends KernelTestCase
{
    public function testWarenkorbMitPositionenIstAusDbLesbar(): void
    {
        $ware = WareFactory::createOne(['preis' => 5000]);
        $korb = WarenkorbFactory::new()->mitWaren($ware)->mitSnapshot(4500)->create();
        $id = $korb->getId();
        $em = $this->em();
        $em->clear();

        $geladen = $em->find(Warenkorb::class, $id);

        self::assertInstanceOf(Warenkorb::class, $geladen);
        self::assertSame(1, $geladen->anzahlPositionen());
        self::assertTrue($geladen->enthaelt($ware->getId()));
        $position = $geladen->getPositionen()->first();
        self::assertInstanceOf(Warenkorbposition::class, $position);
        self::assertSame(4500, $position->getPreisSnapshot());
    }

    public function testJederCustomerHatHoechstensEinenWarenkorb(): void
    {
        $customer = CustomerFactory::createOne();
        WarenkorbFactory::new()->fuer($customer)->create();

        $this->expectException(UniqueConstraintViolationException::class);
        WarenkorbFactory::new()->fuer($customer)->create();
    }

    public function testJedeWareIstJeWarenkorbHoechstensEinmalEnthalten(): void
    {
        $korb = WarenkorbFactory::createOne();
        $ware = WareFactory::createOne();
        $korb->hinzufuegen($ware, 100, new \DateTimeImmutable('2026-01-01'));
        $this->em()->flush();

        $zeile = $this->em()->getConnection()->fetchAssociative(
            'SELECT * FROM warenkorbposition WHERE warenkorb_id = ?',
            [$korb->getId()->toRfc4122()],
        );
        self::assertIsArray($zeile);
        $zeile['id'] = '0198a000-0000-7000-8000-000000000001';

        $this->expectException(UniqueConstraintViolationException::class);
        $this->em()->getConnection()->insert('warenkorbposition', $zeile);
    }

    public function testEntfernteGleichePositionWirdPerOrphanRemovalGeloescht(): void
    {
        $korb = WarenkorbFactory::new()->mitWaren(WareFactory::createOne())->create();
        $position = $korb->getPositionen()->first();
        self::assertNotFalse($position);
        $positionId = $position->getId();

        self::assertTrue($korb->entferne($positionId));
        $this->em()->flush();
        $this->em()->clear();

        self::assertNull($this->em()->find(Warenkorbposition::class, $positionId));
    }

    private function em(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }
}
