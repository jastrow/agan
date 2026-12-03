<?php

declare(strict_types=1);

namespace App\Web\Cart;

use App\Cart\View\CartView;
use App\Web\ReturnTarget;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\UX\Turbo\TurboBundle;
use Twig\Environment;

/** Response after a cart action: Turbo Stream (badge, flash, optional content) or flash + redirect 303. */
final readonly class CartResponder
{
    private const string RESERVED_ROUTE = 'web_order';

    public function __construct(
        private Environment $twig,
        private UrlGeneratorInterface $urlGenerator,
    ) {
    }

    public function afterAction(
        Request $request,
        CartMessage $message,
        string $fallbackRoute,
        ?CartView $content = null,
    ): Response {
        if ($message === CartMessage::Reserved) {
            return $this->asRedirect(request: $request, message: $message, route: self::RESERVED_ROUTE);
        }

        if ($request->getPreferredFormat() === TurboBundle::STREAM_FORMAT) {
            $response = new Response($this->twig->render(name: 'web/warenkorb/aktion.stream.html.twig', context: [
                'message' => $message,
                'content' => $content,
            ]));
            $response->headers->set(key: 'Content-Type', values: TurboBundle::STREAM_MEDIA_TYPE);

            return $response;
        }

        $fallback = $this->urlGenerator->generate(
            name: $fallbackRoute,
            parameters: [],
            referenceType: UrlGeneratorInterface::ABSOLUTE_URL,
        );

        return $this->redirect(
            request: $request,
            message: $message,
            target: ReturnTarget::target(request: $request, fallback: $fallback),
        );
    }

    /** Flash + redirect 303 to the route (without referer evaluation); on reservation always to the order overview. */
    public function asRedirect(Request $request, CartMessage $message, string $route): RedirectResponse
    {
        if ($message === CartMessage::Reserved) {
            $route = self::RESERVED_ROUTE;
        }

        return $this->redirect(
            request: $request,
            message: $message,
            target: $this->urlGenerator->generate(
                name: $route,
                parameters: [],
                referenceType: UrlGeneratorInterface::ABSOLUTE_URL,
            ),
        );
    }

    private function redirect(Request $request, CartMessage $message, string $target): RedirectResponse
    {
        $session = $request->getSession();
        if ($session instanceof FlashBagAwareSessionInterface) {
            $session->getFlashBag()->add(type: $message->type(), message: $message->text());
        }

        return new RedirectResponse(url: $target, status: Response::HTTP_SEE_OTHER);
    }
}
