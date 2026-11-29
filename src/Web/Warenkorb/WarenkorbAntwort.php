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
        if ($request->getPreferredFormat() === TurboBundle::STREAM_FORMAT) {
            $antwort = new Response($this->twig->render('web/warenkorb/aktion.stream.html.twig', [
                'meldung' => $meldung,
                'inhalt' => $inhalt,
            ]));
            $antwort->headers->set('Content-Type', TurboBundle::STREAM_MEDIA_TYPE);

            return $antwort;
        }

        $fallback = $this->urlGenerator->generate($fallbackRoute, [], UrlGeneratorInterface::ABSOLUTE_URL);

        return $this->redirect($request, $meldung, Ruecksprung::ziel($request, $fallback));
    }

    /** Flash + Redirect 303 auf die Route (ohne Referer-Auswertung). */
    public function alsRedirect(Request $request, WarenkorbMeldung $meldung, string $route): RedirectResponse
    {
        return $this->redirect(
            $request,
            $meldung,
            $this->urlGenerator->generate($route, [], UrlGeneratorInterface::ABSOLUTE_URL),
        );
    }

    private function redirect(Request $request, WarenkorbMeldung $meldung, string $ziel): RedirectResponse
    {
        $session = $request->getSession();
        if ($session instanceof FlashBagAwareSessionInterface) {
            $session->getFlashBag()->add($meldung->typ(), $meldung->text());
        }

        return new RedirectResponse($ziel, Response::HTTP_SEE_OTHER);
    }
}
