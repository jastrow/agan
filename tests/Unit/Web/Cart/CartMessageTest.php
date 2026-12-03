<?php

declare(strict_types=1);

namespace App\Tests\Unit\Web\Cart;

use App\Web\Cart\CartMessage;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CartMessageTest extends TestCase
{
    #[DataProvider('cases')]
    public function testTypeAndText(CartMessage $message, string $type, string $text): void
    {
        self::assertSame($type, $message->type());
        self::assertSame($text, $message->text());
    }

    /**
     * @return iterable<string, array{CartMessage, string, string}>
     */
    public static function cases(): iterable
    {
        yield 'added' => [CartMessage::Added, 'success', 'Die Ware liegt jetzt im Warenkorb.'];
        yield 'already present' => [CartMessage::AlreadyPresent, 'info', 'Die Ware liegt bereits im Warenkorb.'];
        yield 'unavailable' => [
            CartMessage::Unavailable,
            'warning',
            'Die Ware ist nicht mehr verfügbar.',
        ];
        yield 'full' => [CartMessage::Full, 'warning', 'Der Warenkorb ist voll (maximal 50 Positionen).'];
    }
}
