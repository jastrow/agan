<?php

declare(strict_types=1);

namespace App\Tests\Integration\Web\Warenkorb;

use App\Bestellung\GastBestellungSitzung;
use App\Bestellung\BestellungAbbrechen;
use App\Bestellung\BestellungAbschliessen;
use App\Bestellung\BestellungStarten;
use App\Bestellung\CustomerBestellung;
use App\Bestellung\SessionBestellung;
use App\Web\Bestellung\BestellQuelleWahl;
use App\Web\Bestellung\GastBestellQuelle;
use App\Repository\Seite;
use App\Repository\WareRepository;
use App\Tests\Factory\BestellungFactory;
use App\Tests\Factory\VersionFactory;
use App\Tests\Factory\WareFactory;
use App\Warenkorb\Ansicht\AnsichtBauer;
use App\Warenkorb\CustomerWarenkorb;
use App\Warenkorb\HinzufuegenRegel;
use App\Warenkorb\SessionWarenkorb;
use App\Web\BestehendeSitzung;
use App\Repository\BestellungRepository;
use App\Web\Bestellung\LaufendeGastBestellung;
use App\Web\Seitenwahl;
use App\Web\Warenkorb\GastWarenkorbQuelle;
use App\Web\Warenkorb\WarenkorbAktionen;
use App\Web\Warenkorb\WarenkorbMeldung;
use App\Web\Warenkorb\WarenkorbQuelleWahl;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Uid\Uuid;

final class WarenkorbAktionenTest extends KernelTestCase
{
    use ClockSensitiveTrait;

    private Session $session;

    private RequestStack $stack;

    public function testNeueWareWirdHinzugefuegt(): void
    {
        $ware = WareFactory::createOne();

        $meldung = $this->aktionen()->hinzufuegen($ware->getId());

        self::assertSame(WarenkorbMeldung::Hinzugefuegt, $meldung);
        self::assertSame(1, $this->aktionen()->anzahl());
    }

    public function testDoppeltErgibtBereitsVorhandenOhneZweitePosition(): void
    {
        $ware = WareFactory::createOne();
        $this->aktionen()->hinzufuegen($ware->getId());

        $meldung = $this->aktionen()->hinzufuegen($ware->getId());

        self::assertSame(WarenkorbMeldung::BereitsVorhanden, $meldung);
        self::assertSame(1, $this->aktionen()->anzahl());
    }

    public function testVerkaufteWareIstNichtVerfuegbar(): void
    {
        $ware = WareFactory::new()->verkauft()->create();

        self::assertSame(WarenkorbMeldung::NichtVerfuegbar, $this->aktionen()->hinzufuegen($ware->getId()));
        self::assertSame(0, $this->aktionen()->anzahl());
    }

    public function testGeloeschteWareIstNichtVerfuegbar(): void
    {
        $ware = WareFactory::new()->geloescht()->create();

        self::assertSame(WarenkorbMeldung::NichtVerfuegbar, $this->aktionen()->hinzufuegen($ware->getId()));
    }

    public function testUnbekannteWareIstNichtVerfuegbar(): void
    {
        self::assertSame(WarenkorbMeldung::NichtVerfuegbar, $this->aktionen()->hinzufuegen(Uuid::v7()));
    }

    public function testVollerWarenkorbMeldetVoll(): void
    {
        foreach (WareFactory::createMany(50) as $ware) {
            $this->aktionen()->hinzufuegen($ware->getId());
        }

        $meldung = $this->aktionen()->hinzufuegen(WareFactory::createOne()->getId());

        self::assertSame(WarenkorbMeldung::Voll, $meldung);
        self::assertSame(50, $this->aktionen()->anzahl());
    }

    public function testAnzahlOhneSessionIstNullUndStartetKeineSession(): void
    {
        $aktionen = $this->aktionen(sessionStarten: false);

        self::assertSame(0, $aktionen->anzahl());
        self::assertFalse($this->session->isStarted());
    }

    public function testAnzeigenOhneSessionIstLeerOhneSessionStart(): void
    {
        $ansicht = $this->aktionen(sessionStarten: false)->anzeigen();

        self::assertSame([], $ansicht->positionen);
        self::assertSame(0, $ansicht->summe);
        self::assertFalse($this->session->isStarted());
    }

