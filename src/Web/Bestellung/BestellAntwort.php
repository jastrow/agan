<?php

declare(strict_types=1);

namespace App\Web\Bestellung;

use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Environment;

/**
 * Antwort nach einer Bestell-Aktion: Flash + Redirect 303 oder die 429-Seite bei Drosselung.
 */
final readonly class BestellAntwort
{
    public const string FLASH_BESTAETIGUNG = 'bestellung_bestaetigung';

    public function __construct(
        private Environment $twig,
        private UrlGeneratorInterface $urlGenerator,
    ) {
    }

    public function nachAktion(Request $request, BestellErgebnis $ergebnis): Response
    {
        if ($ergebnis->retryAfter !== null) {
            return $this->zuVieleVersuche($ergebnis->retryAfter);
        }

        $session = $request->getSession();
        if ($ergebnis->bestaetigung !== null && $session instanceof FlashBagAwareSessionInterface) {
            $session->getFlashBag()->add(type: self::FLASH_BESTAETIGUNG, message: $ergebnis->bestaetigung->alsArray());
        }

        return $this->alsRedirect(request: $request, route: $ergebnis->route, meldungen: $ergebnis->meldungen);
    }

    /**
     * @param list<array{typ: string, text: string}> $meldungen
     */
    public function alsRedirect(Request $request, string $route, array $meldungen = []): RedirectResponse
    {
        $session = $request->getSession();
        if ($session instanceof FlashBagAwareSessionInterface) {
            foreach ($meldungen as $meldung) {
                $session->getFlashBag()->add(type: $meldung['typ'], message: $meldung['text']);
            }
        }

        return new RedirectResponse(
            url: $this->urlGenerator->generate(
                name: $route,
                parameters: [],
                referenceType: UrlGeneratorInterface::ABSOLUTE_URL,
            ),
            status: Response::HTTP_SEE_OTHER,
        );
    }

    private function zuVieleVersuche(int $sekunden): Response
    {
        $antwort = new Response(
            content: $this->twig->render(
                name: 'web/bestellung/zu_viele_versuche.html.twig',
                context: ['minuten' => max(1, (int) ceil($sekunden / 60))],
            ),
            status: Response::HTTP_TOO_MANY_REQUESTS,
        );
        $antwort->headers->set(key: 'Retry-After', values: (string) $sekunden);

        return $antwort;
    }
}
