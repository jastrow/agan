<?php

declare(strict_types=1);

namespace App\Tests\Support\Fixture;

use App\Api\V1\SerializerGroups;
use Symfony\Component\Serializer\Attribute\Groups;

final readonly class GroupFixture
{
    public function __construct(
        #[Groups([SerializerGroups::CATALOG])]
        public string $public,
        public string $internal,
    ) {
    }
}
