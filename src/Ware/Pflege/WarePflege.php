<?php

declare(strict_types=1);

namespace App\Ware\Pflege;

use App\Entity\Eigenschaft;
use App\Entity\Farbe;
use App\Entity\Version;
use App\Entity\Ware;
use App\Repository\EigenschaftRepository;
use App\Repository\FarbeRepository;
use App\Repository\VersionRepository;
use App\Ware\Feldfehler;
use App\Ware\GeloeschtesStammdatum;
use App\Ware\WareGesperrt;
use App\Ware\WareVerkauft;
use App\Ware\ValidierteSpeicherung;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Exception\ValidationFailedException;

/**
 * Anlegen, Ändern und Soft-Löschen von Waren. Referenzfehler werden mit Request-Index am Feld gesammelt.
 */
final readonly class WarePflege
{
    public function __construct(
        private Referenzen $referenzen,
        private VersionRepository $versionRepository,
        private FarbeRepository $farbeRepository,
        private EigenschaftRepository $eigenschaftRepository,
        private ValidierteSpeicherung $speicherung,
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @throws ValidationFailedException
     */
    public function anlegen(WareEingabe $eingabe): Ware
    {
        $fehler = new Feldfehler();
        $version = $this->versionAufloesen(id: $eingabe->versionId, fehler: $fehler);
        $farbe = $this->referenzen->aufloesen(
            repository: $this->farbeRepository,
            id: $eingabe->farbeId,
            feld: 'farbeId',
            fehler: $fehler,
        );
        $werte = $this->werteAufloesen(eingabe: $eingabe, version: $version, ware: null, fehler: $fehler);
        $fehler->werfenFallsVorhanden();
        \assert($version !== null && $farbe !== null);

        $jetzt = \DateTimeImmutable::createFromInterface($this->clock->now());
        $ware = new Ware(
            version: $version,
            farbe: $farbe,
            zustand: $eingabe->zustand,
            preis: $eingabe->preis,
            beschreibung: $eingabe->beschreibung,
            eingestelltAm: $jetzt,
        );
        foreach ($werte as [$eigenschaft, $wert]) {
            $ware->setzeEigenschaftswert(eigenschaft: $eigenschaft, wert: $wert, jetzt: $jetzt);
        }
        $this->speicherung->speichern($ware);

        return $ware;
    }

    /**
     * @throws ValidationFailedException
     * @throws WareVerkauft
     * @throws WareGesperrt
     * @throws \Doctrine\ORM\OptimisticLockException
     */
    public function aendern(Ware $ware, WareEingabe $eingabe, int $revision): void
    {
        $this->entityManager->lock(entity: $ware, lockMode: LockMode::OPTIMISTIC, lockVersion: $revision);
        if ($ware->isVerkauft()) {
            throw new WareVerkauft();
        }

        $jetzt = \DateTimeImmutable::createFromInterface($this->clock->now());
        // Vergleich gegen den aktuellen Preis, bevor Änderungen angewendet werden.
        if ($eingabe->preis !== $ware->getPreis() && $ware->isGesperrt($jetzt)) {
            throw WareGesperrt::fuerPreisaenderung($this->sperreBis($ware));
        }

        $fehler = new Feldfehler();
        $version = $this->unveraendert(id: $eingabe->versionId, aktuell: $ware->getVersion()->getId())
            ? $ware->getVersion()
            : $this->versionAufloesen(id: $eingabe->versionId, fehler: $fehler);
        $farbe = $this->unveraendert(id: $eingabe->farbeId, aktuell: $ware->getFarbe()->getId())
            ? $ware->getFarbe()
            : $this->referenzen->aufloesen(
                repository: $this->farbeRepository,
                id: $eingabe->farbeId,
                feld: 'farbeId',
                fehler: $fehler,
            );
        $werte = $this->werteAufloesen(eingabe: $eingabe, version: $version, ware: $ware, fehler: $fehler);
        $fehler->werfenFallsVorhanden();
        \assert($version !== null && $farbe !== null);

        $ware->aendern(
            version: $version,
            farbe: $farbe,
            zustand: $eingabe->zustand,
            preis: $eingabe->preis,
            beschreibung: $eingabe->beschreibung,
            jetzt: $jetzt,
        );
        $ware->ersetzeEigenschaftswerte(werte: $werte, jetzt: $jetzt);
        $this->speicherung->speichern($ware);
    }

    /**
     * @throws WareVerkauft
     * @throws WareGesperrt
     */
    public function loeschen(Ware $ware): void
    {
        if ($ware->isVerkauft()) {
            throw new WareVerkauft();
        }

        $jetzt = \DateTimeImmutable::createFromInterface($this->clock->now());
        if ($ware->isGesperrt($jetzt)) {
            throw WareGesperrt::fuerLoeschen($this->sperreBis($ware));
        }

        $ware->loeschen($jetzt);
        $this->entityManager->flush();
    }

    private function sperreBis(Ware $ware): \DateTimeImmutable
    {
        $bis = $ware->getLockedUntil();
        \assert($bis !== null);

        return $bis;
    }

    /**
     * Neu zugewiesene Version samt Kette (Modell, Hersteller, Warentyp) muss aktiv sein.
     */
    private function versionAufloesen(string $id, Feldfehler $fehler): ?Version
    {
        $version = $this->referenzen->aufloesen(
            repository: $this->versionRepository,
            id: $id,
            feld: 'versionId',
            fehler: $fehler,
        );
        if ($version === null) {
            return null;
        }

        $modell = $version->getModell();
        $kette = [$modell, $modell->getHersteller(), $modell->getWarentyp()];
        if (array_any(array: $kette, callback: static fn ($stammdatum): bool => $stammdatum->isGeloescht())) {
            $fehler->hinzufuegen(feld: 'versionId', meldung: GeloeschtesStammdatum::MELDUNG);

            return null;
        }

        return $version;
    }

    /**
     * @return list<array{Eigenschaft, int|string}>
     */
    private function werteAufloesen(WareEingabe $eingabe, ?Version $version, ?Ware $ware, Feldfehler $fehler): array
    {
        $werte = [];
        foreach ($eingabe->eigenschaftswerte as $index => $eintrag) {
            $feld = \sprintf('eigenschaftswerte[%d]', $index);
            $eigenschaftFeld = $feld . '.eigenschaftId';
            $eigenschaft = $this->eigenschaftAufloesen(
                id: $eintrag->eigenschaftId,
                ware: $ware,
                feld: $eigenschaftFeld,
                fehler: $fehler,
            );
            if ($eigenschaft === null) {
                continue;
            }

            $wert = $eintrag->wert;
            $fremderWarentyp = $version !== null
                && !$eigenschaft->getWarentyp()->getId()->equals($version->getModell()->getWarentyp()->getId());
            if ($fremderWarentyp) {
                $fehler->hinzufuegen(
                    feld: $eigenschaftFeld,
                    meldung: 'Die Eigenschaft gehört nicht zum Warentyp der Ware.',
                );
            } elseif (!$eigenschaft->getDatentyp()->passt($wert)) {
                $fehler->hinzufuegen(
                    feld: $feld . '.wert',
                    meldung: 'Der Wert passt nicht zum Datentyp der Eigenschaft.',
                );
            } else {
                $werte[] = [$eigenschaft, $wert];
            }
        }

        return $werte;
    }

    /**
     * Hat die Ware bereits einen Wert zur Eigenschaft, bleibt sie erlaubt, auch wenn sie gelöscht ist.
     */
    private function eigenschaftAufloesen(string $id, ?Ware $ware, string $feld, Feldfehler $fehler): ?Eigenschaft
    {
        if ($ware !== null && Uuid::isValid($id)) {
            foreach ($ware->getEigenschaftswerte() as $vorhanden) {
                if ($vorhanden->getEigenschaft()->getId()->equals(Uuid::fromString($id))) {
                    return $vorhanden->getEigenschaft();
                }
            }
        }

        return $this->referenzen->aufloesen(
            repository: $this->eigenschaftRepository,
            id: $id,
            feld: $feld,
            fehler: $fehler,
        );
    }

    private function unveraendert(string $id, Uuid $aktuell): bool
    {
        return Uuid::isValid($id) && Uuid::fromString($id)->equals($aktuell);
    }
}
