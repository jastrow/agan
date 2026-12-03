<?php

declare(strict_types=1);

namespace App\Api\V1\Response;

use App\Api\V1\Request\PaginationQuery;
use App\Api\V1\SerializerGroups;
use App\Repository\ResultPage;
use Symfony\Component\Serializer\Attribute\Groups;

final readonly class PageResponse
{
    /**
     * @param list<object> $items
     */
    public function __construct(
        #[Groups([SerializerGroups::CATALOG, SerializerGroups::CART])]
        public array $items,
        #[Groups([SerializerGroups::CATALOG, SerializerGroups::CART])]
        public int $page,
        #[Groups([SerializerGroups::CATALOG, SerializerGroups::CART])]
        public int $limit,
        #[Groups([SerializerGroups::CATALOG, SerializerGroups::CART])]
        public int $total,
    ) {
    }

    /**
     * @template T of object
     *
     * @param ResultPage<T>            $resultPage
     * @param callable(T): object $mapper
     */
    public static function fromResultPage(ResultPage $resultPage, PaginationQuery $pagination, callable $mapper): self
    {
        return new self(
            items: array_map(callback: $mapper, array: $resultPage->items),
            page: $pagination->page,
            limit: $pagination->limit,
            total: $resultPage->total,
        );
    }
}
