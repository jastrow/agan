<?php

declare(strict_types=1);

namespace App\Web\Cart;

use App\Article\ArticleSold;
use App\Article\ArticleSorting;
use App\Cart\AddToCartResult;
use App\Cart\Exception\ArticleNotFound;
use App\Cart\Exception\CartFull;
use App\Cart\View\CartView;
use App\Entity\Article;
use App\Repository\ArticleRepository;
use App\Repository\ResultPage;
use App\Web\Order\OrderSourceSelector;
use App\Web\PageSelection;
use Symfony\Component\Uid\Uuid;

/** Actions of the web UI on the current cart (depending on login); business errors become messages. */
final readonly class CartActions
{
    public function __construct(
        private CartSourceSelector $sourceSelector,
        private ArticleRepository $articleRepository,
        private OrderSourceSelector $orderSourceSelector,
    ) {
    }

    /** Guest without an existing session: 0 (does not start a session). */
    public function count(): int
    {
        return $this->sourceSelector->getCurrent()->count();
    }

    public function add(Uuid $articleId): CartMessage
    {
        if ($this->orderSourceSelector->getCurrent()->isInProgress()) {
            return CartMessage::Reserved;
        }

        try {
            return match ($this->sourceSelector->getCurrent()->add($articleId)) {
                AddToCartResult::Added => CartMessage::Added,
                AddToCartResult::AlreadyPresent => CartMessage::AlreadyPresent,
            };
        } catch (ArticleNotFound | ArticleSold) {
            return CartMessage::Unavailable;
        } catch (CartFull) {
            return CartMessage::Full;
        }
    }

    /** Guest without an existing session: empty view (does not start a session). */
    public function show(): CartView
    {
        return $this->sourceSelector->getCurrent()->show();
    }

    public function remove(Uuid $articleId): CartMessage
    {
        if ($this->orderSourceSelector->getCurrent()->isInProgress()) {
            return CartMessage::Reserved;
        }

        $removed = $this->sourceSelector->getCurrent()->remove($articleId);

        return $removed ? CartMessage::Removed : CartMessage::NotInCart;
    }

    public function clear(): CartMessage
    {
        if ($this->orderSourceSelector->getCurrent()->isInProgress()) {
            return CartMessage::Reserved;
        }

        $this->sourceSelector->getCurrent()->clear();

        return CartMessage::Cleared;
    }

    /**
     * Alternatives of the same version without the article itself and without those already in the cart.
     *
     * @return ?ResultPage<Article> null if the article is not in the cart or unknown
     */
    public function alternatives(Uuid $articleId, PageSelection $pageSelection): ?ResultPage
    {
        $source = $this->sourceSelector->getCurrent();
        $inCart = $source->articleIds();
        if (!$this->isInCart($source, $articleId)) {
            return null;
        }
        $article = $this->articleRepository->findByIds([$articleId])[$articleId->toRfc4122()] ?? null;
        if ($article === null) {
            return null;
        }

        // total deliberately stays unfiltered per backlog (page count of the version, not of the filtered items).
        $page = $this->articleRepository->findCatalogPage(
            page: $pageSelection->page,
            limit: $pageSelection->limit,
            sorting: ArticleSorting::PriceAsc,
            productVersion: $article->getProductVersion()->getId(),
        );

        /** @var ResultPage<Article> */
        return new ResultPage(
            items: array_values(array_filter(
                array: $page->items,
                callback: static fn ($w): bool => !\in_array(
                    needle: $w->getId()->toRfc4122(),
                    haystack: $inCart,
                    strict: true,
                ),
            )),
            total: $page->total,
        );
    }

    /** First adds the new article and then removes the old one; if the former fails, the old item stays. */
    public function swap(Uuid $current, Uuid $replacement): CartMessage
    {
        if ($this->orderSourceSelector->getCurrent()->isInProgress()) {
            return CartMessage::Reserved;
        }

        $source = $this->sourceSelector->getCurrent();
        if (!$this->isInCart($source, $current)) {
            return CartMessage::NotInCart;
        }

        $articles = $this->articleRepository->findByIds([$current, $replacement]);
        $currentArticle = $articles[$current->toRfc4122()] ?? null;
        $replacementArticle = $articles[$replacement->toRfc4122()] ?? null;
        if ($currentArticle === null || $replacementArticle === null) {
            return CartMessage::Unavailable;
        }
        if (!$currentArticle->getProductVersion()->getId()->equals($replacementArticle->getProductVersion()->getId())) {
            return CartMessage::DifferentVersion;
        }

        try {
            if ($source->add($replacement) === AddToCartResult::AlreadyPresent) {
                return CartMessage::AlreadyPresent;
            }
        } catch (ArticleNotFound | ArticleSold) {
            return CartMessage::Unavailable;
        } catch (CartFull) {
            return CartMessage::SwapLimitReached;
        }

        $source->remove($current);

        return CartMessage::Swapped;
    }

    /** The article if it is in the cart and still exists (reference for display). */
    public function article(Uuid $articleId): ?Article
    {
        if (!$this->isInCart($this->sourceSelector->getCurrent(), $articleId)) {
            return null;
        }

        return $this->articleRepository->findByIds([$articleId])[$articleId->toRfc4122()] ?? null;
    }

    private function isInCart(CartSource $source, Uuid $articleId): bool
    {
        return \in_array(needle: $articleId->toRfc4122(), haystack: $source->articleIds(), strict: true);
    }
}
