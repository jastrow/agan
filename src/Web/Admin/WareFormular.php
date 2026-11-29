<?php

declare(strict_types=1);

namespace App\Web\Admin;

use App\Entity\Ware;
use App\Ware\Pflege\EigenschaftswertEingabe;
use App\Ware\Pflege\WareEingabe;
use App\Ware\Zustand;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Formulardaten für Waren im Admin-Bereich (veränderbar, da vom Form-Component befüllt).
 */
final class WareFormular
{
    #[Assert\NotBlank(message: 'Farbe fehlt')]
    public ?string $farbeId = null;

    #[Assert\NotNull(message: 'Zustand fehlt')]
    public ?Zustand $zustand = null;

    /** Preis in Cent. */
    #[Assert\NotNull(message: 'Preis fehlt')]
    #[Assert\PositiveOrZero(message: 'Der Preis darf nicht negativ sein.')]
    #[Assert\LessThanOrEqual(Ware::PREIS_MAX, message: 'Der Preis darf höchstens 1.000.000 € betragen.')]
    public ?int $preis = null;

    #[Assert\NotBlank(message: 'Beschreibung fehlt', normalizer: 'trim')]
    #[Assert\Length(max: 5000, maxMessage: 'Beschreibung darf höchstens {{ limit }} Zeichen lang sein')]
    public string $beschreibung = '';

    /** @var array<string, int|string|null> Eigenschaft-UUID => Wert */
    public array $eigenschaftswerte = [];

    public ?int $revision = null;

    public static function ausWare(Ware $ware): self
    {
        $formular = new self();
        $formular->farbeId = $ware->getFarbe()->getId()->toRfc4122();
        $formular->zustand = $ware->getZustand();
        $formular->preis = $ware->getPreis();
        $formular->beschreibung = $ware->getBeschreibung();
        $formular->revision = $ware->getRevision();
        foreach ($ware->getEigenschaftswerte() as $wert) {
            $formular->eigenschaftswerte[$wert->getEigenschaft()->getId()->toRfc4122()] = $wert->getWert();
        }

        return $formular;
    }

    /**
     * Nur nach erfolgreicher Validierung aufrufen (Farbe, Zustand und Preis sind dann gesetzt).
     */
    public function zuEingabe(string $versionId): WareEingabe
    {
        \assert($this->farbeId !== null && $this->zustand !== null && $this->preis !== null);

        $werte = [];
        foreach ($this->eigenschaftswerte as $eigenschaftId => $wert) {
            $wert = \is_string($wert) ? trim($wert) : $wert;
            if ($wert === null || $wert === '') {
                continue;
            }
            $werte[] = new EigenschaftswertEingabe((string) $eigenschaftId, $wert);
        }

        return new WareEingabe($versionId, $this->farbeId, $this->zustand, $this->preis, $this->beschreibung, $werte);
    }
}
