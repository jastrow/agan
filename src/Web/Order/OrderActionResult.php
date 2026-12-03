<?php

declare(strict_types=1);

namespace App\Web\Order;

/** Outcome of an order action: target route, flash messages or (when throttled) the wait time in seconds. */
final readonly class OrderActionResult
{
    /**
     * @param list<array{type: string, text: string}> $messages
     */
    public function __construct(
        public string $route,
        public array $messages = [],
        public ?int $retryAfter = null,
        public ?OrderConfirmation $confirmation = null,
    ) {
    }
}
