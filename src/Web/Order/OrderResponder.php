<?php

declare(strict_types=1);

namespace App\Web\Order;

use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Environment;

/** Response after an order action: flash + redirect 303 or the 429 page when throttled. */
final readonly class OrderResponder
{
    public const string FLASH_CONFIRMATION = 'order_confirmation';

    public function __construct(
        private Environment $twig,
        private UrlGeneratorInterface $urlGenerator,
    ) {
    }

    public function afterAction(Request $request, OrderActionResult $result): Response
    {
        if ($result->retryAfter !== null) {
            return $this->tooManyAttempts($result->retryAfter);
        }

        $session = $request->getSession();
        if ($result->confirmation !== null && $session instanceof FlashBagAwareSessionInterface) {
            $session->getFlashBag()->add(type: self::FLASH_CONFIRMATION, message: $result->confirmation->toArray());
        }

        return $this->asRedirect(request: $request, route: $result->route, messages: $result->messages);
    }

    /**
     * @param list<array{type: string, text: string}> $messages
     */
    public function asRedirect(Request $request, string $route, array $messages = []): RedirectResponse
    {
        $session = $request->getSession();
        if ($session instanceof FlashBagAwareSessionInterface) {
            foreach ($messages as $message) {
                $session->getFlashBag()->add(type: $message['type'], message: $message['text']);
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

    private function tooManyAttempts(int $seconds): Response
    {
        $response = new Response(
            content: $this->twig->render(
                name: 'web/bestellung/zu_viele_versuche.html.twig',
                context: ['minutes' => max(1, (int) ceil($seconds / 60))],
            ),
            status: Response::HTTP_TOO_MANY_REQUESTS,
        );
        $response->headers->set(key: 'Retry-After', values: (string) $seconds);

        return $response;
    }
}
