<?php

declare(strict_types=1);

namespace App\Bestellung;

use App\Entity\Customer;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

/**
 * Begrenzt Start und Abschluss von Bestellungen je Käufer-Schlüssel. Jeder Versuch zählt, auch ein abgelehnter.
 */
final readonly class BestellDrosselung
{
    public function __construct(
        #[Target('bestellung_start')]
        private RateLimiterFactoryInterface $startLimiter,
        #[Target('bestellung_abschluss')]
        private RateLimiterFactoryInterface $abschlussLimiter,
        private ClockInterface $clock,
    ) {
    }

    public static function schluesselFuerCustomer(Customer $customer): string
    {
        return 'customer:' . $customer->getId()->toRfc4122();
    }

    public static function schluesselFuerIp(string $ip): string
    {
        return 'ip:' . $ip;
    }

    /**
     * @throws TooManyRequestsHttpException
     */
    public function start(string $schluessel): void
    {
        $this->verbrauchen(factory: $this->startLimiter, schluessel: $schluessel);
    }

    /**
     * @throws TooManyRequestsHttpException
     */
    public function abschluss(string $schluessel): void
    {
        $this->verbrauchen(factory: $this->abschlussLimiter, schluessel: $schluessel);
    }

    private function verbrauchen(RateLimiterFactoryInterface $factory, string $schluessel): void
    {
        $rateLimit = $factory->create($schluessel)->consume();
        if ($rateLimit->isAccepted()) {
            return;
        }

        throw new TooManyRequestsHttpException(
            max(0, $rateLimit->getRetryAfter()->getTimestamp() - $this->clock->now()->getTimestamp()),
        );
    }
}
