<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\WareRepository;
use App\Ware\GeloeschtesStammdatum;
use App\Ware\Zustand;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

#[ORM\Entity(repositoryClass: WareRepository::class)]
#[ORM\Table(name: 'ware')]
#[ORM\Index(name: 'idx_ware_eingestellt_am', columns: ['eingestellt_am'])]
#[ORM\Index(name: 'idx_ware_preis', columns: ['preis'])]
final class Ware implements Loeschbar
{
    use LoeschbarTrait;

    /** Höchstpreis in Cent (1 Mio. €). */
    public const int PREIS_MAX = 100_000_000;

    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    #[ORM\ManyToOne(targetEntity: Version::class)]
    #[ORM\JoinColumn(name: 'version_id', nullable: false)]
    private Version $version;

    #[ORM\ManyToOne(targetEntity: Farbe::class)]
    #[ORM\JoinColumn(name: 'farbe_id', nullable: false)]
    private Farbe $farbe;

    #[ORM\Column(length: 20, enumType: Zustand::class)]
    private Zustand $zustand;

    /** Preis in Cent. */
    #[ORM\Column]
    #[Assert\PositiveOrZero]
    #[Assert\LessThanOrEqual(self::PREIS_MAX)]
    private int $preis;

    #[ORM\Column(type: Types::TEXT)]
    #[Assert\NotBlank(normalizer: 'trim')]
    #[Assert\Length(max: 5000)]
    private string $beschreibung;

    #[ORM\Column]
    private \DateTimeImmutable $eingestelltAm;

    #[ORM\Column]
    private \DateTimeImmutable $geaendertAm;

    /** Ende der Sperre durch `lockedBy`; abgelaufene Sperren gelten als frei und werden nicht aktiv entfernt. */
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $lockedUntil = null;

    #[ORM\ManyToOne(targetEntity: Bestellung::class)]
    #[ORM\JoinColumn(name: 'locked_by', nullable: true, onDelete: 'SET NULL')]
    private ?Bestellung $lockedBy = null;

    #[ORM\Column(options: ['default' => false])]
    private bool $verkauft = false;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $verkauftAm = null;

    #[ORM\ManyToOne(targetEntity: Bestellung::class)]
    #[ORM\JoinColumn(name: 'bestellung_id', nullable: true)]
    private ?Bestellung $bestellung = null;

    /** Optimistisches Locking. */
    #[ORM\Version]
    #[ORM\Column(type: Types::INTEGER, options: ['default' => 1])]
    private int $revision = 1;

    /** @var Collection<int, Eigenschaftswert> */
    #[ORM\OneToMany(targetEntity: Eigenschaftswert::class, mappedBy: 'ware', cascade: ['persist'], orphanRemoval: true)]
    #[Assert\Valid]
    private Collection $eigenschaftswerte;

