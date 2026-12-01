<?php

declare(strict_types=1);

namespace App\Twig;

use App\Entity\Ware;
use App\Repository\WareRepository;
use App\Warenkorb\WarenkorbUebernahmeBeimLogin;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\HttpFoundation\Session\Flash\FlashBagInterface;
use Symfony\Component\Uid\Uuid;
use Twig\Attribute\AsTwigFunction;

final readonly class LayoutFunktionen
{
    private const string FALLBACK_BEZEICHNUNG = 'Eine Ware';

    public function __construct(
        private RequestStack $requestStack,
        private ClockInterface $clock,
        private WareRepository $wareRepository,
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
        $flashBag = $this->flashBag();
        if ($flashBag === null) {
            return [];
        }

        // Nur Text-Meldungen: strukturierte Flash-Daten (z. B. Bestätigung) sind nie ein Alert.
        // Der Übernahme-Flash bleibt für `warenkorb_ablehnungen()` im Flash-Bag erhalten.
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
     * @return list<array{wareId: string, grund: string, bezeichnung: string}>
     */
    #[AsTwigFunction('warenkorb_ablehnungen')]
    public function warenkorbAblehnungen(): array
    {
        $flashBag = $this->flashBag();
        if ($flashBag === null) {
            return [];
        }

        $zeilen = [];
        foreach ($flashBag->get(WarenkorbUebernahmeBeimLogin::FLASH_ABGELEHNT) as $eintrag) {
            if (!is_array($eintrag)) {
                continue;
            }
            foreach ($eintrag as $zeile) {
                if (is_array($zeile) && is_string($zeile['wareId'] ?? null) && is_string($zeile['grund'] ?? null)) {
                    $zeilen[] = ['wareId' => $zeile['wareId'], 'grund' => $zeile['grund']];
                }
            }
        }

        $ids = array_map(
            callback: static fn (array $zeile): Uuid => Uuid::fromString($zeile['wareId']),
            array: array_values(array_filter(
                array: $zeilen,
                callback: static fn (array $zeile): bool => Uuid::isValid($zeile['wareId']),
            )),
        );
        $waren = $this->wareRepository->findNachIds($ids);

        return array_map(
            callback: static function (array $zeile) use ($waren): array {
                $ware = Uuid::isValid($zeile['wareId'])
                    ? ($waren[Uuid::fromString($zeile['wareId'])->toRfc4122()] ?? null)
                    : null;
                $zeile['bezeichnung'] = $ware === null ? self::FALLBACK_BEZEICHNUNG : self::bezeichnung($ware);

                return $zeile;
            },
            array: $zeilen,
        );
    }

    private static function bezeichnung(Ware $ware): string
    {
        return $ware->getHersteller()->getName() . ' ' . $ware->getModell()->getName()
            . ' ' . $ware->getVersion()->getName();
    }

    #[AsTwigFunction('ware_reserviert')]
    public function wareReserviert(Ware $ware): bool
    {
        return $ware->isGesperrt($this->clock->now());
    }

    /** Flash-Bag ohne die Session zu starten; null, wenn keine (gestartete oder vorherige) Session existiert. */
    private function flashBag(): ?FlashBagInterface
    {
        $request = $this->requestStack->getMainRequest();
        if ($request === null || !$request->hasSession()) {
            return null;
        }

        $session = $request->getSession();
        if (!$request->hasPreviousSession() && !$session->isStarted()) {
            return null;
        }
        if (!$session instanceof FlashBagAwareSessionInterface) {
            return null;
        }

        return $session->getFlashBag();
    }
}
