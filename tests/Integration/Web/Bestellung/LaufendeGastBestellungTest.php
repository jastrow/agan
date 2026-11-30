<?php

declare(strict_types=1);

namespace App\Tests\Integration\Web\Bestellung;

use App\Bestellung\GastBestellungSitzung;
use App\Entity\Bestellung;
use App\Repository\BestellungRepository;
use App\Tests\Factory\BestellungFactory;
use App\Tests\Factory\CustomerFactory;
use App\Web\BestehendeSitzung;
use App\Web\Bestellung\BestellZustand;
use App\Web\Bestellung\LaufendeGastBestellung;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Uid\Uuid;

final class LaufendeGastBestellungTest extends KernelTestCase
{
    use ClockSensitiveTrait;

    private Session $session;

    private RequestStack $stack;

    protected function setUp(): void
    {
        self::mockTime('2026-06-15 10:00:00');
    }

    public function testOhneSessionKeineBestellungUndStartetKeineSession(): void
    {
        $lage = $this->lauf(sessionStarten: false)->lage();

        self::assertSame(BestellZustand::Keine, $lage->zustand);
        self::assertNull($lage->bestellung);
        self::assertFalse($this->session->isStarted());
    }

    public function testSessionOhneBestellIdIstKeine(): void
    {
        self::assertSame(BestellZustand::Keine, $this->lauf()->lage()->zustand);
    }

    public function testUnbekannteBestellIdIstKeine(): void
    {
        $lauf = $this->lauf();
        $this->merken(Uuid::v7());

        self::assertSame(BestellZustand::Keine, $lauf->lage()->zustand);
    }

    public function testBestellungEinesCustomersIstFuerGastKeine(): void
    {
        $lauf = $this->lauf();
        $bestellung = BestellungFactory::new()->fuer(CustomerFactory::createOne())->create();
        $this->merken($bestellung->getId());

        self::assertSame(BestellZustand::Keine, $lauf->lage()->zustand);
    }

    public function testLaufendeBestellungIstLaeuft(): void
    {
        $lauf = $this->lauf();
        $bestellung = BestellungFactory::createOne();
        $this->merken($bestellung->getId());

        $lage = $lauf->lage();

        self::assertSame(BestellZustand::Laeuft, $lage->zustand);
        self::assertInstanceOf(Bestellung::class, $lage->bestellung);
        self::assertTrue($lage->bestellung->getId()->equals($bestellung->getId()));
        self::assertTrue($lauf->laeuft());
    }

    public function testNachSechzigMinutenAbgelaufen(): void
    {
        $lauf = $this->lauf();
        $bestellung = BestellungFactory::createOne();
        $this->merken($bestellung->getId());

        self::mockTime('2026-06-15 10:59:59');
        self::assertSame(BestellZustand::Laeuft, $lauf->lage()->zustand);

        self::mockTime('2026-06-15 11:00:00');
        self::assertSame(BestellZustand::Abgelaufen, $lauf->lage()->zustand);
        self::assertFalse($lauf->laeuft());
    }

    public function testAbgebrochenUndAbgeschlossen(): void
    {
        $lauf = $this->lauf();
        $abgebrochen = BestellungFactory::new()->abgebrochen()->create();
        $bestellt = BestellungFactory::new()->bestellt()->create();

        $this->merken($abgebrochen->getId());
        self::assertSame(BestellZustand::Abgebrochen, $lauf->lage()->zustand);
        self::assertFalse($lauf->laeuft());

        $this->merken($bestellt->getId());
        self::assertSame(BestellZustand::Abgeschlossen, $lauf->lage()->zustand);
        self::assertFalse($lauf->laeuft());
    }

    private function merken(Uuid $id): void
    {
        (new GastBestellungSitzung($this->stack))->merken($id);
    }

    private function lauf(bool $sessionStarten = true): LaufendeGastBestellung
    {
        $this->session = new Session(new MockArraySessionStorage());
        if ($sessionStarten) {
            $this->session->start();
        }
        $request = new Request();
        $request->setSession($this->session);
        $this->stack = new RequestStack();
        $this->stack->push($request);
        $c = self::getContainer();

        return new LaufendeGastBestellung(
            sitzung: new BestehendeSitzung($this->stack),
            bestellId: new GastBestellungSitzung($this->stack),
            repository: $c->get(BestellungRepository::class),
            clock: $c->get(ClockInterface::class),
        );
    }
}
