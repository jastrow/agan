<?php

declare(strict_types=1);

namespace App\Ware\Pflege;

use App\Ware\Feldfehler;
use App\Api\V1\Request\Admin\EigenschaftRequest;
use App\Entity\Eigenschaft;
use App\Repository\EigenschaftswertRepository;
use App\Repository\WarentypRepository;
use App\Ware\EigenschaftDatentyp;
use App\Ware\ValidierteSpeicherung;
use Symfony\Component\Validator\Exception\ValidationFailedException;

final readonly class EigenschaftPflege
{
    public function __construct(
        private Referenzen $referenzen,
        private WarentypRepository $warentypRepository,
        private EigenschaftswertRepository $eigenschaftswertRepository,
        private ValidierteSpeicherung $speicherung,
    ) {
    }

    /**
     * @throws ValidationFailedException
     */
    public function anlegen(EigenschaftRequest $request): Eigenschaft
    {
        $fehler = new Feldfehler();
        $warentyp = $this->referenzen->aufloesen(
            repository: $this->warentypRepository,
            id: $request->warentypId,
            feld: 'warentypId',
            fehler: $fehler,
        );
        $fehler->werfenFallsVorhanden();
        \assert($warentyp !== null);

        $eigenschaft = new Eigenschaft(
            warentyp: $warentyp,
            name: $request->name,
            datentyp: EigenschaftDatentyp::from($request->datentyp),
        );
        $eigenschaft->aendern(name: $request->name, einheit: $request->einheit, pflicht: $request->pflicht);
        $this->speicherung->speichern($eigenschaft);

        return $eigenschaft;
    }

    /**
     * @throws ValidationFailedException
     * @throws EigenschaftDatentypGesperrt
     */
    public function aendern(Eigenschaft $eigenschaft, EigenschaftRequest $request): void
    {
        $fehler = new Feldfehler();
        $this->referenzen->zuordnungPruefen(
            id: $request->warentypId,
            erwartet: $eigenschaft->getWarentyp()->getId(),
            feld: 'warentypId',
            fehler: $fehler,
        );
        $fehler->werfenFallsVorhanden();

        $datentyp = EigenschaftDatentyp::from($request->datentyp);
        if ($datentyp !== $eigenschaft->getDatentyp()) {
            if ($this->eigenschaftswertRepository->existiertFuer($eigenschaft)) {
                throw new EigenschaftDatentypGesperrt();
            }
            $eigenschaft->aendereDatentyp($datentyp);
        }

        $eigenschaft->aendern(name: $request->name, einheit: $request->einheit, pflicht: $request->pflicht);
        $this->speicherung->speichern($eigenschaft);
    }
}
