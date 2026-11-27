<?php

declare(strict_types=1);

namespace App\Tests\Integration\Api;

use App\Api\V1\ApiResponder;
use App\Api\V1\Request\PaginationQuery;
use App\Api\V1\SerializerGruppen;
use App\Repository\Seite;
use App\Tests\Support\Fixture\GruppenFixture;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class ApiResponderTest extends KernelTestCase
{
    public function testJsonWithGroupSerializesOnlyGroupedProperties(): void
    {
        $response = $this->responder()->json(new GruppenFixture('a', 'b'), 200, [SerializerGruppen::KATALOG]);

        self::assertSame(['oeffentlich' => 'a'], json_decode((string) $response->getContent(), true));
    }

    public function testJsonWithoutGroupSerializesAllProperties(): void
    {
        $response = $this->responder()->json(new GruppenFixture('a', 'b'));

        self::assertSame(['oeffentlich' => 'a', 'intern' => 'b'], json_decode((string) $response->getContent(), true));
    }

    public function testSeiteWithGroupKeepsPaginationFieldsAndFiltersItems(): void
    {
        $seite = new Seite([new GruppenFixture('a', 'b')], 1);
        $response = $this->responder()->seite(
            $seite,
            new PaginationQuery(page: 1, limit: 20),
            static fn (GruppenFixture $f): GruppenFixture => $f,
            [SerializerGruppen::KATALOG],
        );

        self::assertSame(
            ['items' => [['oeffentlich' => 'a']], 'page' => 1, 'limit' => 20, 'total' => 1],
            json_decode((string) $response->getContent(), true),
        );
    }

    private function responder(): ApiResponder
    {
        self::bootKernel();

        return self::getContainer()->get(ApiResponder::class);
    }
}
