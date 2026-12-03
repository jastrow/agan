<?php

declare(strict_types=1);

namespace App\Web;

use Symfony\Component\HttpFoundation\Request;

/** Page number and page size of a paginated web UI. */
final readonly class PageSelection
{
    public const int LIMIT = 20;
    public const int MAX_PAGE = 1000;

    public function __construct(public int $page, public int $limit = self::LIMIT)
    {
    }

    public static function fromRequest(Request $request): self
    {
        return new self(max(1, min(self::MAX_PAGE, $request->query->getInt(key: 'page', default: 1))));
    }

    public function pageCount(int $total): int
    {
        return max(1, (int) ceil($total / $this->limit));
    }
}
