<?php

declare(strict_types=1);

namespace App\Tests\Unit\Web\Order;

use App\Web\Order\OrderConfirmation;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class OrderConfirmationTest extends TestCase
{
    public function testValidDataIsReadBack(): void
    {
        $data = [
            'total' => 350,
            'items' => [
                ['label' => 'Apple iPhone 15', 'details' => 'Schwarz, Gut', 'price' => 350],
            ],
        ];

        $confirmation = OrderConfirmation::fromArray($data);

        self::assertNotNull($confirmation);
        self::assertSame(350, $confirmation->total);
        self::assertSame($data['items'], $confirmation->items);
        self::assertSame($data, $confirmation->toArray());
    }

    /** @return iterable<string, array{mixed}> */
    public static function brokenData(): iterable
    {
        yield 'null' => [null];
        yield 'string' => ['text'];
        yield 'without total' => [['items' => []]];
        yield 'total as string' => [['total' => '5', 'items' => []]];
        yield 'without items' => [['total' => 5]];
        yield 'item not an array' => [['total' => 5, 'items' => ['x']]];
        yield 'item price as string' => [['total' => 5, 'items' => [
            ['label' => 'a', 'details' => 'b', 'price' => 'c'],
        ]]];
        yield 'item without details' => [['total' => 5, 'items' => [
            ['label' => 'a', 'price' => 5],
        ]]];
    }

    #[DataProvider('brokenData')]
    public function testBrokenDataYieldsNull(mixed $data): void
    {
        self::assertNull(OrderConfirmation::fromArray($data));
    }
}
