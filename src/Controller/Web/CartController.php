<?php

declare(strict_types=1);

namespace App\Controller\Web;

use App\Web\Cart\CartActions;
use App\Web\Cart\CartResponder;
use App\Web\PageSelection;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Uid\Uuid;

#[Route('/warenkorb')]
final class CartController extends AbstractController
{
    public function __construct(
        private readonly CartActions $actions,
        private readonly CartResponder $responder,
    ) {
    }

    #[Route(path: '', name: 'web_cart', methods: ['GET'])]
    public function show(): Response
    {
        return $this->render(
            view: 'web/warenkorb/seite.html.twig',
            parameters: ['view' => $this->actions->show()],
        );
    }

    #[Route(
        path: '/hinzufuegen/{id}',
        name: 'web_cart_add',
        requirements: ['id' => Requirement::UUID],
        methods: ['POST'],
    )]
    public function add(Uuid $id, Request $request): Response
    {
        $this->assertCsrf($request);

        return $this->responder->afterAction(
            request: $request,
            message: $this->actions->add($id),
            fallbackRoute: 'web_shop',
        );
    }

    #[Route(
        path: '/entfernen/{id}',
        name: 'web_cart_remove',
        requirements: ['id' => Requirement::UUID],
        methods: ['POST'],
    )]
    public function remove(Uuid $id, Request $request): Response
    {
        $this->assertCsrf($request);
        $message = $this->actions->remove($id);

        return $this->responder->afterAction(
            request: $request,
            message: $message,
            fallbackRoute: 'web_cart',
            content: $this->actions->show(),
        );
    }

    #[Route(path: '/leeren', name: 'web_cart_clear', methods: ['POST'])]
    public function clear(Request $request): Response
    {
        $this->assertCsrf($request);

        return $this->responder->asRedirect(
            request: $request,
            message: $this->actions->clear(),
            route: 'web_cart',
        );
    }

    #[Route(
        path: '/alternativen/{id}',
        name: 'web_cart_alternatives',
        requirements: ['id' => Requirement::UUID],
        methods: ['GET'],
    )]
    public function alternatives(Uuid $id, Request $request): Response
    {
        $pageSelection = PageSelection::fromRequest($request);
        $page = $this->actions->alternatives(articleId: $id, pageSelection: $pageSelection);
        $article = $this->actions->article($id);
        if ($page === null || $article === null) {
            throw new NotFoundHttpException('Ware liegt nicht im Warenkorb.');
        }

        return $this->render(view: 'web/warenkorb/alternativen.html.twig', parameters: [
            'id' => $id->toRfc4122(),
            'article' => $article,
            'articles' => $page->items,
            'page' => $pageSelection->page,
            'pages' => $pageSelection->pageCount($page->total),
        ]);
    }

    #[Route(
        path: '/tauschen/{alt}/{neu}',
        name: 'web_cart_swap',
        requirements: ['alt' => Requirement::UUID, 'neu' => Requirement::UUID],
        methods: ['POST'],
    )]
    public function swap(Uuid $alt, Uuid $neu, Request $request): Response
    {
        $this->assertCsrf($request);

        return $this->responder->asRedirect(
            request: $request,
            message: $this->actions->swap(current: $alt, replacement: $neu),
            route: 'web_cart',
        );
    }

    private function assertCsrf(Request $request): void
    {
        if (!$this->isCsrfTokenValid(id: 'cart', token: $request->getPayload()->getString('_csrf_token'))) {
            throw new AccessDeniedHttpException('Ungültiges CSRF-Token.');
        }
    }
}
