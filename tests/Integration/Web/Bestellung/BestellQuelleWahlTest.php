<?php

declare(strict_types=1);

namespace App\Tests\Integration\Web\Bestellung;

use App\Bestellung\CustomerBestellung;
use App\Repository\BestellungRepository;
use App\Tests\Factory\CustomerFactory;
use App\Web\Bestellung\BestellQuelleWahl;
use App\Web\Bestellung\CustomerBestellQuelle;
use App\Web\Bestellung\GastBestellQuelle;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Security\Core\User\InMemoryUser;

final class BestellQuelleWahlTest extends KernelTestCase
{
    public function testOhneAnmeldungGastQuelle(): void
    {
        $security = $this->createStub(Security::class);
        $security->method('getUser')->willReturn(null);

        self::assertInstanceOf(GastBestellQuelle::class, $this->wahl($security)->aktuelle());
    }

    public function testAngemeldeterAdminBekommtGastQuelle(): void
    {
        $security = $this->createStub(Security::class);
        $security->method('getUser')->willReturn(new InMemoryUser('admin', null));

        self::assertInstanceOf(GastBestellQuelle::class, $this->wahl($security)->aktuelle());
    }

    public function testMitCustomerCustomerQuelle(): void
    {
        $security = $this->createStub(Security::class);
        $security->method('getUser')->willReturn(CustomerFactory::createOne());

        self::assertInstanceOf(CustomerBestellQuelle::class, $this->wahl($security)->aktuelle());
    }

    public function testQuelleIstImContainerVerdrahtet(): void
    {
        $wahl = self::getContainer()->get(BestellQuelleWahl::class);

        self::assertInstanceOf(BestellQuelleWahl::class, $wahl);
        self::assertInstanceOf(GastBestellQuelle::class, $wahl->aktuelle());
    }

    private function wahl(Security $security): BestellQuelleWahl
    {
        $c = self::getContainer();

        return new BestellQuelleWahl(
            $security,
            $c->get(GastBestellQuelle::class),
            $c->get(CustomerBestellung::class),
            $c->get(BestellungRepository::class),
            $c->get(ClockInterface::class),
        );
    }
}
