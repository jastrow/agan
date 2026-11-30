<?php

declare(strict_types=1);

namespace App\Controller\Web\Admin;

use App\Entity\Eigenschaft;
use App\Entity\Version;
use App\Entity\Ware;
use App\Form\WareType;
use App\Repository\FarbeRepository;
use App\Repository\VersionRepository;
use App\Repository\WareRepository;
use App\Ware\GeloeschtesStammdatum;
use App\Ware\Pflege\WarePflege;
use App\Ware\WareGesperrt;
use App\Ware\WareVerkauft;
use App\Web\Admin\WareFormFehler;
use App\Web\Admin\WareFormular;
use App\Web\Seitenwahl;
use Doctrine\ORM\OptimisticLockException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Exception\ValidationFailedException;

#[Route(path: '/admin/waren', name: 'admin_waren_')]
final class WareController extends AbstractController
{
    public function __construct(
        private readonly WarePflege $warePflege,
        private readonly WareRepository $wareRepository,
        private readonly VersionRepository $versionRepository,
        private readonly FarbeRepository $farbeRepository,
        private readonly WareFormFehler $formFehler,
    ) {
    }

    #[Route(path: '', name: 'liste', methods: ['GET'])]
    public function liste(Request $request): Response
    {
        $seitenwahl = Seitenwahl::ausRequest($request);
        $geloescht = $request->query->getBoolean('geloescht');
        $seite = $this->wareRepository->findeSeite(
            page: $seitenwahl->seite,
            limit: $seitenwahl->limit,
            geloescht: $geloescht,
            verkauft: null,
        );

        return $this->render(view: 'admin/ware/liste.html.twig', parameters: [
            'waren' => $seite->items,
            'geloescht' => $geloescht,
            'seite' => $seitenwahl->seite,
            'seiten' => $seitenwahl->seitenAnzahl($seite->total),
        ]);
    }

