<?php

declare(strict_types=1);

namespace App\Tests\Integration\Web\Warenkorb;

use App\Tests\Factory\CustomerFactory;
use App\Warenkorb\CustomerWarenkorb;
use App\Web\Warenkorb\CustomerWarenkorbQuelle;
use App\Web\Warenkorb\GastWarenkorbQuelle;
use App\Web\Warenkorb\WarenkorbQuelleWahl;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Security\Core\User\InMemoryUser;

final class WarenkorbQuelleWahlTest extends KernelTestCase
{
    public function testOhneAnmeldungWirdGastQuelleGewaehlt(): void
    {
        $security = $this->createStub(Security::class);
        $security->method('getUser')->willReturn(null);

        self::assertInstanceOf(GastWarenkorbQuelle::class, $this->wahl($security)->aktuelle());
    }

    public function testAngemeldeterAdminBekommtGastQuelle(): void
    {
        $security = $this->createStub(Security::class);
        $security->method('getUser')->willReturn(new InMemoryUser('admin', null));

        self::assertInstanceOf(GastWarenkorbQuelle::class, $this->wahl($security)->aktuelle());
    }

    public function testAngemeldeterCustomerBekommtCustomerQuelle(): void
    {
        $customer = CustomerFactory::createOne();
        $security = $this->createStub(Security::class);
        $security->method('getUser')->willReturn($customer);

        self::assertInstanceOf(CustomerWarenkorbQuelle::class, $this->wahl($security)->aktuelle());
    }

    public function testQuelleIstImContainerVerdrahtet(): void
    {
        $wahl = self::getContainer()->get(WarenkorbQuelleWahl::class);

        self::assertInstanceOf(WarenkorbQuelleWahl::class, $wahl);
        self::assertInstanceOf(GastWarenkorbQuelle::class, $wahl->aktuelle());
    }

    private function wahl(Security $security): WarenkorbQuelleWahl
    {
        return new WarenkorbQuelleWahl(
            $security,
            self::getContainer()->get(GastWarenkorbQuelle::class),
            self::getContainer()->get(CustomerWarenkorb::class),
        );
    }
}
