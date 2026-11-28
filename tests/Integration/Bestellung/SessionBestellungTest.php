<?php

declare(strict_types=1);

namespace App\Tests\Integration\Bestellung;

use App\Bestellung\Bestellstatus;
use App\Bestellung\Exception\BestellungNichtGefunden;
use App\Bestellung\Exception\WarenkorbLeer;
use App\Bestellung\GastBestellungSitzung;
use App\Bestellung\Kaeufer;
use App\Bestellung\SessionBestellung;
use App\Entity\Customer;
use App\Repository\WareRepository;
use App\Tests\Factory\CustomerFactory;
use App\Tests\Factory\WareFactory;
use App\Warenkorb\Ansicht\AnsichtBauer;
use App\Warenkorb\HinzufuegenRegel;
use App\Warenkorb\SessionWarenkorb;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Uid\Uuid;

final class SessionBestellungTest extends KernelTestCase
{
    use BestellungServicesTrait;
    use ClockSensitiveTrait;

    protected function setUp(): void
    {
        self::mockTime('2026-06-15 10:00:00');
    }

    public function testStartOhneKontoMerktBestellIdUndLegtKeinenCustomerAn(): void
    {
        $ware = WareFactory::createOne(['preis' => 1000]);
        $session = $this->neueSession();
        $this->korb($session)->hinzufuegen($ware->getId());
        $customersVorher = $this->em()->getRepository(Customer::class)->count([]);

        $bestellung = $this->bestellung($session)->starten();

        self::assertNull($bestellung->getCustomer());
        self::assertSame($bestellung->getId()->toRfc4122(), $session->get('bestellung'));
        self::assertSame('in_bestellung', $this->bestellungZeile($bestellung)['status']);
        self::assertSame($bestellung->getId()->toRfc4122(), $this->wareZeile($ware)['locked_by']);
        self::assertSame($customersVorher, $this->em()->getRepository(Customer::class)->count([]));
    }

    public function testAbschlussEntferntBestelltePositionenUndVergisstBestellId(): void
    {
        $a = WareFactory::createOne();
        $b = WareFactory::createOne();
        $session = $this->neueSession();
        $korb = $this->korb($session);
        $korb->hinzufuegen($a->getId());
        $service = $this->bestellung($session);
        $bestellung = $service->starten();
        // Nach dem Start kommt eine weitere Ware in den Session-Warenkorb; sie gehört nicht zur Bestellung.
        $korb->hinzufuegen($b->getId());

        $service->abschliessen($bestellung->getId());

        self::assertSame(Bestellstatus::Bestellt, $bestellung->getStatus());
        self::assertTrue($this->wareZeile($a)['verkauft']);
        $ids = array_map(static fn ($p) => $p->wareId->toRfc4122(), $korb->positionen());
        self::assertSame([$b->getId()->toRfc4122()], $ids);
        self::assertFalse($session->has('bestellung'));
    }

    public function testAndereSessionKannNichtAbschliessenOderAbbrechen(): void
    {
        $ware = WareFactory::createOne();
        $eigene = $this->neueSession();
        $this->korb($eigene)->hinzufuegen($ware->getId());
        $bestellung = $this->bestellung($eigene)->starten();
        $fremde = $this->neueSession();

        foreach (
            [
            fn () => $this->bestellung($fremde)->abschliessen($bestellung->getId()),
            fn () => $this->bestellung($fremde)->abbrechen($bestellung->getId()),
            fn () => $this->bestellung($this->neueSession())->abschliessen($bestellung->getId()),
            ] as $aktion
        ) {
            try {
                $aktion();
                self::fail('BestellungNichtGefunden erwartet');
            } catch (BestellungNichtGefunden) {
                $this->addToAssertionCount(1);
            }
        }
        self::assertSame('in_bestellung', $this->bestellungZeile($bestellung)['status']);
    }

    public function testCustomerBestellungIstPerGastSessionNichtErreichbar(): void
    {
        $customer = CustomerFactory::createOne();
        $bestellung = $this->starten(Kaeufer::customer($customer), WareFactory::createOne());
        $session = $this->neueSession();
        $session->set('bestellung', $bestellung->getId()->toRfc4122());

        $this->expectException(BestellungNichtGefunden::class);

        $this->bestellung($session)->abschliessen($bestellung->getId());
    }

    public function testNeustartInDerselbenSessionBrichtAlteBestellungAb(): void
    {
        $ware = WareFactory::createOne();
        $session = $this->neueSession();
        $this->korb($session)->hinzufuegen($ware->getId());
        $service = $this->bestellung($session);
        $alte = $service->starten();

        $neue = $service->starten();

        self::assertNotSame($alte->getId()->toRfc4122(), $neue->getId()->toRfc4122());
        self::assertSame('abgebrochen', $this->bestellungZeile($alte)['status']);
        self::assertSame($neue->getId()->toRfc4122(), $session->get('bestellung'));
        self::assertSame($neue->getId()->toRfc4122(), $this->wareZeile($ware)['locked_by']);
    }

    public function testAbbrechenGibtWarenFreiUndVergisstBestellId(): void
    {
        $ware = WareFactory::createOne();
        $session = $this->neueSession();
        $korb = $this->korb($session);
        $korb->hinzufuegen($ware->getId());
        $service = $this->bestellung($session);
        $bestellung = $service->starten();

        $service->abbrechen($bestellung->getId());

        self::assertSame('abgebrochen', $this->bestellungZeile($bestellung)['status']);
        self::assertNull($this->wareZeile($ware)['locked_by']);
        self::assertFalse($session->has('bestellung'));
        self::assertCount(1, $korb->positionen());
    }

    public function testLeererSessionWarenkorbWirdAbgelehnt(): void
    {
        $session = $this->neueSession();

        $this->expectException(WarenkorbLeer::class);

        $this->bestellung($session)->starten();
    }

    public function testKaputterSessionWertErgibtKeineBestellId(): void
    {
        $session = $this->neueSession();
        $sitzung = $this->sitzung($session);
        self::assertNull($sitzung->id());

        foreach ([42, 'kein-uuid', ['x'], null] as $kaputt) {
            $session->set('bestellung', $kaputt);
            self::assertNull($sitzung->id());
        }

        $id = Uuid::v7();
        $sitzung->merken($id);
        self::assertTrue($id->equals($sitzung->id()));
        $sitzung->vergessen();
        self::assertNull($sitzung->id());
    }

    private function neueSession(): Session
    {
        return new Session(new MockArraySessionStorage());
    }

    private function stack(Session $session): RequestStack
    {
        $request = new Request();
        $request->setSession($session);
        $stack = new RequestStack();
        $stack->push($request);

        return $stack;
    }

    private function sitzung(Session $session): GastBestellungSitzung
    {
        return new GastBestellungSitzung($this->stack($session));
    }

    private function korb(Session $session): SessionWarenkorb
    {
        $c = self::getContainer();

        return new SessionWarenkorb(
            $this->stack($session),
            $c->get(WareRepository::class),
            $c->get(HinzufuegenRegel::class),
            $c->get(ClockInterface::class),
            $c->get(AnsichtBauer::class),
            $this->sitzung($session),
        );
    }

    private function bestellung(Session $session): SessionBestellung
    {
        return new SessionBestellung(
            $this->sitzung($session),
            $this->korb($session),
            $this->starter(),
            $this->abschliesser(),
            $this->abbrecher(),
        );
    }
}
