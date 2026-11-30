<?php

declare(strict_types=1);

namespace App\Bestellung;

use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Uid\Uuid;

/**
 * Merkt die Bestell-ID eines Gastes in der Session.
 * Getrennt von SessionBestellung, damit kein Zyklus zum Session-Warenkorb entsteht.
 */
final readonly class GastBestellungSitzung
{
    private const string SESSION_KEY = 'bestellung';

    public function __construct(private RequestStack $requestStack)
    {
    }

    public function id(): ?Uuid
    {
        $wert = $this->requestStack->getSession()->get(self::SESSION_KEY);

        return \is_string($wert) && Uuid::isValid($wert) ? Uuid::fromString($wert) : null;
    }

    public function merken(Uuid $id): void
    {
        $this->requestStack->getSession()->set(name: self::SESSION_KEY, value: $id->toRfc4122());
    }

    public function vergessen(): void
    {
        $this->requestStack->getSession()->remove(self::SESSION_KEY);
    }
}
