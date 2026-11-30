<?php

declare(strict_types=1);

namespace App\Tests\Integration\Twig;

use App\Bestellung\GastBestellungSitzung;
use App\Repository\WareRepository;
use App\Tests\Factory\WareFactory;
use App\Twig\WarenkorbFunktionen;
use App\Warenkorb\Ansicht\AnsichtBauer;
use App\Warenkorb\HinzufuegenRegel;
use App\Warenkorb\SessionWarenkorb;
use App\Repository\BestellungRepository;
use App\Web\BestehendeSitzung;
use App\Web\Bestellung\LaufendeGastBestellung;
use App\Web\Warenkorb\WarenkorbAktionen;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

final class WarenkorbFunktionenTest extends KernelTestCase
{
    public function testOhneSessionNullUndStartetKeineSession(): void
    {
        $session = new Session(new MockArraySessionStorage());
        $request = new Request();
        $request->setSession($session);
        $stack = new RequestStack();
        $stack->push($request);

        self::assertSame(0, $this->funktionen($stack)->warenkorbAnzahl());
        self::assertFalse($session->isStarted());
    }

    public function testOhneRequestNull(): void
    {
        self::assertSame(0, $this->funktionen(new RequestStack())->warenkorbAnzahl());
    }

    public function testZaehltPositionen(): void
    {
        $session = new Session(new MockArraySessionStorage());
        $session->start();
        $request = new Request();
        $request->setSession($session);
        $stack = new RequestStack();
        $stack->push($request);
        $this->korb($stack)->hinzufuegen(WareFactory::createOne()->getId());
        $this->korb($stack)->hinzufuegen(WareFactory::createOne()->getId());

        self::assertSame(2, $this->funktionen($stack)->warenkorbAnzahl());
    }

    private function korb(RequestStack $stack): SessionWarenkorb
    {
        $c = self::getContainer();
        return new SessionWarenkorb(
            $stack,
            $c->get(WareRepository::class),
            $c->get(HinzufuegenRegel::class),
            $c->get(ClockInterface::class),
            $c->get(AnsichtBauer::class),
            new GastBestellungSitzung($stack),
        );
    }

    private function funktionen(RequestStack $stack): WarenkorbFunktionen
    {
        $c = self::getContainer();

        $laufende = new LaufendeGastBestellung(
            new BestehendeSitzung($stack),
            new GastBestellungSitzung($stack),
            $c->get(BestellungRepository::class),
            $c->get(ClockInterface::class),
        );

        return new WarenkorbFunktionen(
            new WarenkorbAktionen(
                $this->korb($stack),
                new BestehendeSitzung($stack),
                $c->get(WareRepository::class),
                $laufende,
            ),
            $laufende,
        );
    }
}
