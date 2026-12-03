<?php

declare(strict_types=1);

namespace App\Tests\Factory;

use App\Entity\Customer;
use App\Entity\Order;
use Symfony\Component\Clock\ClockInterface;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * Creates an order via the real constructor and the business methods of the entity.
 *
 * @extends PersistentObjectFactory<Order>
 */
final class OrderFactory extends PersistentObjectFactory
{
    public function __construct(private readonly ClockInterface $clock)
    {
        parent::__construct();
    }

    public static function class(): string
    {
        return Order::class;
    }

    public function forCustomer(Customer $customer): static
    {
        return $this->with(['customer' => $customer]);
    }

    /** Running order (`in_bestellung`) that expires at the time `$until` (default: now + reservation duration). */
    public function inProgress(?\DateTimeImmutable $until = null): static
    {
        if ($until === null) {
            return $this;
        }

        return $this->with(['createdAt' => $until->sub(new \DateInterval(Order::RESERVATION_DURATION))]);
    }

    public function completed(): static
    {
        return $this->afterInstantiate(function (Order $order): void {
            $order->complete(\DateTimeImmutable::createFromInterface($this->clock->now()));
        });
    }

    public function canceled(): static
    {
        return $this->afterInstantiate(function (Order $order): void {
            $order->cancel(\DateTimeImmutable::createFromInterface($this->clock->now()));
        });
    }

    /**
     * @return array<string, mixed>
     */
    protected function defaults(): array
    {
        return [
            'customer' => null,
            'createdAt' => \DateTimeImmutable::createFromInterface($this->clock->now()),
        ];
    }

    protected function initialize(): static
    {
        return $this->instantiateWith(static function (array $attributes): Order {
            $customer = $attributes['customer'];
            $createdAt = $attributes['createdAt'];
            \assert($customer === null || $customer instanceof Customer);
            \assert($createdAt instanceof \DateTimeImmutable);

            return new Order($customer, $createdAt);
        });
    }
}
