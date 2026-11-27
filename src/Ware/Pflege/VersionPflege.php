<?php

declare(strict_types=1);

namespace App\Ware\Pflege;

use App\Api\Problem\Feldfehler;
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
        $modell = $this->referenzen->aufloesen($this->modellRepository, $request->modellId, 'modellId', $fehler);
        $fehler->werfenFallsVorhanden();
        \assert($modell !== null);

        $version = new Version($modell, $request->name);
        $this->speicherung->speichern($version);

        return $version;
    }

    /**
     * @throws ValidationFailedException
     */
    public function aendern(Version $version, VersionRequest $request): void
    {
        $fehler = new Feldfehler();
        $this->referenzen->zuordnungPruefen($request->modellId, $version->getModell()->getId(), 'modellId', $fehler);
        $fehler->werfenFallsVorhanden();

        $version->umbenennen($request->name);
        $this->speicherung->speichern($version);
    }
}
