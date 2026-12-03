<?php

declare(strict_types=1);

namespace App\Twig;

use App\Cart\GuestCartMergeListener;
use App\Entity\Article;
use App\Repository\ArticleRepository;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Flash\FlashBagInterface;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\Uid\Uuid;
use Twig\Attribute\AsTwigFunction;

final readonly class LayoutFunctions
{
    private const string FALLBACK_LABEL = 'Eine Ware';

    public function __construct(
        private RequestStack $requestStack,
        private ClockInterface $clock,
        private ArticleRepository $articleRepository,
    ) {
    }

    /**
     * Flash messages without starting the session (no session cookie on public pages).
     *
     * @return array<string, list<string>>
     */
    #[AsTwigFunction('flash_messages')]
    public function flashMessages(): array
    {
        $flashBag = $this->flashBag();
        if ($flashBag === null) {
            return [];
        }

        // Text messages only: structured flash data (e.g. confirmation) is never an alert.
        // The takeover flash stays in the flash bag for `cart_rejections()`.
        $messages = [];
        foreach (array_keys($flashBag->peekAll()) as $type) {
            if ($type === GuestCartMergeListener::FLASH_REJECTED) {
                continue;
            }
            $texts = array_values(array_filter(array: $flashBag->get((string) $type), callback: is_string(...)));
            if ($texts !== []) {
                $messages[$type] = $texts;
            }
        }

        return $messages;
    }

    /**
     * Rejected articles of the cart takeover at login (consumes the flash).
     *
     * @return list<array{articleId: string, reason: string, label: string}>
     */
    #[AsTwigFunction('cart_rejections')]
    public function cartRejections(): array
    {
        $flashBag = $this->flashBag();
        if ($flashBag === null) {
            return [];
        }

        $rows = [];
        foreach ($flashBag->get(GuestCartMergeListener::FLASH_REJECTED) as $entry) {
            if (!is_array($entry)) {
                continue;
            }
            foreach ($entry as $row) {
                if (is_array($row) && is_string($row['articleId'] ?? null) && is_string($row['reason'] ?? null)) {
                    $rows[] = ['articleId' => $row['articleId'], 'reason' => $row['reason']];
                }
            }
        }

        $ids = array_map(
            callback: static fn (array $row): Uuid => Uuid::fromString($row['articleId']),
            array: array_values(array_filter(
                array: $rows,
                callback: static fn (array $row): bool => Uuid::isValid($row['articleId']),
            )),
        );
        $articles = $this->articleRepository->findByIds($ids);

        return array_map(
            callback: static function (array $row) use ($articles): array {
                $article = Uuid::isValid($row['articleId'])
                    ? ($articles[Uuid::fromString($row['articleId'])->toRfc4122()] ?? null)
                    : null;
                $row['label'] = $article === null ? self::FALLBACK_LABEL : self::label($article);

                return $row;
            },
            array: $rows,
        );
    }

    private static function label(Article $article): string
    {
        return $article->getManufacturer()->getName() . ' ' . $article->getProductModel()->getName()
            . ' ' . $article->getProductVersion()->getName();
    }

    #[AsTwigFunction('article_reserved')]
    public function articleReserved(Article $article): bool
    {
        return $article->isReserved($this->clock->now());
    }

    /** Flash bag without starting the session; null if no (started or earlier) session exists. */
    private function flashBag(): ?FlashBagInterface
    {
        $request = $this->requestStack->getMainRequest();
        if ($request === null || !$request->hasSession()) {
            return null;
        }

        $session = $request->getSession();
        if (!$request->hasPreviousSession() && !$session->isStarted()) {
            return null;
        }
        if (!$session instanceof FlashBagAwareSessionInterface) {
            return null;
        }

        return $session->getFlashBag();
    }
}
