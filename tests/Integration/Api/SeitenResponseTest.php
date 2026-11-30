<?php

declare(strict_types=1);

namespace App\Tests\Integration\Api;

use App\Api\V1\Request\PaginationQuery;
use App\Api\V1\Response\SeitenResponse;
use App\Api\V1\SerializerGruppen;
use App\Repository\Seite;
use App\Tests\Support\Fixture\GruppenFixture;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Serializer\Normalizer\AbstractNormalizer;
use Symfony\Component\Serializer\SerializerInterface;

final class SeitenResponseTest extends KernelTestCase
{
    public function testAusWithGroupKeepsPaginationFieldsAndFiltersItems(): void
    {
        $seite = SeitenResponse::aus(
            new Seite([new GruppenFixture('a', 'b')], 1),
            new PaginationQuery(page: 1, limit: 20),
            static fn (GruppenFixture $f): GruppenFixture => $f,
        );

        self::bootKernel();
        $json = self::getContainer()->get(SerializerInterface::class)
            ->serialize($seite, 'json', [AbstractNormalizer::GROUPS => [SerializerGruppen::KATALOG]]);

        self::assertSame(
            ['items' => [['oeffentlich' => 'a']], 'page' => 1, 'limit' => 20, 'total' => 1],
            json_decode($json, true),
        );
    }
}
