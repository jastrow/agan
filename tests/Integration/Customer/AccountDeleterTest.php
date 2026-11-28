<?php

declare(strict_types=1);

namespace App\Tests\Integration\Customer;

use App\Customer\AccountDeleter;
use App\Entity\Customer;
use App\Tests\Factory\CustomerFactory;
use App\Tests\Factory\WareFactory;
use App\Tests\Factory\WarenkorbFactory;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class AccountDeleterTest extends KernelTestCase
{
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
