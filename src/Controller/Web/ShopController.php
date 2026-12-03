<?php

declare(strict_types=1);

namespace App\Controller\Web;

use App\Article\ArticleSorting;
use App\Repository\ArticleRepository;
use App\Web\PageSelection;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Uid\Uuid;

final class ShopController extends AbstractController
{
    public function __construct(private readonly ArticleRepository $articleRepository)
    {
    }

    #[Route(path: '/', name: 'web_shop', methods: ['GET'])]
    public function list(Request $request): Response
    {
        $sorting = ArticleSorting::tryFrom($request->query->getString('sort'))
            ?? ArticleSorting::ListedAtDesc;
        $pageSelection = PageSelection::fromRequest($request);
        $page = $this->articleRepository->findCatalogPage(
            page: $pageSelection->page,
            limit: $pageSelection->limit,
            sorting: $sorting,
        );

        return $this->render(view: 'web/shop/list.html.twig', parameters: [
            'articles' => $page->items,
            'sorting' => $sorting,
            'sortings' => ArticleSorting::cases(),
            'page' => $pageSelection->page,
            'pages' => $pageSelection->pageCount($page->total),
        ]);
    }

    #[Route(
        path: '/articles/{id}',
        name: 'web_shop_detail',
        requirements: ['id' => Requirement::UUID],
        methods: ['GET'],
    )]
    public function detail(Uuid $id): Response
    {
        $article = $this->articleRepository->findActiveWithDetails($id);
        if ($article === null || $article->isSold()) {
            throw new NotFoundHttpException('Ware nicht gefunden.');
        }

        return $this->render(view: 'web/shop/detail.html.twig', parameters: ['article' => $article]);
    }
}