    /**
     * @throws GeloeschtesStammdatum
     */
    public function __construct(
        Version $version,
        Farbe $farbe,
        Zustand $zustand,
        int $preis,
        string $beschreibung,
        \DateTimeImmutable $eingestelltAm,
    ) {
        self::pruefeVersion($version);
        GeloeschtesStammdatum::ausschliessen($farbe);

        $this->id = Uuid::v7();
        $this->version = $version;
        $this->farbe = $farbe;
        $this->zustand = $zustand;
        $this->preis = $preis;
        $this->beschreibung = $beschreibung;
        $this->eingestelltAm = $eingestelltAm;
        $this->geaendertAm = $eingestelltAm;
        $this->eigenschaftswerte = new ArrayCollection();
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getVersion(): Version
    {
        return $this->version;
    }

    public function getModell(): Modell
    {
        return $this->version->getModell();
    }

    public function getHersteller(): Hersteller
    {
        return $this->getModell()->getHersteller();
    }

    public function getWarentyp(): Warentyp
    {
        return $this->getModell()->getWarentyp();
    }

    public function getFarbe(): Farbe
    {
        return $this->farbe;
    }

    public function getZustand(): Zustand
    {
        return $this->zustand;
    }

    public function getPreis(): int
    {
        return $this->preis;
    }

    public function getBeschreibung(): string
    {
        return $this->beschreibung;
    }

    public function getEingestelltAm(): \DateTimeImmutable
    {
        return $this->eingestelltAm;
    }

    public function getGeaendertAm(): \DateTimeImmutable
    {
        return $this->geaendertAm;
    }

    public function getLockedUntil(): ?\DateTimeImmutable
    {
        return $this->lockedUntil;
    }

    public function getLockedBy(): ?Bestellung
    {
        return $this->lockedBy;
    }

    /** Gesperrt ist die Ware nur bis ausschließlich `lockedUntil`; zum Ablaufzeitpunkt ist sie frei. */
    public function isGesperrt(\DateTimeImmutable $jetzt): bool
    {
        return $this->lockedUntil !== null && $this->lockedUntil > $jetzt;
    }

    public function aktiveSperreVon(\DateTimeImmutable $jetzt): ?Bestellung
    {
        return $this->isGesperrt($jetzt) ? $this->lockedBy : null;
    }

    public function isVerkauft(): bool
    {
        return $this->verkauft;
    }

    public function getVerkauftAm(): ?\DateTimeImmutable
    {
        return $this->verkauftAm;
    }

    public function getBestellung(): ?Bestellung
    {
        return $this->bestellung;
    }

    public function getBestellungId(): ?Uuid
    {
        return $this->bestellung?->getId();
    }

    public function getRevision(): int
    {
        return $this->revision;
    }

    /**
     * @return Collection<int, Eigenschaftswert>
     */
    public function getEigenschaftswerte(): Collection
    {
        return $this->eigenschaftswerte;
    }

    /**
     * Nach Eigenschaftsname, bei Gleichstand nach Eigenschafts-Id.
     *
     * @return list<Eigenschaftswert>
     */
    public function eigenschaftswerteNachName(): array
    {
        $werte = $this->eigenschaftswerte->toArray();
        usort(
            array: $werte,
            callback: static fn (Eigenschaftswert $a, Eigenschaftswert $b): int => [
                $a->getEigenschaft()->getName(),
                $a->getEigenschaft()->getId()->toRfc4122(),
            ] <=> [$b->getEigenschaft()->getName(), $b->getEigenschaft()->getId()->toRfc4122()],
        );

        return $werte;
    }

    /**
     * Nur neu zugewiesene Referenzen dürfen nicht gelöscht sein; unveränderte bleiben erlaubt.
     *
     * @throws GeloeschtesStammdatum
     */
    public function aendern(
        Version $version,
        Farbe $farbe,
        Zustand $zustand,
        int $preis,
        string $beschreibung,
        \DateTimeImmutable $jetzt,
    ): void {
        if ($version !== $this->version) {
            self::pruefeVersion($version);
        }
        if ($farbe !== $this->farbe) {
            GeloeschtesStammdatum::ausschliessen($farbe);
        }

        $this->version = $version;
        $this->farbe = $farbe;
        $this->zustand = $zustand;
        $this->preis = $preis;
        $this->beschreibung = $beschreibung;
        $this->geaendertAm = $jetzt;
    }

    /**
     * Ein vorhandener Wert wird aktualisiert (nicht ersetzt), sonst würde Doctrine INSERT vor dem
     * Orphan-DELETE ausführen und den Unique-Index (ware, eigenschaft) verletzen.
     *
     * @throws GeloeschtesStammdatum
     */
    public function setzeEigenschaftswert(Eigenschaft $eigenschaft, int|string $wert, \DateTimeImmutable $jetzt): void
    {
        $vorhanden = $this->findeEigenschaftswert($eigenschaft);
        if ($vorhanden !== null) {
            $vorhanden->setzeWert($wert);
        } else {
            GeloeschtesStammdatum::ausschliessen($eigenschaft);
            $this->eigenschaftswerte->add(new Eigenschaftswert(ware: $this, eigenschaft: $eigenschaft, wert: $wert));
        }

        $this->geaendertAm = $jetzt;
    }

    /**
     * Gleicht die Werte mit der Vorgabe ab: fehlende entfernen, vorhandene aktualisieren, neue hinzufügen.
     *
     * @param list<array{Eigenschaft, int|string}> $werte
     *
     * @throws GeloeschtesStammdatum
     */
    public function ersetzeEigenschaftswerte(array $werte, \DateTimeImmutable $jetzt): void
    {
        $behalten = [];
        foreach ($werte as [$eigenschaft, $wert]) {
            $behalten[$eigenschaft->getId()->toRfc4122()] = true;
            $this->setzeEigenschaftswert(eigenschaft: $eigenschaft, wert: $wert, jetzt: $jetzt);
        }

        foreach ($this->eigenschaftswerte->toArray() as $vorhanden) {
            if (!isset($behalten[$vorhanden->getEigenschaft()->getId()->toRfc4122()])) {
                $this->eigenschaftswerte->removeElement($vorhanden);
            }
        }

        $this->geaendertAm = $jetzt;
    }

    public function entferneEigenschaftswert(Eigenschaft $eigenschaft, \DateTimeImmutable $jetzt): void
    {
        $vorhanden = $this->findeEigenschaftswert($eigenschaft);
        if ($vorhanden !== null) {
            $this->eigenschaftswerte->removeElement($vorhanden);
            $this->geaendertAm = $jetzt;
        }
    }

    /**
     * @throws \LogicException wenn die Ware bereits verkauft ist
     */
    public function verkaufen(Bestellung $bestellung, \DateTimeImmutable $am): void
    {
        if ($this->verkauft) {
            throw new \LogicException('Die Ware ist bereits verkauft.');
        }

        $this->verkauft = true;
        $this->verkauftAm = $am;
        $this->bestellung = $bestellung;
        $this->lockedUntil = null;
        $this->lockedBy = null;
    }

    /**
     * Prüft nicht, ob eine fremde Sperre noch aktiv ist; das entscheidet der Aufrufer (Bestellstart).
     *
     * @throws \LogicException wenn die Ware verkauft ist
     */
    public function sperren(Bestellung $bestellung, \DateTimeImmutable $bis): void
    {
        if ($this->verkauft) {
            throw new \LogicException('Eine verkaufte Ware kann nicht gesperrt werden.');
        }

        // Die Spalte ist TIMESTAMP(0); Zeitpunkt auf Sekunden kürzen, damit Entity und DB übereinstimmen.
        $this->lockedUntil = $bis->setTimestamp($bis->getTimestamp());
        $this->lockedBy = $bestellung;
    }

    /** Wirkt nur, wenn die Sperre von dieser Bestellung stammt. */
    public function freigeben(Bestellung $bestellung): void
    {
        if ($this->lockedBy !== null && $this->lockedBy->getId()->equals($bestellung->getId())) {
            $this->lockedUntil = null;
            $this->lockedBy = null;
        }
    }

    public function loeschen(\DateTimeImmutable $jetzt): void
    {
        $this->geloeschtAm = $jetzt;
        $this->geaendertAm = $jetzt;
    }

    #[Assert\Callback]
    public function validiereEigenschaftswerte(ExecutionContextInterface $context): void
    {
        $warentyp = $this->getWarentyp();

        foreach ($this->eigenschaftswerte as $wert) {
            if ($wert->getEigenschaft()->getWarentyp() !== $warentyp) {
                $context->buildViolation('Die Eigenschaft gehört nicht zum Warentyp der Ware.')
                    ->atPath('eigenschaftswerte')
                    ->addViolation();
            }
        }

        foreach ($warentyp->getEigenschaften() as $eigenschaft) {
            $istPflicht = $eigenschaft->isPflicht() && !$eigenschaft->isGeloescht();
            if ($istPflicht && $this->findeEigenschaftswert($eigenschaft) === null) {
                $context->buildViolation('Die Pflicht-Eigenschaft "{{ name }}" benötigt einen Wert.')
                    ->setParameter(key: '{{ name }}', value: $eigenschaft->getName())
                    ->atPath('eigenschaftswerte')
                    ->addViolation();
            }
        }
    }

    /** Fängt inkonsistente Zustände ab, die z. B. aus der DB geladen wurden. */
    #[Assert\Callback]
    public function validiereVerkauf(ExecutionContextInterface $context): void
    {
        if ($this->verkauft) {
            if ($this->verkauftAm === null) {
                $context->buildViolation('Eine verkaufte Ware benötigt ein Verkaufsdatum.')
                    ->atPath('verkauftAm')
                    ->addViolation();
            }
            if ($this->bestellung === null) {
                $context->buildViolation('Eine verkaufte Ware benötigt eine Bestellung.')
                    ->atPath('bestellung')
                    ->addViolation();
            }

            return;
        }

        if ($this->verkauftAm !== null) {
            $context->buildViolation('Eine unverkaufte Ware darf kein Verkaufsdatum haben.')
                ->atPath('verkauftAm')
                ->addViolation();
        }
        if ($this->bestellung !== null) {
            $context->buildViolation('Eine unverkaufte Ware darf keine Bestellung haben.')
                ->atPath('bestellung')
                ->addViolation();
        }
    }

    private function findeEigenschaftswert(Eigenschaft $eigenschaft): ?Eigenschaftswert
    {
        foreach ($this->eigenschaftswerte as $wert) {
            if ($wert->getEigenschaft()->getId()->equals($eigenschaft->getId())) {
                return $wert;
            }
        }

        return null;
    }

    private static function pruefeVersion(Version $version): void
    {
        $modell = $version->getModell();
        GeloeschtesStammdatum::ausschliessen($version, $modell, $modell->getHersteller(), $modell->getWarentyp());
    }
}
