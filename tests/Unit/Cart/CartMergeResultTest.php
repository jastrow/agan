<?php

declare(strict_types=1);

namespace App\Tests\Unit\Cart;

use App\Cart\CartMergeResult;
use App\Cart\Rejection;
use App\Cart\RejectionReason;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

final class CartMergeResultTest extends TestCase
{
    public function testToArrayReturnsArticleIdAndReasonAsScalars(): void
    {
        $id = Uuid::v7();
        $result = new CartMergeResult([Uuid::v7()], [new Rejection($id, RejectionReason::Sold)]);

        self::assertTrue($result->hasRejections());
        self::assertSame([['articleId' => $id->toRfc4122(), 'reason' => 'verkauft']], $result->toArray());
    }

    public function testWithoutRejectionsHasNoRejections(): void
    {
        $result = new CartMergeResult([Uuid::v7()], []);

        self::assertFalse($result->hasRejections());
        self::assertSame([], $result->toArray());
    }
}
