<?php

declare(strict_types=1);

namespace App\Tests\Integration\Customer;

use App\Bestellung\Kaeufer;
use App\Customer\AccountDeleter;
use App\Tests\Integration\Bestellung\BestellungServicesTrait;
use App\Entity\Customer;
use App\Tests\Factory\CustomerFactory;
use App\Tests\Factory\WareFactory;
use App\Tests\Factory\WarenkorbFactory;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

final class AccountDeleterTest extends KernelTestCase
{
    use BestellungServicesTrait;
    use ClockSensitiveTrait;

    public function testSoftDeleteLeertWarenkorbAberBehaeltDieZeile(): void
    {
        $customer = CustomerFactory::createOne();
        WarenkorbFactory::new()->fuer($customer)->mitWaren(WareFactory::createOne())->create();

        $this->deleter()->delete($customer);

        self::assertSame(0, $this->zaehle('warenkorbposition', $customer));
        self::assertSame(1, $this->zaehle('warenkorb', $customer));
    }

    public function testFremderWarenkorbBleibtUnberuehrt(): void
    {
        $customer = CustomerFactory::createOne();
        $fremder = CustomerFactory::createOne();
        WarenkorbFactory::new()->fuer($customer)->mitWaren(WareFactory::createOne())->create();
        WarenkorbFactory::new()->fuer($fremder)->mitWaren(WareFactory::createOne())->create();

        $this->deleter()->delete($customer);

        self::assertSame(1, $this->zaehle('warenkorbposition', $fremder));
    }

    public function testSoftDeleteBrichtLaufendeBestellungAbUndGibtSperrenFrei(): void
    {
        self::mockTime('2026-06-15 10:00:00');
        $customer = CustomerFactory::createOne();
        $ware = WareFactory::createOne();
        $bestellung = $this->starten(Kaeufer::customer($customer), $ware);

        $this->deleter()->delete($customer);

        self::assertSame('abgebrochen', $this->bestellungZeile($bestellung)['status']);
        self::assertNull($this->wareZeile($ware)['locked_by']);
        self::assertNull($this->wareZeile($ware)['locked_until']);
    }

    public function testSoftDeleteLaesstAbgeschlosseneBestellungenUnveraendert(): void
    {
        self::mockTime('2026-06-15 10:00:00');
        $customer = CustomerFactory::createOne();
        $ware = WareFactory::createOne();
        $bestellung = $this->starten(Kaeufer::customer($customer), $ware);
        $this->abschliesser()->abschliessen(Kaeufer::customer($customer), $bestellung->getId());

        $this->deleter()->delete($customer);

        self::assertSame('bestellt', $this->bestellungZeile($bestellung)['status']);
        self::assertTrue($this->wareZeile($ware)['verkauft']);
    }

    public function testSoftDeleteBeruehrtFremdeLaufendeBestellungNicht(): void
    {
        self::mockTime('2026-06-15 10:00:00');
        $customer = CustomerFactory::createOne();
        $fremder = CustomerFactory::createOne();
        $bestellung = $this->starten(Kaeufer::customer($fremder), WareFactory::createOne());

        $this->deleter()->delete($customer);

        self::assertSame('in_bestellung', $this->bestellungZeile($bestellung)['status']);
    }

    private function deleter(): AccountDeleter
    {
        return self::getContainer()->get(AccountDeleter::class);
    }

    private function zaehle(string $tabelle, Customer $customer): int
    {
        $connection = self::getContainer()->get(Connection::class);
        $sql = $tabelle === 'warenkorb'
            ? 'SELECT COUNT(*) FROM warenkorb WHERE customer_id = ?'
            : 'SELECT COUNT(*) FROM warenkorbposition p JOIN warenkorb k ON k.id = p.warenkorb_id '
                . 'WHERE k.customer_id = ?';

        return (int) $connection->fetchOne($sql, [$customer->getId()->toRfc4122()]);
    }
}
