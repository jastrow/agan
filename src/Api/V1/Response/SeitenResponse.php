<?php

declare(strict_types=1);

namespace App\Api\V1\Response;

use App\Api\V1\SerializerGruppen;
use Symfony\Component\Serializer\Attribute\Groups;

final readonly class SeitenResponse
{
    /**
     * @param list<object> $items
     */
    public function __construct(
        #[Groups([SerializerGruppen::KATALOG])]
        public array $items,
        #[Groups([SerializerGruppen::KATALOG])]
        public int $page,
        #[Groups([SerializerGruppen::KATALOG])]
        public int $limit,
        #[Groups([SerializerGruppen::KATALOG])]
        public int $total,
    ) {
    }
}
