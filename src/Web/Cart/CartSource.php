<?php

declare(strict_types=1);

namespace App\Web\Cart;

use App\Cart\AddToCartResult;
use App\Cart\View\CartView;
use Symfony\Component\Uid\Uuid;

/** The cart the web UI works on (guest: session, customer: database). */
interface CartSource
{
    public function count(): int;

    public function show(): CartView;

    /** @return list<string> article IDs (RFC 4122) in the order they were added */
    public function articleIds(): array;

    /**
     * @throws \App\Cart\Exception\ArticleNotFound
     * @throws \App\Article\ArticleSold
     * @throws \App\Cart\Exception\CartFull
     */
    public function add(Uuid $articleId): AddToCartResult;

    /** @return bool false if the article is not in the cart */
    public function remove(Uuid $articleId): bool;

    public function clear(): void;
}
