<?php

declare(strict_types=1);

namespace App\Tests\Support\Fixture;

use App\Api\V1\SerializerGruppen;
use Symfony\Component\Serializer\Attribute\Groups;

final readonly class GruppenFixture
{
    public function __construct(
        #[Groups([SerializerGruppen::KATALOG])]
        public string $oeffentlich,
        public string $intern,
    ) {
    }
}
