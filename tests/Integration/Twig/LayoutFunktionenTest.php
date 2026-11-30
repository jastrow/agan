<?php

declare(strict_types=1);

namespace App\Tests\Integration\Twig;

use App\Entity\Bestellung;
use App\Tests\Factory\WareFactory;
use App\Twig\LayoutFunktionen;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

final class LayoutFunktionenTest extends KernelTestCase
{
    public function testFlashMeldungenOhneSessionLiefertLeerOhneSessionZuStarten(): void
    {
        $stack = new RequestStack();
        $stack->push(new Request());

        self::assertSame([], (new LayoutFunktionen($stack, new MockClock()))->flashMeldungen());
    }

    public function testFlashMeldungenOhneRequestLiefertLeer(): void
    {
        self::assertSame([], (new LayoutFunktionen(new RequestStack(), new MockClock()))->flashMeldungen());
    }

    public function testFlashMeldungenMitSessionLiefertInhaltUndLeertFlashBag(): void
    {
        $session = new Session(new MockArraySessionStorage());
        $session->getFlashBag()->add('success', 'Gespeichert');
        $session->getFlashBag()->add('danger', 'Fehler');
        $request = new Request();
        $request->setSession($session);
        $stack = new RequestStack();
        $stack->push($request);
        $funktionen = new LayoutFunktionen($stack, new MockClock());

        self::assertSame(['success' => ['Gespeichert'], 'danger' => ['Fehler']], $funktionen->flashMeldungen());
        self::assertSame([], $funktionen->flashMeldungen());
    }

    public function testFlashMeldungenIgnoriertNichtStringWerte(): void
    {
        $session = new Session(new MockArraySessionStorage());
        $session->getFlashBag()->add('info', 'Text');
        $session->getFlashBag()->add('bestellung_bestaetigung', ['summe' => 1]);
        $request = new Request();
        $request->setSession($session);
        $stack = new RequestStack();
        $stack->push($request);

        self::assertSame(['info' => ['Text']], (new LayoutFunktionen($stack, new MockClock()))->flashMeldungen());
    }

    public function testWareReserviertIstWahrBisZumAblaufzeitpunkt(): void
    {
        $clock = new MockClock('2026-06-15 10:00:00');
        $funktionen = new LayoutFunktionen(new RequestStack(), $clock);
        $ware = WareFactory::createOne();
        $ware->sperren(new Bestellung(null, $clock->now()), new \DateTimeImmutable('2026-06-15 10:05:00'));

        self::assertTrue($funktionen->wareReserviert($ware));

        $clock->sleep(300);
        self::assertFalse($funktionen->wareReserviert($ware));
    }

    public function testWareReserviertIstFalschOhneSperre(): void
    {
        $funktionen = new LayoutFunktionen(new RequestStack(), new MockClock());

        self::assertFalse($funktionen->wareReserviert(WareFactory::createOne()));
    }

    public function testWarenkorbAblehnungenLiefertStrukturierteListeUndLaesstFlashMeldungenUnberuehrt(): void
    {
        $session = new Session(new MockArraySessionStorage());
        $session->getFlashBag()->add('info', 'Text');
        $session->getFlashBag()->add('warenkorb_uebernahme_abgelehnt', [['wareId' => 'abc', 'grund' => 'verkauft']]);
        $request = new Request();
        $request->setSession($session);
        $stack = new RequestStack();
        $stack->push($request);
        $funktionen = new LayoutFunktionen($stack, new MockClock());

        // Reihenfolge im Layout: Meldungen zuerst – die Ablehnungen dürfen dabei nicht verloren gehen.
        self::assertSame(['info' => ['Text']], $funktionen->flashMeldungen());
        self::assertSame([['wareId' => 'abc', 'grund' => 'verkauft']], $funktionen->warenkorbAblehnungen());
        self::assertSame([], $funktionen->warenkorbAblehnungen());
    }

    public function testWarenkorbAblehnungenOhneSessionLiefertLeer(): void
    {
        $stack = new RequestStack();
        $stack->push(new Request());

        self::assertSame([], (new LayoutFunktionen($stack, new MockClock()))->warenkorbAblehnungen());
    }
}
