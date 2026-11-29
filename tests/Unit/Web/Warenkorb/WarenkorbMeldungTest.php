<?php

declare(strict_types=1);

namespace App\Tests\Unit\Web\Warenkorb;

use App\Web\Warenkorb\WarenkorbMeldung;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class WarenkorbMeldungTest extends TestCase
{
    #[DataProvider('faelle')]
    public function testTypUndText(WarenkorbMeldung $meldung, string $typ, string $text): void
    {
        self::assertSame($typ, $meldung->typ());
        self::assertSame($text, $meldung->text());
    }

    /**
     * @return iterable<string, array{WarenkorbMeldung, string, string}>
     */
    public static function faelle(): iterable
    {
        yield 'hinzugefuegt' => [WarenkorbMeldung::Hinzugefuegt, 'success', 'Die Ware liegt jetzt im Warenkorb.'];
        yield 'vorhanden' => [WarenkorbMeldung::BereitsVorhanden, 'info', 'Die Ware liegt bereits im Warenkorb.'];
        yield 'nicht verfuegbar' => [
            WarenkorbMeldung::NichtVerfuegbar,
            'warning',
            'Die Ware ist nicht mehr verfügbar.',
        ];
        yield 'voll' => [WarenkorbMeldung::Voll, 'warning', 'Der Warenkorb ist voll (maximal 50 Positionen).'];
    }
}
