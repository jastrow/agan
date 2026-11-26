<?php

declare(strict_types=1);

namespace App\Routing;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\RouterInterface;

/**
 * Erzeugt Links auf Frontend-Seiten immer mit der konfigurierten Basis-URL (DEFAULT_URI),
 * nie mit Host/Schema des aktuellen Requests (Schutz vor Host-Header-Poisoning).
 */
final readonly class FrontendUrlContext
{
    public function __construct(
        private RouterInterface $router,
        #[Autowire(env: 'DEFAULT_URI')]
        private string $defaultUri,
    ) {
    }

    /**
     * @template T
     *
     * @param callable(): T $callback
     *
     * @return T
     */
    public function run(callable $callback): mixed
    {
        $originalContext = $this->router->getContext();
        $this->router->setContext(RequestContext::fromUri($this->defaultUri));

        try {
            return $callback();
        } finally {
            $this->router->setContext($originalContext);
        }
    }
}
