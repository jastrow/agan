<?php

declare(strict_types=1);

namespace App\Web\Order;

use App\Cart\Exception\CartFull;
use App\Order\Exception\ArticlesNotOrderable;
use App\Order\Exception\CartEmpty;
use App\Order\Exception\OrderAlreadyCompleted;
use App\Order\Exception\OrderCanceled;
use App\Order\Exception\OrderConflict;
use App\Order\Exception\OrderExpired;
use App\Order\Exception\OrderNotFound;
use App\Order\OrderThrottle;
use App\Order\UnavailabilityReason;
use App\Repository\ArticleRepository;
use App\Web\Cart\CartMessage;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;

/**
 * Actions of the web UI on the order of the current buyer (guest or customer);
 * business errors become messages.
 */
final readonly class OrderActions
{
    public function __construct(
        private OrderThrottle $throttle,
        private OrderSourceSelector $sourceSelector,
        private ArticleRepository $articleRepository,
    ) {
    }

    public function start(Request $request): OrderActionResult
    {
        $source = $this->sourceSelector->getCurrent();
        try {
            $this->throttle->start($source->throttleKey($request));
        } catch (TooManyRequestsHttpException $e) {
            return new OrderActionResult(
                route: 'web_cart',
                retryAfter: (int) ($e->getHeaders()['Retry-After'] ?? 0),
            );
        }

        if ($source->isInProgress()) {
            return new OrderActionResult(route: 'web_order');
        }

        try {
            $source->start();
        } catch (CartEmpty) {
            return $this->error(type: 'warning', text: 'Der Warenkorb ist leer.');
        } catch (ArticlesNotOrderable $notOrderable) {
            return $this->error(type: 'danger', text: $this->notOrderableText($notOrderable));
        } catch (OrderConflict) {
            return $this->error(type: 'warning', text: 'Parallel bestellt, bitte erneut versuchen.');
        } catch (CartFull) {
            return $this->error(type: 'warning', text: CartMessage::Full->text());
        }

        return new OrderActionResult(route: 'web_order');
    }

    public function cancel(): OrderActionResult
    {
        $source = $this->sourceSelector->getCurrent();
        $id = $source->inProgressId();
        if ($id === null) {
            return $this->noOrder();
        }

        try {
            $source->cancel($id);
        } catch (OrderNotFound) {
            $source->forget();

            return $this->noOrder();
        } catch (OrderAlreadyCompleted) {
            $source->forget();

            return new OrderActionResult(
                route: 'web_cart',
                messages: [['type' => 'info', 'text' => 'Die Bestellung ist bereits abgeschlossen.']],
            );
        } catch (OrderConflict) {
            return new OrderActionResult(
                route: 'web_order',
                messages: [['type' => 'warning', 'text' => 'Parallel bestellt, bitte erneut versuchen.']],
            );
        }

        return new OrderActionResult(
            route: 'web_cart',
            messages: [['type' => 'success', 'text' => 'Die Bestellung wurde abgebrochen.']],
        );
    }

    public function complete(Request $request): OrderActionResult
    {
        $source = $this->sourceSelector->getCurrent();
        try {
            $this->throttle->complete($source->throttleKey($request));
        } catch (TooManyRequestsHttpException $e) {
            return new OrderActionResult(
                route: 'web_cart',
                retryAfter: (int) ($e->getHeaders()['Retry-After'] ?? 0),
            );
        }

        $id = $source->inProgressId();
        if ($id === null) {
            return $this->noOrder();
        }

        try {
            $order = $source->complete($id);
        } catch (OrderExpired) {
            return $this->error(type: 'warning', text: 'Die Bestellung ist abgelaufen. Bitte neu bestellen.');
        } catch (OrderCanceled) {
            return $this->forgetWithMessage(
                source: $source,
                type: 'warning',
                text: 'Die Bestellung wurde abgebrochen.',
            );
        } catch (OrderAlreadyCompleted) {
            return $this->forgetWithMessage(
                source: $source,
                type: 'info',
                text: 'Die Bestellung ist bereits abgeschlossen.',
            );
        } catch (OrderNotFound) {
            return $this->forgetWithMessage(source: $source, type: 'info', text: 'Es läuft keine Bestellung.');
        } catch (ArticlesNotOrderable $notOrderable) {
            return $this->error(type: 'danger', text: $this->notOrderableText($notOrderable));
        } catch (OrderConflict) {
            return new OrderActionResult(
                route: 'web_order',
                messages: [['type' => 'warning', 'text' => 'Parallel bestellt, bitte erneut versuchen.']],
            );
        }

        return new OrderActionResult(
            route: 'web_order_confirmation',
            confirmation: OrderConfirmation::fromOrder($order),
        );
    }

    private function forgetWithMessage(OrderSource $source, string $type, string $text): OrderActionResult
    {
        $source->forget();

        return $this->error(type: $type, text: $text);
    }

    private function noOrder(): OrderActionResult
    {
        return new OrderActionResult(
            route: 'web_cart',
            messages: [['type' => 'info', 'text' => 'Es läuft keine Bestellung.']],
        );
    }

    private function error(string $type, string $text): OrderActionResult
    {
        return new OrderActionResult(route: 'web_cart', messages: [['type' => $type, 'text' => $text]]);
    }

    private function notOrderableText(ArticlesNotOrderable $notOrderable): string
    {
        $articles = $notOrderable->getArticles();
        $found = $this->articleRepository->findByIds(array_map(
            callback: static fn (array $entry) => $entry['articleId'],
            array: $articles,
        ));

        $parts = [];
        foreach ($articles as $entry) {
            $article = $found[$entry['articleId']->toRfc4122()] ?? null;
            $label = $article === null
                ? 'Unbekannte Ware'
                : $article->getManufacturer()->getName() . ' ' . $article->getProductModel()->getName() . ' '
                    . $article->getProductVersion()->getName();
            $parts[] = $label . ' (' . $this->reasonText($entry['reason']) . ')';
        }

        return 'Nicht bestellbar: ' . implode(separator: ', ', array: $parts);
    }

    private function reasonText(UnavailabilityReason $reason): string
    {
        return match ($reason) {
            UnavailabilityReason::Unknown => 'unbekannt',
            UnavailabilityReason::Deleted => 'nicht mehr verfügbar',
            UnavailabilityReason::Sold => 'verkauft',
            UnavailabilityReason::Reserved => 'reserviert',
        };
    }
}