    #[Route(path: '/neu', name: 'neu', methods: ['GET', 'POST'])]
    public function neu(Request $request): Response
    {
        $versionParam = $request->query->getString('version');
        $version = Uuid::isValid($versionParam)
            ? $this->versionRepository->findAktiv(Uuid::fromString($versionParam))
            : null;
        if ($version === null) {
            return $this->render(view: 'admin/ware/version_waehlen.html.twig', parameters: [
                'versionen' => $this->versionAuswahl(),
                'unbekannt' => $versionParam !== '',
            ]);
        }

        $versionId = $version->getId()->toRfc4122();
        $form = $this->createForm(type: WareType::class, data: new WareFormular(), options: [
            'version_label' => $this->versionLabel($version),
            'version_id' => $versionId,
            'farben' => $this->farbeAuswahl(null),
            'eigenschaften' => $this->eigenschaften(version: $version, ware: null),
            'mit_revision' => false,
            'action' => $this->generateUrl(route: 'admin_waren_neu', parameters: ['version' => $versionId]),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $formular = $form->getData();
            \assert($formular instanceof WareFormular);
            $eingabe = $formular->zuEingabe($versionId);
            try {
                $this->warePflege->anlegen($eingabe);
                $this->addFlash(type: 'success', message: 'Ware angelegt.');

                return $this->redirectToRoute(route: 'admin_waren_liste', status: Response::HTTP_SEE_OTHER);
            } catch (ValidationFailedException $e) {
                $this->formFehler->zuordnen(form: $form, violations: $e->getViolations(), eingabe: $eingabe);
            } catch (GeloeschtesStammdatum $e) {
                $this->formFehler->zuordnen(form: $form, violations: $e->violations(), eingabe: $eingabe);
            }
        }

        return $this->render(view: 'admin/ware/formular.html.twig', parameters: [
            'form' => $form,
            'titel' => 'Neue Ware',
            'konflikt' => false,
            'ware' => null,
        ]);
    }

    #[Route(
        path: '/{id}/bearbeiten',
        name: 'bearbeiten',
        requirements: ['id' => Requirement::UUID],
        methods: ['GET', 'POST'],
    )]
    public function bearbeiten(Uuid $id, Request $request): Response
    {
        $ware = $this->wareRepository->findAktivMitDetails($id);
        if ($ware === null) {
            throw new NotFoundHttpException('Ware nicht gefunden.');
        }
        if ($ware->isVerkauft()) {
            $this->addFlash(type: 'warning', message: 'Verkaufte Waren können nicht geändert werden.');

            return $this->redirectToRoute(route: 'admin_waren_liste', status: Response::HTTP_SEE_OTHER);
        }

        $version = $ware->getVersion();
        $versionId = $version->getId()->toRfc4122();
        $form = $this->createForm(type: WareType::class, data: WareFormular::ausWare($ware), options: [
            'version_label' => $this->versionLabel($version),
            'version_id' => $versionId,
            'farben' => $this->farbeAuswahl($ware),
            'eigenschaften' => $this->eigenschaften(version: $version, ware: $ware),
            'mit_revision' => true,
        ]);
        $form->handleRequest($request);

        $konflikt = false;
        if ($form->isSubmitted() && $form->isValid()) {
            $formular = $form->getData();
            \assert($formular instanceof WareFormular);
            $eingabe = $formular->zuEingabe($versionId);
            try {
                $this->warePflege->aendern(ware: $ware, eingabe: $eingabe, revision: (int) $formular->revision);
                $this->addFlash(type: 'success', message: 'Ware gespeichert.');

                return $this->redirectToRoute(route: 'admin_waren_liste', status: Response::HTTP_SEE_OTHER);
            } catch (ValidationFailedException $e) {
                $this->formFehler->zuordnen(form: $form, violations: $e->getViolations(), eingabe: $eingabe);
            } catch (GeloeschtesStammdatum $e) {
                $this->formFehler->zuordnen(form: $form, violations: $e->violations(), eingabe: $eingabe);
            } catch (WareGesperrt $e) {
                $form->get('preis')->addError(new FormError(\sprintf(
                    'Die Ware ist durch eine laufende Bestellung reserviert (bis %s Uhr). '
                    . 'Der Preis kann nicht geändert werden.',
                    $e->lockedUntil->format('d.m.Y H:i'),
                )));
            } catch (WareVerkauft) {
                $form->addError(new FormError('Verkaufte Waren können nicht geändert werden.'));
            } catch (OptimisticLockException) {
                $konflikt = true;
                $form->addError(new FormError(
                    'Die Ware wurde zwischenzeitlich geändert. Bitte das Formular neu laden.',
                ));
            }
        }

        return $this->render(view: 'admin/ware/formular.html.twig', parameters: [
            'form' => $form,
            'titel' => 'Ware bearbeiten',
            'konflikt' => $konflikt,
            'ware' => $ware,
        ]);
    }

    #[Route(path: '/{id}/loeschen', name: 'loeschen', requirements: ['id' => Requirement::UUID], methods: ['POST'])]
    public function loeschen(Uuid $id, Request $request): RedirectResponse
    {
        if (!$this->isCsrfTokenValid(id: 'ware_loeschen', token: $request->getPayload()->getString('_csrf_token'))) {
            throw new AccessDeniedHttpException('Ungültiges CSRF-Token.');
        }

        $ware = $this->wareRepository->findAktivMitDetails($id);
        if ($ware === null) {
            throw new NotFoundHttpException('Ware nicht gefunden.');
        }

        try {
            $this->warePflege->loeschen($ware);
            $this->addFlash(type: 'success', message: 'Ware gelöscht.');
        } catch (WareVerkauft) {
            $this->addFlash(type: 'danger', message: 'Verkaufte Waren können nicht gelöscht werden.');
        } catch (WareGesperrt $e) {
            $this->addFlash(type: 'danger', message: \sprintf(
                'Die Ware ist durch eine laufende Bestellung reserviert (bis %s Uhr) und kann nicht gelöscht werden.',
                $e->lockedUntil->format('d.m.Y H:i'),
            ));
        }

        return $this->redirectToRoute(route: 'admin_waren_liste', status: Response::HTTP_SEE_OTHER);
    }

    /**
     * @return array<string, string> Label => Id
     */
    private function versionAuswahl(): array
    {
        $auswahl = [];
        foreach ($this->versionRepository->findeAuswahl() as $version) {
            $auswahl[$this->versionLabel($version)] = $version->getId()->toRfc4122();
        }

        return $auswahl;
    }

    private function versionLabel(Version $version): string
    {
        $modell = $version->getModell();

        return \sprintf('%s %s %s', $modell->getHersteller()->getName(), $modell->getName(), $version->getName());
    }

    /**
     * Aktive Farben, beim Bearbeiten zusätzlich die aktuelle (auch wenn gelöscht).
     *
     * @return array<string, string> Label => Id
     */
    private function farbeAuswahl(?Ware $ware): array
    {
        $farben = $this->farbeRepository->findeAlleAktiv();
        if ($ware !== null && !\in_array(needle: $ware->getFarbe(), haystack: $farben, strict: true)) {
            $farben[] = $ware->getFarbe();
        }

        $auswahl = [];
        foreach ($farben as $farbe) {
            $auswahl[$farbe->getName()] = $farbe->getId()->toRfc4122();
        }

        return $auswahl;
    }

    /**
     * Aktive Eigenschaften des Warentyps, beim Bearbeiten zusätzlich die mit vorhandenem Wert (auch gelöschte).
     *
     * @return list<Eigenschaft>
     */
    private function eigenschaften(Version $version, ?Ware $ware): array
    {
        $nachId = [];
        foreach ($version->getModell()->getWarentyp()->getEigenschaften() as $eigenschaft) {
            if (!$eigenschaft->isGeloescht()) {
                $nachId[$eigenschaft->getId()->toRfc4122()] = $eigenschaft;
            }
        }
        foreach ($ware?->getEigenschaftswerte() ?? [] as $wert) {
            $nachId[$wert->getEigenschaft()->getId()->toRfc4122()] = $wert->getEigenschaft();
        }

        $liste = array_values($nachId);
        usort(
            array: $liste,
            callback: static fn (Eigenschaft $a, Eigenschaft $b): int => [$a->getName(), $a->getId()->toRfc4122()]
                <=> [$b->getName(), $b->getId()->toRfc4122()],
        );

        return $liste;
    }
}