    public function testEntfernenUnbekannteWareMeldetNichtImWarenkorb(): void
    {
        self::assertSame(WarenkorbMeldung::NichtImWarenkorb, $this->aktionen()->entfernen(Uuid::v7()));
    }

    public function testEntfernenUndLeeren(): void
    {
        $a = WareFactory::createOne();
        $b = WareFactory::createOne();
        $aktionen = $this->aktionen();
        $aktionen->hinzufuegen($a->getId());
        $aktionen->hinzufuegen($b->getId());

        self::assertSame(WarenkorbMeldung::Entfernt, $aktionen->entfernen($a->getId()));
        self::assertSame(1, $aktionen->anzahl());
        self::assertSame(WarenkorbMeldung::Geleert, $aktionen->leeren());
        self::assertSame(0, $aktionen->anzahl());
    }

    public function testAlternativenNurGleicheVersionPreisAufsteigendOhneAktuelleUndKorb(): void
    {
        $version = VersionFactory::createOne();
        $aktuell = WareFactory::createOne(['version' => $version, 'preis' => 5000]);
        $imKorb = WareFactory::createOne(['version' => $version, 'preis' => 6000]);
        $teuer = WareFactory::createOne(['version' => $version, 'preis' => 9000]);
        $guenstig = WareFactory::createOne(['version' => $version, 'preis' => 1000]);
        $gesperrt = WareFactory::new()->gesperrt()->create(['version' => $version, 'preis' => 4000]);
        WareFactory::createOne(['preis' => 10]);
        WareFactory::new()->verkauft()->create(['version' => $version, 'preis' => 20]);
        $aktionen = $this->aktionen();
        $aktionen->hinzufuegen($aktuell->getId());
        $aktionen->hinzufuegen($imKorb->getId());

        $seite = $aktionen->alternativen($aktuell->getId(), new Seitenwahl(1));

        self::assertInstanceOf(Seite::class, $seite);
        self::assertSame(
            [$guenstig->getId()->toRfc4122(), $gesperrt->getId()->toRfc4122(), $teuer->getId()->toRfc4122()],
            array_map(static fn ($w): string => $w->getId()->toRfc4122(), $seite->items),
        );
        self::assertSame(5, $seite->total);
    }

    public function testAlternativenWareNichtImKorbOderOhneSessionIstNull(): void
    {
        $ware = WareFactory::createOne();

        self::assertNull($this->aktionen()->alternativen($ware->getId(), new Seitenwahl(1)));
        self::assertNull($this->aktionen()->alternativen(Uuid::v7(), new Seitenwahl(1)));
    }

    public function testAlternativenOhneSessionIstNull(): void
    {
        $ware = WareFactory::createOne();

        self::assertNull($this->aktionen(sessionStarten: false)->alternativen($ware->getId(), new Seitenwahl(1)));
    }

    public function testTauschenErsetztPositionAmEnde(): void
    {
        $version = VersionFactory::createOne();
        $alt = WareFactory::createOne(['version' => $version]);
        $andere = WareFactory::createOne();
        $neu = WareFactory::createOne(['version' => $version]);
        $aktionen = $this->aktionen();
        $aktionen->hinzufuegen($alt->getId());
        $aktionen->hinzufuegen($andere->getId());

        self::assertSame(WarenkorbMeldung::Getauscht, $aktionen->tauschen($alt->getId(), $neu->getId()));

        self::assertSame([$andere->getId()->toRfc4122(), $neu->getId()->toRfc4122()], $this->korbIds($aktionen));
    }

    public function testTauschenSchreibtPreisSnapshotDerNeuenWare(): void
    {
        $version = VersionFactory::createOne();
        $alt = WareFactory::createOne(['version' => $version, 'preis' => 1000]);
        $neu = WareFactory::createOne(['version' => $version, 'preis' => 4321]);
        $aktionen = $this->aktionen();
        $aktionen->hinzufuegen($alt->getId());

        $aktionen->tauschen($alt->getId(), $neu->getId());

        $positionen = $aktionen->anzeigen()->positionen;
        self::assertCount(1, $positionen);
        self::assertTrue($positionen[0]->wareId->equals($neu->getId()));
        self::assertSame(4321, $positionen[0]->preisSnapshot);
    }

