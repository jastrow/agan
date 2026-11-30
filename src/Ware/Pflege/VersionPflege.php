<?php

declare(strict_types=1);

namespace App\Ware\Pflege;

use App\Ware\Feldfehler;
use App\Api\V1\Request\Admin\VersionRequest;
use App\Entity\Version;
use App\Repository\ModellRepository;
use App\Ware\ValidierteSpeicherung;
use Symfony\Component\Validator\Exception\ValidationFailedException;

final readonly class VersionPflege
{
    public function __construct(
        private Referenzen $referenzen,
        private ModellRepository $modellRepository,
        private ValidierteSpeicherung $speicherung,
    ) {
    }

    /**
     * @throws ValidationFailedException
     */
    public function anlegen(VersionRequest $request): Version
    {
        $fehler = new Feldfehler();
        $modell = $this->referenzen->aufloesen(
            repository: $this->modellRepository,
            id: $request->modellId,
            feld: 'modellId',
            fehler: $fehler,
        );
        $fehler->werfenFallsVorhanden();
        \assert($modell !== null);

        $version = new Version(modell: $modell, name: $request->name);
        $this->speicherung->speichern($version);

        return $version;
    }

    /**
     * @throws ValidationFailedException
     */
    public function aendern(Version $version, VersionRequest $request): void
    {
        $fehler = new Feldfehler();
        $this->referenzen->zuordnungPruefen(
            id: $request->modellId,
            erwartet: $version->getModell()->getId(),
            feld: 'modellId',
            fehler: $fehler,
        );
        $fehler->werfenFallsVorhanden();

        $version->umbenennen($request->name);
        $this->speicherung->speichern($version);
    }
}
