<?php

declare(strict_types=1);

namespace App\Twig;

use App\Entity\Ware;
use App\Warenkorb\WarenkorbUebernahmeBeimLogin;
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
        // Der Übernahme-Flash bleibt für `warenkorb_ablehnungen()` im Flash-Bag erhalten.
        $flashBag = $session->getFlashBag();
        $meldungen = [];
        foreach (array_keys($flashBag->peekAll()) as $typ) {
            if ($typ === WarenkorbUebernahmeBeimLogin::FLASH_ABGELEHNT) {
                continue;
            }
            $texte = array_values(array_filter(array: $flashBag->get((string) $typ), callback: is_string(...)));
            if ($texte !== []) {
                $meldungen[$typ] = $texte;
            }
        }

        return $meldungen;
    }

    /**
     * Abgelehnte Waren der Warenkorb-Übernahme beim Login (verbraucht den Flash).
     *
     * @return list<array{wareId: string, grund: string}>
     */
    #[AsTwigFunction('warenkorb_ablehnungen')]
    public function warenkorbAblehnungen(): array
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

        $ablehnungen = [];
        foreach ($session->getFlashBag()->get(WarenkorbUebernahmeBeimLogin::FLASH_ABGELEHNT) as $eintrag) {
            if (!is_array($eintrag)) {
                continue;
            }
            foreach ($eintrag as $zeile) {
                if (is_array($zeile) && is_string($zeile['wareId'] ?? null) && is_string($zeile['grund'] ?? null)) {
                    $ablehnungen[] = ['wareId' => $zeile['wareId'], 'grund' => $zeile['grund']];
                }
            }
        }

        return $ablehnungen;
    }

    #[AsTwigFunction('ware_reserviert')]
    public function wareReserviert(Ware $ware): bool
    {
        return $ware->isGesperrt($this->clock->now());
    }
}
