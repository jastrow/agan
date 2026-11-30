<?php

declare(strict_types=1);

namespace App\Twig;

use App\Entity\Ware;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Twig\Attribute\AsTwigFunction;

final readonly class LayoutFunktionen
{
    public function __construct(
        private RequestStack $requestStack,
        private ClockInterface $clock,
    ) {
    }

    /**
     * Flash-Meldungen ohne die Session zu starten (kein Session-Cookie auf öffentlichen Seiten).
     *
     * @return array<string, list<string>>
     */
    #[AsTwigFunction('flash_meldungen')]
    public function flashMeldungen(): array
    {
        $request = $this->requestStack->getMainRequest();
        if ($request === null || !$request->hasSession()) {
            return [];
        }

        $session = $request->getSession();
        if (!$request->hasPreviousSession() && !$session->isStarted()) {
            return [];
        }

        if (!$session instanceof FlashBagAwareSessionInterface) {
            return [];
        }

        // Nur Text-Meldungen: strukturierte Flash-Daten (z. B. Bestätigung) sind nie ein Alert.
        $meldungen = [];
        foreach ($session->getFlashBag()->all() as $typ => $eintraege) {
            $texte = array_values(array_filter(array: $eintraege, callback: is_string(...)));
            if ($texte !== []) {
                $meldungen[$typ] = $texte;
            }
        }

        return $meldungen;
    }

    #[AsTwigFunction('ware_reserviert')]
    public function wareReserviert(Ware $ware): bool
    {
        return $ware->isGesperrt($this->clock->now());
    }
}
