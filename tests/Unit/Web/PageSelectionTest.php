<?php

declare(strict_types=1);

namespace App\Tests\Unit\Web;

use App\Web\PageSelection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

final class PageSelectionTest extends TestCase
{
    /**
     * @return iterable<string, array{array<string, string>, int}>
     */
    public static function pages(): iterable
    {
        yield 'without value' => [[], 1];
        yield 'normal' => [['page' => '3'], 3];
        yield 'zero becomes one' => [['page' => '0'], 1];
        yield 'negative becomes one' => [['page' => '-4'], 1];
        yield 'too large is capped' => [['page' => '99999'], PageSelection::MAX_PAGE];
    }

    /**
     * @param array<string, string> $query
     */
    #[DataProvider('pages')]
    public function testFromRequestLimitsPage(array $query, int $expected): void
    {
        $selection = PageSelection::fromRequest(new Request($query));

        self::assertSame($expected, $selection->page);
        self::assertSame(PageSelection::LIMIT, $selection->limit);
    }

    public function testPageCountRoundsUpAndHasAtLeastOnePage(): void
    {
        $selection = new PageSelection(1);

        self::assertSame(1, $selection->pageCount(0));
        self::assertSame(1, $selection->pageCount(20));
        self::assertSame(2, $selection->pageCount(21));
        self::assertSame(3, $selection->pageCount(41));
    }
}
