<?php

declare(strict_types=1);

namespace App\Api\V1\Response;

use App\Api\V1\Request\PaginationQuery;
use App\Api\V1\SerializerGruppen;
use App\Repository\Seite;
use Symfony\Component\Serializer\Attribute\Groups;

final readonly class SeitenResponse
{
    /**
     * @param list<object> $items
     */
    public function __construct(
        #[Groups([SerializerGruppen::KATALOG, SerializerGruppen::WARENKORB])]
        public array $items,
        #[Groups([SerializerGruppen::KATALOG, SerializerGruppen::WARENKORB])]
        public int $page,
        #[Groups([SerializerGruppen::KATALOG, SerializerGruppen::WARENKORB])]
        public int $limit,
        #[Groups([SerializerGruppen::KATALOG, SerializerGruppen::WARENKORB])]
        public int $total,
    ) {
    }

    /**
     * @template T of object
     *
     * @param Seite<T>            $seite
     * @param callable(T): object $mapper
     */
    public static function aus(Seite $seite, PaginationQuery $pagination, callable $mapper): self
    {
        return new self(
            items: array_map(callback: $mapper, array: $seite->items),
            page: $pagination->page,
            limit: $pagination->limit,
            total: $seite->total,
        );
    }
}
