<?php

declare(strict_types=1);

namespace App\Ware\Pflege;

use App\Ware\Feldfehler;
use App\Api\V1\Request\Admin\ModellRequest;
use App\Entity\Modell;
use App\Repository\HerstellerRepository;
use App\Repository\WarentypRepository;
use App\Ware\ValidierteSpeicherung;
use Symfony\Component\Validator\Exception\ValidationFailedException;

final readonly class ModellPflege
{
    public function __construct(
        private Referenzen $referenzen,
        private HerstellerRepository $herstellerRepository,
        private WarentypRepository $warentypRepository,
        private ValidierteSpeicherung $speicherung,
    ) {
    }

    /**
     * @throws ValidationFailedException
     */
    public function anlegen(ModellRequest $request): Modell
    {
        $fehler = new Feldfehler();
        $hersteller = $this->referenzen->aufloesen(
            repository: $this->herstellerRepository,
            id: $request->herstellerId,
            feld: 'herstellerId',
            fehler: $fehler,
        );
        $warentyp = $this->referenzen->aufloesen(
            repository: $this->warentypRepository,
            id: $request->warentypId,
            feld: 'warentypId',
            fehler: $fehler,
        );
        $fehler->werfenFallsVorhanden();
        \assert($hersteller !== null && $warentyp !== null);

        $modell = new Modell(hersteller: $hersteller, warentyp: $warentyp, name: $request->name);
        $this->speicherung->speichern($modell);

        return $modell;
    }

    /**
     * @throws ValidationFailedException
     */
    public function aendern(Modell $modell, ModellRequest $request): void
    {
        $fehler = new Feldfehler();
        $this->referenzen->zuordnungPruefen(
            id: $request->herstellerId,
            erwartet: $modell->getHersteller()->getId(),
            feld: 'herstellerId',
            fehler: $fehler,
        );
        $this->referenzen->zuordnungPruefen(
            id: $request->warentypId,
            erwartet: $modell->getWarentyp()->getId(),
            feld: 'warentypId',
            fehler: $fehler,
        );
        $fehler->werfenFallsVorhanden();

        $modell->umbenennen($request->name);
        $this->speicherung->speichern($modell);
    }
}