    public function testTauschenFremdeVersionBleibtUnveraendert(): void
    {
        $alt = WareFactory::createOne();
        $neu = WareFactory::createOne();
        $aktionen = $this->aktionen();
        $aktionen->hinzufuegen($alt->getId());

        self::assertSame(WarenkorbMeldung::FremdeVersion, $aktionen->tauschen($alt->getId(), $neu->getId()));
        self::assertSame([$alt->getId()->toRfc4122()], $this->korbIds($aktionen));
    }

    public function testTauschenImVollenWarenkorbMeldetTauschenVoll(): void
    {
        $version = VersionFactory::createOne();
        $alt = WareFactory::createOne(['version' => $version]);
        $neu = WareFactory::createOne(['version' => $version]);
        $aktionen = $this->aktionen();
        $aktionen->hinzufuegen($alt->getId());
        foreach (WareFactory::createMany(49) as $ware) {
            $aktionen->hinzufuegen($ware->getId());
        }

        self::assertSame(WarenkorbMeldung::TauschenVoll, $aktionen->tauschen($alt->getId(), $neu->getId()));
        self::assertSame(50, $aktionen->anzahl());
        self::assertContains($alt->getId()->toRfc4122(), $this->korbIds($aktionen));
    }

    public function testTauschenGegenVerkaufteWareBleibtUnveraendert(): void
    {
        $version = VersionFactory::createOne();
        $alt = WareFactory::createOne(['version' => $version]);
        $neu = WareFactory::new()->verkauft()->create(['version' => $version]);
        $aktionen = $this->aktionen();
        $aktionen->hinzufuegen($alt->getId());

        self::assertSame(WarenkorbMeldung::NichtVerfuegbar, $aktionen->tauschen($alt->getId(), $neu->getId()));
        self::assertSame([$alt->getId()->toRfc4122()], $this->korbIds($aktionen));
    }

    public function testTauschenGegenUnbekannteWareIstNichtVerfuegbar(): void
    {
        $alt = WareFactory::createOne();
        $aktionen = $this->aktionen();
        $aktionen->hinzufuegen($alt->getId());

        self::assertSame(WarenkorbMeldung::NichtVerfuegbar, $aktionen->tauschen($alt->getId(), Uuid::v7()));
        self::assertSame(1, $aktionen->anzahl());
    }

    public function testTauschenAltNichtImKorb(): void
    {
        $version = VersionFactory::createOne();
        $alt = WareFactory::createOne(['version' => $version]);
        $neu = WareFactory::createOne(['version' => $version]);

        self::assertSame(WarenkorbMeldung::NichtImWarenkorb, $this->aktionen()->tauschen($alt->getId(), $neu->getId()));
        self::assertSame(0, $this->aktionen()->anzahl());
    }

    public function testTauschenGegenBereitsEnthalteneWareBleibtUnveraendert(): void
    {
        $version = VersionFactory::createOne();
        $alt = WareFactory::createOne(['version' => $version]);
        $neu = WareFactory::createOne(['version' => $version]);
        $aktionen = $this->aktionen();
        $aktionen->hinzufuegen($alt->getId());
        $aktionen->hinzufuegen($neu->getId());

        self::assertSame(WarenkorbMeldung::BereitsVorhanden, $aktionen->tauschen($alt->getId(), $neu->getId()));
        self::assertSame(WarenkorbMeldung::BereitsVorhanden, $aktionen->tauschen($alt->getId(), $alt->getId()));
        self::assertSame(2, $aktionen->anzahl());
    }

