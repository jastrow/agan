<?php

declare(strict_types=1);

namespace App\Order;

use App\Entity\Customer;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

/** Limits start and completion of orders per buyer key. Every attempt counts, also a rejected one. */
final readonly class OrderThrottle
{
    public function __construct(
        #[Target('order_start')]
        private RateLimiterFactoryInterface $startLimiter,
        #[Target('order_complete')]
        private RateLimiterFactoryInterface $completeLimiter,
        private ClockInterface $clock,
    ) {
    }

    public static function keyForCustomer(Customer $customer): string
    {
        return 'customer:' . $customer->getId()->toRfc4122();
    }

    public static function keyForIp(string $ip): string
    {
        return 'ip:' . $ip;
    }

    /**
     * @throws TooManyRequestsHttpException
     */
    public function start(string $key): void
    {
        $this->enforceLimit(factory: $this->startLimiter, key: $key);
    }

    /**
     * @throws TooManyRequestsHttpException
     */
    public function complete(string $key): void
    {
        $this->enforceLimit(factory: $this->completeLimiter, key: $key);
    }

    private function enforceLimit(RateLimiterFactoryInterface $factory, string $key): void
    {
        $rateLimit = $factory->create($key)->consume();
        if ($rateLimit->isAccepted()) {
            return;
        }

        throw new TooManyRequestsHttpException(
            max(0, $rateLimit->getRetryAfter()->getTimestamp() - $this->clock->now()->getTimestamp()),
        );
    }
}
