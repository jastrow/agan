<?php

declare(strict_types=1);

namespace App\Controller\Web;

use App\Web\Seitenwahl;
use App\Web\Warenkorb\WarenkorbAktionen;
use App\Web\Warenkorb\WarenkorbAntwort;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Uid\Uuid;

#[Route('/warenkorb')]
final class WarenkorbController extends AbstractController
{
    public function __construct(
        private readonly WarenkorbAktionen $aktionen,
        private readonly WarenkorbAntwort $antwort,
    ) {
    }

    #[Route(path: '', name: 'web_warenkorb', methods: ['GET'])]
    public function anzeigen(): Response
    {
        return $this->render(
            view: 'web/warenkorb/seite.html.twig',
            parameters: ['ansicht' => $this->aktionen->anzeigen()],
        );
    }

    #[Route(
        path: '/hinzufuegen/{id}',
        name: 'web_warenkorb_hinzufuegen',
        requirements: ['id' => Requirement::UUID],
        methods: ['POST'],
    )]
    public function hinzufuegen(Uuid $id, Request $request): Response
    {
        $this->pruefeCsrf($request);

        return $this->antwort->nachAktion(
            request: $request,
            meldung: $this->aktionen->hinzufuegen($id),
            fallbackRoute: 'web_shop',
        );
    }

    #[Route(
        path: '/entfernen/{id}',
        name: 'web_warenkorb_entfernen',
        requirements: ['id' => Requirement::UUID],
        methods: ['POST'],
    )]
    public function entfernen(Uuid $id, Request $request): Response
    {
        $this->pruefeCsrf($request);
        $meldung = $this->aktionen->entfernen($id);

        return $this->antwort->nachAktion(
            request: $request,
            meldung: $meldung,
            fallbackRoute: 'web_warenkorb',
            inhalt: $this->aktionen->anzeigen(),
        );
    }

    #[Route(path: '/leeren', name: 'web_warenkorb_leeren', methods: ['POST'])]
    public function leeren(Request $request): Response
    {
        $this->pruefeCsrf($request);

        return $this->antwort->alsRedirect(
            request: $request,
            meldung: $this->aktionen->leeren(),
            route: 'web_warenkorb',
        );
    }

    #[Route(
        path: '/alternativen/{id}',
        name: 'web_warenkorb_alternativen',
        requirements: ['id' => Requirement::UUID],
        methods: ['GET'],
    )]
    public function alternativen(Uuid $id, Request $request): Response
    {
        $seitenwahl = Seitenwahl::ausRequest($request);
        $seite = $this->aktionen->alternativen(wareId: $id, seitenwahl: $seitenwahl);
        $ware = $this->aktionen->ware($id);
        if ($seite === null || $ware === null) {
            throw new NotFoundHttpException('Ware liegt nicht im Warenkorb.');
        }

        return $this->render(view: 'web/warenkorb/alternativen.html.twig', parameters: [
            'id' => $id->toRfc4122(),
            'ware' => $ware,
            'waren' => $seite->items,
            'seite' => $seitenwahl->seite,
            'seiten' => $seitenwahl->seitenAnzahl($seite->total),
        ]);
    }

    #[Route(
        path: '/tauschen/{alt}/{neu}',
        name: 'web_warenkorb_tauschen',
        requirements: ['alt' => Requirement::UUID, 'neu' => Requirement::UUID],
        methods: ['POST'],
    )]
    public function tauschen(Uuid $alt, Uuid $neu, Request $request): Response
    {
        $this->pruefeCsrf($request);

        return $this->antwort->alsRedirect(
            request: $request,
            meldung: $this->aktionen->tauschen(alt: $alt, neu: $neu),
            route: 'web_warenkorb',
        );
    }

    private function pruefeCsrf(Request $request): void
    {
        if (!$this->isCsrfTokenValid(id: 'warenkorb', token: $request->getPayload()->getString('_csrf_token'))) {
            throw new AccessDeniedHttpException('Ungültiges CSRF-Token.');
        }
    }
}
