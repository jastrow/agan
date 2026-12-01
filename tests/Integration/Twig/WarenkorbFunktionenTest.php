<?php

declare(strict_types=1);

namespace App\Tests\Integration\Twig;

use App\Bestellung\GastBestellungSitzung;
use App\Bestellung\BestellungAbbrechen;
use App\Bestellung\BestellungAbschliessen;
use App\Bestellung\BestellungStarten;
use App\Bestellung\CustomerBestellung;
use App\Bestellung\SessionBestellung;
use App\Web\Bestellung\BestellQuelleWahl;
use App\Web\Bestellung\GastBestellQuelle;
use App\Repository\WareRepository;
use App\Tests\Factory\WareFactory;
use App\Twig\WarenkorbFunktionen;
use App\Warenkorb\Ansicht\AnsichtBauer;
use App\Warenkorb\HinzufuegenRegel;
use App\Warenkorb\SessionWarenkorb;
use App\Repository\BestellungRepository;
use App\Warenkorb\CustomerWarenkorb;
use App\Web\BestehendeSitzung;
use App\Web\Bestellung\LaufendeGastBestellung;
use App\Web\Warenkorb\GastWarenkorbQuelle;
use App\Web\Warenkorb\WarenkorbAktionen;
use App\Web\Warenkorb\WarenkorbQuelleWahl;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Bundle\SecurityBundle\Security;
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

        $security = $this->createStub(Security::class);
        $security->method('getUser')->willReturn(null);

        $bestellSitzung = new GastBestellungSitzung($stack);
        $bestellQuelleWahl = new BestellQuelleWahl(
            $security,
            new GastBestellQuelle(
                $laufende,
                $bestellSitzung,
                new SessionBestellung(
                    $bestellSitzung,
                    $this->korb($stack),
                    $c->get(BestellungStarten::class),
                    $c->get(BestellungAbschliessen::class),
                    $c->get(BestellungAbbrechen::class),
                ),
            ),
            $c->get(CustomerBestellung::class),
            $c->get(BestellungRepository::class),
            $c->get(ClockInterface::class),
        );

        return new WarenkorbFunktionen(
            new WarenkorbAktionen(
                new WarenkorbQuelleWahl(
                    $security,
                    new GastWarenkorbQuelle($this->korb($stack), new BestehendeSitzung($stack)),
                    self::getContainer()->get(CustomerWarenkorb::class),
                ),
                $c->get(WareRepository::class),
                $bestellQuelleWahl,
            ),
            $bestellQuelleWahl,
        );
    }
}
