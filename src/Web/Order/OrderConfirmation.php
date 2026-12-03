<?php

declare(strict_types=1);

namespace App\Web\Order;

use App\Entity\Order;
use App\Entity\OrderItem;

/**
 * Data of the confirmation page, scalars only so that they can live in the session as flash.
 *
 * @phpstan-type ItemData array{label: string, details: string, price: int}
 */
final readonly class OrderConfirmation
{
    /**
     * @param list<ItemData> $items
     */
    public function __construct(
        public int $total,
        public array $items,
    ) {
    }

    public static function fromOrder(Order $order): self
    {
        $items = array_map(
            callback: static function (OrderItem $item): array {
                $article = $item->getArticle();

                return [
                    'label' => $article->getManufacturer()->getName() . ' '
                        . $article->getProductModel()->getName() . ' '
                        . $article->getProductVersion()->getName(),
                    'details' => $article->getColor()->getName() . ', ' . $article->getCondition()->label(),
                    'price' => $item->getPrice(),
                ];
            },
            array: array_values($order->getItems()->toArray()),
        );

        return new self(total: $order->getTotal(), items: $items);
    }

    /**
     * @return array{total: int, items: list<ItemData>}
     */
    public function toArray(): array
    {
        return ['total' => $this->total, 'items' => $this->items];
    }

    public static function fromArray(mixed $data): ?self
    {
        if (!is_array($data) || !is_int($data['total'] ?? null) || !is_array($data['items'] ?? null)) {
            return null;
        }

        $items = [];
        foreach ($data['items'] as $item) {
            if (
                !is_array($item)
                || !is_string($item['label'] ?? null)
                || !is_string($item['details'] ?? null)
                || !is_int($item['price'] ?? null)
            ) {
                return null;
            }
            $items[] = [
                'label' => $item['label'],
                'details' => $item['details'],
                'price' => $item['price'],
            ];
        }

        return new self(total: $data['total'], items: $items);
    }
}
