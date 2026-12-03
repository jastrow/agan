<?php

declare(strict_types=1);

namespace App\Tests\Support\Fixture;

use App\Api\V1\SerializerGroups;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Serializer\Attribute\SerializedName;

final readonly class GroupFixture
{
    public function __construct(
        #[Groups([SerializerGroups::CATALOG])]
        #[SerializedName('oeffentlich')]
        public string $public,
        #[SerializedName('intern')]
        public string $internal,
    ) {
    }
}