    public function testLaufendeBestellungSperrtAlleVierAenderungenUndLaesstPositionenUnveraendert(): void
    {
        self::mockTime('2026-06-15 10:00:00');
        $version = VersionFactory::createOne();
        $alt = WareFactory::createOne(['version' => $version]);
        $neu = WareFactory::createOne(['version' => $version]);
        $weitere = WareFactory::createOne();
        $aktionen = $this->aktionen();
        $aktionen->hinzufuegen($alt->getId());
        $this->bestellungLaeuft();

        self::assertSame(WarenkorbMeldung::Gesperrt, $aktionen->hinzufuegen($weitere->getId()));
        self::assertSame(WarenkorbMeldung::Gesperrt, $aktionen->entfernen($alt->getId()));
        self::assertSame(WarenkorbMeldung::Gesperrt, $aktionen->tauschen($alt->getId(), $neu->getId()));
        self::assertSame(WarenkorbMeldung::Gesperrt, $aktionen->leeren());

        self::assertSame([$alt->getId()->toRfc4122()], $this->korbIds($aktionen));
    }

    public function testNachAblaufDerBestellungIstWarenkorbWiederAenderbar(): void
    {
        self::mockTime('2026-06-15 10:00:00');
        $ware = WareFactory::createOne();
        $aktionen = $this->aktionen();
        $this->bestellungLaeuft();
        self::assertSame(WarenkorbMeldung::Gesperrt, $aktionen->hinzufuegen($ware->getId()));

        self::mockTime('2026-06-15 11:00:00');

        self::assertSame(WarenkorbMeldung::Hinzugefuegt, $aktionen->hinzufuegen($ware->getId()));
        self::assertSame(WarenkorbMeldung::Geleert, $aktionen->leeren());
    }

    public function testGesperrtHatWarnungstypUndText(): void
    {
        self::assertSame('warning', WarenkorbMeldung::Gesperrt->typ());
        self::assertSame(
            'Der Warenkorb ist gesperrt, solange eine Bestellung läuft.',
            WarenkorbMeldung::Gesperrt->text(),
        );
    }

    private function bestellungLaeuft(): void
    {
        $this->aktionen();
        $bestellung = BestellungFactory::createOne();
        (new GastBestellungSitzung($this->stack))->merken($bestellung->getId());
    }

    /**
     * @return list<string>
     */
    private function korbIds(WarenkorbAktionen $aktionen): array
    {
        return array_map(
            static fn ($p): string => $p->wareId->toRfc4122(),
            $aktionen->anzeigen()->positionen,
        );
    }

    private function aktionen(bool $sessionStarten = true): WarenkorbAktionen
    {
        if (!isset($this->session)) {
            $this->session = new Session(new MockArraySessionStorage());
            if ($sessionStarten) {
                $this->session->start();
            }
            $request = new Request();
            $request->setSession($this->session);
            $this->stack = new RequestStack();
            $this->stack->push($request);
        }
        $c = self::getContainer();
        $repository = $c->get(WareRepository::class);
        $korb = new SessionWarenkorb(
            $this->stack,
            $repository,
            $c->get(HinzufuegenRegel::class),
            $c->get(ClockInterface::class),
            $c->get(AnsichtBauer::class),
            new GastBestellungSitzung($this->stack),
        );

        $laufende = new LaufendeGastBestellung(
            new BestehendeSitzung($this->stack),
            new GastBestellungSitzung($this->stack),
            $c->get(BestellungRepository::class),
            $c->get(ClockInterface::class),
        );

        $security = $this->createStub(Security::class);
        $security->method('getUser')->willReturn(null);

        $bestellSitzung = new GastBestellungSitzung($this->stack);
        $bestellQuelleWahl = new BestellQuelleWahl(
            $security,
            new GastBestellQuelle(
                $laufende,
                $bestellSitzung,
                new SessionBestellung(
                    $bestellSitzung,
                    $korb,
                    $c->get(BestellungStarten::class),
                    $c->get(BestellungAbschliessen::class),
                    $c->get(BestellungAbbrechen::class),
                ),
            ),
            $c->get(CustomerBestellung::class),
            $c->get(BestellungRepository::class),
            $c->get(ClockInterface::class),
        );

        return new WarenkorbAktionen(
            new WarenkorbQuelleWahl(
                $security,
                new GastWarenkorbQuelle($korb, new BestehendeSitzung($this->stack)),
                $c->get(CustomerWarenkorb::class),
            ),
            $repository,
            $bestellQuelleWahl,
        );
    }
}
