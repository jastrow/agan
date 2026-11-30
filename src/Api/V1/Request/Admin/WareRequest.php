<?php

declare(strict_types=1);

namespace App\Api\V1\Request\Admin;

use App\Entity\Ware;
use App\Ware\Pflege\EigenschaftswertEingabe;
use App\Ware\Pflege\WareEingabe;
use App\Ware\Zustand;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Body für Waren. POST validiert mit Gruppe `anlegen` (revision verboten), PUT mit `aendern` (revision Pflicht).
 */
final readonly class WareRequest
{
    public const string GRUPPE_ANLEGEN = 'anlegen';
    public const string GRUPPE_AENDERN = 'aendern';

    /**
     * @param list<EigenschaftswertRequest> $eigenschaftswerte
     */
    public function __construct(
        #[Assert\NotBlank(message: 'Version fehlt')]
        #[Assert\Uuid(message: 'Version-ID ist keine gültige UUID')]
        public string $versionId = '',
        #[Assert\NotBlank(message: 'Farbe fehlt')]
        #[Assert\Uuid(message: 'Farbe-ID ist keine gültige UUID')]
        public string $farbeId = '',
        #[Assert\Sequentially([
            new Assert\NotBlank(message: 'Zustand fehlt'),
            new Assert\Choice(callback: [Zustand::class, 'values'], message: 'Zustand ist ungültig'),
        ])]
        public string $zustand = '',
        #[Assert\NotNull(message: 'Preis fehlt')]
        #[Assert\PositiveOrZero(message: 'Der Preis darf nicht negativ sein.')]
        #[Assert\LessThanOrEqual(value: Ware::PREIS_MAX, message: 'Der Preis darf höchstens 1.000.000 € betragen.')]
        public ?int $preis = null,
        #[Assert\NotBlank(message: 'Beschreibung fehlt', normalizer: 'trim')]
        #[Assert\Length(max: 5000, maxMessage: 'Beschreibung darf höchstens {{ limit }} Zeichen lang sein')]
        public string $beschreibung = '',
        #[Assert\Valid]
        #[Assert\Unique(
            message: 'Die Eigenschaft ist doppelt angegeben.',
            normalizer: [EigenschaftswertRequest::class, 'schluessel'],
            errorPath: 'eigenschaftId',
        )]
        public array $eigenschaftswerte = [],
        #[Assert\NotNull(message: 'revision fehlt', groups: [self::GRUPPE_AENDERN])]
        #[Assert\Positive(message: 'revision muss positiv sein', groups: [self::GRUPPE_AENDERN])]
        #[Assert\IsNull(message: 'revision beim Anlegen nicht erlaubt', groups: [self::GRUPPE_ANLEGEN])]
        public ?int $revision = null,
    ) {
    }

    /**
     * Nur nach erfolgreicher Validierung aufrufen (preis und wert sind dann gesetzt).
     */
    public function zuEingabe(): WareEingabe
    {
        \assert($this->preis !== null);

        $werte = [];
        foreach ($this->eigenschaftswerte as $eintrag) {
            \assert($eintrag->wert !== null);
            $werte[] = new EigenschaftswertEingabe(eigenschaftId: $eintrag->eigenschaftId, wert: $eintrag->wert);
        }

        return new WareEingabe(
            versionId: $this->versionId,
            farbeId: $this->farbeId,
            zustand: Zustand::from($this->zustand),
            preis: $this->preis,
            beschreibung: $this->beschreibung,
            eigenschaftswerte: $werte,
        );
    }
}
