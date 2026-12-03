<?php

declare(strict_types=1);

namespace App\Tests\Integration\Api;

use App\Api\V1\Request\PaginationQuery;
use App\Api\V1\Response\PageResponse;
use App\Api\V1\SerializerGroups;
use App\Repository\ResultPage;
use App\Tests\Support\Fixture\GroupFixture;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Serializer\Normalizer\AbstractNormalizer;
use Symfony\Component\Serializer\SerializerInterface;

final class PageResponseTest extends KernelTestCase
{
    public function testFromResultPageWithGroupKeepsPaginationFieldsAndFiltersItems(): void
    {
        $page = PageResponse::fromResultPage(
            new ResultPage([new GroupFixture('a', 'b')], 1),
            new PaginationQuery(page: 1, limit: 20),
            static fn (GroupFixture $f): GroupFixture => $f,
        );

        self::bootKernel();
        $json = self::getContainer()->get(SerializerInterface::class)
            ->serialize($page, 'json', [AbstractNormalizer::GROUPS => [SerializerGroups::CATALOG]]);

        self::assertSame(
            ['items' => [['oeffentlich' => 'a']], 'page' => 1, 'limit' => 20, 'total' => 1],
            json_decode($json, true),
        );
    }
}
