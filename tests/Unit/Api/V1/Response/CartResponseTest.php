<?php

declare(strict_types=1);

namespace App\Tests\Unit\Api\V1\Response;

use App\Api\V1\Response\Cart\CartResponse;
use App\Cart\View\CartView;
use App\Cart\View\OwnCart;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

final class CartResponseTest extends TestCase
{
    public function testFromOwnTakesOverId(): void
    {
        $id = Uuid::v7();

        $response = CartResponse::fromOwnCart(new OwnCart($id, new CartView([], 0, 0)));

        self::assertSame($id->toRfc4122(), $response->id);
        self::assertSame([], $response->items);
        self::assertSame(0, $response->total);
        self::assertSame(0, $response->count);
    }
}
