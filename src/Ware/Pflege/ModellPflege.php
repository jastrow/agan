<?php

declare(strict_types=1);

namespace App\Ware\Pflege;

use App\Api\Problem\Feldfehler;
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
            $this->herstellerRepository,
            $request->herstellerId,
            'herstellerId',
            $fehler,
        );
        $warentyp = $this->referenzen->aufloesen(
            $this->warentypRepository,
            $request->warentypId,
            'warentypId',
            $fehler,
        );
        $fehler->werfenFallsVorhanden();
        \assert($hersteller !== null && $warentyp !== null);

        $modell = new Modell($hersteller, $warentyp, $request->name);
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
            $request->herstellerId,
            $modell->getHersteller()->getId(),
            'herstellerId',
            $fehler,
        );
        $this->referenzen->zuordnungPruefen(
            $request->warentypId,
            $modell->getWarentyp()->getId(),
            'warentypId',
            $fehler,
        );
        $fehler->werfenFallsVorhanden();

        $modell->umbenennen($request->name);
        $this->speicherung->speichern($modell);
    }
}
