<?php

declare(strict_types=1);

namespace App\Tests\Integration\Api;

use App\Api\V1\ApiResponder;
use App\Api\V1\SerializerGroups;
use App\Tests\Support\Fixture\GroupFixture;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class ApiResponderTest extends KernelTestCase
{
    public function testJsonWithGroupSerializesOnlyGroupedProperties(): void
    {
        $response = $this->responder()->json(new GroupFixture('a', 'b'), 200, [SerializerGroups::CATALOG]);

        self::assertSame(['oeffentlich' => 'a'], json_decode((string) $response->getContent(), true));
    }

    public function testJsonWithoutGroupSerializesAllProperties(): void
    {
        $response = $this->responder()->json(new GroupFixture('a', 'b'));

        self::assertSame(['oeffentlich' => 'a', 'intern' => 'b'], json_decode((string) $response->getContent(), true));
    }

    private function responder(): ApiResponder
    {
        self::bootKernel();

        return self::getContainer()->get(ApiResponder::class);
    }
}
