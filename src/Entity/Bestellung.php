<?php

declare(strict_types=1);

namespace App\Entity;

use App\Bestellung\Bestellstatus;
use App\Repository\BestellungRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * Keine Personendaten: Zuordnung nur über den optionalen Customer (Gäste bestellen ohne Konto).
 */
#[ORM\Entity(repositoryClass: BestellungRepository::class)]
#[ORM\Table(name: 'bestellung')]
#[ORM\Index(name: 'idx_bestellung_customer_status', columns: ['customer_id', 'status'])]
final class Bestellung
{
    /** Dauer von Bestellvorgang und Sperre (ISO-8601-Intervall). */
    public const string SPERRDAUER = 'PT60M';
    public const int MAX_POSITIONEN = Warenkorb::MAX_POSITIONEN;

    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    /** Kein onDelete: Customer werden nur soft-gelöscht, abgeschlossene Bestellungen bleiben erhalten. */
    #[ORM\ManyToOne(targetEntity: Customer::class)]
    #[ORM\JoinColumn(name: 'customer_id', nullable: true)]
    private ?Customer $customer;

    #[ORM\Column(length: 20, enumType: Bestellstatus::class)]
    private Bestellstatus $status = Bestellstatus::InBestellung;

    /** Summe der Bestellpreise in Cent. */
    #[ORM\Column]
    private int $summe = 0;

    #[ORM\Column]
    private \DateTimeImmutable $erstelltAm;

    #[ORM\Column]
    private \DateTimeImmutable $laeuftAbAm;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $abgeschlossenAm = null;

    /** @var Collection<int, Bestellposition> */
    #[ORM\OneToMany(targetEntity: Bestellposition::class, mappedBy: 'bestellung', cascade: ['persist'])]
    private Collection $positionen;

    public function __construct(?Customer $customer, \DateTimeImmutable $jetzt)
    {
        $jetzt = self::aufSekunden($jetzt);

        $this->id = Uuid::v7();
        $this->customer = $customer;
        $this->erstelltAm = $jetzt;
        $this->laeuftAbAm = $jetzt->add(new \DateInterval(self::SPERRDAUER));
        $this->positionen = new ArrayCollection();
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getCustomer(): ?Customer
    {
        return $this->customer;
    }

    public function getStatus(): Bestellstatus
    {
        return $this->status;
    }

    public function getSumme(): int
    {
        return $this->summe;
    }

    public function getErstelltAm(): \DateTimeImmutable
    {
        return $this->erstelltAm;
    }

    public function getLaeuftAbAm(): \DateTimeImmutable
    {
        return $this->laeuftAbAm;
    }

    public function getAbgeschlossenAm(): ?\DateTimeImmutable
    {
        return $this->abgeschlossenAm;
    }

    /**
     * @return Collection<int, Bestellposition>
     */
    public function getPositionen(): Collection
    {
        return $this->positionen;
    }

    /**
     * Die fachliche Prüfung der Ware (verkauft, gesperrt, ...) liegt beim Service; hier nur die Invarianten.
     *
     * @throws \LogicException bei Duplikat oder erreichtem Limit
     */
    public function positionHinzufuegen(Ware $ware, int $preis, int $warenkorbPreis): Bestellposition
    {
        foreach ($this->positionen as $position) {
            if ($position->getWare()->getId()->equals($ware->getId())) {
                throw new \LogicException('Die Ware ist bereits in der Bestellung.');
            }
        }
        if ($this->positionen->count() >= self::MAX_POSITIONEN) {
            throw new \LogicException('Die Bestellung enthält bereits die maximale Anzahl an Positionen.');
        }

        $position = new Bestellposition(bestellung: $this, ware: $ware, preis: $preis, warenkorbPreis: $warenkorbPreis);
        $this->positionen->add($position);
        $this->summe += $preis;

        return $position;
    }

    /**
     * Die Prüfung auf Ablauf und das Verkaufen der Waren liegen beim Service.
     *
     * @throws \LogicException wenn die Bestellung nicht mehr `in_bestellung` ist
     */
    public function abschliessen(\DateTimeImmutable $jetzt): void
    {
        $this->beenden(neu: Bestellstatus::Bestellt, jetzt: $jetzt);
    }

    /**
     * Gibt die Sperren der eigenen Waren frei; fremde Sperren bleiben unberührt.
     *
     * @throws \LogicException wenn die Bestellung nicht mehr `in_bestellung` ist
     */
    public function abbrechen(\DateTimeImmutable $jetzt): void
    {
        $this->beenden(neu: Bestellstatus::Abgebrochen, jetzt: $jetzt);

        foreach ($this->positionen as $position) {
            $position->getWare()->freigeben($this);
        }
    }

    public function isAbgelaufen(\DateTimeImmutable $jetzt): bool
    {
        return $this->laeuftAbAm <= $jetzt;
    }

    private function beenden(Bestellstatus $neu, \DateTimeImmutable $jetzt): void
    {
        if ($this->status !== Bestellstatus::InBestellung) {
            throw new \LogicException('Nur eine laufende Bestellung kann beendet werden.');
        }

        $this->status = $neu;
        $this->abgeschlossenAm = self::aufSekunden($jetzt);
    }

    /** Die Spalten sind TIMESTAMP(0); PostgreSQL würde sonst runden und Entity und DB auseinanderlaufen. */
    private static function aufSekunden(\DateTimeImmutable $zeitpunkt): \DateTimeImmutable
    {
        return $zeitpunkt->setTimestamp($zeitpunkt->getTimestamp());
    }
}
