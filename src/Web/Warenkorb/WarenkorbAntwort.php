<?php

declare(strict_types=1);

namespace App\Web\Warenkorb;

use App\Warenkorb\Ansicht\WarenkorbAnsicht;
use App\Web\Ruecksprung;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\UX\Turbo\TurboBundle;
use Twig\Environment;

/**
 * Antwort nach einer Warenkorb-Aktion: Turbo Stream (Badge, Flash, optional Inhalt) oder Flash + Redirect 303.
 */
final readonly class WarenkorbAntwort
{
    private const string GESPERRT_ROUTE = 'web_bestellung';

    public function __construct(
        private Environment $twig,
        private UrlGeneratorInterface $urlGenerator,
    ) {
    }

    public function nachAktion(
        Request $request,
        WarenkorbMeldung $meldung,
        string $fallbackRoute,
        ?WarenkorbAnsicht $inhalt = null,
    ): Response {
        if ($meldung === WarenkorbMeldung::Gesperrt) {
            return $this->alsRedirect(request: $request, meldung: $meldung, route: self::GESPERRT_ROUTE);
        }

        if ($request->getPreferredFormat() === TurboBundle::STREAM_FORMAT) {
            $antwort = new Response($this->twig->render(name: 'web/warenkorb/aktion.stream.html.twig', context: [
                'meldung' => $meldung,
                'inhalt' => $inhalt,
            ]));
            $antwort->headers->set(key: 'Content-Type', values: TurboBundle::STREAM_MEDIA_TYPE);

            return $antwort;
        }

        $fallback = $this->urlGenerator->generate(
            name: $fallbackRoute,
            parameters: [],
            referenceType: UrlGeneratorInterface::ABSOLUTE_URL,
        );

        return $this->redirect(
            request: $request,
            meldung: $meldung,
            ziel: Ruecksprung::ziel(request: $request, fallback: $fallback),
        );
    }

    /** Flash + Redirect 303 auf die Route (ohne Referer-Auswertung); bei Sperre immer auf die Bestellübersicht. */
    public function alsRedirect(Request $request, WarenkorbMeldung $meldung, string $route): RedirectResponse
    {
        if ($meldung === WarenkorbMeldung::Gesperrt) {
            $route = self::GESPERRT_ROUTE;
        }

        return $this->redirect(
            request: $request,
            meldung: $meldung,
            ziel: $this->urlGenerator->generate(
                name: $route,
                parameters: [],
                referenceType: UrlGeneratorInterface::ABSOLUTE_URL,
            ),
        );
    }

    private function redirect(Request $request, WarenkorbMeldung $meldung, string $ziel): RedirectResponse
    {
        $session = $request->getSession();
        if ($session instanceof FlashBagAwareSessionInterface) {
            $session->getFlashBag()->add(type: $meldung->typ(), message: $meldung->text());
        }

        return new RedirectResponse(url: $ziel, status: Response::HTTP_SEE_OTHER);
    }
}
