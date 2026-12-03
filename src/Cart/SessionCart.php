<?php

declare(strict_types=1);

namespace App\Cart;

use App\Cart\View\CartView;
use App\Cart\View\CartViewBuilder;
use App\Entity\Cart;
use App\Order\GuestOrderSession;
use App\Repository\ArticleRepository;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Uid\Uuid;

/**
 * Cart of an anonymous visitor in the session. Same rules as the database cart,
 * but without access to its tables. The session holds scalars only.
 */
final readonly class SessionCart
{
    public const string SESSION_KEY = 'cart';

    public function __construct(
        private RequestStack $requestStack,
        private ArticleRepository $articleRepository,
        private AddToCartRule $rule,
        private ClockInterface $clock,
        private CartViewBuilder $viewBuilder,
        private GuestOrderSession $guestOrder,
    ) {
    }

    /**
     * @throws Exception\ArticleNotFound
     * @throws \App\Article\ArticleSold
     * @throws Exception\CartFull
     */
    public function add(Uuid $articleId): AddToCartResult
    {
        $items = $this->items();
        $contained = false;
        foreach ($items as $item) {
            $contained = $contained || $item->articleId->equals($articleId);
        }
        $article = $this->articleRepository->findByIds([$articleId])[$articleId->toRfc4122()] ?? null;

        $verdict = $this->rule->evaluate(article: $article, alreadyContained: $contained, count: \count($items));
        $verdict->throwIfRejected();

        if ($verdict === AddToCartVerdict::AlreadyPresent) {
            return AddToCartResult::AlreadyPresent;
        }

        \assert($article !== null);
        $items[] = new SessionCartItem(
            articleId: $articleId,
            priceSnapshot: $article->getPrice(),
            addedAt: \DateTimeImmutable::createFromInterface($this->clock->now()),
        );
        $this->save($items);

        return AddToCartResult::Added;
    }

    /** @return bool false if the article is not in the session cart */
    public function remove(Uuid $articleId): bool
    {
        $items = $this->items();
        $remaining = array_values(array_filter(
            array: $items,
            callback: static fn (SessionCartItem $p): bool => !$p->articleId->equals($articleId),
        ));
        if (\count($remaining) === \count($items)) {
            return false;
        }

        $this->save($remaining);

        return true;
    }

    /**
     * Removes the given articles; other items stay.
     *
     * @param list<Uuid> $articleIds
     */
    public function removeArticles(array $articleIds): void
    {
        $toRemove = array_map(callback: static fn (Uuid $id): string => $id->toRfc4122(), array: $articleIds);
        $this->save(array_values(array_filter(
            array: $this->items(),
            callback: static fn (SessionCartItem $p): bool => !\in_array(
                needle: $p->articleId->toRfc4122(),
                haystack: $toRemove,
                strict: true,
            ),
        )));
    }

    public function clear(): void
    {
        $this->requestStack->getSession()->remove(self::SESSION_KEY);
    }

    public function show(): CartView
    {
        $items = $this->items();
        $articles = $this->articleRepository->findByIds(array_map(
            callback: static fn (SessionCartItem $p): Uuid => $p->articleId,
            array: $items,
        ));

        $entries = [];
        foreach ($items as $item) {
            $entries[] = [
                'itemId' => null,
                'articleId' => $item->articleId,
                'snapshot' => $item->priceSnapshot,
                'addedAt' => $item->addedAt,
                'article' => $articles[$item->articleId->toRfc4122()] ?? null,
            ];
        }

        return $this->viewBuilder->build(
            entries: $entries,
            now: \DateTimeImmutable::createFromInterface($this->clock->now()),
            ownOrderId: $this->guestOrder->id(),
        );
    }

    /** @return list<SessionCartItem> in the order they were added; broken entries are skipped */
    public function items(): array
    {
        $raw = $this->requestStack->getSession()->get(name: self::SESSION_KEY, default: []);
        if (!\is_array($raw)) {
            return [];
        }

        $items = [];
        foreach ($raw as $entry) {
            $item = $this->read($entry);
            if ($item !== null && \count($items) < Cart::MAX_ITEMS) {
                $items[] = $item;
            }
        }

        return $items;
    }

    private function read(mixed $entry): ?SessionCartItem
    {
        if (
            !\is_array($entry)
            || !\is_string($entry['articleId'] ?? null)
            || !Uuid::isValid($entry['articleId'])
            || !\is_int($entry['priceSnapshot'] ?? null)
            || !\is_string($entry['addedAt'] ?? null)
        ) {
            return null;
        }

        $addedAt = \DateTimeImmutable::createFromFormat(format: \DATE_ATOM, datetime: $entry['addedAt']);
        if ($addedAt === false) {
            return null;
        }

        return new SessionCartItem(
            articleId: Uuid::fromString($entry['articleId']),
            priceSnapshot: $entry['priceSnapshot'],
            addedAt: $addedAt,
        );
    }

    /**
     * @param list<SessionCartItem> $items
     */
    private function save(array $items): void
    {
        $this->requestStack->getSession()->set(name: self::SESSION_KEY, value: array_map(
            callback: static fn (SessionCartItem $p): array => [
                'articleId' => $p->articleId->toRfc4122(),
                'priceSnapshot' => $p->priceSnapshot,
                'addedAt' => $p->addedAt->format(\DATE_ATOM),
            ],
            array: $items,
        ));
    }
}
