<?php

declare(strict_types=1);

namespace App\Web;

use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Prüft, ob schon eine Session besteht, ohne eine neue zu starten (kein Session-Cookie auf öffentlichen Seiten).
 */
final readonly class BestehendeSitzung
{
    public function __construct(private RequestStack $requestStack)
    {
    }

    public function vorhanden(): bool
    {
        $request = $this->requestStack->getMainRequest();
        if ($request === null || !$request->hasSession()) {
            return false;
        }

        return $request->hasPreviousSession() || $request->getSession()->isStarted();
    }
}
