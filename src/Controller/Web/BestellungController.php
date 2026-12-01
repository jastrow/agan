<?php

declare(strict_types=1);

namespace App\Controller\Web;

use App\Web\BestehendeSitzung;
use App\Web\Bestellung\Bestaetigung;
use App\Web\Bestellung\BestellAktionen;
use App\Web\Bestellung\BestellAntwort;
use App\Web\Bestellung\BestellZustand;
use App\Web\Bestellung\BestellQuelleWahl;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/bestellung')]
final class BestellungController extends AbstractController
{
    public function __construct(
        private readonly BestellAktionen $aktionen,
        private readonly BestellAntwort $antwort,
        private readonly BestellQuelleWahl $quelleWahl,
        private readonly BestehendeSitzung $sitzung,
    ) {
    }

    #[Route(path: '', name: 'web_bestellung', methods: ['GET'])]
    public function uebersicht(Request $request): Response
    {
        $lage = $this->quelleWahl->aktuelle()->lage();
        if ($lage->zustand === BestellZustand::Laeuft) {
            return $this->render(view: 'web/bestellung/uebersicht.html.twig', parameters: [
                'bestellung' => $lage->bestellung,
            ]);
        }

        // Ohne Session kein Flash: das würde eine Session starten und ein Cookie setzen.
        $meldung = match ($lage->zustand) {
            BestellZustand::Keine => $request->hasPreviousSession() ? 'Es läuft keine Bestellung.' : null,
            BestellZustand::Abgelaufen => 'Die Bestellung ist abgelaufen. Bitte neu bestellen.',
            BestellZustand::Abgebrochen => 'Die Bestellung wurde abgebrochen.',
            default => 'Die Bestellung ist bereits abgeschlossen.',
        };

        return $this->antwort->alsRedirect(
            request: $request,
            route: 'web_warenkorb',
            meldungen: $meldung === null ? [] : [['typ' => 'info', 'text' => $meldung]],
        );
    }

    #[Route(path: '/starten', name: 'web_bestellung_starten', methods: ['POST'])]
    public function starten(Request $request): Response
    {
        $this->pruefeCsrf($request);

        return $this->antwort->nachAktion(request: $request, ergebnis: $this->aktionen->starten($request));
    }

    #[Route(path: '/abbrechen', name: 'web_bestellung_abbrechen', methods: ['POST'])]
    public function abbrechen(Request $request): Response
    {
        $this->pruefeCsrf($request);

        return $this->antwort->nachAktion(request: $request, ergebnis: $this->aktionen->abbrechen());
    }

    #[Route(path: '/abschliessen', name: 'web_bestellung_abschliessen', methods: ['POST'])]
    public function abschliessen(Request $request): Response
    {
        $this->pruefeCsrf($request);

        return $this->antwort->nachAktion(request: $request, ergebnis: $this->aktionen->abschliessen($request));
    }

    #[Route(path: '/bestaetigung', name: 'web_bestellung_bestaetigung', methods: ['GET'])]
    public function bestaetigung(Request $request): Response
    {
        $bestaetigung = null;
        $session = $request->getSession();
        // Vor dem Rendern verbrauchen, damit Reload und Direktaufruf zum Shop führen.
        if ($this->sitzung->vorhanden() && $session instanceof FlashBagAwareSessionInterface) {
            $daten = $session->getFlashBag()->get(BestellAntwort::FLASH_BESTAETIGUNG);
            $bestaetigung = Bestaetigung::ausArray($daten[0] ?? null);
        }

        if ($bestaetigung === null) {
            return $this->antwort->alsRedirect(request: $request, route: 'web_shop');
        }

        return $this->render(view: 'web/bestellung/bestaetigung.html.twig', parameters: [
            'bestaetigung' => $bestaetigung,
        ]);
    }

    private function pruefeCsrf(Request $request): void
    {
        if (!$this->isCsrfTokenValid(id: 'bestellung', token: $request->getPayload()->getString('_csrf_token'))) {
            throw new AccessDeniedHttpException('Ungültiges CSRF-Token.');
        }
    }
}
