<?php

declare(strict_types=1);

namespace App\Controller\Web;

use App\Web\ExistingSession;
use App\Web\Order\OrderActions;
use App\Web\Order\OrderConfirmation;
use App\Web\Order\OrderResponder;
use App\Web\Order\OrderSourceSelector;
use App\Web\Order\OrderStage;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/bestellung')]
final class OrderController extends AbstractController
{
    public function __construct(
        private readonly OrderActions $actions,
        private readonly OrderResponder $responder,
        private readonly OrderSourceSelector $sourceSelector,
        private readonly ExistingSession $existingSession,
    ) {
    }

    #[Route(path: '', name: 'web_order', methods: ['GET'])]
    public function overview(Request $request): Response
    {
        $situation = $this->sourceSelector->getCurrent()->situation();
        if ($situation->stage === OrderStage::InProgress) {
            return $this->render(view: 'web/bestellung/uebersicht.html.twig', parameters: [
                'order' => $situation->order,
            ]);
        }

        // No flash without a session: that would start a session and set a cookie.
        $message = match ($situation->stage) {
            OrderStage::None => $request->hasPreviousSession() ? 'Es läuft keine Bestellung.' : null,
            OrderStage::Expired => 'Die Bestellung ist abgelaufen. Bitte neu bestellen.',
            OrderStage::Canceled => 'Die Bestellung wurde abgebrochen.',
            default => 'Die Bestellung ist bereits abgeschlossen.',
        };

        return $this->responder->asRedirect(
            request: $request,
            route: 'web_cart',
            messages: $message === null ? [] : [['type' => 'info', 'text' => $message]],
        );
    }

    #[Route(path: '/starten', name: 'web_order_start', methods: ['POST'])]
    public function start(Request $request): Response
    {
        $this->assertCsrf($request);

        return $this->responder->afterAction(request: $request, result: $this->actions->start($request));
    }

    #[Route(path: '/abbrechen', name: 'web_order_cancel', methods: ['POST'])]
    public function cancel(Request $request): Response
    {
        $this->assertCsrf($request);

        return $this->responder->afterAction(request: $request, result: $this->actions->cancel());
    }

    #[Route(path: '/abschliessen', name: 'web_order_complete', methods: ['POST'])]
    public function complete(Request $request): Response
    {
        $this->assertCsrf($request);

        return $this->responder->afterAction(request: $request, result: $this->actions->complete($request));
    }

    #[Route(path: '/bestaetigung', name: 'web_order_confirmation', methods: ['GET'])]
    public function confirmation(Request $request): Response
    {
        $confirmation = null;
        $session = $request->getSession();
        // Consume before rendering so that reload and direct access lead to the shop.
        if ($this->existingSession->exists() && $session instanceof FlashBagAwareSessionInterface) {
            $data = $session->getFlashBag()->get(OrderResponder::FLASH_CONFIRMATION);
            $confirmation = OrderConfirmation::fromArray($data[0] ?? null);
        }

        if ($confirmation === null) {
            return $this->responder->asRedirect(request: $request, route: 'web_shop');
        }

        return $this->render(view: 'web/bestellung/bestaetigung.html.twig', parameters: [
            'confirmation' => $confirmation,
        ]);
    }

    private function assertCsrf(Request $request): void
    {
        if (!$this->isCsrfTokenValid(id: 'order', token: $request->getPayload()->getString('_csrf_token'))) {
            throw new AccessDeniedHttpException('Ungültiges CSRF-Token.');
        }
    }
}
