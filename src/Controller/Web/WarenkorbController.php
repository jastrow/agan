<?php

declare(strict_types=1);

namespace App\Controller\Web;

use App\Web\Seitenwahl;
use App\Web\Warenkorb\WarenkorbAktionen;
use App\Web\Warenkorb\WarenkorbAntwort;
use App\Web\Warenkorb\WarenkorbMeldung;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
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

    #[Route('', name: 'web_warenkorb', methods: ['GET'])]
    public function anzeigen(): Response
    {
        return $this->render('web/warenkorb/seite.html.twig', ['ansicht' => $this->aktionen->anzeigen()]);
    }

    #[Route(
        '/hinzufuegen/{id}',
        name: 'web_warenkorb_hinzufuegen',
        requirements: ['id' => Requirement::UUID],
        methods: ['POST'],
    )]
    public function hinzufuegen(Uuid $id, Request $request): Response
    {
        $this->pruefeCsrf($request);

        return $this->antwort->nachAktion($request, $this->aktionen->hinzufuegen($id), 'web_shop');
    }

    #[Route(
        '/entfernen/{id}',
        name: 'web_warenkorb_entfernen',
        requirements: ['id' => Requirement::UUID],
        methods: ['POST'],
    )]
    public function entfernen(Uuid $id, Request $request): Response
    {
        $this->pruefeCsrf($request);
        $meldung = $this->aktionen->entfernen($id);

        return $this->antwort->nachAktion($request, $meldung, 'web_warenkorb', $this->aktionen->anzeigen());
    }

    #[Route('/leeren', name: 'web_warenkorb_leeren', methods: ['POST'])]
    public function leeren(Request $request): Response
    {
        $this->pruefeCsrf($request);

        return $this->antwortMitRedirect($this->aktionen->leeren());
    }

    #[Route(
        '/alternativen/{id}',
        name: 'web_warenkorb_alternativen',
        requirements: ['id' => Requirement::UUID],
        methods: ['GET'],
    )]
    public function alternativen(Uuid $id, Request $request): Response
    {
        $seitenwahl = Seitenwahl::ausRequest($request);
        $seite = $this->aktionen->alternativen($id, $seitenwahl);
        if ($seite === null) {
            throw new NotFoundHttpException('Ware liegt nicht im Warenkorb.');
        }

        return $this->render('web/warenkorb/alternativen.html.twig', [
            'id' => $id->toRfc4122(),
            'waren' => $seite->items,
            'seite' => $seitenwahl->seite,
            'seiten' => $seitenwahl->seitenAnzahl($seite->total),
        ]);
    }

    #[Route(
        '/tauschen/{alt}/{neu}',
        name: 'web_warenkorb_tauschen',
        requirements: ['alt' => Requirement::UUID, 'neu' => Requirement::UUID],
        methods: ['POST'],
    )]
    public function tauschen(Uuid $alt, Uuid $neu, Request $request): Response
    {
        $this->pruefeCsrf($request);

        return $this->antwortMitRedirect($this->aktionen->tauschen($alt, $neu));
    }

    private function antwortMitRedirect(WarenkorbMeldung $meldung): Response
    {
        $this->addFlash($meldung->typ(), $meldung->text());

        return new RedirectResponse(
            $this->generateUrl('web_warenkorb', [], UrlGeneratorInterface::ABSOLUTE_URL),
            Response::HTTP_SEE_OTHER,
        );
    }

    private function pruefeCsrf(Request $request): void
    {
        if (!$this->isCsrfTokenValid('warenkorb', $request->getPayload()->getString('_csrf_token'))) {
            throw new AccessDeniedHttpException('Ungültiges CSRF-Token.');
        }
    }
}
