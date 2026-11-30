<?php

declare(strict_types=1);

namespace App\Controller\Web;

use App\Repository\WareRepository;
use App\Ware\WarenSortierung;
use App\Web\Seitenwahl;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Uid\Uuid;

final class ShopController extends AbstractController
{
    public function __construct(private readonly WareRepository $wareRepository)
    {
    }

    #[Route(path: '/', name: 'web_shop', methods: ['GET'])]
    public function liste(Request $request): Response
    {
        $sortierung = WarenSortierung::tryFrom($request->query->getString('sort'))
            ?? WarenSortierung::EingestelltAmDesc;
        $seitenwahl = Seitenwahl::ausRequest($request);
        $seite = $this->wareRepository->findeKatalogSeite(
            page: $seitenwahl->seite,
            limit: $seitenwahl->limit,
            sortierung: $sortierung,
        );

        return $this->render(view: 'web/shop/liste.html.twig', parameters: [
            'waren' => $seite->items,
            'sortierung' => $sortierung,
            'sortierungen' => WarenSortierung::cases(),
            'seite' => $seitenwahl->seite,
            'seiten' => $seitenwahl->seitenAnzahl($seite->total),
        ]);
    }

    #[Route(path: '/waren/{id}', name: 'web_shop_detail', requirements: ['id' => Requirement::UUID], methods: ['GET'])]
    public function detail(Uuid $id): Response
    {
        $ware = $this->wareRepository->findAktivMitDetails($id);
        if ($ware === null || $ware->isVerkauft()) {
            throw new NotFoundHttpException('Ware nicht gefunden.');
        }

        return $this->render(view: 'web/shop/detail.html.twig', parameters: ['ware' => $ware]);
    }
}
