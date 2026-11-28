<?php

declare(strict_types=1);

namespace App\Tests\Integration\Entity;

use App\Bestellung\Bestellstatus;
use App\Entity\Bestellposition;
use App\Entity\Bestellung;
use App\Tests\Factory\BestellungFactory;
use App\Tests\Factory\CustomerFactory;
use App\Tests\Factory\WareFactory;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;

final class BestellungPersistenzTest extends KernelTestCase
{
    use Factories;

    public function testBestellungMitPositionenIstAusDbLesbar(): void
    {
        $customer = CustomerFactory::createOne();
        $ware = WareFactory::createOne(['preis' => 5000]);
        $bestellung = BestellungFactory::new()->fuer($customer)->create();
        $bestellung->positionHinzufuegen($ware, 5000, 4500);
        $em = $this->em();
        $em->flush();
        $id = $bestellung->getId();
        $em->clear();

        $geladen = $em->find(Bestellung::class, $id);

        self::assertInstanceOf(Bestellung::class, $geladen);
        self::assertSame(Bestellstatus::InBestellung, $geladen->getStatus());
        self::assertSame(5000, $geladen->getSumme());
        self::assertEquals($customer->getId(), $geladen->getCustomer()?->getId());
        self::assertCount(1, $geladen->getPositionen());
        $position = $geladen->getPositionen()->first();
        self::assertInstanceOf(Bestellposition::class, $position);
        self::assertSame(5000, $position->getPreis());
        self::assertSame(4500, $position->getWarenkorbPreis());
        self::assertEquals($ware->getId(), $position->getWare()->getId());
    }

    public function testGastbestellungOhneCustomerIstSpeicherbar(): void
    {
        $bestellung = BestellungFactory::createOne();
        $em = $this->em();
        $em->clear();

        $geladen = $em->find(Bestellung::class, $bestellung->getId());

        self::assertInstanceOf(Bestellung::class, $geladen);
        self::assertNull($geladen->getCustomer());
    }

    public function testZweitePositionDerselbenWareJeBestellungVerletztUnique(): void
    {
        $ware = WareFactory::createOne();
        $bestellung = BestellungFactory::createOne();
        $bestellung->positionHinzufuegen($ware, 100, 100);
        $em = $this->em();
        $em->flush();
        // Am Aggregat vorbei, damit der Datenbank-Constraint greift.
        $em->persist(new Bestellposition($bestellung, $ware, 100, 100));

        $this->expectException(UniqueConstraintViolationException::class);
        $em->flush();
    }

    public function testTabelleBestellungHatKeinePersonenspalten(): void
    {
        self::bootKernel();
        $spalten = array_map(
            static fn ($spalte): string => $spalte->getName(),
            $this->em()->getConnection()->createSchemaManager()->introspectTable('bestellung')->getColumns(),
        );

        self::assertEqualsCanonicalizing(
            ['id', 'customer_id', 'status', 'summe', 'erstellt_am', 'laeuft_ab_am', 'abgeschlossen_am'],
            $spalten,
        );
    }

    public function testBestellpositionenWerdenMitDerBestellungGeloescht(): void
    {
        $bestellung = BestellungFactory::createOne();
        $bestellung->positionHinzufuegen(WareFactory::createOne(), 100, 100);
        $em = $this->em();
        $em->flush();
        $id = $bestellung->getId()->toRfc4122();

        $em->getConnection()->executeStatement('DELETE FROM bestellung WHERE id = ?', [$id]);

        self::assertSame(
            0,
            (int) $em->getConnection()->fetchOne('SELECT COUNT(*) FROM bestellposition WHERE bestellung_id = ?', [$id]),
        );
    }

    private function em(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }
}
