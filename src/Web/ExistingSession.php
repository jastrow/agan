<?php

declare(strict_types=1);

namespace App\Web;

use Symfony\Component\HttpFoundation\RequestStack;

/** Checks whether a session already exists without starting a new one (no session cookie on public pages). */
final readonly class ExistingSession
{
    public function __construct(private RequestStack $requestStack)
    {
    }

    public function exists(): bool
    {
        $request = $this->requestStack->getMainRequest();
        if ($request === null || !$request->hasSession()) {
            return false;
        }

        return $request->hasPreviousSession() || $request->getSession()->isStarted();
    }
}
