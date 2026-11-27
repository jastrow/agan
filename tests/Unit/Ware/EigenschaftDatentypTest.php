<?php

declare(strict_types=1);

namespace App\Tests\Unit\Ware;

use App\Ware\EigenschaftDatentyp;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class EigenschaftDatentypTest extends TestCase
{
    #[DataProvider('faelle')]
    public function testPasst(EigenschaftDatentyp $typ, int|string $wert, bool $erwartet): void
    {
        self::assertSame($erwartet, $typ->passt($wert));
    }

    /**
     * @return iterable<string, array{EigenschaftDatentyp, int|string, bool}>
     */
    public static function faelle(): iterable
    {
        yield 'Ganzzahl mit int' => [EigenschaftDatentyp::Ganzzahl, 5, true];
        yield 'Ganzzahl mit string' => [EigenschaftDatentyp::Ganzzahl, '5', false];
        yield 'Text mit string' => [EigenschaftDatentyp::Text, 'x', true];
        yield 'Text mit int' => [EigenschaftDatentyp::Text, 5, false];
    }
}
