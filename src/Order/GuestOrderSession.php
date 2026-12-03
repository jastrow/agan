<?php

declare(strict_types=1);

namespace App\Order;

use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Uid\Uuid;

/**
 * Remembers the order ID of a guest in the session.
 * Separate from SessionCart so that no cycle to the session cart arises.
 */
final readonly class GuestOrderSession
{
    private const string SESSION_KEY = 'order';

    public function __construct(private RequestStack $requestStack)
    {
    }

    public function id(): ?Uuid
    {
        $value = $this->requestStack->getSession()->get(self::SESSION_KEY);

        return \is_string($value) && Uuid::isValid($value) ? Uuid::fromString($value) : null;
    }

    public function remember(Uuid $id): void
    {
        $this->requestStack->getSession()->set(name: self::SESSION_KEY, value: $id->toRfc4122());
    }

    public function forget(): void
    {
        $this->requestStack->getSession()->remove(self::SESSION_KEY);
    }
}
