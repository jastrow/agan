<?php

declare(strict_types=1);

namespace App\Tests\Integration\Web\Bestellung;

use App\Bestellung\BestellDrosselung;
use App\Bestellung\CustomerBestellung;
use App\Entity\Customer;
use App\Repository\BestellungRepository;
use App\Tests\Factory\BestellungFactory;
use App\Tests\Factory\CustomerFactory;
use App\Web\Bestellung\BestellZustand;
use App\Web\Bestellung\CustomerBestellQuelle;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\HttpFoundation\Request;

final class CustomerBestellQuelleTest extends KernelTestCase
{
    use ClockSensitiveTrait;

    protected function setUp(): void
    {
        self::mockTime('2026-06-15 10:00:00');
    }

    public function testLageOhneLaufendeBestellungIstKeine(): void
    {
        $customer = CustomerFactory::createOne();
        BestellungFactory::new()->fuer($customer)->abgebrochen()->create();

        $quelle = $this->quelle($customer);

        self::assertSame(BestellZustand::Keine, $quelle->lage()->zustand);
        self::assertNull($quelle->laufendeId());
        self::assertFalse($quelle->laeuft());
    }

    public function testLageMitLaufenderBestellungLaeuft(): void
    {
        $customer = CustomerFactory::createOne();
        $bestellung = BestellungFactory::new()->fuer($customer)->create();

        $quelle = $this->quelle($customer);
        $lage = $quelle->lage();

        self::assertSame(BestellZustand::Laeuft, $lage->zustand);
        self::assertNotNull($lage->bestellung);
        self::assertTrue($lage->bestellung->getId()->equals($bestellung->getId()));
        self::assertTrue($quelle->laeuft());
        self::assertNotNull($quelle->laufendeId());
        self::assertTrue($quelle->laufendeId()->equals($bestellung->getId()));
    }

    public function testLageNachAblaufIstAbgelaufen(): void
    {
        $customer = CustomerFactory::createOne();
        BestellungFactory::new()->fuer($customer)->create();
        $quelle = $this->quelle($customer);

        self::mockTime('2026-06-15 11:00:00');

        self::assertSame(BestellZustand::Abgelaufen, $quelle->lage()->zustand);
        self::assertFalse($quelle->laeuft());
    }

    public function testFremdeLaufendeBestellungIstKeine(): void
    {
        BestellungFactory::new()->fuer(CustomerFactory::createOne())->create();

        self::assertSame(BestellZustand::Keine, $this->quelle(CustomerFactory::createOne())->lage()->zustand);
    }

    public function testDrosselSchluesselIstCustomerSchluessel(): void
    {
        $customer = CustomerFactory::createOne();
        $request = Request::create('/bestellung/starten', 'POST', server: ['REMOTE_ADDR' => '203.0.113.7']);

        self::assertSame(
            BestellDrosselung::schluesselFuerCustomer($customer),
            $this->quelle($customer)->drosselSchluessel($request),
        );
    }

    private function quelle(Customer $customer): CustomerBestellQuelle
    {
        $c = self::getContainer();

        return new CustomerBestellQuelle(
            $c->get(CustomerBestellung::class),
            $c->get(BestellungRepository::class),
            $c->get(ClockInterface::class),
            $customer,
        );
    }
}
